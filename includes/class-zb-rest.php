<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public REST endpoints used by the booking form and the manage page.
 * Namespace: /wp-json/zivra/v1/
 */
class ZB_Rest {

	const NS = 'zivra/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$open = '__return_true';
		register_rest_route( self::NS, '/config', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'config' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/days', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'days' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/slots', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'slots' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/book', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'book' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/manage', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'manage' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/find', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'find' ), 'permission_callback' => $open ) );
	}

	private static function img( $id, $size = 'medium' ) {
		return $id ? wp_get_attachment_image_url( (int) $id, $size ) : '';
	}

	public static function config() {
		$s        = ZB_Settings::all();
		$services = array();
		foreach ( ZB_DB::services() as $sv ) {
			$staff_ids = array_map( function ( $st ) {
				return (int) $st->id;
			}, ZB_DB::staff_for_service( $sv->id ) );
			if ( ! $staff_ids ) {
				continue;
			}
			$services[] = array(
				'id'          => (int) $sv->id,
				'slug'        => $sv->slug,
				'name'        => $sv->name,
				'description' => $sv->description,
				'duration'    => (int) $sv->duration,
				'price'       => $s['show_prices'] ? $sv->price : '',
				'image'       => self::img( $sv->image_id ),
				'staff'       => $staff_ids,
			);
		}
		$staff = array();
		foreach ( ZB_DB::staff_list() as $st ) {
			$staff[] = array(
				'id'    => (int) $st->id,
				'name'  => $st->name,
				'role'  => $st->role,
				'image' => self::img( $st->image_id, 'thumbnail' ),
			);
		}
		$types = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['patient_types'] ) ) ) );
		return rest_ensure_response( array(
			'services'  => $services,
			'staff'     => $staff,
			'staffStep' => 'never' === $s['show_staff_step'] ? false : ( 'always' === $s['show_staff_step'] ? true : count( $staff ) > 1 ),
			'anyStaff'  => (bool) $s['any_staff_option'],
			'fields'    => array(
				'newPatient'    => (bool) $s['ask_new_patient'],
				'patientType'   => (bool) $s['ask_patient_type'] && $types,
				'patientTypes'  => $types,
				'notes'         => (bool) $s['ask_notes'],
				'phoneRequired' => (bool) $s['phone_required'],
			),
			'consent'   => $s['consent_text'],
			'privacy'   => $s['privacy_url'],
			'confirm'   => $s['confirm_mode'],
			'clinic'    => array( 'name' => $s['clinic_name'], 'phone' => $s['clinic_phone'] ),
			'manageUrl' => ZB_Settings::manage_url(),
		) );
	}

	public static function days( WP_REST_Request $r ) {
		return rest_ensure_response( ZB_Availability::days( (int) $r['service'], (int) $r['staff'], min( 62, max( 7, (int) ( $r['count'] ? $r['count'] : 21 ) ) ) ) );
	}

	public static function slots( WP_REST_Request $r ) {
		$exclude = 0;
		if ( $r['ref'] && $r['key'] ) {
			$b = ZB_Bookings::get_by_ref_key( $r['ref'], $r['key'] );
			if ( $b ) {
				$exclude = (int) $b->id;
			}
		}
		$date = sanitize_text_field( (string) $r['date'] );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'zb_date', 'Bad date', array( 'status' => 400 ) );
		}
		return rest_ensure_response( ZB_Availability::slots( (int) $r['service'], (int) $r['staff'], $date, $exclude, true ) );
	}

	private static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	private static function rate_limited( $bucket, $limit ) {
		$k = 'zb_rl_' . $bucket . '_' . md5( self::ip() );
		$n = (int) get_transient( $k );
		if ( $limit > 0 && $n >= $limit ) {
			return true;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return false;
	}

	private static function err( $msg, $code = 400 ) {
		return new WP_Error( 'zb_error', $msg, array( 'status' => $code ) );
	}

	public static function book( WP_REST_Request $r ) {
		$s = ZB_Settings::all();
		if ( '' !== (string) $r['website'] ) { // Honeypot field, hidden from people.
			return self::err( 'Sorry, something went wrong.' );
		}
		if ( self::rate_limited( 'book', (int) $s['rate_limit_per_hour'] ) ) {
			return self::err( 'Too many bookings from this connection. Please call us instead.', 429 );
		}
		$name  = trim( sanitize_text_field( (string) $r['name'] ) );
		$email = sanitize_email( (string) $r['email'] );
		$phone = trim( sanitize_text_field( (string) $r['phone'] ) );
		if ( strlen( $name ) < 2 ) {
			return self::err( 'Please enter your full name.' );
		}
		if ( ! is_email( $email ) ) {
			return self::err( 'Please enter a valid email address.' );
		}
		if ( $s['phone_required'] && strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) {
			return self::err( 'Please enter a phone number we can call.' );
		}
		if ( $s['consent_text'] && ! $r['consent'] ) {
			return self::err( 'Please tick the box to agree.' );
		}
		$res = ZB_Bookings::create( array(
			'service_id'   => (int) $r['service'],
			'staff_id'     => (int) $r['staff'],
			'date'         => sanitize_text_field( (string) $r['date'] ),
			'time'         => sanitize_text_field( (string) $r['time'] ),
			'name'         => $name,
			'email'        => $email,
			'phone'        => $phone,
			'new_patient'  => (bool) $r['new_patient'],
			'patient_type' => (string) $r['patient_type'],
			'notes'        => (string) $r['notes'],
			'ip'           => self::ip(),
		) );
		if ( is_wp_error( $res ) ) {
			return self::err( $res->get_error_message(), 409 );
		}
		$data              = ZB_Bookings::public_data( $res['booking'] );
		$data['manageUrl'] = ZB_Settings::manage_url( $res['booking']->ref, $res['key'] );
		return rest_ensure_response( $data );
	}

	/** One endpoint for the manage page: action = get | cancel | reschedule. */
	public static function manage( WP_REST_Request $r ) {
		if ( self::rate_limited( 'manage', 60 ) ) {
			return self::err( 'Please wait a little and try again.', 429 );
		}
		$b = ZB_Bookings::get_by_ref_key( (string) $r['ref'], (string) $r['key'] );
		if ( ! $b ) {
			return self::err( 'We could not find this booking. Please use the link in your email.', 404 );
		}
		$action = (string) $r['action'];
		if ( 'cancel' === $action || 'reschedule' === $action ) {
			if ( ! ZB_Bookings::patient_can_change( $b ) ) {
				$s = ZB_Settings::all();
				return self::err( 'This booking can no longer be changed online. Please call us on ' . $s['clinic_phone'] . '.', 403 );
			}
		}
		if ( 'cancel' === $action ) {
			$b = ZB_Bookings::set_status( $b, 'cancelled', 'patient' );
		} elseif ( 'reschedule' === $action ) {
			$nb = ZB_Bookings::reschedule( $b, sanitize_text_field( (string) $r['date'] ), sanitize_text_field( (string) $r['time'] ), 'patient' );
			if ( is_wp_error( $nb ) ) {
				return self::err( $nb->get_error_message(), 409 );
			}
			$b = $nb;
		}
		return rest_ensure_response( ZB_Bookings::public_data( $b ) );
	}

	/** "Lost your email?" Sends the manage link again. Always gives the same answer, so it can't be used to check who booked. */
	public static function find( WP_REST_Request $r ) {
		if ( self::rate_limited( 'find', 10 ) ) {
			return self::err( 'Please wait a little and try again.', 429 );
		}
		$ref = sanitize_text_field( trim( (string) $r['ref'] ) );
		$b   = ZB_Bookings::get_by_ref( $ref );
		if ( ! $b ) {
			$b = ZB_Bookings::get_by_ref( strtoupper( $ref ) );
		}
		if ( $b && strtolower( $b->email ) === strtolower( sanitize_email( (string) $r['email'] ) ) && in_array( $b->status, ZB_Availability::ACTIVE_STATUSES, true ) ) {
			ZB_Emails::send_patient( $b, 'pending' === $b->status ? 'pending' : 'confirmed' );
		}
		return rest_ensure_response( array( 'message' => 'If the details match a booking, we have emailed you a link to manage it.' ) );
	}
}
