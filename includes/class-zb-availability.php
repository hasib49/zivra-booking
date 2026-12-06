<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out which start times are free. All times are in the site's timezone (Settings > General).
 */
class ZB_Availability {

	const ACTIVE_STATUSES = array( 'pending', 'confirmed' );

	public static function tz() {
		return wp_timezone();
	}

	public static function now() {
		return new DateTimeImmutable( 'now', self::tz() );
	}

	/** Working window for a staff member on a date, or null when closed. */
	public static function day_window( $staff, $date ) {
		$s   = ZB_Settings::all();
		$dt  = new DateTimeImmutable( $date . ' 00:00', self::tz() );
		$dow = (int) $dt->format( 'w' );

		if ( in_array( $date, ZB_Settings::holiday_dates(), true ) ) {
			return null;
		}
		if ( $staff && in_array( $date, ZB_Settings::holiday_dates( $staff->days_off ), true ) ) {
			return null;
		}

		$h = $s['hours'][ $dow ];
		if ( $staff && $staff->hours ) {
			$own = json_decode( $staff->hours, true );
			if ( is_array( $own ) && isset( $own[ $dow ] ) && ! empty( $own[ $dow ]['custom'] ) ) {
				$h = wp_parse_args( $own[ $dow ], $h );
			}
		}
		if ( ! empty( $h['closed'] ) || empty( $h['open'] ) || empty( $h['close'] ) ) {
			return null;
		}
		$open  = self::at( $date, $h['open'] );
		$close = self::at( $date, $h['close'] );
		if ( ! $open || ! $close || $close <= $open ) {
			return null;
		}
		$break = null;
		if ( ! empty( $h['break_start'] ) && ! empty( $h['break_end'] ) ) {
			$bs = self::at( $date, $h['break_start'] );
			$be = self::at( $date, $h['break_end'] );
			if ( $bs && $be && $be > $bs ) {
				$break = array( $bs, $be );
			}
		}
		return array( 'open' => $open, 'close' => $close, 'break' => $break );
	}

	public static function at( $date, $hm ) {
		if ( ! preg_match( '/^\d{1,2}:\d{2}$/', (string) $hm ) ) {
			return null;
		}
		try {
			return new DateTimeImmutable( $date . ' ' . $hm, self::tz() );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/** Busy intervals (DateTimeImmutable pairs) for a staff member on a date. */
	public static function busy( $staff_id, $date, $exclude_id = 0 ) {
		global $wpdb;
		$in   = "'" . implode( "','", self::ACTIVE_STATUSES ) . "'";
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT id, start_at, end_at FROM ' . ZB_DB::t( 'bookings' ) . " WHERE staff_id = %d AND status IN ($in) AND start_at < %s AND end_at > %s AND id <> %d",
			$staff_id,
			$date . ' 23:59:59',
			$date . ' 00:00:00',
			$exclude_id
		) );
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array( new DateTimeImmutable( $r->start_at, self::tz() ), new DateTimeImmutable( $r->end_at, self::tz() ) );
		}
		return $out;
	}

	/** Is the date inside the bookable range (not in the past, not too far ahead)? */
	public static function date_in_range( $date ) {
		$s     = ZB_Settings::all();
		$today = self::now()->setTime( 0, 0 );
		try {
			$d = new DateTimeImmutable( $date . ' 00:00', self::tz() );
		} catch ( Exception $e ) {
			return false;
		}
		if ( $d < $today ) {
			return false;
		}
		$max = $today->modify( '+' . max( 1, (int) $s['max_days_ahead'] ) . ' days' );
		return $d <= $max;
	}

	/**
	 * Every start time this staff member works, with a free/taken flag.
	 * Times outside the opening hours, inside a break, or too soon to book are left out.
	 * @return array "H:i" => bool is_free
	 */
	public static function scan( $staff, $service, $date, $exclude_id = 0 ) {
		if ( ! $staff || ! $service || ! self::date_in_range( $date ) ) {
			return array();
		}
		$win = self::day_window( $staff, $date );
		if ( ! $win ) {
			return array();
		}
		$s        = ZB_Settings::all();
		$step     = max( 5, (int) $s['slot_step'] );
		$buffer   = max( 0, (int) $s['buffer'] );
		$dur      = max( 5, (int) $service->duration );
		$earliest = self::now()->modify( '+' . max( 0, (int) $s['min_notice_hours'] ) . ' hours' );
		$busy     = self::busy( $staff->id, $date, $exclude_id );

		$out = array();
		for ( $t = $win['open']; $t < $win['close']; $t = $t->modify( "+$step minutes" ) ) {
			$end = $t->modify( "+$dur minutes" );
			if ( $end > $win['close'] || $t < $earliest ) {
				continue;
			}
			$end_b = $t->modify( '+' . ( $dur + $buffer ) . ' minutes' );
			if ( $win['break'] && $t < $win['break'][1] && $end_b > $win['break'][0] ) {
				continue; // lunch and the like: not a time the clinic ever offers, so do not show it.
			}
			$free = true;
			foreach ( $busy as $b ) {
				$b_end = $b[1]->modify( "+$buffer minutes" );
				if ( $t < $b_end && $end_b > $b[0] ) {
					$free = false;
					break;
				}
			}
			$out[ $t->format( 'H:i' ) ] = $free;
		}
		return $out;
	}

	/**
	 * Free start times for one staff member.
	 * @return string[] "H:i" times.
	 */
	public static function staff_slots( $staff, $service, $date, $exclude_id = 0 ) {
		return array_keys( array_filter( self::scan( $staff, $service, $date, $exclude_id ) ) );
	}

	/**
	 * Free times for a service, either for one staff member or for anyone who can do it.
	 *
	 * With $include_taken the list also holds times that are already booked, so the booking
	 * form can grey them out instead of hiding them.
	 *
	 * @return array[] list of ['time' => 'H:i', 'staff' => int[], 'free' => bool]
	 */
	public static function slots( $service_id, $staff_id, $date, $exclude_id = 0, $include_taken = false ) {
		$service = ZB_DB::service( $service_id );
		if ( ! $service || ! $service->active ) {
			return array();
		}
		$pool = $staff_id ? array_filter( array( ZB_DB::staff( $staff_id ) ) ) : ZB_DB::staff_for_service( $service_id );
		$map  = array();
		$all  = array();
		foreach ( $pool as $st ) {
			if ( ! $st->active ) {
				continue;
			}
			foreach ( self::scan( $st, $service, $date, $exclude_id ) as $time => $free ) {
				$all[ $time ] = true;
				if ( $free ) {
					$map[ $time ][] = (int) $st->id;
				}
			}
		}
		ksort( $all );
		$out = array();
		foreach ( array_keys( $all ) as $time ) {
			$free = isset( $map[ $time ] );
			if ( ! $free && ! $include_taken ) {
				continue;
			}
			$out[] = array(
				'time'  => $time,
				'staff' => $free ? $map[ $time ] : array(),
				'free'  => $free,
			);
		}
		return $out;
	}

	/** Next N bookable dates with a flag saying if any time is free. */
	public static function days( $service_id, $staff_id, $count = 21 ) {
		$s     = ZB_Settings::all();
		$count = min( $count, max( 1, (int) $s['max_days_ahead'] ) + 1 );
		$day   = self::now()->setTime( 0, 0 );
		$out   = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$date  = $day->modify( "+$i days" )->format( 'Y-m-d' );
			$out[] = array(
				'date' => $date,
				'free' => count( self::slots( $service_id, $staff_id, $date ) ) > 0,
			);
		}
		return $out;
	}
}
