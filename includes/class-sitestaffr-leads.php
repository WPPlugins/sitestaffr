<?php
/**
 * Qualified Leads — server-side flagging, rotatable token, cycle query and CSV rows.
 * The token-authenticated leads page itself is SiteStaffr_Leads_Page.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
class SiteStaffr_Leads {

	/** Option holding the rotatable leads-page bearer token. */
	const TOKEN_OPTION = 'sitestaffr_leads_token';

	/**
	 * Option holding the leads cache generation. Bumping it invalidates every
	 * cached completed-cycle result at once (used when historical leads change:
	 * backfill re-run, or a conversation trashed/restored/purged).
	 */
	const CACHE_GEN_OPTION = 'sitestaffr_leads_cache_gen';

	/**
	 * Bar: name non-empty AND (phone non-empty OR valid email). Identical to the
	 * client-side `sitestaffr_qualified_lead` dataLayer event.
	 *
	 * ⚠️ **`$declared` is how a Guided Form gets counted at all.** Looking only for the literal
	 * keys `name`, `phone` and `email` scored a form collecting `work_email` and `mobile` as no
	 * lead. With the form's resolved descriptors (SiteStaffr_Buttons::collected_fields()) the bar
	 * is read off TYPES: any Name field satisfies the name half, any Phone or Email the contact
	 * half. Without them the literal keys apply, which is right for the standard flow.
	 */
	public static function is_qualified( $contact_fields, $declared = null ) {
		if ( ! is_array( $contact_fields ) ) {
			return false;
		}

		$value = function ( $key ) use ( $contact_fields ) {
			return isset( $contact_fields[ $key ] ) ? trim( (string) $contact_fields[ $key ] ) : '';
		};

		$name       = '';
		$has_phone  = false;
		$has_email  = false;

		if ( is_array( $declared ) && ! empty( $declared ) ) {
			$declares = array( 'name' => false, 'phone' => false, 'email' => false );

			foreach ( $declared as $field ) {
				if ( ! is_array( $field ) || empty( $field['key'] ) ) {
					continue;
				}

				$type = isset( $field['type'] ) ? $field['type'] : '';
				if ( isset( $declares[ $type ] ) ) {
					$declares[ $type ] = true;
				}

				$captured = $value( $field['key'] );
				if ( '' === $captured ) {
					continue;
				}

				if ( 'name' === $type && '' === $name ) {
					$name = $captured;
				} elseif ( 'phone' === $type ) {
					$has_phone = true;
				} elseif ( 'email' === $type && is_email( $captured ) ) {
					$has_email = true;
				}
			}

			// ⚠️ **Per half, fall back to the literal key only when the form declares no field of that
			// type at all.** Judging purely by type scored ZERO leads, silently, for a form whose name
			// question is a Custom text field. A form that DOES declare an Email field is still judged
			// on that field, not on an unrelated captured key called `email`.
			if ( '' === $name && ! $declares['name'] ) {
				$name = $value( 'name' );
			}
			if ( ! $has_phone && ! $declares['phone'] ) {
				$has_phone = ( '' !== $value( 'phone' ) );
			}
			if ( ! $has_email && ! $declares['email'] ) {
				$has_email = ( '' !== $value( 'email' ) && (bool) is_email( $value( 'email' ) ) );
			}
		} else {
			$name      = $value( 'name' );
			$has_phone = ( '' !== $value( 'phone' ) );
			$has_email = ( '' !== $value( 'email' ) && (bool) is_email( $value( 'email' ) ) );
		}

		if ( '' === $name ) {
			return false;
		}

		return $has_phone || $has_email;
	}

	/**
	 * Title-case an AI-captured name without mangling deliberate casing.
	 *
	 * Uppercases the first letter of each word segment (segments start at the
	 * beginning, after whitespace, a hyphen, an apostrophe, or a period) and
	 * collapses runs of whitespace. Never lowercases, so "McDonald", "MIKE",
	 * and "DeShawn" pass through untouched: "neal B." → "Neal B.".
	 */
	public static function normalize_name( $name ) {
		$collapsed = preg_replace( '/\s+/u', ' ', (string) $name );
		if ( null === $collapsed ) {
			return trim( (string) $name ); // Invalid UTF-8: keep as-entered.
		}
		$name = trim( $collapsed );
		if ( '' === $name ) {
			return '';
		}
		$to_upper = function_exists( 'mb_strtoupper' ) ? 'mb_strtoupper' : 'strtoupper';
		return preg_replace_callback(
			"/(^|[\\s\\-'’.])(\\p{Ll})/u",
			function ( $m ) use ( $to_upper ) {
				return $m[1] . $to_upper( $m[2] );
			},
			$name
		);
	}

	/**
	 * A visitor's email as it may go into a mailto: link, or '' when it must not (#553).
	 *
	 * is_email() accepts ? and = before the @, so `x?bcc=someone@mail.test` passes it, and a
	 * mailto: link reads that as to=x plus a hidden copy to someone@mail.test. Every mailto:
	 * built from lead data goes through this; show a refused address as plain text instead.
	 */
	public static function mailto_email( $email ) {
		$email = trim( (string) $email );
		// # is refused too: everything after it is dropped, so the link would go to someone else.
		return is_email( $email ) && ! preg_match( '/[?&=%#]/', $email ) ? $email : '';
	}

	/**
	 * Recap HTML with every <a> whose href is a mailto: that mailto_email() refuses reduced to a
	 * plain <a>, so the text stays and the link goes (#553).
	 *
	 * The AI writes recap contact rows as mailto: links, and wp_kses keeps a link's ?bcc= part.
	 * Run on the stored recap and again wherever a recap is printed as HTML (after wp_kses, which
	 * can turn an obfuscated scheme back into mailto:), because recaps stored before this check
	 * still carry the links. Only opening tags are read, attribute by attribute the way a
	 * browser reads them, so a fake href inside another value and unclosed or nested links are
	 * covered too.
	 */
	public static function unlink_unsafe_mailto( $html ) {
		$html = (string) $html;
		if ( false === stripos( $html, '<a' ) ) {
			return $html;
		}
		$out    = '';
		$pos    = 0;
		$len    = strlen( $html );
		$offset = 0;
		while ( preg_match( '@<a(?=[\s/>])@i', $html, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start  = $m[0][1];
			$i      = $start + 2;
			$unsafe = false;
			// One left-to-right pass over the attributes: no backtracking.
			while ( true ) {
				$i += strspn( $html, " \t\n\r\f/", $i );
				if ( $i >= $len || '>' === $html[ $i ] ) {
					break;
				}
				$name_len = max( 1, strcspn( $html, " \t\n\r\f/>=", $i ) );
				$name     = strtolower( substr( $html, $i, $name_len ) );
				$i       += $name_len;
				$i       += strspn( $html, " \t\n\r\f", $i );
				$value    = '';
				if ( $i < $len && '=' === $html[ $i ] ) {
					++$i;
					$i += strspn( $html, " \t\n\r\f", $i );
					$q  = $i < $len ? $html[ $i ] : '';
					if ( '"' === $q || "'" === $q ) {
						$close = strpos( $html, $q, $i + 1 );
						$close = false === $close ? $len : $close;
						$value = substr( $html, $i + 1, $close - $i - 1 );
						$i     = min( $len, $close + 1 );
					} else {
						$value_len = strcspn( $html, " \t\n\r\f>", $i );
						$value     = substr( $html, $i, $value_len );
						$i        += $value_len;
					}
				}
				if ( 'href' === $name && self::is_unsafe_mailto( $value ) ) {
					$unsafe = true;
				}
			}
			$end = min( $len, $i + 1 );
			if ( $unsafe ) {
				$out .= substr( $html, $pos, $start - $pos ) . '<a>';
				$pos  = $end;
			}
			$offset = max( $end, $start + 2 );
		}
		return $out . substr( $html, $pos );
	}

	/** True when an href, decoded the way a browser decodes it, is a mailto: mailto_email() refuses. */
	private static function is_unsafe_mailto( $href ) {
		// Numeric references without the ; a browser still reads, then every named one.
		$href = preg_replace( '/&#(x[0-9a-f]+|\d+);?/i', '&#$1;', (string) $href );
		$href = html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// A browser drops tabs and newlines anywhere in a URL and trims leading controls and spaces.
		$href = ltrim( str_replace( array( "\t", "\n", "\r" ), '', $href ), "\x00..\x20" );
		return 0 === stripos( $href, 'mailto:' ) && '' === self::mailto_email( substr( $href, 7 ) );
	}

	/**
	 * Canonicalize a captured phone number to XXX-XXX-XXXX when unambiguous.
	 *
	 * Ten digits (optionally behind a +1 / leading 1) format as XXX-XXX-XXXX;
	 * anything else — international numbers, extensions, short input — is
	 * returned as entered so no detail is lost to formatting.
	 */
	public static function normalize_phone( $phone ) {
		$phone  = trim( (string) $phone );
		$digits = preg_replace( '/\D+/', '', $phone );
		if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
			$digits = substr( $digits, 1 );
		}
		if ( 10 === strlen( $digits ) ) {
			return substr( $digits, 0, 3 ) . '-' . substr( $digits, 3, 3 ) . '-' . substr( $digits, 6 );
		}
		return $phone;
	}

	/**
	 * The resolved field descriptors a conversation's button collects, or null.
	 *
	 * Null rather than an empty array when the button declares nothing: the callers treat null as
	 * "use the standard name/phone/email keys", which is exactly right for the standard flow.
	 * $persona is the button key.
	 */
	private static function declared_fields_for_persona( $persona ) {
		$persona = sanitize_key( (string) $persona );

		if ( '' === $persona || ! class_exists( 'SiteStaffr_Buttons' ) ) {
			return null;
		}

		$button = SiteStaffr_Buttons::resolve( $persona );
		if ( ! is_array( $button ) ) {
			return null;
		}

		$fields = SiteStaffr_Buttons::collected_fields( $button );

		return empty( $fields ) ? null : $fields;
	}

	/**
	 * Does this conversation qualify, judged against the form its button actually used?
	 *
	 * For any caller that holds a call id but not the button. Costs one indexed lookup, the price
	 * of not scoring a Guided Form's lead by literal field name.
	 */
	public static function qualifies_for_call( $call_id, $contact_fields ) {
		global $wpdb;

		$call_id = absint( $call_id );
		if ( ! $call_id ) {
			return false;
		}

		$persona = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT persona FROM %i WHERE id = %d',
				$wpdb->prefix . 'phoneease_calls',
				$call_id
			)
		);

		return self::is_qualified( $contact_fields, self::declared_fields_for_persona( (string) $persona ) );
	}

	/**
	 * The captured value of the first declared field of a given TYPE.
	 *
	 * ⚠️ The point of this helper is that the caller never spells a field name. `lead_email`
	 * should be filled by whichever field IS the email — `email`, `work_email`, `contacto` —
	 * and the type is the only thing that knows which. With no descriptors it falls back to the
	 * literal key, preserving the standard flow byte for byte. Returns the trimmed value, or ''.
	 */
	private static function value_of_type( $contact_fields, $declared, $type ) {
		if ( ! is_array( $contact_fields ) ) {
			return '';
		}

		$declares_this_type = false;

		if ( is_array( $declared ) && ! empty( $declared ) ) {
			foreach ( $declared as $field ) {
				if ( ! is_array( $field ) || empty( $field['key'] ) ) {
					continue;
				}
				if ( ! isset( $field['type'] ) || $field['type'] !== $type ) {
					continue;
				}

				$declares_this_type = true;

				$value = isset( $contact_fields[ $field['key'] ] )
					? trim( (string) $contact_fields[ $field['key'] ] )
					: '';

				if ( '' !== $value ) {
					return $value;
				}
			}
		}

		// Declared but not captured: the column stays empty. Not declared at all: the literal key
		// is still the best guess, which keeps `lead_email` from going blank on a form whose email
		// question is a Custom text field. Mirrors is_qualified()'s per-half fallback.
		if ( $declares_this_type ) {
			return '';
		}

		return isset( $contact_fields[ $type ] ) ? trim( (string) $contact_fields[ $type ] ) : '';
	}

	/**
	 * Flag a completed conversation as a qualified lead when it meets the bar.
	 *
	 * Hooked to `sitestaffr_call_completed`. Excludes test
	 * conversations. Stores the authoritative function-call contact fields so the
	 * leads list and CSV never re-parse the AI narrative. $status is unused (hook signature).
	 */
	public static function maybe_flag_qualified_lead( $call_id, $status = '', $contact_fields = array() ) {
		$call_id = absint( $call_id );
		if ( ! $call_id ) {
			return;
		}

		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		// ⚠️ The row is read BEFORE the qualification check: the conversation's button says which
		// captured field is the name and which the email. Qualifying first meant qualifying by
		// literal key, and Guided Form leads were scored as no lead at all.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT persona, is_test_call, ai_summary FROM %i WHERE id = %d',
				$calls_table,
				$call_id
			)
		);
		if ( ! $row || (int) $row->is_test_call === 1 ) {
			return;
		}

		// ⚠️ A phone the transcript recovery filled in lives only in the recap step's copy of the
		// fields; without this the row kept an empty phone while the recap and email showed it (#704).
		if ( class_exists( 'SiteStaffr_AI_Summary_Generator' ) ) {
			$contact_fields = SiteStaffr_AI_Summary_Generator::recovered_contact_fields( $call_id, $contact_fields );
		}

		$declared = self::declared_fields_for_persona( isset( $row->persona ) ? $row->persona : '' );

		if ( ! self::is_qualified( $contact_fields, $declared ) ) {
			SiteStaffr_Logger::legacy( sprintf(
				'SiteStaffr Leads: call %d not qualified (name=%s phone=%s email=%s)',
				$call_id,
				'' !== self::value_of_type( $contact_fields, $declared, 'name' ) ? 'yes' : 'no',
				'' !== self::value_of_type( $contact_fields, $declared, 'phone' ) ? 'yes' : 'no',
				'' !== self::value_of_type( $contact_fields, $declared, 'email' ) ? 'yes' : 'no'
			) );
			self::store_contact_only( $call_id, $contact_fields, $declared );
			return;
		}

		// The three `lead_*` columns are typed, not named: whichever declared field IS the email
		// fills lead_email, whatever the owner called it.
		$email = strtolower( self::value_of_type( $contact_fields, $declared, 'email' ) );
		if ( '' !== $email && ! is_email( $email ) ) {
			$email = '';
		}
		$phone    = self::normalize_phone( self::value_of_type( $contact_fields, $declared, 'phone' ) );
		$name     = self::normalize_name( self::value_of_type( $contact_fields, $declared, 'name' ) );
		// "What they wanted": captured reason, else the recap's intent line.
		$interest = self::derive_interest(
			isset( $contact_fields['reason'] ) ? $contact_fields['reason'] : '',
			isset( $row->ai_summary ) ? $row->ai_summary : ''
		);

		$updated = $wpdb->update(
			$calls_table,
			array(
				'is_qualified_lead' => 1,
				'lead_name'         => sanitize_text_field( $name ),
				'lead_phone'        => substr( sanitize_text_field( $phone ), 0, 64 ),
				'lead_email'        => substr( sanitize_email( $email ), 0, 191 ),
				'lead_interest'     => sanitize_text_field( $interest ),
			),
			array( 'id' => $call_id ),
			array( '%d', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Leads: Failed to flag qualified lead for call ' . $call_id . ' - ' . $wpdb->last_error );
		}
	}

	/**
	 * Keep a captured way to reach the visitor on a conversation that is NOT a qualified lead (#704).
	 *
	 * A visitor who asks for a callback and gives a number but no name is not a lead by the bar in
	 * is_qualified(), and that bar is unchanged: `is_qualified_lead` is never touched here. But the
	 * number must still show on the conversation (contact card, Waiting) and in the follow-up lists
	 * that key off `lead_phone` / `lead_email`. Writes only what was captured, so it never blanks a
	 * value already stored (a resumed save can arrive with fewer fields), and a phone needs at least
	 * seven digits, an email must be valid.
	 */
	private static function store_contact_only( $call_id, $contact_fields, $declared ) {
		global $wpdb;

		$email = strtolower( self::value_of_type( $contact_fields, $declared, 'email' ) );
		if ( '' !== $email && ! is_email( $email ) ) {
			$email = '';
		}
		$phone = self::normalize_phone( self::value_of_type( $contact_fields, $declared, 'phone' ) );
		if ( strlen( preg_replace( '/\D+/', '', $phone ) ) < 7 ) {
			$phone = '';
		}

		$data    = array();
		$formats = array();
		if ( '' !== $phone ) {
			$data['lead_phone'] = substr( sanitize_text_field( $phone ), 0, 64 );
			$formats[]          = '%s';
		}
		if ( '' !== $email ) {
			$data['lead_email'] = substr( sanitize_email( $email ), 0, 191 );
			$formats[]          = '%s';
		}
		if ( empty( $data ) ) {
			return;
		}

		$updated = $wpdb->update( $wpdb->prefix . 'phoneease_calls', $data, array( 'id' => $call_id ), $formats, array( '%d' ) );
		if ( false === $updated ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Leads: Failed to store contact for call ' . $call_id . ' - ' . $wpdb->last_error );
		}
	}

	/** @var string|null This request's copy of the token; null until first read. */
	private static $token = null;

	/**
	 * The token as stored, read from the options table past the object cache: after a reset
	 * (plugin #588) a persistent cache refilled by a request that raced it could otherwise keep
	 * the old link working, or keep lead emails carrying it (security review 2026-11-10, finding 2).
	 *
	 * Read once per request: a request that checked one link keeps printing that link, never a
	 * newer one a reset in another request made meanwhile (second review, low 1). The reset in this
	 * request updates the copy with remember_token().
	 */
	public static function stored_token() {
		if ( null === self::$token ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached; see above.
			$value       = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::TOKEN_OPTION ) );
			self::$token = is_string( $value ) ? (string) maybe_unserialize( $value ) : '';
		}
		return self::$token;
	}

	/**
	 * The token this request now holds: SiteStaffr_App_Reset wrote it. Null forgets the copy, so
	 * the next read goes to the table (a new request, in tests).
	 *
	 * @param string|null $token New token.
	 */
	public static function remember_token( $token ) {
		self::$token = null === $token ? null : (string) $token;
	}

	/** The leads-page bearer token (64-char hex), generated on first use. */
	public static function get_or_create_token() {
		$token = self::stored_token();
		if ( empty( $token ) ) {
			$token = bin2hex( random_bytes( 32 ) );
			update_option( self::TOKEN_OPTION, $token, false );
			self::$token = $token;
		}
		return $token;
	}

	/** Timing-safe check of a supplied leads token. */
	public static function verify_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return false;
		}
		$stored = self::stored_token();
		if ( '' === $stored ) {
			return false;
		}
		return hash_equals( $stored, $token );
	}

	/** Rotate the leads token, invalidating every link already sent. */
	public static function reset_token() {
		$token = bin2hex( random_bytes( 32 ) );
		update_option( self::TOKEN_OPTION, $token, false );
		self::$token = $token;
		return $token;
	}

	public static function get_page_url() {
		return add_query_arg(
			array(
				'sitestaffr_leads' => 1,
				'token'            => self::get_or_create_token(),
			),
			home_url( '/' )
		);
	}

	/**
	 * One conversation inside the SiteStaffr App, for lead emails (P9, plugin #688): the link alone
	 * shows the locked page, and the conversation opens once this phone is unlocked. Never a signed
	 * transcript link that shows it to whoever holds the email.
	 *
	 * @param int $conversation_id Call row id.
	 * @return string
	 */
	public static function get_conversation_url( $conversation_id ) {
		return add_query_arg(
			array(
				'tab'  => 'leads',
				'view' => 'all',
				'lead' => absint( $conversation_id ),
			),
			self::get_page_url()
		);
	}

	/**
	 * The SiteStaffr App link opened on one tab (plugin #653). The link alone shows only the locked
	 * page; the tab is kept so the app opens there once it is unlocked.
	 *
	 * @param string $tab home, leads, agent, account or emails; anything else is dropped.
	 * @return string
	 */
	public static function get_app_url( $tab = '' ) {
		$url = self::get_page_url();
		return in_array( $tab, SiteStaffr_App::TABS, true ) ? add_query_arg( 'tab', $tab, $url ) : $url;
	}

	/**
	 * The leads page opened on the person a conversation belongs to (the lead email's
	 * "Open in SiteStaffr"). Same token as the page; `lead` only picks who shows first.
	 */
	public static function get_lead_url( $call_id ) {
		return add_query_arg( 'lead', absint( $call_id ), self::get_page_url() );
	}

	public static function get_csv_url() {
		return add_query_arg(
			array(
				'view'   => 'table',
				'format' => 'csv',
			),
			self::get_page_url()
		);
	}

	/**
	 * All qualified leads, newest first. All-time, so the list is never empty just because the
	 * billing cycle rolled over.
	 */
	public static function get_all_leads() {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, started_at, lead_name, lead_phone, lead_email, lead_interest, handled_at
				 FROM %i
				 WHERE is_qualified_lead = 1
				   AND is_test_call = 0
				   AND deleted_at IS NULL
				 ORDER BY created_at DESC",
				$calls_table
			)
		);
	}

	/**
	 * The [start, end) window and display label for the billing cycle `$offset` cycles before
	 * the current one (0 = current).
	 *
	 * ⚠️ The window is the Usage page's (SiteStaffr_Usage_Cycle::get_window()), edges and all, so the
	 * two pages count the same cycle. The *_dt edges are on the site's clock, the clock created_at is
	 * written on (#660); they used to go out as UTC strings, so a lead written just after midnight on
	 * the 1st counted in the month before on a site west of UTC.
	 */
	public static function get_cycle_window( $offset = 0 ) {
		$window = SiteStaffr_Usage_Cycle::get_window( $offset );
		// End is exclusive; show through the prior day, in the Usage page's display zone.
		$display_end = ( new DateTimeImmutable( '@' . $window['end_ts'] ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->modify( '-1 day' );

		return array(
			'start_ts' => $window['start_ts'],
			'end_ts'   => $window['end_ts'],
			'start_dt' => $window['start_dt'],
			'end_dt'   => $window['end_dt'],
			'label'    => wp_date( 'M j', $window['start_ts'], new DateTimeZone( 'America/New_York' ) ) . ' – ' . $display_end->format( 'M j, Y' ),
		);
	}

	/** Qualified leads created within [start_dt, end_dt), newest first. */
	public static function get_leads_between( $start_dt, $end_dt ) {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, started_at, lead_name, lead_phone, lead_email, lead_interest, handled_at
				 FROM %i
				 WHERE is_qualified_lead = 1
				   AND is_test_call = 0
				   AND deleted_at IS NULL
				   AND created_at >= %s
				   AND created_at < %s
				 ORDER BY created_at DESC",
				$calls_table,
				$start_dt,
				$end_dt
			)
		);
	}

	/**
	 * Whether a call row counts as a captured lead (the single PHP-side definition).
	 *
	 * ⚠️ Do not exclude `onboarding` here. It is an ordinary button key any owner can choose, and
	 * excluding it hid their signup conversations from the dashboard (Mario, 2026-08-27). Keeping
	 * our own signups out of our numbers would be a per-button flag, not a magic key.
	 */
	public static function is_captured( $call ) {
		return ! empty( $call->is_qualified_lead );
	}

	/**
	 * Whether a lead row has been deliberately marked handled/followed-up.
	 *
	 * `handled_at` is a nullable datetime — non-empty (and not the zero date)
	 * means someone tapped "Mark handled". Distinct from `is_read` ("viewed").
	 */
	public static function is_handled( $lead ) {
		if ( ! isset( $lead->handled_at ) ) {
			return false;
		}
		$handled_at = trim( (string) $lead->handled_at );
		return '' !== $handled_at && '0000-00-00 00:00:00' !== $handled_at;
	}

	/** Count qualified leads created within [start_dt, end_dt). */
	public static function get_lead_count_between( $start_dt, $end_dt ) {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				 WHERE is_qualified_lead = 1
				   AND is_test_call = 0
				   AND deleted_at IS NULL
				   AND created_at >= %s
				   AND created_at < %s",
				$calls_table,
				$start_dt,
				$end_dt
			)
		);
	}

	/**
	 * Earliest qualified-lead timestamp (Unix), or 0 if none. Used to decide
	 * whether an older billing cycle exists to navigate to.
	 */
	public static function get_earliest_lead_ts() {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		$dt = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(created_at) FROM %i
				 WHERE is_qualified_lead = 1
				   AND is_test_call = 0
				   AND deleted_at IS NULL",
				$calls_table
			)
		);
		$ts = $dt ? strtotime( $dt ) : false;
		return $ts ? (int) $ts : 0;
	}

	public static function get_cache_generation() {
		return (int) get_option( self::CACHE_GEN_OPTION, 0 );
	}

	/**
	 * Invalidate all cached completed-cycle results. Cheap (one option write);
	 * caches simply miss and rebuild on next view.
	 */
	public static function bump_cache_generation() {
		update_option( self::CACHE_GEN_OPTION, self::get_cache_generation() + 1, false );
	}

	/**
	 * Set (or clear) the deliberate "followed up / handled" flag on a lead.
	 *
	 * The single writer for `handled_at`, shared by the public leads sheet
	 * (token-authed) and the wp-admin "Followed up" control. Deliberately
	 * distinct from `is_read` ("viewed") — opening a transcript never marks a
	 * lead handled. The UPDATE is scoped to the Waiting rule (a phone, an email or a
	 * qualified lead; never a test or trashed row), the same set the leads page
	 * lists, so a leaked token can never flip an ordinary conversation.
	 *
	 * Returns false only on a DB error; a no-op on a non-lead id or an already-current state
	 * counts as success.
	 */
	public static function set_handled( $call_id, $handled ) {
		$call_id = absint( $call_id );
		if ( ! $call_id ) {
			return false;
		}

		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		// The leads page lists everyone the Dashboard counts as waiting (plugin #445), not
		// only qualified leads, so its Mark followed up must reach the same rows.
		$scope = 'id = %d
			AND (is_test_call = 0 OR is_test_call IS NULL)
			AND deleted_at IS NULL
			AND ' . SiteStaffr_Call_Manager::waiting_contact_where_fragment();

		if ( $handled ) {
			$result = $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET handled_at = %s WHERE {$scope}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $scope is a constant fragment; values are placeholder-bound.
					$calls_table,
					gmdate( 'Y-m-d H:i:s' ),
					$call_id
				)
			);
		} else {
			$result = $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET handled_at = NULL WHERE {$scope}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $scope is a constant fragment; value is placeholder-bound.
					$calls_table,
					$call_id
				)
			);
		}

		if ( false === $result ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Leads: Failed to set handled_at for call ' . $call_id . ' - ' . $wpdb->last_error );
			return false;
		}

		// Nothing in scope matched (an ordinary, test or trashed conversation): leave it
		// exactly as it was, read state included.
		if ( 0 === (int) $result ) {
			return true;
		}

		// Following up implies you've seen it: marking handled also marks the
		// conversation read (clears the wp-admin "unread" badge). Undo doesn't
		// un-read. (Mario, 2026-07-20.)
		if ( $handled && class_exists( 'SiteStaffr_Call_Manager' ) ) {
			SiteStaffr_Call_Manager::mark_as_read( array( $call_id ) );
		}

		// Past-cycle results are cached; a toggle on a past lead must invalidate them.
		self::bump_cache_generation();
		return true;
	}

	/**
	 * Fetch a billing cycle's leads, caching completed (past) cycles since their
	 * data never changes again. The current cycle (offset 0) is always live.
	 */
	public static function get_cycle_leads_cached( $window, $offset ) {
		if ( (int) $offset <= 0 ) {
			// Current cycle — still accruing leads, always query live.
			return self::get_leads_between( $window['start_dt'], $window['end_dt'] );
		}

		$key    = 'ststf_leads_g' . self::get_cache_generation() . '_' . md5( $window['start_dt'] . '|' . $window['end_dt'] );
		$cached = get_transient( $key );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$leads = self::get_leads_between( $window['start_dt'], $window['end_dt'] );
		set_transient( $key, $leads, MONTH_IN_SECONDS );
		return $leads;
	}

	/**
	 * The "what they wanted" string, shown in FULL (no truncation/ellipsis).
	 *
	 * The reason is AI-generated: during the conversation the agent captures a
	 * deliberately short, concrete `reason` field (see the middleware
	 * contact-collection prompt), so the captured value is already concise and is
	 * returned verbatim. For older conversations that predate the reason field we
	 * fall back to the recap's opening narrative sentence (a complete thought).
	 * Stored once at flag/backfill time — never parsed on render.
	 */
	public static function derive_interest( $reason, $ai_summary = '' ) {
		$reason = trim( (string) $reason );
		if ( '' !== $reason ) {
			return $reason;
		}
		if ( '' === (string) $ai_summary ) {
			return '';
		}

		// ⚠️ A disputed-contact notice is prose for a HUMAN, prepended to the recap. Read as data it
		// becomes the lead's interest ("Please check the email address before replying.") in the
		// leads viewer, the CSV and Salesforce. Strip it before parsing.
		$text = self::without_dispute_notice( $ai_summary );
		$text = stripslashes( $text );
		// ⚠️ Cell boundaries must become a separator BEFORE tags are stripped. The recap is a table,
		// and without `</td>` here a Name / value row became one word ("NameJane Doe") that no
		// label test recognized, so it showed as the visitor's interest (2026-08-30).
		$text = preg_replace( '/<\s*\/\s*(td|th)\s*>/i', "\t", $text );
		$text = preg_replace( '/<\s*(br|\/li|\/p|\/tr|\/h[1-6])\s*\/?>/i', "\n", $text );
		$text = wp_strip_all_tags( $text );

		foreach ( preg_split( '/\n/', $text ) as $line ) {
			$line = trim( preg_replace( '/[ \t]*\t[ \t]*/', "\t", $line ) );
			$line = trim( preg_replace( '/[^\S\t]+/', ' ', $line ) );
			if ( '' === $line ) {
				continue;
			}
			// A label/value row carries no narrative intent, whatever the label. Testing the SHAPE is
			// deliberate: a button declaring its own fields emits labels ("Business website address")
			// that no list of known labels would contain.
			if ( false !== strpos( $line, "\t" ) ) {
				continue;
			}
			// Skip pure label lines — we want the narrative intent line.
			if ( preg_match( '/^(Name|Phone|Email|Reason(?:\s+for\s+call)?|Suggested\s+follow[- ]?up)\s*:/i', $line ) ) {
				continue;
			}
			// Return the first complete sentence, else the whole line. No truncation.
			if ( preg_match( '/^(.*?[.!?])(?:\s|$)/u', $line, $m ) && str_word_count( $m[1] ) >= 3 ) {
				return trim( $m[1] );
			}
			return $line;
		}
		return '';
	}

	/**
	 * A recap with any disputed-contact notice removed.
	 *
	 * Wrapped rather than called directly so this file keeps working when the summary generator is
	 * not loaded — the lead backfill runs from contexts that do not pull in the whole plugin, and a
	 * missing class must not be the reason a backfill fatals.
	 */
	private static function without_dispute_notice( $summary_html ) {
		if ( method_exists( 'SiteStaffr_AI_Summary_Generator', 'strip_disputed_contact_notice' ) ) {
			return SiteStaffr_AI_Summary_Generator::strip_disputed_contact_notice( $summary_html );
		}
		return (string) $summary_html;
	}

	/** Guard a CSV cell against spreadsheet formula injection. */
	public static function csv_safe_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/** A call's date in Eastern Time, for display and the CSV. */
	public static function format_lead_date( $lead ) {
		$timestamp = 0;
		if ( ! empty( $lead->started_at ) && (int) $lead->started_at > 0 ) {
			$timestamp = (int) $lead->started_at;
			if ( $timestamp > 9999999999 ) {
				$timestamp = (int) floor( $timestamp / 1000 );
			}
		}
		try {
			if ( $timestamp > 0 ) {
				$date = new DateTime( '@' . $timestamp );
			} elseif ( ! empty( $lead->created_at ) ) {
				$date = new DateTime( $lead->created_at, new DateTimeZone( 'UTC' ) );
			} else {
				return '';
			}
			$date->setTimezone( new DateTimeZone( 'America/New_York' ) );
			return $date->format( 'F j, Y g:i A T' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * CSV rows: a header, then one row per lead. The link opens the conversation in the App, behind
	 * the pass, never a signed transcript link that works for whoever holds the file (#755).
	 */
	public static function build_csv_rows( $leads ) {
		$rows   = array();
		$rows[] = array( 'Date', 'Name', 'Phone', 'Email', 'Interest', 'Handled', 'Transcript URL' );
		foreach ( (array) $leads as $lead ) {
			$transcript_url = self::get_conversation_url( (int) $lead->id );
			$rows[] = array(
				self::csv_safe_cell( self::format_lead_date( $lead ) ),
				self::csv_safe_cell( (string) $lead->lead_name ),
				self::csv_safe_cell( (string) $lead->lead_phone ),
				self::csv_safe_cell( (string) $lead->lead_email ),
				self::csv_safe_cell( (string) $lead->lead_interest ),
				self::csv_safe_cell( self::is_handled( $lead ) ? 'Yes' : 'No' ),
				self::csv_safe_cell( $transcript_url ),
			);
		}
		return $rows;
	}

	/**
	 * WordPress option storing the completed backfill version. Bumping
	 * BACKFILL_VERSION re-runs the backfill once on the next load (e.g. after
	 * fixing the cycle window or the recap parser).
	 */
	const BACKFILL_OPTION = 'sitestaffr_leads_backfill_done';

	/** Bump to re-run the backfill once. v9 normalized stored lead names and phones. */
	const BACKFILL_VERSION = 9;

	/**
	 * Best-effort extraction of name/phone/email/reason from a stored AI recap.
	 *
	 * Mirrors the label parsing in the transcript viewer. Only used by the
	 * one-time backfill — forward-looking flagging uses authoritative
	 * function-call fields.
	 */
	public static function parse_contact_from_summary( $summary_html ) {
		$data = array( 'name' => '', 'phone' => '', 'email' => '', 'reason' => '' );
		if ( empty( $summary_html ) ) {
			return $data;
		}

		// Block separators become newlines BEFORE tags are stripped, so adjacent <li> items don't
		// run together and "<li><strong>Name:</strong> Jane</li>" becomes "Name: Jane".
		// The dispute notice goes first (see derive_interest), or the name fallback reads
		// lead_name "Please" off it.
		$text = self::without_dispute_notice( $summary_html );
		$text = stripslashes( $text );
		$text = preg_replace( '/<\s*(br|\/li|\/p|\/tr|\/h[1-6])\s*\/?>/i', "\n", $text );
		$text = wp_strip_all_tags( $text );

		// Labeled fields first (recaps are generated with these labels).
		if ( preg_match( '/Name:\s*([^\n]+)/i', $text, $m ) ) {
			$data['name'] = trim( $m[1] );
		}
		if ( preg_match( '/Phone:\s*([^\n]+)/i', $text, $m ) ) {
			$data['phone'] = trim( $m[1] );
		}
		if ( preg_match( '/Email:\s*([^\n]+)/i', $text, $m ) ) {
			$data['email'] = trim( $m[1] );
		}
		if ( preg_match( '/Reason(?:\s+for\s+call)?:\s*([^\n]+)/i', $text, $m ) ) {
			$data['reason'] = trim( $m[1] );
		}

		// Fallbacks for recaps that state contact details in prose rather than
		// under explicit labels. Email patterns are unambiguous; phone stays
		// label-only to avoid mistaking dates/IDs in the recap for a number.
		if ( '' === $data['email'] && preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m ) ) {
			$data['email'] = $m[0];
		}
		if ( '' === $data['name'] ) {
			$first_line = '';
			foreach ( preg_split( '/\n/', $text ) as $line ) {
				$line = trim( $line );
				if ( '' !== $line ) {
					$first_line = $line;
					break;
				}
			}
			// A leading 1–3 word proper noun ("Jane Doe called about…"), skipping
			// generic openers like "Visitor"/"Caller".
			if ( '' !== $first_line && preg_match( "/^([A-Z][a-z'\\-]+(?:\\s+[A-Z][a-z'\\-]+){0,2})\\b/", $first_line, $m ) ) {
				if ( ! preg_match( '/^(Visitor|Caller|The|A|An|Customer|Client|Unknown|Someone|User|They|He|She|It)$/i', $m[1] ) ) {
					$data['name'] = $m[1];
				}
			}
		}

		// Reduce a labeled email line to just the address token.
		if ( '' !== $data['email'] && preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $data['email'], $m ) ) {
			$data['email'] = $m[0];
		}

		return $data;
	}

	/**
	 * Diagnostic counts for why the leads list may be empty. Returns ONLY
	 * aggregate counts — never any contact value — so it is safe to surface on
	 * the (token-authenticated) leads page via ?diag=1. Helps pinpoint whether
	 * the gap is recap format (no name/contact detected) vs. a stale flag.
	 */
	public static function scan_counts() {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ai_summary, is_qualified_lead FROM %i
				 WHERE is_test_call = 0
				   AND deleted_at IS NULL
				   AND ai_summary IS NOT NULL AND ai_summary != ''",
				$calls_table
			)
		);

		$c = array(
			'scanned'   => 0,
			'has_name'  => 0,
			'has_email' => 0,
			'has_phone' => 0,
			'qualifies' => 0,
			'flagged'   => 0,
			'version'   => defined( 'SITESTAFFR_VERSION' ) ? SITESTAFFR_VERSION : '',
		);

		foreach ( (array) $rows as $row ) {
			++$c['scanned'];
			if ( (int) $row->is_qualified_lead === 1 ) {
				++$c['flagged'];
			}
			$f = self::parse_contact_from_summary( $row->ai_summary );
			if ( '' !== $f['name'] ) {
				++$c['has_name'];
			}
			if ( '' !== $f['email'] && is_email( $f['email'] ) ) {
				++$c['has_email'];
			}
			if ( '' !== $f['phone'] ) {
				++$c['has_phone'];
			}
			if ( self::is_qualified( $f ) ) {
				++$c['qualifies'];
			}
		}

		return $c;
	}

	/**
	 * One-time backfill: flag qualified leads among existing conversations that
	 * predate the flag, parsing their stored recaps. All-time (not cycle-scoped),
	 * so the full lead history is available. Runs once per BACKFILL_VERSION. Returns how many
	 * conversations were newly flagged.
	 */
	public static function backfill_existing() {
		if ( (int) get_option( self::BACKFILL_OPTION, 0 ) >= self::BACKFILL_VERSION ) {
			return 0;
		}
		update_option( self::BACKFILL_OPTION, self::BACKFILL_VERSION, false );

		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, ai_summary FROM %i
				 WHERE is_qualified_lead = 0
				   AND is_test_call = 0
				   AND deleted_at IS NULL
				   AND ai_summary IS NOT NULL AND ai_summary != ''",
				$calls_table
			)
		);

		$flagged = 0;
		foreach ( (array) $rows as $row ) {
			$fields = self::parse_contact_from_summary( $row->ai_summary );
			if ( ! self::is_qualified( $fields ) ) {
				continue;
			}
			$email    = is_email( $fields['email'] ) ? strtolower( $fields['email'] ) : '';
			$interest = self::derive_interest( $fields['reason'], $row->ai_summary );
			$wpdb->update(
				$calls_table,
				array(
					'is_qualified_lead' => 1,
					'lead_name'         => substr( sanitize_text_field( self::normalize_name( $fields['name'] ) ), 0, 191 ),
					'lead_phone'        => substr( sanitize_text_field( self::normalize_phone( $fields['phone'] ) ), 0, 64 ),
					'lead_email'        => substr( sanitize_email( $email ), 0, 191 ),
					'lead_interest'     => sanitize_text_field( $interest ),
				),
				array( 'id' => (int) $row->id ),
				array( '%d', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			++$flagged;
		}

		// Second pass: re-derive "what they wanted" where it is empty or was stored truncated
		// (ends with the ellipsis). Captured short reasons are left untouched.
		$ellipsis_like = '%' . $wpdb->esc_like( '…' ) . '%';
		$missing_interest = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, ai_summary FROM %i
				 WHERE is_qualified_lead = 1
				   AND ( lead_interest IS NULL OR lead_interest = '' OR lead_interest LIKE %s )
				   AND ai_summary IS NOT NULL AND ai_summary != ''",
				$calls_table,
				$ellipsis_like
			)
		);
		foreach ( (array) $missing_interest as $row ) {
			$interest = self::derive_interest( '', $row->ai_summary );
			if ( '' === $interest ) {
				continue;
			}
			$wpdb->update(
				$calls_table,
				array( 'lead_interest' => sanitize_text_field( $interest ) ),
				array( 'id' => (int) $row->id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		// Third pass: normalize stored names and phones. Both helpers are idempotent, so only
		// changed values are written back.
		$flagged_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, lead_name, lead_phone FROM %i
				 WHERE is_qualified_lead = 1
				   AND ( ( lead_name IS NOT NULL AND lead_name != '' )
				      OR ( lead_phone IS NOT NULL AND lead_phone != '' ) )",
				$calls_table
			)
		);
		foreach ( (array) $flagged_rows as $row ) {
			$clean_name  = substr( self::normalize_name( (string) $row->lead_name ), 0, 191 );
			$clean_phone = substr( self::normalize_phone( (string) $row->lead_phone ), 0, 64 );
			if ( $clean_name === (string) $row->lead_name && $clean_phone === (string) $row->lead_phone ) {
				continue;
			}
			$wpdb->update(
				$calls_table,
				array(
					'lead_name'  => $clean_name,
					'lead_phone' => $clean_phone,
				),
				array( 'id' => (int) $row->id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}

		// Historical flags/interest changed — drop cached completed-cycle results.
		self::bump_cache_generation();

		if ( $flagged > 0 ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Leads: Backfilled ' . $flagged . ' qualified lead(s) from conversation history.' );
		}
		return $flagged;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
