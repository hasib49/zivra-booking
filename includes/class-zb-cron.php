<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reminder emails and old-data clean-up, every 10 minutes.
 * Tip: on live sites set a real server cron so it runs on time even when nobody visits.
 */
class ZB_Cron {

	const HOOK = 'zb_tick';

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'interval' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function interval( $s ) {
		$s['zb_10min'] = array( 'interval' => 600, 'display' => 'Every 10 minutes (Zivra Booking)' );
		return $s;
	}

	public static function schedule() {
		add_filter( 'cron_schedules', array( __CLASS__, 'interval' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'zb_10min', self::HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run() {
		self::reminders();
		self::cleanup();
		update_option( 'zb_last_cron', current_time( 'mysql' ), false );
	}

	public static function reminders() {
		global $wpdb;
		$s = ZB_Settings::all();
		if ( empty( $s['reminders_on'] ) ) {
			return 0;
		}
		$now   = ZB_Availability::now();
		$until = $now->modify( '+' . max( 1, (int) $s['reminder_hours'] ) . ' hours' );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . ZB_DB::t( 'bookings' ) . " WHERE status = 'confirmed' AND reminder_sent = 0 AND start_at > %s AND start_at <= %s LIMIT 50",
			$now->format( 'Y-m-d H:i:s' ),
			$until->format( 'Y-m-d H:i:s' )
		) );
		$sent = 0;
		foreach ( $rows as $b ) {
			// Mark first so a slow mail server can never cause two reminders.
			$wpdb->update( ZB_DB::t( 'bookings' ), array( 'reminder_sent' => 1 ), array( 'id' => $b->id ) );
			// Skip bookings made inside the reminder window: they just got a confirmation.
			$made = new DateTimeImmutable( $b->created_at, ZB_Availability::tz() );
			if ( $made > $now->modify( '-2 hours' ) ) {
				continue;
			}
			if ( ZB_Emails::send_patient( $b, 'reminder' ) ) {
				$sent++;
			}
		}
		return $sent;
	}

	/** Deletes old bookings when "Delete data after X months" is set (GDPR: don't keep data longer than needed). */
	public static function cleanup() {
		global $wpdb;
		$m = (int) ZB_Settings::get( 'delete_after_months' );
		if ( $m < 1 ) {
			return;
		}
		$before = ZB_Availability::now()->modify( "-$m months" )->format( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ZB_DB::t( 'bookings' ) . ' WHERE end_at < %s', $before ) );
	}
}
