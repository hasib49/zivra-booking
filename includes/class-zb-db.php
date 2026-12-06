<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database tables, install, upgrade and small data helpers.
 */
class ZB_DB {

	const DB_VERSION = '1.0.1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'zb_' . $name;
	}

	public static function activate() {
		self::install();
		self::seed();
		self::seed_doctors();
		self::add_caps();
		ZB_Cron::schedule();
		if ( ! get_option( 'zb_settings' ) ) {
			update_option( 'zb_settings', ZB_Settings::defaults() );
		}
		self::ensure_manage_page();
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'zb_db_version' ) !== self::DB_VERSION ) {
			self::install();
			// Also runs when the plugin is updated without turning it off and on.
			self::seed();
			self::seed_doctors();
			self::add_caps();
			self::ensure_manage_page();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE " . self::t( 'services' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(60) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			description text NULL,
			duration smallint(5) unsigned NOT NULL DEFAULT 30,
			price varchar(60) NOT NULL DEFAULT '',
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			active tinyint(1) NOT NULL DEFAULT 1,
			sort int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY slug (slug)
		) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'staff' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			role varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			services text NULL,
			hours longtext NULL,
			days_off text NULL,
			active tinyint(1) NOT NULL DEFAULT 1,
			sort int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
		) $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'bookings' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ref varchar(30) NOT NULL DEFAULT '',
			mkey varchar(64) NOT NULL DEFAULT '',
			service_id bigint(20) unsigned NOT NULL DEFAULT 0,
			staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
			start_at datetime NOT NULL,
			end_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'confirmed',
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			new_patient tinyint(1) NOT NULL DEFAULT 0,
			patient_type varchar(60) NOT NULL DEFAULT '',
			notes text NULL,
			staff_notes text NULL,
			reminder_sent tinyint(1) NOT NULL DEFAULT 0,
			ip varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ref (ref),
			KEY staff_start (staff_id,start_at),
			KEY status_start (status,start_at)
		) $c;" );

		update_option( 'zb_db_version', self::DB_VERSION );
	}

	/** Example data so a fresh install works straight away. Edit or delete it in the admin. */
	public static function seed() {
		global $wpdb;
		if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'services' ) ) > 0 ) {
			return;
		}
		$services = array(
			array( 'checkup', 'Check-up', 'A full check of your teeth and gums.', 30, '£55' ),
			array( 'hygiene', 'Hygiene clean', 'Scale and polish with our hygienist.', 30, '£70' ),
			array( 'emergency', 'Emergency appointment', 'Same-day help for pain or a broken tooth.', 30, '£85' ),
		);
		foreach ( $services as $i => $s ) {
			$wpdb->insert( self::t( 'services' ), array(
				'slug'        => $s[0],
				'name'        => $s[1],
				'description' => $s[2],
				'duration'    => $s[3],
				'price'       => $s[4],
				'active'      => 1,
				'sort'        => $i,
			) );
		}
	}

	/** Three example doctors with photos. Runs on a fresh install, or replaces the old single placeholder. */
	public static function seed_doctors() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t( 'staff' ) );
		if ( count( $rows ) > 1 ) {
			return;
		}
		if ( 1 === count( $rows ) ) {
			$only = $rows[0];
			if ( ! in_array( $only->name, array( 'Your doctor', 'Your dentist' ), true ) || $only->image_id ) {
				return; // Already set up by the clinic. Leave it alone.
			}
			$wpdb->delete( self::t( 'staff' ), array( 'id' => $only->id ) );
		}
		$ids = array();
		foreach ( self::services( false ) as $sv ) {
			$ids[ $sv->slug ] = (int) $sv->id;
		}
		$pick = function ( $slugs ) use ( $ids ) {
			$out = array();
			foreach ( $slugs as $sl ) {
				if ( isset( $ids[ $sl ] ) ) {
					$out[] = $ids[ $sl ];
				}
			}
			return $out ? implode( ',', $out ) : 'all';
		};
		$doctors = array(
			array( 'Dr Oliver Bennett', 'Principal dentist', 'all', 'doctor-1.jpg' ),
			array( 'Dr Charlotte Hayes', 'Cosmetic dentist', $pick( array( 'checkup', 'emergency' ) ), 'doctor-2.jpg' ),
			array( 'Dr Daniel Okafor', 'Dentist', $pick( array( 'checkup', 'hygiene', 'emergency' ) ), 'doctor-3.jpg' ),
		);
		foreach ( $doctors as $i => $d ) {
			$wpdb->insert( self::t( 'staff' ), array(
				'name'     => $d[0],
				'role'     => $d[1],
				'services' => $d[2],
				'image_id' => self::import_image( $d[3], $d[0] ),
				'active'   => 1,
				'sort'     => $i,
			) );
		}
	}

	/** Copies a bundled photo into the Media Library so it can be swapped later. */
	private static function import_image( $file, $title ) {
		$src = ZB_DIR . 'assets/demo/' . $file;
		if ( ! file_exists( $src ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( $file );
		if ( ! $tmp || ! copy( $src, $tmp ) ) {
			return 0;
		}
		$id = media_handle_sideload( array( 'name' => 'zivra-' . $file, 'tmp_name' => $tmp ), 0, $title );
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp ); // phpcs:ignore
			return 0;
		}
		return (int) $id;
	}

	/** A "Clinic staff" role that can see and manage bookings but not the rest of WordPress. */
	public static function add_caps() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'zb_manage_bookings' );
		}
		if ( ! get_role( 'zb_clinic_staff' ) ) {
			add_role( 'zb_clinic_staff', 'Clinic staff', array(
				'read'               => true,
				'zb_manage_bookings' => true,
			) );
		}
	}

	/** Creates the page that the "manage booking" link in emails points to. */
	public static function ensure_manage_page() {
		$s   = ZB_Settings::all();
		$pid = (int) $s['manage_page_id'];
		if ( $pid && get_post_status( $pid ) ) {
			return;
		}
		$pid = wp_insert_post( array(
			'post_title'   => 'Manage your booking',
			'post_name'    => 'manage-booking',
			'post_content' => '[zivra_manage]',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		) );
		if ( $pid && ! is_wp_error( $pid ) ) {
			$s['manage_page_id'] = $pid;
			update_option( 'zb_settings', $s );
		}
	}

	/* ---------- simple getters ---------- */

	public static function services( $only_active = true ) {
		global $wpdb;
		$where = $only_active ? 'WHERE active = 1' : '';
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'services' ) . " $where ORDER BY sort ASC, id ASC" );
	}

	public static function service( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'services' ) . ' WHERE id = %d', $id ) );
	}

	public static function staff_list( $only_active = true ) {
		global $wpdb;
		$where = $only_active ? 'WHERE active = 1' : '';
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'staff' ) . " $where ORDER BY sort ASC, id ASC" );
	}

	public static function staff( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'staff' ) . ' WHERE id = %d', $id ) );
	}

	/** Staff members who can do a service. */
	public static function staff_for_service( $service_id ) {
		$out = array();
		foreach ( self::staff_list() as $st ) {
			$list = trim( (string) $st->services );
			if ( '' === $list || 'all' === $list ) {
				$out[] = $st;
				continue;
			}
			$ids = array_map( 'intval', explode( ',', $list ) );
			if ( in_array( (int) $service_id, $ids, true ) ) {
				$out[] = $st;
			}
		}
		return $out;
	}
}
