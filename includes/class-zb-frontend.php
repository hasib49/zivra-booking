<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcodes: [zivra_booking] and [zivra_manage]. Also serves .ics calendar files.
 */
class ZB_Frontend {

	public static function init() {
		add_shortcode( 'zivra_booking', array( __CLASS__, 'booking_sc' ) );
		add_shortcode( 'zivra_manage', array( __CLASS__, 'manage_sc' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'ics' ) );
	}

	public static function register() {
		wp_register_style( 'zivra-booking', ZB_URL . 'assets/booking.css', array(), ZB_VERSION );
		wp_register_script( 'zivra-booking', ZB_URL . 'assets/booking.js', array(), ZB_VERSION, true );
	}

	private static function enqueue() {
		if ( ! wp_script_is( 'zivra-booking', 'registered' ) ) {
			self::register();
		}
		$s = ZB_Settings::all();
		wp_enqueue_style( 'zivra-booking' );
		wp_add_inline_style( 'zivra-booking', sprintf(
			'.zb{--zb-primary:%s;--zb-accent:%s;--zb-text:%s;--zb-radius:%dpx}',
			esc_attr( $s['color_primary'] ),
			esc_attr( $s['color_accent'] ),
			esc_attr( $s['color_text'] ),
			(int) $s['radius']
		) );
		wp_enqueue_script( 'zivra-booking' );
		wp_localize_script( 'zivra-booking', 'ZB_CFG', array(
			'rest' => esc_url_raw( rest_url( ZB_Rest::NS . '/' ) ),
		) );
	}

	public static function booking_sc( $atts ) {
		$a = shortcode_atts( array( 'service' => '', 'staff' => '' ), $atts, 'zivra_booking' );
		self::enqueue();
		$service = sanitize_title( $a['service'] );
		if ( ! $service && isset( $_GET['service'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$service = sanitize_title( wp_unslash( $_GET['service'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		return '<div class="zb zb-book" data-service="' . esc_attr( $service ) . '" data-staff="' . esc_attr( (int) $a['staff'] ) . '"><noscript>Please turn on JavaScript to book online, or call us.</noscript><div class="zb-loading" aria-live="polite">Loading free times…</div></div>';
	}

	public static function manage_sc() {
		self::enqueue();
		return '<div class="zb zb-manage"><noscript>Please turn on JavaScript to manage your booking, or call us.</noscript><div class="zb-loading" aria-live="polite">Loading your booking…</div></div>';
	}

	/** Download a calendar file: /?zb_ics=REF&zb_key=KEY */
	public static function ics() {
		if ( empty( $_GET['zb_ics'] ) || empty( $_GET['zb_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$b = ZB_Bookings::get_by_ref_key( wp_unslash( $_GET['zb_ics'] ), wp_unslash( $_GET['zb_key'] ) ); // phpcs:ignore
		if ( ! $b ) {
			status_header( 404 );
			exit( 'Not found' );
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="appointment-' . sanitize_file_name( $b->ref ) . '.ics"' );
		echo ZB_Bookings::ics( $b ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}
