<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates from GitHub.
 * To ship an update: raise the Version (plugin header and ZB_VERSION) and push to the main branch.
 * Sites compare that number with their own and offer the update within 6 hours.
 */
class ZB_Updater {

	const REPO      = 'hasib49/zivra-booking';
	const SLUG      = 'zivra-booking';
	const CACHE_KEY = 'zb_update_info';
	const BRANCH    = 'main';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check' ) );
		// Also when WordPress reads its saved update list, so the auto-update switch shows straight away.
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_link' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'manual_check' ) );
	}

	private static function basename() {
		return plugin_basename( ZB_FILE );
	}

	/** Latest version on GitHub (read from the plugin header on the main branch), cached for 6 hours. */
	public static function latest( $force = false ) {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$base = 'https://raw.githubusercontent.com/' . self::REPO . '/' . self::BRANCH . '/';
		$r    = wp_remote_get( $base . 'zivra-booking.php', array( 'timeout' => 10, 'headers' => array( 'User-Agent' => 'Zivra-Booking/' . ZB_VERSION ) ) );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) || ! preg_match( '/^[ \t\/*#@]*Version:\s*([0-9.]+)/mi', wp_remote_retrieve_body( $r ), $m ) ) {
			set_site_transient( self::CACHE_KEY, array(), HOUR_IN_SECONDS ); // Try again in an hour.
			return array();
		}
		$notes = '';
		$rd    = wp_remote_get( $base . 'readme.txt', array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $rd ) && 200 === wp_remote_retrieve_response_code( $rd ) ) {
			$body = wp_remote_retrieve_body( $rd );
			$pos  = strpos( $body, '== Changelog ==' );
			$notes = false !== $pos ? trim( substr( $body, $pos + 15 ) ) : '';
		}
		$info = array(
			'version' => $m[1],
			'package' => 'https://github.com/' . self::REPO . '/archive/refs/heads/' . self::BRANCH . '.zip',
			'notes'   => $notes,
			'url'     => 'https://github.com/' . self::REPO,
			'date'    => '',
		);
		set_site_transient( self::CACHE_KEY, $info, 6 * HOUR_IN_SECONDS );
		return $info;
	}

	public static function check( $transient ) {
		if ( ! is_object( $transient ) ) {
			$transient = (object) array( 'response' => array(), 'no_update' => array(), 'checked' => array() );
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}
		$info = self::latest();
		$item = (object) array(
			'id'          => self::REPO,
			'slug'        => self::SLUG,
			'plugin'      => self::basename(),
			'new_version' => ZB_VERSION,
			'url'         => 'https://github.com/' . self::REPO,
			'package'     => '',
		);
		if ( ! empty( $info['version'] ) && ! empty( $info['package'] ) && version_compare( $info['version'], ZB_VERSION, '>' ) ) {
			$item->new_version = $info['version'];
			$item->package     = $info['package'];
			$transient->response[ self::basename() ] = $item;
			unset( $transient->no_update[ self::basename() ] );
		} else {
			unset( $transient->response[ self::basename() ] );
			$transient->no_update[ self::basename() ] = $item; // Lets WordPress show the auto-update toggle.
		}
		return $transient;
	}

	/** "View details" popup on the Plugins page. */
	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$info = self::latest();
		return (object) array(
			'name'          => 'Zivra Booking',
			'slug'          => self::SLUG,
			'version'       => $info['version'] ?? ZB_VERSION,
			'author'        => 'Zivra Digital',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.2',
			'requires_php'  => '7.4',
			'last_updated'  => $info['date'] ?? '',
			'download_link' => $info['package'] ?? '',
			'sections'      => array(
				'description' => 'Appointment booking for clinics by Zivra Digital.',
				'changelog'   => wpautop( esc_html( $info['notes'] ?? '' ) ),
			),
		);
	}

	/** GitHub zips unpack as "zivra-booking-main". Rename so the update replaces the right folder. */
	public static function fix_folder( $source, $remote_source, $upgrader, $extra = array() ) {
		if ( empty( $extra['plugin'] ) || self::basename() !== $extra['plugin'] ) {
			return $source;
		}
		global $wp_filesystem;
		$want = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( trailingslashit( $source ) === $want || ! $wp_filesystem ) {
			return $source;
		}
		if ( $wp_filesystem->move( $source, $want, true ) ) {
			return $want;
		}
		return new WP_Error( 'zb_rename', 'Could not prepare the Zivra Booking update folder.' );
	}

	public static function clear( $upgrader, $opts ) {
		if ( isset( $opts['type'] ) && 'plugin' === $opts['type'] ) {
			delete_site_transient( self::CACHE_KEY );
		}
	}

	public static function row_link( $links, $file ) {
		if ( self::basename() === $file && current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'plugins.php?zb_check_update=1' ), 'zb_check_update' ) ) . '">Check for updates</a>';
		}
		return $links;
	}

	public static function manual_check() {
		if ( empty( $_GET['zb_check_update'] ) || ! current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'zb_check_update' );
		self::latest( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
}
