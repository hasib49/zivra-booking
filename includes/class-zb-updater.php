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
	const HOME      = 'https://zivradigital.com/zivra-booking';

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
		$readme = '';
		$rd     = wp_remote_get( $base . 'readme.txt', array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $rd ) && 200 === wp_remote_retrieve_response_code( $rd ) ) {
			$readme = wp_remote_retrieve_body( $rd );
		}
		$info = array(
			'version' => $m[1],
			'package' => 'https://github.com/' . self::REPO . '/archive/refs/heads/' . self::BRANCH . '.zip',
			'readme'  => $readme,
			'url'     => self::HOME,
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

	/** Raw URL of a file kept in the plugin repository (used for the banner, icon and screenshots). */
	private static function asset( $file ) {
		return 'https://raw.githubusercontent.com/' . self::REPO . '/' . self::BRANCH . '/assets/' . $file;
	}

	/** Split a readme.txt into its "== Section ==" parts. */
	private static function readme_parts( $body ) {
		$out = array();
		if ( ! $body || ! preg_match_all( '/^==\s*(.+?)\s*==\s*$/m', $body, $m, PREG_OFFSET_CAPTURE ) ) {
			return $out;
		}
		foreach ( $m[0] as $i => $hit ) {
			$start = $hit[1] + strlen( $hit[0] );
			$end   = isset( $m[0][ $i + 1 ] ) ? $m[0][ $i + 1 ][1] : strlen( $body );
			$out[ strtolower( $m[1][ $i ][0] ) ] = trim( substr( $body, $start, $end - $start ) );
		}
		return $out;
	}

	/** Turn readme markup (= headings =, * lists, **bold**, `code`, [text](url)) into the HTML the popup shows. */
	private static function readme_html( $text ) {
		$html  = '';
		$list  = false;
		$para  = array();
		$flush = function () use ( &$para, &$html ) {
			if ( $para ) {
				$html .= '<p>' . implode( ' ', $para ) . '</p>';
				$para  = array();
			}
		};
		foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				$flush();
				if ( $list ) {
					$html .= '</ul>';
					$list  = false;
				}
				continue;
			}
			$safe = esc_html( $line );
			$safe = preg_replace( '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $safe );
			$safe = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $safe );
			$safe = preg_replace( '/`(.+?)`/', '<code>$1</code>', $safe );
			if ( preg_match( '/^=\s*(.+?)\s*=$/', $safe, $h ) ) {
				$flush();
				if ( $list ) {
					$html .= '</ul>';
					$list  = false;
				}
				$html .= '<h4>' . $h[1] . '</h4>';
				continue;
			}
			if ( preg_match( '/^(\*|\d+\.)\s+(.*)$/', $safe, $li ) ) {
				$flush();
				if ( ! $list ) {
					$html .= '<ul>';
					$list  = true;
				}
				$html .= '<li>' . $li[2] . '</li>';
				continue;
			}
			if ( $list ) {
				$html .= '</ul>';
				$list  = false;
			}
			$para[] = $safe;
		}
		$flush();
		return $html . ( $list ? '</ul>' : '' );
	}

	/** "View details" popup on the Plugins page. */
	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$info  = self::latest();
		$body  = ! empty( $info['readme'] ) ? $info['readme'] : (string) @file_get_contents( ZB_DIR . 'readme.txt' ); // phpcs:ignore
		$parts = self::readme_parts( $body );

		$sections = array();
		foreach ( array( 'description' => 'description', 'installation' => 'installation', 'frequently asked questions' => 'faq', 'changelog' => 'changelog' ) as $from => $to ) {
			if ( ! empty( $parts[ $from ] ) ) {
				$sections[ $to ] = self::readme_html( $parts[ $from ] );
			}
		}
		if ( ! empty( $parts['screenshots'] ) ) {
			$shots = '';
			foreach ( preg_split( '/\R/', $parts['screenshots'] ) as $line ) {
				if ( preg_match( '/^\s*(\d+)\.\s*(.+)$/', $line, $m ) ) {
					$shots .= '<p><img src="' . esc_url( self::asset( 'screenshot-' . $m[1] . '.png' ) ) . '" alt="" style="max-width:100%;height:auto;border:1px solid #dcdcde;border-radius:6px"><br><em>' . esc_html( $m[2] ) . '</em></p>';
				}
			}
			if ( $shots ) {
				$sections['screenshots'] = $shots;
			}
		}
		if ( empty( $sections['description'] ) ) {
			$sections['description'] = '<p>Appointment booking for clinics, by Zivra Digital.</p>';
		}

		return (object) array(
			'name'           => 'Zivra Booking',
			'slug'           => self::SLUG,
			'version'        => $info['version'] ?? ZB_VERSION,
			'author'         => '<a href="https://zivradigital.com" target="_blank" rel="noopener">Zivra Digital</a>',
			'author_profile' => 'https://zivradigital.com',
			'homepage'       => self::HOME,
			'requires'       => '6.2',
			'tested'         => '7.1',
			'requires_php'   => '7.4',
			'last_updated'   => $info['date'] ?? '',
			'download_link'  => $info['package'] ?? '',
			'banners'        => array(
				'low'  => self::asset( 'banner-772x250.png' ),
				'high' => self::asset( 'banner-1544x500.png' ),
			),
			'icons'          => array(
				'1x' => self::asset( 'icon-128x128.png' ),
				'2x' => self::asset( 'icon-256x256.png' ),
			),
			'sections'       => $sections,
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
