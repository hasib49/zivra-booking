<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates from GitHub Releases.
 * To ship an update: raise ZB_VERSION, then publish a GitHub release tagged with the same number
 * (for example v1.0.2) with zivra-booking.zip attached. Sites see it within 6 hours.
 */
class ZB_Updater {

	const REPO      = 'hasib49/zivra-booking';
	const SLUG      = 'zivra-booking';
	const CACHE_KEY = 'zb_update_info';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_post_install', array( __CLASS__, 'fix_folder' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_link' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'manual_check' ) );
	}

	private static function basename() {
		return plugin_basename( ZB_FILE );
	}

	/** Latest release from GitHub, cached for 6 hours. */
	public static function latest( $force = false ) {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$r = wp_remote_get( 'https://api.github.com/repos/' . self::REPO . '/releases/latest', array(
			'timeout' => 10,
			'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'Zivra-Booking/' . ZB_VERSION ),
		) );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			set_site_transient( self::CACHE_KEY, array(), HOUR_IN_SECONDS ); // Try again in an hour.
			return array();
		}
		$j       = json_decode( wp_remote_retrieve_body( $r ), true );
		$package = '';
		foreach ( (array) ( $j['assets'] ?? array() ) as $a ) {
			if ( isset( $a['name'], $a['browser_download_url'] ) && preg_match( '/\.zip$/i', $a['name'] ) ) {
				$package = $a['browser_download_url'];
				break;
			}
		}
		$info = array(
			'version' => ltrim( (string) ( $j['tag_name'] ?? '' ), 'vV' ),
			'package' => $package,
			'notes'   => (string) ( $j['body'] ?? '' ),
			'url'     => (string) ( $j['html_url'] ?? '' ),
			'date'    => (string) ( $j['published_at'] ?? '' ),
		);
		set_site_transient( self::CACHE_KEY, $info, 6 * HOUR_IN_SECONDS );
		return $info;
	}

	public static function check( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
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
		} else {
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

	/** Make sure the updated plugin always lands in /zivra-booking/ (GitHub zips can use other folder names). */
	public static function fix_folder( $response, $extra, $result ) {
		if ( empty( $extra['plugin'] ) || self::basename() !== $extra['plugin'] ) {
			return $response;
		}
		global $wp_filesystem;
		$want = trailingslashit( WP_PLUGIN_DIR ) . self::SLUG;
		if ( isset( $result['destination'] ) && untrailingslashit( $result['destination'] ) !== $want && $wp_filesystem ) {
			$wp_filesystem->move( $result['destination'], $want, true );
			$result['destination'] = $want;
		}
		return $result;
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
