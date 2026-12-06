<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create, change and read bookings. Double bookings are blocked twice:
 * a short database lock per staff member, then a check after saving.
 */
class ZB_Bookings {

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ZB_DB::t( 'bookings' ) . ' WHERE id = %d', $id ) );
	}

	public static function get_by_ref( $ref ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ZB_DB::t( 'bookings' ) . ' WHERE ref = %s', $ref ) );
	}

	/** Look up with the secret key from the email link. */
	public static function get_by_ref_key( $ref, $key ) {
		$b = self::get_by_ref( sanitize_text_field( $ref ) );
		if ( ! $b || ! $key || ! hash_equals( (string) $b->mkey, (string) $key ) ) {
			return null;
		}
		return $b;
	}

	public static function new_ref() {
		$prefix = preg_replace( '/[^A-Za-z0-9-]/', '', (string) ZB_Settings::get( 'ref_prefix' ) );
		do {
			$ref = $prefix . wp_rand( 100000, 999999 );
		} while ( self::get_by_ref( $ref ) );
		return $ref;
	}

	private static function lock( $staff_id ) {
		global $wpdb;
		$wpdb->suppress_errors( true );
		$r = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', 'zb_staff_' . (int) $staff_id ) );
		$wpdb->suppress_errors( false );
		return $r;
	}

	private static function unlock( $staff_id ) {
		global $wpdb;
		$wpdb->suppress_errors( true );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'zb_staff_' . (int) $staff_id ) );
		$wpdb->suppress_errors( false );
	}

	/** True when another active booking overlaps this one and was saved first. */
	private static function lost_race( $b ) {
		global $wpdb;
		$in = "'" . implode( "','", ZB_Availability::ACTIVE_STATUSES ) . "'";
		$id = $wpdb->get_var( $wpdb->prepare(
			'SELECT id FROM ' . ZB_DB::t( 'bookings' ) . " WHERE staff_id = %d AND status IN ($in) AND id < %d AND start_at < %s AND end_at > %s LIMIT 1",
			$b['staff_id'],
			$b['id'],
			$b['end_at'],
			$b['start_at']
		) );
		return (bool) $id;
	}

	/** Pick the staff member for a time slot (or check the chosen one is free). */
	private static function resolve_staff( $service_id, $staff_id, $date, $time, $exclude_id = 0 ) {
		foreach ( ZB_Availability::slots( $service_id, $staff_id, $date, $exclude_id ) as $slot ) {
			if ( $slot['time'] === $time ) {
				return (int) $slot['staff'][0];
			}
		}
		return 0;
	}

	/**
	 * @param array $d service_id, staff_id, date, time, name, email, phone, new_patient, patient_type, notes, status (admin only), skip_rules (admin only)
	 * @return array|WP_Error [ 'booking' => object, 'key' => string ]
	 */
	public static function create( $d ) {
		global $wpdb;
		$s       = ZB_Settings::all();
		$service = ZB_DB::service( (int) $d['service_id'] );
		if ( ! $service ) {
			return new WP_Error( 'zb_service', 'Please choose a treatment.' );
		}
		$date = (string) $d['date'];
		$time = (string) $d['time'];
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
			return new WP_Error( 'zb_time', 'Please choose a date and time.' );
		}

		$staff_id = self::resolve_staff( $service->id, (int) $d['staff_id'], $date, $time );
		if ( ! $staff_id && ! empty( $d['skip_rules'] ) && (int) $d['staff_id'] ) {
			$staff_id = (int) $d['staff_id'];
		}
		if ( ! $staff_id ) {
			return new WP_Error( 'zb_taken', 'Sorry, that time has just been taken. Please pick another time.' );
		}

		self::lock( $staff_id );
		// Check again inside the lock.
		if ( empty( $d['skip_rules'] ) && ! self::resolve_staff( $service->id, $staff_id, $date, $time ) ) {
			self::unlock( $staff_id );
			return new WP_Error( 'zb_taken', 'Sorry, that time has just been taken. Please pick another time.' );
		}

		$start  = new DateTimeImmutable( "$date $time", ZB_Availability::tz() );
		$end    = $start->modify( '+' . (int) $service->duration . ' minutes' );
		$key    = bin2hex( random_bytes( 16 ) );
		$now    = current_time( 'mysql' );
		$status = isset( $d['status'] ) && $d['status'] ? $d['status'] : ( 'manual' === $s['confirm_mode'] ? 'pending' : 'confirmed' );

		$row = array(
			'ref'          => self::new_ref(),
			'mkey'         => $key,
			'service_id'   => (int) $service->id,
			'staff_id'     => $staff_id,
			'start_at'     => $start->format( 'Y-m-d H:i:s' ),
			'end_at'       => $end->format( 'Y-m-d H:i:s' ),
			'status'       => $status,
			'name'         => sanitize_text_field( $d['name'] ),
			'email'        => sanitize_email( $d['email'] ),
			'phone'        => sanitize_text_field( $d['phone'] ),
			'new_patient'  => empty( $d['new_patient'] ) ? 0 : 1,
			'patient_type' => sanitize_text_field( isset( $d['patient_type'] ) ? $d['patient_type'] : '' ),
			'notes'        => sanitize_textarea_field( isset( $d['notes'] ) ? $d['notes'] : '' ),
			'ip'           => isset( $d['ip'] ) ? substr( (string) $d['ip'], 0, 64 ) : '',
			'created_at'   => $now,
			'updated_at'   => $now,
		);
		$ok = $wpdb->insert( ZB_DB::t( 'bookings' ), $row );
		if ( ! $ok ) {
			self::unlock( $staff_id );
			return new WP_Error( 'zb_db', 'Sorry, we could not save your booking. Please try again or call us.' );
		}
		$row['id'] = (int) $wpdb->insert_id;

		if ( empty( $d['skip_rules'] ) && self::lost_race( $row ) ) {
			$wpdb->delete( ZB_DB::t( 'bookings' ), array( 'id' => $row['id'] ) );
			self::unlock( $staff_id );
			return new WP_Error( 'zb_taken', 'Sorry, that time has just been taken. Please pick another time.' );
		}
		self::unlock( $staff_id );

		$booking = self::get( $row['id'] );
		do_action( 'zb_booking_created', $booking, $key );
		ZB_Emails::send_patient( $booking, 'pending' === $status ? 'pending' : 'confirmed', $key );
		ZB_Emails::send_alert( $booking, 'New booking' );
		return array( 'booking' => $booking, 'key' => $key );
	}

	/** Can the patient still change or cancel online? */
	public static function patient_can_change( $b ) {
		$s = ZB_Settings::all();
		if ( empty( $s['allow_manage'] ) || ! in_array( $b->status, ZB_Availability::ACTIVE_STATUSES, true ) ) {
			return false;
		}
		$start  = new DateTimeImmutable( $b->start_at, ZB_Availability::tz() );
		$cutoff = ZB_Availability::now()->modify( '+' . max( 0, (int) $s['cancel_cutoff_hours'] ) . ' hours' );
		return $start > $cutoff;
	}

	public static function reschedule( $b, $date, $time, $by = 'patient', $key = '' ) {
		global $wpdb;
		$service  = ZB_DB::service( $b->service_id );
		$staff_id = self::resolve_staff( $b->service_id, (int) $b->staff_id, $date, $time, (int) $b->id );
		if ( ! $staff_id || ! $service ) {
			return new WP_Error( 'zb_taken', 'Sorry, that time is not free. Please pick another time.' );
		}
		self::lock( $staff_id );
		if ( ! self::resolve_staff( $b->service_id, $staff_id, $date, $time, (int) $b->id ) ) {
			self::unlock( $staff_id );
			return new WP_Error( 'zb_taken', 'Sorry, that time is not free. Please pick another time.' );
		}
		$start = new DateTimeImmutable( "$date $time", ZB_Availability::tz() );
		$end   = $start->modify( '+' . (int) $service->duration . ' minutes' );
		$wpdb->update( ZB_DB::t( 'bookings' ), array(
			'start_at'      => $start->format( 'Y-m-d H:i:s' ),
			'end_at'        => $end->format( 'Y-m-d H:i:s' ),
			'staff_id'      => $staff_id,
			'reminder_sent' => 0,
			'updated_at'    => current_time( 'mysql' ),
		), array( 'id' => $b->id ) );
		self::unlock( $staff_id );
		$nb = self::get( $b->id );
		do_action( 'zb_booking_rescheduled', $nb, $b );
		ZB_Emails::send_patient( $nb, 'rescheduled', $key );
		ZB_Emails::send_alert( $nb, 'patient' === $by ? 'Patient moved their booking' : 'Booking moved by staff', $b );
		return $nb;
	}

	public static function set_status( $b, $status, $by = 'staff' ) {
		global $wpdb;
		$allowed = array( 'pending', 'confirmed', 'cancelled', 'completed', 'no_show' );
		if ( ! in_array( $status, $allowed, true ) || $status === $b->status ) {
			return $b;
		}
		$wpdb->update( ZB_DB::t( 'bookings' ), array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $b->id ) );
		$nb = self::get( $b->id );
		do_action( 'zb_booking_status', $nb, $b->status );
		if ( 'cancelled' === $status ) {
			ZB_Emails::send_patient( $nb, 'cancelled' );
			ZB_Emails::send_alert( $nb, 'patient' === $by ? 'Patient cancelled' : 'Booking cancelled by staff' );
		} elseif ( 'confirmed' === $status && 'pending' === $b->status ) {
			ZB_Emails::send_patient( $nb, 'confirmed' );
		}
		return $nb;
	}

	/* ---------- formatting ---------- */

	public static function dt( $b ) {
		return new DateTimeImmutable( $b->start_at, ZB_Availability::tz() );
	}

	public static function public_data( $b ) {
		$key = $b->mkey;
		$sv = ZB_DB::service( $b->service_id );
		$st = ZB_DB::staff( $b->staff_id );
		$t  = self::dt( $b );
		return array(
			'ref'        => $b->ref,
			'status'     => $b->status,
			'service_id' => (int) $b->service_id,
			'service'    => $sv ? $sv->name : '',
			'staff'      => $st ? $st->name : '',
			'staff_id'   => (int) $b->staff_id,
			'date'       => $t->format( 'Y-m-d' ),
			'time'       => $t->format( 'H:i' ),
			'date_label' => wp_date( 'l j F Y', $t->getTimestamp(), ZB_Availability::tz() ),
			'name'       => $b->name,
			'can_change' => self::patient_can_change( $b ),
			'ics'        => add_query_arg( array( 'zb_ics' => $b->ref, 'zb_key' => $key ), home_url( '/' ) ),
			'gcal'       => self::gcal_link( $b ),
		);
	}

	public static function gcal_link( $b ) {
		$s  = ZB_Settings::all();
		$sv = ZB_DB::service( $b->service_id );
		$a  = new DateTimeImmutable( $b->start_at, ZB_Availability::tz() );
		$z  = new DateTimeImmutable( $b->end_at, ZB_Availability::tz() );
		$u  = new DateTimeZone( 'UTC' );
		return add_query_arg( array(
			'action'   => 'TEMPLATE',
			'text'     => rawurlencode( ( $sv ? $sv->name : 'Appointment' ) . ' at ' . $s['clinic_name'] ),
			'dates'    => $a->setTimezone( $u )->format( 'Ymd\THis\Z' ) . '/' . $z->setTimezone( $u )->format( 'Ymd\THis\Z' ),
			'location' => rawurlencode( $s['clinic_address'] ),
			'details'  => rawurlencode( 'Booking ref ' . $b->ref ),
		), 'https://calendar.google.com/calendar/render' );
	}

	public static function ics( $b ) {
		$s  = ZB_Settings::all();
		$sv = ZB_DB::service( $b->service_id );
		$u  = new DateTimeZone( 'UTC' );
		$a  = ( new DateTimeImmutable( $b->start_at, ZB_Availability::tz() ) )->setTimezone( $u );
		$z  = ( new DateTimeImmutable( $b->end_at, ZB_Availability::tz() ) )->setTimezone( $u );
		$esc = function ( $t ) {
			return str_replace( array( '\\', ',', ';', "\n" ), array( '\\\\', '\,', '\;', '\n' ), $t );
		};
		return implode( "\r\n", array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Zivra Booking//EN',
			'BEGIN:VEVENT',
			'UID:' . $b->ref . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . $a->format( 'Ymd\THis\Z' ),
			'DTEND:' . $z->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . $esc( ( $sv ? $sv->name : 'Appointment' ) . ' at ' . $s['clinic_name'] ),
			'LOCATION:' . $esc( $s['clinic_address'] ),
			'DESCRIPTION:' . $esc( 'Booking ref ' . $b->ref ),
			'END:VEVENT',
			'END:VCALENDAR',
			'',
		) );
	}
}
