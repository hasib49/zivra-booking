<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress admin: bookings dashboard, calendar, services, staff, settings, CSV export.
 */
class ZB_Admin {

	const CAP = 'zb_manage_bookings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'zb_booking_action', 'zb_booking_save', 'zb_booking_add', 'zb_export', 'zb_service_save', 'zb_service_delete', 'zb_staff_save', 'zb_staff_delete', 'zb_settings_save', 'zb_test_email', 'zb_run_cron' ) as $a ) {
			add_action( 'admin_post_' . $a, array( __CLASS__, str_replace( 'zb_', 'h_', $a ) ) );
		}
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
	}

	public static function menu() {
		$count = self::count_today();
		$badge = $count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '';
		add_menu_page( 'Bookings', 'Bookings' . $badge, self::CAP, 'zivra-booking', array( __CLASS__, 'page_bookings' ), 'dashicons-calendar-alt', 3 );
		add_submenu_page( 'zivra-booking', 'Bookings', 'All bookings', self::CAP, 'zivra-booking', array( __CLASS__, 'page_bookings' ) );
		add_submenu_page( 'zivra-booking', 'Calendar', 'Calendar', self::CAP, 'zivra-booking-calendar', array( __CLASS__, 'page_calendar' ) );
		add_submenu_page( 'zivra-booking', 'Add booking', 'Add booking', self::CAP, 'zivra-booking-add', array( __CLASS__, 'page_add' ) );
		add_submenu_page( 'zivra-booking', 'Services', 'Services', 'manage_options', 'zivra-booking-services', array( __CLASS__, 'page_services' ) );
		add_submenu_page( 'zivra-booking', 'Doctors', 'Doctors', 'manage_options', 'zivra-booking-staff', array( __CLASS__, 'page_staff' ) );
		add_submenu_page( 'zivra-booking', 'Booking settings', 'Settings', 'manage_options', 'zivra-booking-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function admin_bar( $bar ) {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$n = self::count_today();
		$bar->add_node( array(
			'id'    => 'zb-today',
			'title' => '<span class="ab-icon dashicons dashicons-calendar-alt" style="margin-top:2px"></span>' . (int) $n . ' today',
			'href'  => admin_url( 'admin.php?page=zivra-booking&tab=today' ),
		) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'zivra-booking' ) ) {
			return;
		}
		wp_enqueue_style( 'zb-admin', ZB_URL . 'assets/admin.css', array(), ZB_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'zb-admin', ZB_URL . 'assets/admin.js', array( 'jquery' ), ZB_VERSION, true );
		wp_localize_script( 'zb-admin', 'ZB_ADMIN', array( 'rest' => esc_url_raw( rest_url( ZB_Rest::NS . '/' ) ) ) );
	}

	/* ---------- helpers ---------- */

	private static function count_today() {
		global $wpdb;
		$d = ZB_Availability::now()->format( 'Y-m-d' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ZB_DB::t( 'bookings' ) . " WHERE status IN ('pending','confirmed') AND start_at BETWEEN %s AND %s", "$d 00:00:00", "$d 23:59:59" ) );
	}

	private static function url( $page = 'zivra-booking', $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	private static function back( $page, $args = array() ) {
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	private static function guard( $action, $cap = self::CAP ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( 'You do not have permission to do this.' );
		}
		check_admin_referer( $action );
	}

	private static function notice() {
		if ( empty( $_GET['zb_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$msg  = sanitize_text_field( wp_unslash( $_GET['zb_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$type = ( isset( $_GET['zb_err'] ) ) ? 'error' : 'success'; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	private static function status_label( $s ) {
		$m = array( 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled', 'completed' => 'Completed', 'no_show' => 'No-show' );
		return isset( $m[ $s ] ) ? $m[ $s ] : $s;
	}

	private static function names() {
		$sv = array();
		foreach ( ZB_DB::services( false ) as $x ) {
			$sv[ $x->id ] = $x->name;
		}
		$st = array();
		foreach ( ZB_DB::staff_list( false ) as $x ) {
			$st[ $x->id ] = $x->name;
		}
		return array( $sv, $st );
	}

	private static function action_link( $b, $do, $label, $cls = '' ) {
		$u = wp_nonce_url( admin_url( 'admin-post.php?action=zb_booking_action&id=' . (int) $b->id . '&do=' . $do ), 'zb_booking_action' );
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $u ) . '"' . ( 'cancelled' === $do ? ' onclick="return confirm(\'Cancel this booking? The patient will get an email.\')"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}

	/* ---------- pages: bookings ---------- */

	public static function page_bookings() {
		if ( ! empty( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_view( (int) $_GET['view'] ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		global $wpdb;
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'upcoming'; // phpcs:ignore
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore
		$q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
		$now    = ZB_Availability::now();
		$today  = $now->format( 'Y-m-d' );

		$where = array( '1=1' );
		$args  = array();
		if ( 'today' === $tab ) {
			$where[] = 'start_at BETWEEN %s AND %s';
			$args[]  = "$today 00:00:00";
			$args[]  = "$today 23:59:59";
		} elseif ( 'upcoming' === $tab ) {
			$where[] = 'start_at >= %s';
			$args[]  = $now->format( 'Y-m-d H:i:s' );
		} elseif ( 'past' === $tab ) {
			$where[] = 'start_at < %s';
			$args[]  = $now->format( 'Y-m-d H:i:s' );
		} elseif ( 'pending' === $tab ) {
			$where[] = "status = 'pending'";
		}
		if ( $status ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		if ( $q ) {
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR ref LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		$order = 'past' === $tab ? 'DESC' : 'ASC';
		$sql   = 'SELECT * FROM ' . ZB_DB::t( 'bookings' ) . ' WHERE ' . implode( ' AND ', $where ) . " ORDER BY start_at $order LIMIT 300";
		$rows  = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
		list( $svn, $stn ) = self::names();
		$multi = count( $stn ) > 1;
		$pending = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ZB_DB::t( 'bookings' ) . " WHERE status = 'pending'" );

		echo '<div class="wrap zb-admin"><h1 class="wp-heading-inline">Bookings</h1> <a class="page-title-action" href="' . esc_url( self::url( 'zivra-booking-add' ) ) . '">Add booking</a>';
		echo ' <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=zb_export&tab=' . $tab ), 'zb_export' ) ) . '">Export CSV</a><hr class="wp-header-end">';
		self::notice();

		// Stat cards.
		echo '<div class="zb-stats">';
		echo '<a href="' . esc_url( self::url( 'zivra-booking', array( 'tab' => 'today' ) ) ) . '"><b>' . (int) self::count_today() . '</b><span>Today</span></a>';
		$week = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ZB_DB::t( 'bookings' ) . " WHERE status IN ('pending','confirmed') AND start_at BETWEEN %s AND %s", $now->format( 'Y-m-d H:i:s' ), $now->modify( '+7 days' )->format( 'Y-m-d H:i:s' ) ) );
		echo '<a href="' . esc_url( self::url( 'zivra-booking', array( 'tab' => 'upcoming' ) ) ) . '"><b>' . (int) $week . '</b><span>Next 7 days</span></a>';
		echo '<a class="' . ( $pending ? 'zb-warn' : '' ) . '" href="' . esc_url( self::url( 'zivra-booking', array( 'tab' => 'pending' ) ) ) . '"><b>' . (int) $pending . '</b><span>Waiting for approval</span></a>';
		$new = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ZB_DB::t( 'bookings' ) . ' WHERE created_at >= %s', $now->modify( '-7 days' )->format( 'Y-m-d H:i:s' ) ) );
		echo '<div><b>' . (int) $new . '</b><span>Booked in the last 7 days</span></div></div>';

		// Tabs + search.
		echo '<nav class="nav-tab-wrapper">';
		foreach ( array( 'today' => 'Today', 'upcoming' => 'Upcoming', 'pending' => 'Waiting for approval', 'past' => 'Past', 'all' => 'All' ) as $k => $l ) {
			echo '<a class="nav-tab' . ( $tab === $k ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( 'zivra-booking', array( 'tab' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav><form class="zb-filter" method="get"><input type="hidden" name="page" value="zivra-booking"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		echo '<select name="status"><option value="">Any status</option>';
		foreach ( array( 'pending', 'confirmed', 'cancelled', 'completed', 'no_show' ) as $s ) {
			echo '<option value="' . esc_attr( $s ) . '"' . selected( $status, $s, false ) . '>' . esc_html( self::status_label( $s ) ) . '</option>';
		}
		echo '</select> <input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Name, email, phone or ref"> <button class="button">Filter</button></form>';

		if ( ! $rows ) {
			echo '<p class="zb-empty">No bookings here yet.</p></div>';
			return;
		}
		echo '<table class="widefat striped zb-table"><thead><tr><th>When</th><th>Patient</th><th>Treatment</th>' . ( $multi ? '<th>With</th>' : '' ) . '<th>Status</th><th>Actions</th></tr></thead><tbody>';
		$last = '';
		foreach ( $rows as $b ) {
			$t   = ZB_Bookings::dt( $b );
			$day = wp_date( 'l j F Y', $t->getTimestamp(), ZB_Availability::tz() );
			if ( $day !== $last && 'all' !== $tab ) {
				echo '<tr class="zb-dayrow"><td colspan="' . ( $multi ? 6 : 5 ) . '">' . esc_html( $day ) . '</td></tr>';
				$last = $day;
			}
			$acts = array();
			if ( 'pending' === $b->status ) {
				$acts[] = self::action_link( $b, 'confirmed', 'Approve', 'button button-primary button-small' );
			}
			if ( in_array( $b->status, array( 'pending', 'confirmed' ), true ) ) {
				if ( $t < $now ) {
					$acts[] = self::action_link( $b, 'completed', 'Attended' );
					$acts[] = self::action_link( $b, 'no_show', 'No-show' );
				}
				$acts[] = self::action_link( $b, 'cancelled', 'Cancel', 'zb-red' );
			}
			$acts[] = '<a href="' . esc_url( self::url( 'zivra-booking', array( 'view' => $b->id ) ) ) . '">Open</a>';
			echo '<tr><td><b>' . esc_html( $t->format( 'H:i' ) ) . '</b><br><small>' . esc_html( 'all' === $tab ? wp_date( 'D j M Y', $t->getTimestamp(), ZB_Availability::tz() ) : '' ) . '</small> <small class="zb-ref">' . esc_html( $b->ref ) . '</small></td>';
			echo '<td><b>' . esc_html( $b->name ) . '</b>' . ( $b->new_patient ? ' <span class="zb-tag">New</span>' : '' ) . '<br><a href="tel:' . esc_attr( $b->phone ) . '">' . esc_html( $b->phone ) . '</a> · <a href="mailto:' . esc_attr( $b->email ) . '">' . esc_html( $b->email ) . '</a>' . ( $b->notes ? '<br><small class="zb-note">' . esc_html( wp_trim_words( $b->notes, 14 ) ) . '</small>' : '' ) . '</td>';
			echo '<td>' . esc_html( isset( $svn[ $b->service_id ] ) ? $svn[ $b->service_id ] : '?' ) . '</td>';
			if ( $multi ) {
				echo '<td>' . esc_html( isset( $stn[ $b->staff_id ] ) ? $stn[ $b->staff_id ] : '?' ) . '</td>';
			}
			echo '<td><span class="zb-st zb-st-' . esc_attr( $b->status ) . '">' . esc_html( self::status_label( $b->status ) ) . '</span></td>';
			echo '<td class="zb-acts">' . implode( ' ', $acts ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table></div>';
	}

	public static function page_view( $id ) {
		$b = ZB_Bookings::get( $id );
		echo '<div class="wrap zb-admin">';
		if ( ! $b ) {
			echo '<h1>Booking not found</h1></div>';
			return;
		}
		list( $svn, $stn ) = self::names();
		$t       = ZB_Bookings::dt( $b );
		$tz      = ZB_Availability::tz();
		$service = isset( $svn[ $b->service_id ] ) ? $svn[ $b->service_id ] : '—';
		$doctor  = isset( $stn[ $b->staff_id ] ) ? $stn[ $b->staff_id ] : '—';
		$mins    = max( 0, round( ( strtotime( $b->end_at ) - strtotime( $b->start_at ) ) / 60 ) );
		$initial = strtoupper( mb_substr( trim( $b->name ), 0, 1 ) );
		$when    = ZB_Availability::now()->setTime( 0, 0 );
		$days    = (int) $when->diff( $t->setTime( 0, 0 ) )->format( '%r%a' );
		$rel     = 0 === $days ? 'Today' : ( 1 === $days ? 'Tomorrow' : ( $days < 0 ? abs( $days ) . ' days ago' : 'In ' . $days . ' days' ) );

		echo '<p class="zb-crumb"><a href="' . esc_url( self::url() ) . '">← All bookings</a></p>';
		echo '<div class="zb-head"><span class="zb-face" aria-hidden="true">' . esc_html( $initial ) . '</span>';
		echo '<div><h1 class="zb-name">' . esc_html( $b->name ) . '</h1><p class="zb-sub"><span class="zb-st zb-st-' . esc_attr( $b->status ) . '">' . esc_html( self::status_label( $b->status ) ) . '</span>';
		echo '<span class="zb-ref">Ref ' . esc_html( $b->ref ) . '</span>';
		if ( $b->new_patient ) {
			echo '<span class="zb-tag">New patient</span>';
		}
		echo '</p></div><p class="zb-head-contact">';
		if ( $b->phone ) {
			echo '<a class="button" href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $b->phone ) ) . '">' . esc_html( $b->phone ) . '</a> ';
		}
		if ( $b->email ) {
			echo '<a class="button" href="mailto:' . esc_attr( $b->email ) . '">' . esc_html( $b->email ) . '</a>';
		}
		echo '</p></div>';
		self::notice();

		echo '<div class="zb-cols"><div class="zb-box">';
		echo '<div class="zb-when"><b>' . esc_html( wp_date( 'g:ia', $t->getTimestamp(), $tz ) ) . '</b><span>' . esc_html( wp_date( 'l j F Y', $t->getTimestamp(), $tz ) ) . ' · ' . esc_html( $rel ) . '</span></div>';
		echo '<div class="zb-facts">';
		$facts = array(
			'Treatment' => $service,
			'Doctor'    => $doctor,
			'Length'    => $mins . ' min',
			'Booked on' => wp_date( 'j M Y, H:i', ( new DateTimeImmutable( $b->created_at, $tz ) )->getTimestamp(), $tz ),
		);
		if ( $b->patient_type ) {
			$facts['Appointment type'] = $b->patient_type;
		}
		foreach ( $facts as $k => $v ) {
			echo '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
		}
		echo '</div>';
		if ( $b->notes ) {
			echo '<div class="zb-quote"><small>What the patient told us</small><p>' . nl2br( esc_html( $b->notes ) ) . '</p></div>';
		}
		echo '<p class="zb-acts">';
		if ( 'pending' === $b->status ) {
			echo self::action_link( $b, 'confirmed', 'Approve booking', 'button button-primary' ) . ' '; // phpcs:ignore
		}
		if ( in_array( $b->status, array( 'pending', 'confirmed' ), true ) ) {
			echo self::action_link( $b, 'completed', 'Mark attended', 'button' ) . ' ' . self::action_link( $b, 'no_show', 'Mark no-show', 'button' ) . ' ' . self::action_link( $b, 'cancelled', 'Cancel booking', 'button zb-red' ); // phpcs:ignore
		} else {
			echo '<span class="zb-empty">This booking is ' . esc_html( strtolower( self::status_label( $b->status ) ) ) . ', so there is nothing left to do.</span>';
		}
		echo '</p></div><div class="zb-box"><h2>Move to another time</h2>';
		if ( in_array( $b->status, array( 'pending', 'confirmed' ), true ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zb-move" data-service="' . (int) $b->service_id . '" data-staff="' . (int) $b->staff_id . '" data-ref="' . esc_attr( $b->ref ) . '" data-key="' . esc_attr( $b->mkey ) . '">';
			wp_nonce_field( 'zb_booking_save' );
			echo '<input type="hidden" name="action" value="zb_booking_save"><input type="hidden" name="id" value="' . (int) $b->id . '"><input type="hidden" name="what" value="move">';
			echo '<p><label>Date <input type="date" name="date" class="zb-date" value="' . esc_attr( $t->format( 'Y-m-d' ) ) . '"></label></p><p><label>Time <select name="time" class="zb-timesel"><option value="">Pick a date first</option></select></label></p>';
			echo '<p><button class="button button-primary">Move booking and email patient</button></p></form>';
		} else {
			echo '<p>Only pending or confirmed bookings can be moved.</p>';
		}
		echo '<h2>Staff notes</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'zb_booking_save' );
		echo '<input type="hidden" name="action" value="zb_booking_save"><input type="hidden" name="id" value="' . (int) $b->id . '"><input type="hidden" name="what" value="notes">';
		echo '<textarea name="staff_notes" rows="4" class="large-text" placeholder="Only staff can see this">' . esc_textarea( $b->staff_notes ) . '</textarea><p><button class="button">Save notes</button></p></form></div></div></div>';
	}

	public static function page_add() {
		echo '<div class="wrap zb-admin"><h1>Add a booking</h1><p>For phone or walk-in bookings. The time is checked so you cannot double book, unless you tick "Allow outside free times".</p>';
		self::notice();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zb-box zb-move zb-addform" data-service="" data-staff="0">';
		wp_nonce_field( 'zb_booking_add' );
		echo '<input type="hidden" name="action" value="zb_booking_add"><table class="form-table">';
		echo '<tr><th>Treatment</th><td><select name="service_id" class="zb-svcsel" required>';
		foreach ( ZB_DB::services() as $s ) {
			echo '<option value="' . (int) $s->id . '">' . esc_html( $s->name . ' (' . $s->duration . ' min)' ) . '</option>';
		}
		echo '</select></td></tr><tr><th>With</th><td><select name="staff_id" class="zb-stsel"><option value="0">Anyone free</option>';
		foreach ( ZB_DB::staff_list() as $s ) {
			echo '<option value="' . (int) $s->id . '">' . esc_html( $s->name ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th>Date</th><td><input type="date" name="date" class="zb-date" required value="' . esc_attr( ZB_Availability::now()->format( 'Y-m-d' ) ) . '"></td></tr>';
		echo '<tr><th>Time</th><td><select name="time" class="zb-timesel"><option value="">Pick a date first</option></select> <label class="zb-or">or type a time <input type="time" name="time_manual"></label></td></tr>';
		echo '<tr><th>Patient name</th><td><input name="name" class="regular-text" required></td></tr>';
		echo '<tr><th>Email</th><td><input name="email" type="email" class="regular-text"></td></tr>';
		echo '<tr><th>Phone</th><td><input name="phone" class="regular-text"></td></tr>';
		echo '<tr><th>New patient?</th><td><label><input type="checkbox" name="new_patient" value="1"> Yes</label></td></tr>';
		echo '<tr><th>Notes</th><td><textarea name="notes" rows="3" class="large-text"></textarea></td></tr>';
		echo '<tr><th>Options</th><td><label><input type="checkbox" name="send_email" value="1" checked> Email the patient a confirmation</label><br><label><input type="checkbox" name="skip_rules" value="1"> Allow outside free times (I know it overlaps)</label></td></tr>';
		echo '</table><p><button class="button button-primary button-large">Save booking</button></p></form></div>';
	}

	public static function page_calendar() {
		global $wpdb;
		$start = isset( $_GET['week'] ) ? sanitize_text_field( wp_unslash( $_GET['week'] ) ) : ''; // phpcs:ignore
		$now   = ZB_Availability::now();
		try {
			$mon = $start ? new DateTimeImmutable( $start, ZB_Availability::tz() ) : $now;
		} catch ( Exception $e ) {
			$mon = $now;
		}
		$mon  = $mon->modify( 'monday this week' )->setTime( 0, 0 );
		$sun  = $mon->modify( '+6 days' )->setTime( 23, 59, 59 );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ZB_DB::t( 'bookings' ) . " WHERE status IN ('pending','confirmed','completed','no_show') AND start_at BETWEEN %s AND %s ORDER BY start_at ASC", $mon->format( 'Y-m-d H:i:s' ), $sun->format( 'Y-m-d H:i:s' ) ) );
		list( $svn, $stn ) = self::names();
		$by = array();
		foreach ( $rows as $b ) {
			$by[ substr( $b->start_at, 0, 10 ) ][] = $b;
		}
		echo '<div class="wrap zb-admin"><h1>Calendar</h1><p class="zb-weeknav"><a class="button" href="' . esc_url( self::url( 'zivra-booking-calendar', array( 'week' => $mon->modify( '-7 days' )->format( 'Y-m-d' ) ) ) ) . '">← Previous week</a> <a class="button" href="' . esc_url( self::url( 'zivra-booking-calendar' ) ) . '">This week</a> <a class="button" href="' . esc_url( self::url( 'zivra-booking-calendar', array( 'week' => $mon->modify( '+7 days' )->format( 'Y-m-d' ) ) ) ) . '">Next week →</a> <b>' . esc_html( wp_date( 'j M', $mon->getTimestamp(), ZB_Availability::tz() ) . ' – ' . wp_date( 'j M Y', $sun->getTimestamp(), ZB_Availability::tz() ) ) . '</b></p><div class="zb-cal">';
		for ( $i = 0; $i < 7; $i++ ) {
			$d  = $mon->modify( "+$i days" );
			$k  = $d->format( 'Y-m-d' );
			$is = $k === $now->format( 'Y-m-d' );
			echo '<div class="zb-calday' . ( $is ? ' zb-today' : '' ) . '"><h3>' . esc_html( wp_date( 'D j', $d->getTimestamp(), ZB_Availability::tz() ) ) . '</h3>';
			if ( empty( $by[ $k ] ) ) {
				echo '<p class="zb-empty">Free</p>';
			} else {
				foreach ( $by[ $k ] as $b ) {
					echo '<a class="zb-ev zb-st-' . esc_attr( $b->status ) . '" href="' . esc_url( self::url( 'zivra-booking', array( 'view' => $b->id ) ) ) . '"><b>' . esc_html( substr( $b->start_at, 11, 5 ) ) . '</b> ' . esc_html( $b->name ) . '<small>' . esc_html( ( isset( $svn[ $b->service_id ] ) ? $svn[ $b->service_id ] : '' ) . ( count( $stn ) > 1 && isset( $stn[ $b->staff_id ] ) ? ' · ' . $stn[ $b->staff_id ] : '' ) ) . '</small></a>';
				}
			}
			echo '</div>';
		}
		echo '</div></div>';
	}

	/* ---------- pages: services + staff ---------- */

	private static function image_field( $name, $id ) {
		$src = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		return '<div class="zb-img"><img src="' . esc_url( $src ) . '" alt=""' . ( $src ? '' : ' hidden' ) . '><input type="hidden" name="' . esc_attr( $name ) . '" value="' . (int) $id . '"><button type="button" class="button zb-pick-img">Choose image</button> <button type="button" class="button-link zb-clear-img">Remove</button></div>';
	}

	public static function page_services() {
		$edit = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : -1; // phpcs:ignore
		echo '<div class="wrap zb-admin"><h1 class="wp-heading-inline">Services</h1> <a class="page-title-action" href="' . esc_url( self::url( 'zivra-booking-services', array( 'edit' => 0 ) ) ) . '">Add service</a><hr class="wp-header-end">';
		self::notice();
		if ( $edit >= 0 ) {
			$s = $edit ? ZB_DB::service( $edit ) : (object) array( 'id' => 0, 'slug' => '', 'name' => '', 'description' => '', 'duration' => 30, 'price' => '', 'image_id' => 0, 'active' => 1, 'sort' => 0 );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zb-box">';
			wp_nonce_field( 'zb_service_save' );
			echo '<input type="hidden" name="action" value="zb_service_save"><input type="hidden" name="id" value="' . (int) $s->id . '"><table class="form-table">';
			echo '<tr><th>Name</th><td><input name="name" class="regular-text" required value="' . esc_attr( $s->name ) . '"></td></tr>';
			echo '<tr><th>Short code (slug)</th><td><input name="slug" class="regular-text" value="' . esc_attr( $s->slug ) . '"><p class="description">Used in links, for example <code>[zivra_booking service="' . esc_html( $s->slug ? $s->slug : 'checkup' ) . '"]</code> or <code>?service=checkup</code>. Leave empty to make one from the name.</p></td></tr>';
			echo '<tr><th>Short description</th><td><textarea name="description" rows="2" class="large-text">' . esc_textarea( $s->description ) . '</textarea></td></tr>';
			echo '<tr><th>Length (minutes)</th><td><input name="duration" type="number" min="5" step="5" value="' . (int) $s->duration . '"></td></tr>';
			echo '<tr><th>Price text</th><td><input name="price" value="' . esc_attr( $s->price ) . '" placeholder="£55 or from £250"></td></tr>';
			echo '<tr><th>Image</th><td>' . self::image_field( 'image_id', (int) $s->image_id ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Order</th><td><input name="sort" type="number" value="' . (int) $s->sort . '"> <label><input type="checkbox" name="active" value="1"' . checked( $s->active, 1, false ) . '> Show on the booking form</label></td></tr>';
			echo '</table><p><button class="button button-primary">Save service</button> <a href="' . esc_url( self::url( 'zivra-booking-services' ) ) . '" class="button">Cancel</a></p></form></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Order</th><th>Name</th><th>Slug</th><th>Length</th><th>Price</th><th>Shown</th><th></th></tr></thead><tbody>';
		foreach ( ZB_DB::services( false ) as $s ) {
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=zb_service_delete&id=' . (int) $s->id ), 'zb_service_delete' );
			echo '<tr><td>' . (int) $s->sort . '</td><td><b>' . esc_html( $s->name ) . '</b></td><td><code>' . esc_html( $s->slug ) . '</code></td><td>' . (int) $s->duration . ' min</td><td>' . esc_html( $s->price ) . '</td><td>' . ( $s->active ? 'Yes' : 'No' ) . '</td><td><a href="' . esc_url( self::url( 'zivra-booking-services', array( 'edit' => $s->id ) ) ) . '">Edit</a> · <a class="zb-red" href="' . esc_url( $del ) . '" onclick="return confirm(\'Delete this service? Old bookings keep their history.\')">Delete</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_staff() {
		$edit = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : -1; // phpcs:ignore
		echo '<div class="wrap zb-admin"><h1 class="wp-heading-inline">Doctors</h1> <a class="page-title-action" href="' . esc_url( self::url( 'zivra-booking-staff', array( 'edit' => 0 ) ) ) . '">Add doctor</a><hr class="wp-header-end">';
		self::notice();
		if ( $edit >= 0 ) {
			$s = $edit ? ZB_DB::staff( $edit ) : (object) array( 'id' => 0, 'name' => '', 'role' => '', 'email' => '', 'image_id' => 0, 'services' => 'all', 'hours' => '', 'days_off' => '', 'active' => 1, 'sort' => 0 );
			$mine  = ( '' === trim( (string) $s->services ) || 'all' === $s->services ) ? 'all' : array_map( 'intval', explode( ',', $s->services ) );
			$hours = $s->hours ? json_decode( $s->hours, true ) : array();
			$clinic = ZB_Settings::get( 'hours' );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zb-box">';
			wp_nonce_field( 'zb_staff_save' );
			echo '<input type="hidden" name="action" value="zb_staff_save"><input type="hidden" name="id" value="' . (int) $s->id . '"><table class="form-table">';
			echo '<tr><th>Name</th><td><input name="name" class="regular-text" required value="' . esc_attr( $s->name ) . '"></td></tr>';
			echo '<tr><th>Role</th><td><input name="role" class="regular-text" value="' . esc_attr( $s->role ) . '" placeholder="Dentist, Hygienist, Doctor…"></td></tr>';
			echo '<tr><th>Email</th><td><input name="email" type="email" class="regular-text" value="' . esc_attr( $s->email ) . '"><p class="description">Optional. The doctor gets an email for each of their bookings.</p></td></tr>';
			echo '<tr><th>Photo</th><td>' . self::image_field( 'image_id', (int) $s->image_id ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Treatments</th><td><label><input type="checkbox" name="all_services" value="1"' . checked( 'all', $mine, false ) . '> All treatments</label><div class="zb-svclist">';
			foreach ( ZB_DB::services( false ) as $sv ) {
				echo '<label><input type="checkbox" name="services[]" value="' . (int) $sv->id . '"' . ( is_array( $mine ) && in_array( (int) $sv->id, $mine, true ) ? ' checked' : '' ) . '> ' . esc_html( $sv->name ) . '</label>';
			}
			echo '</div></td></tr><tr><th>Own working hours</th><td><p class="description">Leave a day unticked to use the practice hours.</p><table class="zb-hours">';
			foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $d ) {
				$h = isset( $hours[ $d ] ) ? $hours[ $d ] : array();
				$c = $clinic[ $d ];
				echo '<tr><th>' . esc_html( date_i18n( 'l', strtotime( "Sunday +$d days" ) ) ) . '</th><td><label><input type="checkbox" name="h[' . $d . '][custom]" value="1"' . checked( ! empty( $h['custom'] ), true, false ) . '> Different</label></td>';
				echo '<td><label><input type="checkbox" name="h[' . $d . '][closed]" value="1"' . checked( ! empty( $h['closed'] ), true, false ) . '> Off</label></td>';
				echo '<td><input type="time" name="h[' . $d . '][open]" value="' . esc_attr( isset( $h['open'] ) ? $h['open'] : $c['open'] ) . '"> – <input type="time" name="h[' . $d . '][close]" value="' . esc_attr( isset( $h['close'] ) ? $h['close'] : $c['close'] ) . '"></td></tr>';
			}
			echo '</table></td></tr><tr><th>Days off / holidays</th><td><textarea name="days_off" rows="3" class="large-text" placeholder="2026-12-24&#10;2027-01-02 to 2027-01-06">' . esc_textarea( $s->days_off ) . '</textarea></td></tr>';
			echo '<tr><th>Order</th><td><input name="sort" type="number" value="' . (int) $s->sort . '"> <label><input type="checkbox" name="active" value="1"' . checked( $s->active, 1, false ) . '> Takes bookings</label></td></tr>';
			echo '</table><p><button class="button button-primary">Save</button> <a href="' . esc_url( self::url( 'zivra-booking-staff' ) ) . '" class="button">Cancel</a></p></form></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Role</th><th>Email</th><th>Takes bookings</th><th></th></tr></thead><tbody>';
		foreach ( ZB_DB::staff_list( false ) as $s ) {
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=zb_staff_delete&id=' . (int) $s->id ), 'zb_staff_delete' );
			echo '<tr><td><b>' . esc_html( $s->name ) . '</b></td><td>' . esc_html( $s->role ) . '</td><td>' . esc_html( $s->email ) . '</td><td>' . ( $s->active ? 'Yes' : 'No' ) . '</td><td><a href="' . esc_url( self::url( 'zivra-booking-staff', array( 'edit' => $s->id ) ) ) . '">Edit</a> · <a class="zb-red" href="' . esc_url( $del ) . '" onclick="return confirm(\'Delete this doctor?\')">Delete</a></td></tr>';
		}
		echo '</tbody></table><p class="description">Only one doctor? Then the "choose who" step is hidden automatically.</p></div>';
	}

	/* ---------- page: settings ---------- */

	private static function field( $type, $name, $val, $extra = '' ) {
		$n = 'zb[' . $name . ']';
		if ( 'checkbox' === $type ) {
			return '<input type="hidden" name="' . esc_attr( $n ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( $n ) . '" value="1"' . checked( ! empty( $val ), true, false ) . '> ' . $extra . '</label>';
		}
		if ( 'textarea' === $type ) {
			return '<textarea name="' . esc_attr( $n ) . '" rows="4" class="large-text">' . esc_textarea( $val ) . '</textarea>' . $extra;
		}
		return '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $val ) . '" class="' . ( in_array( $type, array( 'number', 'color' ), true ) ? 'small-text' : 'regular-text' ) . '">' . $extra;
	}

	private static function select( $name, $val, $opts ) {
		$h = '<select name="zb[' . esc_attr( $name ) . ']">';
		foreach ( $opts as $k => $l ) {
			$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $val, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $h . '</select>';
	}

	public static function page_settings() {
		$s   = ZB_Settings::all();
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore
		$tabs = array( 'general' => 'Practice', 'hours' => 'Opening hours', 'rules' => 'Booking rules', 'form' => 'Form', 'emails' => 'Emails', 'look' => 'Look', 'help' => 'Help' );
		echo '<div class="wrap zb-admin"><h1>Booking settings</h1>';
		self::notice();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $l ) {
			echo '<a class="nav-tab' . ( $tab === $k ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( 'zivra-booking-settings', array( 'tab' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav>';
		if ( 'help' === $tab ) {
			self::help( $s );
			echo '</div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zb-box">';
		wp_nonce_field( 'zb_settings_save' );
		echo '<input type="hidden" name="action" value="zb_settings_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '"><table class="form-table">';

		if ( 'general' === $tab ) {
			echo '<tr><th>Practice name</th><td>' . self::field( 'text', 'clinic_name', $s['clinic_name'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Phone</th><td>' . self::field( 'text', 'clinic_phone', $s['clinic_phone'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Email</th><td>' . self::field( 'email', 'clinic_email', $s['clinic_email'] ) . '<p class="description">Patients reply to this address.</p></td></tr>'; // phpcs:ignore
			echo '<tr><th>Address</th><td>' . self::field( 'text', 'clinic_address', $s['clinic_address'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Booking ref start</th><td>' . self::field( 'text', 'ref_prefix', $s['ref_prefix'] ) . '<p class="description">For example BF- gives refs like BF-482913.</p></td></tr>'; // phpcs:ignore
		}
		if ( 'hours' === $tab ) {
			echo '<tr><th>Weekly hours</th><td><table class="zb-hours"><tr><td></td><td>Closed</td><td>Open – close</td><td>Lunch break (optional)</td></tr>';
			foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $d ) {
				$h = $s['hours'][ $d ];
				echo '<tr><th>' . esc_html( date_i18n( 'l', strtotime( "Sunday +$d days" ) ) ) . '</th><td><input type="hidden" name="zb[hours][' . $d . '][closed]" value="0"><input type="checkbox" name="zb[hours][' . $d . '][closed]" value="1"' . checked( ! empty( $h['closed'] ), true, false ) . '></td>';
				echo '<td><input type="time" name="zb[hours][' . $d . '][open]" value="' . esc_attr( $h['open'] ) . '"> – <input type="time" name="zb[hours][' . $d . '][close]" value="' . esc_attr( $h['close'] ) . '"></td>';
				echo '<td><input type="time" name="zb[hours][' . $d . '][break_start]" value="' . esc_attr( $h['break_start'] ) . '"> – <input type="time" name="zb[hours][' . $d . '][break_end]" value="' . esc_attr( $h['break_end'] ) . '"></td></tr>';
			}
			echo '</table><p class="description">Times use the site timezone: <b>' . esc_html( wp_timezone_string() ) . '</b> (Settings → General).</p></td></tr>';
			echo '<tr><th>Closed days</th><td>' . self::field( 'textarea', 'holidays', $s['holidays'], '<p class="description">One per line. A single day <code>2026-12-25</code> or a range <code>2026-12-24 to 2026-12-28</code>. Bank holidays go here.</p>' ) . '</td></tr>'; // phpcs:ignore
		}
		if ( 'rules' === $tab ) {
			echo '<tr><th>New bookings</th><td>' . self::select( 'confirm_mode', $s['confirm_mode'], array( 'auto' => 'Confirm straight away', 'manual' => 'Staff approve each booking first' ) ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Time steps</th><td>' . self::field( 'number', 'slot_step', $s['slot_step'], ' minutes between start times (for example 15)' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Gap after each appointment</th><td>' . self::field( 'number', 'buffer', $s['buffer'], ' minutes (cleaning time)' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Shortest notice</th><td>' . self::field( 'number', 'min_notice_hours', $s['min_notice_hours'], ' hours before the appointment' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Book up to</th><td>' . self::field( 'number', 'max_days_ahead', $s['max_days_ahead'], ' days ahead' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Patients change online</th><td>' . self::field( 'checkbox', 'allow_manage', $s['allow_manage'], 'Patients can move or cancel with the link in their email (no login)' ) . '<br>' . self::field( 'number', 'cancel_cutoff_hours', $s['cancel_cutoff_hours'], ' hours before the appointment, online changes stop (they must call)' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>"Who" step</th><td>' . self::select( 'show_staff_step', $s['show_staff_step'], array( 'auto' => 'Only when there is more than one doctor', 'always' => 'Always show', 'never' => 'Never show' ) ) . '<br>' . self::field( 'checkbox', 'any_staff_option', $s['any_staff_option'], 'Offer "Anyone available"' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Prices</th><td>' . self::field( 'checkbox', 'show_prices', $s['show_prices'], 'Show prices on the booking form' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Spam protection</th><td>' . self::field( 'number', 'rate_limit_per_hour', $s['rate_limit_per_hour'], ' bookings per hour from one connection (0 = no limit)' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Delete old bookings</th><td>' . self::field( 'number', 'delete_after_months', $s['delete_after_months'], ' months after the appointment (0 = keep). Helps with GDPR.' ) . '</td></tr>'; // phpcs:ignore
		}
		if ( 'form' === $tab ) {
			echo '<tr><th>Questions</th><td>' . self::field( 'checkbox', 'ask_new_patient', $s['ask_new_patient'], 'Ask "Have you been to us before?"' ) . '<br>' . self::field( 'checkbox', 'phone_required', $s['phone_required'], 'Phone number is required' ) . '<br>' . self::field( 'checkbox', 'ask_notes', $s['ask_notes'], 'Notes box' ) . '<br>' . self::field( 'checkbox', 'ask_patient_type', $s['ask_patient_type'], 'Ask appointment type' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Appointment types</th><td>' . self::field( 'textarea', 'patient_types', $s['patient_types'], '<p class="description">One per line, for example Private and NHS.</p>' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Consent text</th><td>' . self::field( 'textarea', 'consent_text', $s['consent_text'], '<p class="description">Shown next to a tick box. Leave empty to hide the box.</p>' ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Privacy notice link</th><td>' . self::field( 'url', 'privacy_url', $s['privacy_url'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Manage booking page</th><td>' . wp_dropdown_pages( array( 'name' => 'zb[manage_page_id]', 'selected' => (int) $s['manage_page_id'], 'echo' => 0, 'show_option_none' => '— Choose —', 'option_none_value' => 0 ) ) . '<p class="description">The page with <code>[zivra_manage]</code>. Email links go here.</p></td></tr>'; // phpcs:ignore
		}
		if ( 'emails' === $tab ) {
			echo '<tr><th>Send with</th><td>' . self::select( 'mail_method', $s['mail_method'], array( 'smtp' => 'The practice mailbox (SMTP) — recommended', 'wp' => 'This server (or your own SMTP plugin)', 'resend' => 'Resend API' ) ) . '<p class="description">Mail sent straight from a web server usually lands in spam. Sending through the practice\'s own mailbox, or through Resend, is what gets it to the inbox.</p></td></tr>'; // phpcs:ignore
			echo '<tr class="zb-m zb-m-smtp"><th>Mail server (host)</th><td>' . self::field( 'text', 'smtp_host', $s['smtp_host'] ) . '<p class="description">From the practice\'s email provider, for example <code>smtp.hostinger.com</code>, <code>smtp.gmail.com</code> or <code>smtp.office365.com</code>.</p></td></tr>'; // phpcs:ignore
			echo '<tr class="zb-m zb-m-smtp"><th>Port and security</th><td>' . self::field( 'number', 'smtp_port', $s['smtp_port'] ) . ' ' . self::select( 'smtp_secure', $s['smtp_secure'], array( 'tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None' ) ) . '</td></tr>'; // phpcs:ignore
			echo '<tr class="zb-m zb-m-smtp"><th>Mailbox address</th><td>' . self::field( 'text', 'smtp_user', $s['smtp_user'] ) . '<p class="description">The full email address, for example bookings@practice.co.uk.</p></td></tr>'; // phpcs:ignore
			$has_pass = $s['smtp_pass'] || ( defined( 'ZB_SMTP_PASS' ) && ZB_SMTP_PASS );
			echo '<tr class="zb-m zb-m-smtp"><th>Mailbox password</th><td><input type="password" name="zb[smtp_pass]" value="" class="regular-text" autocomplete="new-password" placeholder="' . ( $has_pass ? '••••••••  (saved)' : '' ) . '">';
			echo '<p class="description">' . ( $has_pass ? 'Leave empty to keep the saved password. ' : '' ) . 'With Google or Microsoft, use an app password, not the normal login password.</p></td></tr>';
			echo '<tr class="zb-m zb-m-smtp"><th>Site email</th><td>' . self::field( 'checkbox', 'smtp_all', $s['smtp_all'], 'Send every email from this site this way' ) . '<p class="description">Includes contact forms and WordPress\'s own messages. Turn it off if another plugin already handles mail.</p></td></tr>'; // phpcs:ignore
			echo '<tr class="zb-m zb-m-resend"><th>Resend API key</th><td><input type="password" name="zb[resend_key]" value="' . esc_attr( $s['resend_key'] ) . '" class="regular-text" autocomplete="off"><p class="description">From resend.com → API Keys. Your domain must be verified in Resend.</p></td></tr>';
			echo '<tr><th>From name</th><td>' . self::field( 'text', 'from_name', $s['from_name'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>From email</th><td>' . self::field( 'email', 'from_email', $s['from_email'] ) . '<p class="description">Use an address on the practice domain, for example bookings@practice.co.uk.</p></td></tr>'; // phpcs:ignore
			echo '<tr><th>Replies go to</th><td>' . self::field( 'email', 'reply_to', $s['reply_to'] ) . '<p class="description">Where a patient\'s reply should land. Leave empty to use the From address.</p></td></tr>'; // phpcs:ignore
			echo '<tr><th>Clinic alerts go to</th><td>' . self::field( 'text', 'alert_email', $s['alert_email'] ) . '<p class="description">Separate more than one with commas.</p></td></tr>'; // phpcs:ignore
			echo '<tr><th>Reminders</th><td>' . self::field( 'checkbox', 'reminders_on', $s['reminders_on'], 'Send a reminder' ) . ' ' . self::field( 'number', 'reminder_hours', $s['reminder_hours'], ' hours before' ) . '</td></tr>'; // phpcs:ignore
			$labels = array( 'confirmed' => 'Booking confirmed', 'pending' => 'Request received (approval mode)', 'reminder' => 'Reminder', 'rescheduled' => 'Moved', 'cancelled' => 'Cancelled', 'alert' => 'Alert to the clinic' );
			echo '<tr><th>Templates</th><td><p class="description">Tags you can use: <code>{first_name}</code> <code>{name}</code> <code>{service}</code> <code>{staff}</code> <code>{date}</code> <code>{time}</code> <code>{ref}</code> <code>{price}</code> <code>{details}</code> (a neat box) <code>{manage_link}</code> (a button) <code>{clinic_name}</code> <code>{clinic_phone}</code> <code>{clinic_address}</code>. Clinic alert also: <code>{event}</code> <code>{phone}</code> <code>{email}</code> <code>{notes}</code> <code>{new_patient}</code> <code>{admin_link}</code>.</p>';
			foreach ( $labels as $k => $l ) {
				$t = $s['templates'][ $k ];
				echo '<details class="zb-tpl"><summary>' . esc_html( $l ) . '</summary><p><label>Subject<br><input name="zb[templates][' . esc_attr( $k ) . '][subject]" value="' . esc_attr( $t['subject'] ) . '" class="large-text"></label></p><p><label>Message<br><textarea name="zb[templates][' . esc_attr( $k ) . '][body]" rows="9" class="large-text code">' . esc_textarea( $t['body'] ) . '</textarea></label></p></details>';
			}
			echo '</td></tr>';
		}
		if ( 'look' === $tab ) {
			echo '<tr><th>Main colour</th><td>' . self::field( 'color', 'color_primary', $s['color_primary'] ) . ' <span class="description">Buttons, selected day and time, email header</span></td></tr>'; // phpcs:ignore
			echo '<tr><th>Accent colour</th><td>' . self::field( 'color', 'color_accent', $s['color_accent'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Text colour</th><td>' . self::field( 'color', 'color_text', $s['color_text'] ) . '</td></tr>'; // phpcs:ignore
			echo '<tr><th>Corner roundness</th><td>' . self::field( 'number', 'radius', $s['radius'], ' px' ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</table><p><button class="button button-primary button-large">Save settings</button></p></form>';
		if ( 'emails' === $tab ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zb-box">';
			wp_nonce_field( 'zb_test_email' );
			echo '<input type="hidden" name="action" value="zb_test_email"><h2>Send a test email</h2><p>Save first, then send a sample "Booking confirmed" email.</p><input type="email" name="to" class="regular-text" value="' . esc_attr( wp_get_current_user()->user_email ) . '"> <button class="button">Send test</button>';
			$log = get_option( 'zb_mail_log', array() );
			if ( $log ) {
				echo '<h3>Recent email problems</h3><pre class="zb-log">' . esc_html( implode( "\n", array_reverse( $log ) ) ) . '</pre>';
			}
			echo '</form>';
		}
		echo '</div>';
	}

	private static function help( $s ) {
		$last = get_option( 'zb_last_cron' );
		echo '<div class="zb-box zb-help"><h2>Putting the booking form on a page</h2><ul>';
		echo '<li>Shortcode: <code>[zivra_booking]</code>. To open a treatment straight away: <code>[zivra_booking service="checkup"]</code>.</li>';
		echo '<li>Elementor: search the widget list for <b>Zivra Booking</b>.</li>';
		echo '<li>Link any button to your booking page with <code>?service=hygiene</code> on the end to pick that treatment.</li>';
		echo '<li>The manage page (for the link in emails) uses <code>[zivra_manage]</code>. It was created for you: <a href="' . esc_url( ZB_Settings::manage_url() ) . '">' . esc_html( ZB_Settings::manage_url() ) . '</a></li></ul>';
		echo '<h2>Staff access</h2><p>Give reception staff the WordPress role <b>Clinic staff</b>. They can see and manage bookings, but not change the website.</p>';
		echo '<h2>Reminders</h2><p>Reminder emails are checked every 10 minutes. Last check: <b>' . esc_html( $last ? $last : 'not yet' ) . '</b>. On a live site, ask the host to add a server cron that opens <code>' . esc_html( site_url( 'wp-cron.php' ) ) . '</code> every 5 minutes, and add <code>define( \'DISABLE_WP_CRON\', true );</code> to wp-config.php.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'zb_run_cron' );
		echo '<input type="hidden" name="action" value="zb_run_cron"><button class="button">Run the check now</button></form>';
		echo '<h2>Version</h2><p>Zivra Booking ' . esc_html( ZB_VERSION ) . '</p></div>';
	}

	/* ---------- handlers ---------- */

	public static function h_booking_action() {
		self::guard( 'zb_booking_action' );
		$b  = ZB_Bookings::get( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 );
		$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		if ( $b ) {
			ZB_Bookings::set_status( $b, $do, 'staff' );
		}
		$ref = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'zb_msg', rawurlencode( 'Booking updated.' ), $ref ? $ref : self::url() ) );
		exit;
	}

	public static function h_booking_save() {
		self::guard( 'zb_booking_save' );
		global $wpdb;
		$b = ZB_Bookings::get( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 );
		if ( ! $b ) {
			self::back( 'zivra-booking' );
		}
		$what = isset( $_POST['what'] ) ? sanitize_key( $_POST['what'] ) : '';
		if ( 'notes' === $what ) {
			$wpdb->update( ZB_DB::t( 'bookings' ), array( 'staff_notes' => sanitize_textarea_field( wp_unslash( $_POST['staff_notes'] ?? '' ) ) ), array( 'id' => $b->id ) );
			self::back( 'zivra-booking', array( 'view' => $b->id, 'zb_msg' => 'Notes saved.' ) );
		}
		$r = ZB_Bookings::reschedule( $b, sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['time'] ?? '' ) ), 'staff' );
		if ( is_wp_error( $r ) ) {
			self::back( 'zivra-booking', array( 'view' => $b->id, 'zb_msg' => $r->get_error_message(), 'zb_err' => 1 ) );
		}
		self::back( 'zivra-booking', array( 'view' => $b->id, 'zb_msg' => 'Booking moved. The patient has been emailed.' ) );
	}

	public static function h_booking_add() {
		self::guard( 'zb_booking_add' );
		$time = sanitize_text_field( wp_unslash( $_POST['time'] ?? '' ) );
		if ( ! $time ) {
			$time = sanitize_text_field( wp_unslash( $_POST['time_manual'] ?? '' ) );
		}
		$email_on = ! empty( $_POST['send_email'] );
		$skip     = ! empty( $_POST['skip_rules'] );
		$staff    = (int) ( $_POST['staff_id'] ?? 0 );
		if ( $skip && ! $staff ) {
			$list  = ZB_DB::staff_for_service( (int) ( $_POST['service_id'] ?? 0 ) );
			$staff = $list ? (int) $list[0]->id : 0;
		}
		$data = array(
			'service_id'  => (int) ( $_POST['service_id'] ?? 0 ),
			'staff_id'    => $staff,
			'date'        => sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ),
			'time'        => $time,
			'name'        => wp_unslash( $_POST['name'] ?? '' ),
			'email'       => wp_unslash( $_POST['email'] ?? '' ),
			'phone'       => wp_unslash( $_POST['phone'] ?? '' ),
			'new_patient' => ! empty( $_POST['new_patient'] ),
			'notes'       => wp_unslash( $_POST['notes'] ?? '' ),
			'status'      => 'confirmed',
			'skip_rules'  => $skip,
		);
		ZB_Emails::$mute = ! $email_on; // Untick "Email the patient" = no emails for this booking.
		$r = ZB_Bookings::create( $data );
		if ( is_wp_error( $r ) ) {
			self::back( 'zivra-booking-add', array( 'zb_msg' => $r->get_error_message(), 'zb_err' => 1 ) );
		}
		self::back( 'zivra-booking', array( 'view' => $r['booking']->id, 'zb_msg' => 'Booking saved.' ) );
	}

	public static function h_export() {
		self::guard( 'zb_export' );
		global $wpdb;
		list( $svn, $stn ) = self::names();
		$rows = $wpdb->get_results( 'SELECT * FROM ' . ZB_DB::t( 'bookings' ) . ' ORDER BY start_at DESC' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bookings-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Ref', 'Date', 'Time', 'Status', 'Treatment', 'With', 'Name', 'Email', 'Phone', 'New patient', 'Type', 'Patient notes', 'Staff notes', 'Booked on' ) );
		foreach ( $rows as $b ) {
			$safe = function ( $v ) {
				$v = (string) $v;
				return ( '' !== $v && false !== strpos( '=+-@', $v[0] ) ) ? "'" . $v : $v; // Stops spreadsheet formula injection.
			};
			fputcsv( $out, array_map( $safe, array( $b->ref, substr( $b->start_at, 0, 10 ), substr( $b->start_at, 11, 5 ), $b->status, $svn[ $b->service_id ] ?? '', $stn[ $b->staff_id ] ?? '', $b->name, $b->email, $b->phone, $b->new_patient ? 'Yes' : 'No', $b->patient_type, $b->notes, $b->staff_notes, $b->created_at ) ) );
		}
		fclose( $out );
		exit;
	}

	public static function h_service_save() {
		self::guard( 'zb_service_save', 'manage_options' );
		global $wpdb;
		$id   = (int) ( $_POST['id'] ?? 0 );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$slug = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
		$row  = array(
			'name'        => $name,
			'slug'        => $slug ? $slug : sanitize_title( $name ),
			'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			'duration'    => max( 5, (int) ( $_POST['duration'] ?? 30 ) ),
			'price'       => sanitize_text_field( wp_unslash( $_POST['price'] ?? '' ) ),
			'image_id'    => (int) ( $_POST['image_id'] ?? 0 ),
			'active'      => empty( $_POST['active'] ) ? 0 : 1,
			'sort'        => (int) ( $_POST['sort'] ?? 0 ),
		);
		if ( $id ) {
			$wpdb->update( ZB_DB::t( 'services' ), $row, array( 'id' => $id ) );
		} else {
			$wpdb->insert( ZB_DB::t( 'services' ), $row );
		}
		self::back( 'zivra-booking-services', array( 'zb_msg' => 'Service saved.' ) );
	}

	public static function h_service_delete() {
		self::guard( 'zb_service_delete', 'manage_options' );
		global $wpdb;
		$wpdb->delete( ZB_DB::t( 'services' ), array( 'id' => (int) ( $_GET['id'] ?? 0 ) ) );
		self::back( 'zivra-booking-services', array( 'zb_msg' => 'Service deleted.' ) );
	}

	public static function h_staff_save() {
		self::guard( 'zb_staff_save', 'manage_options' );
		global $wpdb;
		$id    = (int) ( $_POST['id'] ?? 0 );
		$hours = array();
		foreach ( (array) ( $_POST['h'] ?? array() ) as $d => $h ) {
			$hours[ (int) $d ] = array(
				'custom' => ! empty( $h['custom'] ),
				'closed' => ! empty( $h['closed'] ),
				'open'   => sanitize_text_field( $h['open'] ?? '' ),
				'close'  => sanitize_text_field( $h['close'] ?? '' ),
			);
		}
		$services = ! empty( $_POST['all_services'] ) ? 'all' : implode( ',', array_map( 'intval', (array) ( $_POST['services'] ?? array() ) ) );
		$row = array(
			'name'     => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'role'     => sanitize_text_field( wp_unslash( $_POST['role'] ?? '' ) ),
			'email'    => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'image_id' => (int) ( $_POST['image_id'] ?? 0 ),
			'services' => '' === $services ? 'all' : $services,
			'hours'    => wp_json_encode( $hours ),
			'days_off' => sanitize_textarea_field( wp_unslash( $_POST['days_off'] ?? '' ) ),
			'active'   => empty( $_POST['active'] ) ? 0 : 1,
			'sort'     => (int) ( $_POST['sort'] ?? 0 ),
		);
		if ( $id ) {
			$wpdb->update( ZB_DB::t( 'staff' ), $row, array( 'id' => $id ) );
		} else {
			$wpdb->insert( ZB_DB::t( 'staff' ), $row );
		}
		self::back( 'zivra-booking-staff', array( 'zb_msg' => 'Saved.' ) );
	}

	public static function h_staff_delete() {
		self::guard( 'zb_staff_delete', 'manage_options' );
		global $wpdb;
		$wpdb->delete( ZB_DB::t( 'staff' ), array( 'id' => (int) ( $_GET['id'] ?? 0 ) ) );
		self::back( 'zivra-booking-staff', array( 'zb_msg' => 'Deleted.' ) );
	}

	public static function h_settings_save() {
		self::guard( 'zb_settings_save', 'manage_options' );
		$tab = sanitize_key( $_POST['tab'] ?? 'general' );
		$in  = isset( $_POST['zb'] ) ? wp_unslash( (array) $_POST['zb'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$s   = ZB_Settings::all();

		$text   = array( 'clinic_name', 'clinic_phone', 'clinic_address', 'from_name', 'alert_email', 'mail_method', 'confirm_mode', 'show_staff_step', 'resend_key', 'smtp_host', 'smtp_user', 'smtp_secure' );
		$emails = array( 'clinic_email', 'from_email', 'reply_to' );
		$ints   = array( 'smtp_port', 'slot_step', 'buffer', 'min_notice_hours', 'max_days_ahead', 'cancel_cutoff_hours', 'reminder_hours', 'radius', 'manage_page_id', 'delete_after_months', 'rate_limit_per_hour' );
		$bools  = array( 'smtp_all', 'allow_manage', 'show_prices', 'any_staff_option', 'ask_new_patient', 'ask_patient_type', 'ask_notes', 'phone_required', 'reminders_on' );
		$areas  = array( 'holidays', 'patient_types', 'consent_text' );
		$colors = array( 'color_primary', 'color_accent', 'color_text' );

		// An empty password box means "keep the one you already have".
		if ( isset( $in['smtp_pass'] ) ) {
			$typed = trim( (string) $in['smtp_pass'] );
			if ( '' !== $typed ) {
				$s['smtp_pass'] = $typed;
			}
			unset( $in['smtp_pass'] );
		}

		foreach ( $in as $k => $v ) {
			if ( in_array( $k, $text, true ) ) {
				$s[ $k ] = sanitize_text_field( $v );
			} elseif ( in_array( $k, $emails, true ) ) {
				$s[ $k ] = sanitize_email( $v );
			} elseif ( in_array( $k, $ints, true ) ) {
				$s[ $k ] = max( 0, (int) $v );
			} elseif ( in_array( $k, $bools, true ) ) {
				$s[ $k ] = empty( $v ) ? 0 : 1;
			} elseif ( in_array( $k, $areas, true ) ) {
				$s[ $k ] = sanitize_textarea_field( $v );
			} elseif ( in_array( $k, $colors, true ) ) {
				$c       = sanitize_hex_color( $v );
				$s[ $k ] = $c ? $c : $s[ $k ];
			} elseif ( 'privacy_url' === $k ) {
				$s[ $k ] = esc_url_raw( $v );
			} elseif ( 'ref_prefix' === $k ) {
				$s[ $k ] = preg_replace( '/[^A-Za-z0-9-]/', '', $v );
			} elseif ( 'hours' === $k && is_array( $v ) ) {
				foreach ( $v as $d => $h ) {
					$d = (int) $d;
					if ( $d < 0 || $d > 6 ) {
						continue;
					}
					$s['hours'][ $d ] = array(
						'closed'      => ! empty( $h['closed'] ),
						'open'        => sanitize_text_field( $h['open'] ?? '' ),
						'close'       => sanitize_text_field( $h['close'] ?? '' ),
						'break_start' => sanitize_text_field( $h['break_start'] ?? '' ),
						'break_end'   => sanitize_text_field( $h['break_end'] ?? '' ),
					);
				}
			} elseif ( 'templates' === $k && is_array( $v ) ) {
				foreach ( $v as $tk => $t ) {
					if ( isset( $s['templates'][ $tk ] ) ) {
						$s['templates'][ $tk ] = array(
							'subject' => sanitize_text_field( $t['subject'] ?? '' ),
							'body'    => sanitize_textarea_field( $t['body'] ?? '' ),
						);
					}
				}
			}
		}
		$s['slot_step']      = max( 5, (int) $s['slot_step'] );
		$s['max_days_ahead'] = max( 1, (int) $s['max_days_ahead'] );
		update_option( 'zb_settings', $s );
		self::back( 'zivra-booking-settings', array( 'tab' => $tab, 'zb_msg' => 'Settings saved.' ) );
	}

	public static function h_test_email() {
		self::guard( 'zb_test_email', 'manage_options' );
		$to = sanitize_email( wp_unslash( $_POST['to'] ?? '' ) );
		$sv = ZB_DB::services();
		$st = ZB_DB::staff_list();
		$fake = (object) array(
			'id' => 0, 'ref' => ZB_Settings::get( 'ref_prefix' ) . '123456', 'mkey' => 'test', 'service_id' => $sv ? $sv[0]->id : 0, 'staff_id' => $st ? $st[0]->id : 0,
			'start_at' => ZB_Availability::now()->modify( '+1 day' )->format( 'Y-m-d 10:00:00' ), 'end_at' => ZB_Availability::now()->modify( '+1 day' )->format( 'Y-m-d 10:30:00' ),
			'status' => 'confirmed', 'name' => 'Sarah Test', 'email' => $to, 'phone' => '07700 900000', 'new_patient' => 1, 'patient_type' => '', 'notes' => '',
		);
		// Catch the reason the server gives, so the message says more than "it failed".
		$why = '';
		add_action( 'wp_mail_failed', function ( $err ) use ( &$why ) {
			$why = $err->get_error_message();
		} );
		$ok  = ZB_Emails::send_patient( $fake, 'confirmed' );
		$how = ZB_Settings::get( 'mail_method' );
		if ( $ok ) {
			$msg = 'Test email sent to ' . $to . ' using ' . ( 'smtp' === $how ? 'the practice mailbox' : ( 'resend' === $how ? 'Resend' : 'this server' ) ) . '. Check the inbox and the spam folder.';
		} else {
			$msg = 'The email could not be sent' . ( $why ? ': ' . $why : '. See "Recent email problems" below.' );
		}
		self::back( 'zivra-booking-settings', array( 'tab' => 'emails', 'zb_msg' => $msg, 'zb_err' => $ok ? null : 1 ) );
	}

	public static function h_run_cron() {
		self::guard( 'zb_run_cron', 'manage_options' );
		ZB_Cron::run();
		self::back( 'zivra-booking-settings', array( 'tab' => 'help', 'zb_msg' => 'Check done.' ) );
	}
}
