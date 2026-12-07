<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emails to the patient and to the clinic. Sent with WordPress mail (wp_mail, works with any SMTP plugin)
 * or straight through the Resend API when a key is set.
 */
class ZB_Emails {

	/** Set true to skip sending (used for staff-added bookings without email). */
	public static $mute = false;

	/** True while this plugin is the one sending, so site-wide takeover can stay off. */
	public static $ours = false;

	public static function vars( $b, $event = '' ) {
		$s  = ZB_Settings::all();
		$sv = ZB_DB::service( $b->service_id );
		$st = ZB_DB::staff( $b->staff_id );
		$t  = ZB_Bookings::dt( $b );
		$first = trim( strtok( (string) $b->name, ' ' ) );
		return array(
			'{name}'           => $b->name,
			'{first_name}'     => $first ? $first : $b->name,
			'{email}'          => $b->email,
			'{phone}'          => $b->phone,
			'{service}'        => $sv ? $sv->name : '',
			'{staff}'          => $st ? $st->name : '',
			'{date}'           => wp_date( 'l j F Y', $t->getTimestamp(), ZB_Availability::tz() ),
			'{time}'           => $t->format( 'H:i' ),
			'{ref}'            => $b->ref,
			'{price}'          => $sv ? $sv->price : '',
			'{notes}'          => $b->notes ? $b->notes : '-',
			'{new_patient}'    => $b->new_patient ? 'Yes' : 'No',
			'{status}'         => $b->status,
			'{event}'          => $event,
			'{clinic_name}'    => $s['clinic_name'],
			'{clinic_phone}'   => $s['clinic_phone'],
			'{clinic_address}' => $s['clinic_address'],
		);
	}

	private static function details_html( $b, $s ) {
		$v    = self::vars( $b );
		$rows = array(
			'Treatment' => $v['{service}'],
			'Date'      => $v['{date}'],
			'Time'      => $v['{time}'],
		);
		if ( count( ZB_DB::staff_list() ) > 1 && $v['{staff}'] ) {
			$rows['With'] = $v['{staff}'];
		}
		if ( $s['clinic_address'] ) {
			$rows['Where'] = $s['clinic_address'];
		}
		$rows['Booking ref'] = $v['{ref}'];
		$h = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;background:#f6f6f4;border-radius:12px;margin:8px 0">';
		foreach ( $rows as $k => $val ) {
			$h .= '<tr><td style="padding:10px 16px;color:#6b7280;font-size:14px;width:120px;vertical-align:top">' . esc_html( $k ) . '</td><td style="padding:10px 16px;font-size:15px;font-weight:600;color:#111827">' . esc_html( $val ) . '</td></tr>';
		}
		return $h . '</table>';
	}

	private static function button( $url, $label, $s ) {
		return '<a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( $s['color_primary'] ) . ';color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:999px;margin:6px 6px 6px 0">' . esc_html( $label ) . '</a>';
	}

	/** Turn a plain template into a branded HTML email. */
	public static function render( $tpl, $b, $event = '', $for_patient = true ) {
		$s    = ZB_Settings::all();
		$vars = self::vars( $b, $event );
		$subject = strtr( $tpl['subject'], $vars );

		$body = esc_html( strtr( $tpl['body'], array_map( 'wp_strip_all_tags', $vars ) ) );
		$body = nl2br( $body );
		$manage = ZB_Settings::manage_url( $b->ref, $b->mkey );
		$extras = '';
		if ( $for_patient && in_array( $b->status, ZB_Availability::ACTIVE_STATUSES, true ) ) {
			$pd      = ZB_Bookings::public_data( $b );
			$extras .= '<p style="margin:16px 0 0;font-size:13px;color:#6b7280">Add it to your calendar: <a href="' . esc_url( $pd['gcal'] ) . '" style="color:' . esc_attr( $s['color_primary'] ) . '">Google</a> · <a href="' . esc_url( $pd['ics'] ) . '" style="color:' . esc_attr( $s['color_primary'] ) . '">Apple / Outlook</a></p>';
		}
		$body = str_replace(
			array( '{details}', '{manage_link}', '{admin_link}' ),
			array(
				self::details_html( $b, $s ),
				self::button( $manage, 'Manage my booking', $s ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=zivra-booking&view=' . (int) $b->id ) ) . '">' . esc_html( admin_url( 'admin.php?page=zivra-booking' ) ) . '</a>',
			),
			$body
		);
		$body = preg_replace( '#(<br\s*/?>\s*){3,}#', '<br><br>', $body );

		$html = '<!doctype html><html><body style="margin:0;background:#f3f4f6;padding:24px 12px;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2937">'
			. '<table role="presentation" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden">'
			. '<tr><td style="background:' . esc_attr( $s['color_primary'] ) . ';padding:22px 28px;color:#ffffff;font-size:20px;font-weight:800">' . esc_html( $s['clinic_name'] ) . '</td></tr>'
			. '<tr><td style="padding:28px;font-size:15.5px;line-height:1.6">' . $body . $extras . '</td></tr>'
			. '<tr><td style="padding:16px 28px;background:#fafafa;color:#9ca3af;font-size:12px">' . esc_html( $s['clinic_name'] . ( $s['clinic_phone'] ? ' · ' . $s['clinic_phone'] : '' ) ) . '</td></tr>'
			. '</table></body></html>';

		return array( $subject, $html );
	}

	public static function send_patient( $b, $type, $unused_key = '' ) {
		if ( ! $b || ! is_email( $b->email ) ) {
			return false;
		}
		$s = ZB_Settings::all();
		if ( empty( $s['templates'][ $type ] ) ) {
			return false;
		}
		list( $subject, $html ) = self::render( $s['templates'][ $type ], $b, '', true );
		return self::send( $b->email, $subject, $html, $s['clinic_email'] );
	}

	public static function send_alert( $b, $event, $old = null ) {
		$s  = ZB_Settings::all();
		$to = array_filter( array_map( 'trim', explode( ',', (string) $s['alert_email'] ) ), 'is_email' );
		$st = ZB_DB::staff( $b->staff_id );
		if ( $st && is_email( $st->email ) ) {
			$to[] = $st->email;
		}
		$to = array_unique( $to );
		if ( ! $to ) {
			return false;
		}
		if ( $old ) {
			$ot     = ZB_Bookings::dt( $old );
			$event .= ' (was ' . wp_date( 'D j M', $ot->getTimestamp(), ZB_Availability::tz() ) . ' ' . $ot->format( 'H:i' ) . ')';
		}
		list( $subject, $html ) = self::render( $s['templates']['alert'], $b, $event, false );
		return self::send( implode( ',', $to ), $subject, $html, $b->email );
	}

	/** The SMTP password, which a site can keep out of the database with a constant in wp-config.php. */
	public static function smtp_pass() {
		if ( defined( 'ZB_SMTP_PASS' ) && ZB_SMTP_PASS ) {
			return ZB_SMTP_PASS;
		}
		$s = ZB_Settings::all();
		return (string) $s['smtp_pass'];
	}

	public static function smtp_ready() {
		$s = ZB_Settings::all();
		return 'smtp' === $s['mail_method'] && $s['smtp_host'] && $s['smtp_user'] && self::smtp_pass();
	}

	/**
	 * Hand WordPress's mailer the practice's own mailbox, so the mail is signed by
	 * their domain instead of leaving the server unsigned and landing in spam.
	 */
	public static function init_smtp() {
		add_action( 'phpmailer_init', array( __CLASS__, 'configure_mailer' ) );
	}

	public static function configure_mailer( $mailer ) {
		$s = ZB_Settings::all();
		if ( ! self::smtp_ready() ) {
			return;
		}
		// Only take over the whole site's mail when the practice asked for that.
		if ( empty( $s['smtp_all'] ) && ! self::$ours ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host       = $s['smtp_host'];
		$mailer->Port       = (int) $s['smtp_port'];
		$mailer->SMTPAuth   = true;
		$mailer->Username   = $s['smtp_user'];
		$mailer->Password   = self::smtp_pass();
		$mailer->SMTPSecure = in_array( $s['smtp_secure'], array( 'ssl', 'tls' ), true ) ? $s['smtp_secure'] : '';
		$mailer->SMTPAutoTLS = 'none' !== $s['smtp_secure'];
		if ( is_email( $s['from_email'] ) ) {
			$mailer->setFrom( $s['from_email'], $s['from_name'], false );
		}
	}

	public static function send( $to, $subject, $html, $reply_to = '' ) {
		if ( self::$mute ) {
			return false;
		}
		$s    = ZB_Settings::all();
		$from = sprintf( '%s <%s>', $s['from_name'], $s['from_email'] );
		if ( ! $reply_to && is_email( $s['reply_to'] ) ) {
			$reply_to = $s['reply_to'];
		}

		if ( 'resend' === $s['mail_method'] && $s['resend_key'] ) {
			$payload = array(
				'from'    => $from,
				'to'      => array_map( 'trim', explode( ',', $to ) ),
				'subject' => $subject,
				'html'    => $html,
			);
			if ( is_email( $reply_to ) ) {
				$payload['reply_to'] = $reply_to;
			}
			$r = wp_remote_post( 'https://api.resend.com/emails', array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['resend_key'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			) );
			$ok = ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) < 300;
			if ( ! $ok ) {
				self::log( 'Resend failed: ' . ( is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_body( $r ) ) );
			}
			return $ok;
		}

		$headers = array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . $from );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		self::$ours = true;
		$ok         = wp_mail( $to, $subject, $html, $headers );
		self::$ours = false;
		if ( ! $ok ) {
			self::log( ( 'smtp' === $s['mail_method'] ? 'SMTP' : 'wp_mail' ) . ' failed for ' . $to );
		}
		return $ok;
	}

	private static function log( $msg ) {
		$log   = get_option( 'zb_mail_log', array() );
		$log[] = current_time( 'mysql' ) . ' ' . $msg;
		update_option( 'zb_mail_log', array_slice( $log, -20 ), false );
	}
}
