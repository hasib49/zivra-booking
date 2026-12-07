<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All plugin options live in one array option: zb_settings.
 */
class ZB_Settings {

	public static function default_hours() {
		$h = array();
		for ( $d = 0; $d <= 6; $d++ ) {
			$h[ $d ] = array(
				'closed'      => ( 0 === $d ),
				'open'        => ( 6 === $d ) ? '09:00' : '08:30',
				'close'       => ( 6 === $d ) ? '13:00' : '17:30',
				'break_start' => '',
				'break_end'   => '',
			);
		}
		return $h;
	}

	public static function default_templates() {
		$sign = "\n\nIf you have any questions, call us on {clinic_phone}.\n\n{clinic_name}\n{clinic_address}";
		return array(
			'confirmed'   => array(
				'subject' => 'Your appointment is confirmed: {date} at {time}',
				'body'    => "Hi {first_name},\n\nThank you for booking with {clinic_name}. Your appointment is confirmed.\n\n{details}\n\nNeed to change it? Use your personal link: {manage_link}" . $sign,
			),
			'pending'     => array(
				'subject' => 'We have your booking request: {date} at {time}',
				'body'    => "Hi {first_name},\n\nThanks for your request. Our team will check it and confirm by email shortly.\n\n{details}\n\nYour personal link: {manage_link}" . $sign,
			),
			'reminder'    => array(
				'subject' => 'Reminder: your appointment {date} at {time}',
				'body'    => "Hi {first_name},\n\nThis is a friendly reminder about your appointment.\n\n{details}\n\nCan't make it? Please let us know so we can offer the time to someone else: {manage_link}" . $sign,
			),
			'rescheduled' => array(
				'subject' => 'Your appointment has moved to {date} at {time}',
				'body'    => "Hi {first_name},\n\nYour appointment has been changed. Here are the new details.\n\n{details}\n\nYour personal link: {manage_link}" . $sign,
			),
			'cancelled'   => array(
				'subject' => 'Your appointment on {date} has been cancelled',
				'body'    => "Hi {first_name},\n\nYour appointment on {date} at {time} has been cancelled.\n\nYou can book a new time any time on our website." . $sign,
			),
			'alert'       => array(
				'subject' => '[{event}] {service} with {name} on {date} at {time}',
				'body'    => "{event}\n\n{details}\n\nPatient: {name}\nPhone: {phone}\nEmail: {email}\nNew patient: {new_patient}\nNotes: {notes}\n\nOpen the dashboard: {admin_link}",
			),
		);
	}

	public static function defaults() {
		return array(
			// Clinic.
			'clinic_name'          => get_bloginfo( 'name' ),
			'clinic_phone'         => '',
			'clinic_email'         => get_option( 'admin_email' ),
			'clinic_address'       => '',
			'ref_prefix'           => 'ZB-',
			// Time rules.
			'hours'                => self::default_hours(),
			'holidays'             => '',
			'slot_step'            => 15,
			'buffer'               => 0,
			'min_notice_hours'     => 2,
			'max_days_ahead'       => 60,
			// Booking rules.
			'confirm_mode'         => 'auto',
			'allow_manage'         => 1,
			'cancel_cutoff_hours'  => 24,
			'show_prices'          => 1,
			'show_staff_step'      => 'auto',
			'any_staff_option'     => 1,
			// Form.
			'ask_new_patient'      => 1,
			'ask_patient_type'     => 0,
			'patient_types'        => "Private\nNHS",
			'ask_notes'            => 1,
			'phone_required'       => 1,
			'consent_text'         => 'I agree that the practice can store my details to manage this appointment.',
			'privacy_url'          => '',
			// Emails.
			'mail_method'          => 'wp',
			'resend_key'           => '',
			'smtp_host'            => '',
			'smtp_port'            => 587,
			'smtp_secure'          => 'tls',
			'smtp_user'            => '',
			'smtp_pass'            => '',
			'smtp_all'             => 1,
			'reply_to'             => '',
			'from_name'            => get_bloginfo( 'name' ),
			'from_email'           => get_option( 'admin_email' ),
			'alert_email'          => get_option( 'admin_email' ),
			'reminders_on'         => 1,
			'reminder_hours'       => 24,
			'templates'            => self::default_templates(),
			// Look.
			'color_primary'        => '#2f6b5a',
			'color_accent'         => '#f4c64f',
			'color_text'           => '#1f2a26',
			'radius'               => 14,
			// System.
			'manage_page_id'       => 0,
			'delete_after_months'  => 0,
			'rate_limit_per_hour'  => 10,
		);
	}

	public static function all() {
		$saved = get_option( 'zb_settings', array() );
		$s     = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		// Fill missing nested values.
		$dh = self::default_hours();
		for ( $d = 0; $d <= 6; $d++ ) {
			$s['hours'][ $d ] = wp_parse_args( isset( $s['hours'][ $d ] ) ? (array) $s['hours'][ $d ] : array(), $dh[ $d ] );
		}
		$dt = self::default_templates();
		foreach ( $dt as $k => $v ) {
			$s['templates'][ $k ] = wp_parse_args( isset( $s['templates'][ $k ] ) ? (array) $s['templates'][ $k ] : array(), $v );
		}
		return $s;
	}

	public static function get( $key ) {
		$s = self::all();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/** Holiday dates as Y-m-d strings. Accepts one date or a range "2026-12-24 to 2026-12-28" per line. */
	public static function holiday_dates( $text = null ) {
		$text  = null === $text ? (string) self::get( 'holidays' ) : (string) $text;
		$dates = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( $line );
			if ( ! $line ) {
				continue;
			}
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2})\s*(?:to|-|–)\s*(\d{4}-\d{2}-\d{2})/', $line, $m ) ) {
				$a = strtotime( $m[1] );
				$b = strtotime( $m[2] );
				for ( $t = $a; $t <= $b && $t; $t += DAY_IN_SECONDS ) {
					$dates[] = gmdate( 'Y-m-d', $t );
				}
			} elseif ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $line, $m ) ) {
				$dates[] = $m[1];
			}
		}
		return array_values( array_unique( $dates ) );
	}

	public static function manage_url( $ref = '', $key = '' ) {
		$pid  = (int) self::get( 'manage_page_id' );
		$base = $pid ? get_permalink( $pid ) : home_url( '/' );
		if ( $ref && $key ) {
			$base = add_query_arg( array( 'zb_ref' => rawurlencode( $ref ), 'zb_key' => rawurlencode( $key ) ), $base );
		}
		return $base;
	}
}
