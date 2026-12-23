<?php
/**
 * The SiteStaffr App's Emails screen (plugin #658, build plan P8; Agent and Emails round 1,
 * numbers 7 and 8): who gets the site's notification emails, changed from the App.
 *
 * The rules:
 *
 * - Every change goes through SiteStaffr_App::dispatch() as `save_emails` (a `change`: a pass or a
 *   WordPress admin, app_csrf, the signer check), then through the same save as wp-admin
 *   (SiteStaffr_Email_Recipients::save_from_input()). A screen posts only its own fields; table()
 *   fills in the rest from what is stored, so no screen can switch off an email it does not show.
 * - Adding an address that is not already anywhere on the table needs a fresh check: a code or
 *   passkey in the last 5 minutes. A pass older than that is asked for a new code at that moment,
 *   sent to the pass's own address, and the code must come back from that same address. A
 *   WordPress admin is not asked: wp-admin's own screen already lets them.
 * - No email goes to anyone about the change (Mario, 2026-11-02: no unnecessary email
 *   notifications; approved mockup 8).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Emails {

	/** A code or passkey this recent lets the pass add an address without asking again. */
	const FRESH_FOR = 300;

	/** How long the "Added" banner waits for the page that shows it. */
	const FLASH_TTL = 120;

	/** The fields a screen may post. Anything else is ignored. */
	const FIELDS = array( 'em_event', 'enabled', 'warn', 'scope', 'to', 'email', 'cc', 'add', 'remove' );

	/**
	 * Whether a pass was opened by a code or passkey recently enough to add an address.
	 *
	 * @param array|null $grant SiteStaffr_App_Grants::from_request().
	 * @param int|null   $now   Clock, for tests.
	 * @return bool
	 */
	public static function is_fresh( $grant, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! is_array( $grant ) || ! isset( $grant['verified'] ) ) {
			return false;
		}
		$at = (int) $grant['verified'];
		return $at <= $now && $now - $at <= self::FRESH_FOR;
	}

	/**
	 * The stored table in the shape save_from_input() takes (unslashed), every event included.
	 * The scope is left out: only the conversation screen sets it.
	 *
	 * @return array
	 */
	public static function table() {
		$config = SiteStaffr_Email_Recipients::config();
		$table  = array(
			'default_email' => (string) $config['default']['email'],
			'default_cc'    => (string) $config['default']['cc'],
			'events'        => array(),
		);
		foreach ( $config['events'] as $key => $event ) {
			$table['events'][ $key ] = array(
				'enabled' => empty( $event['enabled'] ) ? '0' : '1',
				'email'   => (string) $event['email'],
				'cc'      => (string) $event['cc'],
			);
			if ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $key ) {
				$table['events'][ $key ]['warn'] = empty( $event['warn'] ) ? '0' : '1';
			}
		}
		return $table;
	}

	/**
	 * One screen's change applied to the whole table.
	 *
	 * @param array $table  table().
	 * @param array $change The posted fields (unslashed): em_event with enabled, warn, scope, to,
	 *                      email, cc; or add; or remove. A field that is not posted is kept.
	 * @return array|WP_Error The new table; WP_Error with wp-admin's message for an invalid address.
	 */
	public static function apply( array $table, array $change ) {
		$cc = self::split( $table['default_cc'] );

		if ( isset( $change['remove'] ) && is_string( $change['remove'] ) ) {
			$at = self::index_of( $cc, $change['remove'] );
			if ( null === $at ) {
				return new WP_Error( 'not_copied', __( 'That address is not copied in.', 'sitestaffr' ) );
			}
			array_splice( $cc, $at, 1 );
			$table['default_cc'] = implode( ', ', $cc );
		}

		if ( isset( $change['add'] ) && is_string( $change['add'] ) ) {
			$email = self::valid( $change['add'] );
			if ( '' === $email ) {
				return self::invalid();
			}
			$every = array_merge( array( $table['default_email'] ), $cc );
			if ( null !== self::index_of( $every, $email ) ) {
				return new WP_Error( 'already_there', __( 'That address already gets every email.', 'sitestaffr' ) );
			}
			if ( '' === trim( $table['default_email'] ) ) {
				$table['default_email'] = $email;
			} elseif ( count( $cc ) >= SiteStaffr_Email_Recipients::MAX_CC ) {
				/* translators: %d: how many people can be copied in. */
				return new WP_Error( 'too_many', sprintf( __( 'Up to %d people can be copied in. Remove someone first.', 'sitestaffr' ), SiteStaffr_Email_Recipients::MAX_CC ) );
			} else {
				$cc[]                = $email;
				$table['default_cc'] = implode( ', ', $cc );
			}
		}

		if ( isset( $change['em_event'] ) && is_string( $change['em_event'] ) ) {
			$key = $change['em_event'];
			if ( ! isset( $table['events'][ $key ] ) ) {
				return new WP_Error( 'unknown_event', __( 'Reload the page and try again.', 'sitestaffr' ) );
			}
			$row = $table['events'][ $key ];
			if ( isset( $change['enabled'] ) ) {
				$row['enabled'] = self::on( $change['enabled'] ) ? '1' : '0';
			}
			if ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $key && isset( $change['warn'] ) ) {
				$row['warn'] = self::on( $change['warn'] ) ? '1' : '0';
			}
			if ( SiteStaffr_Email_Recipients::EVENT_CONVERSATION === $key && isset( $change['scope'] ) && is_string( $change['scope'] ) ) {
				$table['notification_scope'] = SiteStaffr_Notification_Scope::sanitize( $change['scope'] );
			}
			if ( isset( $change['to'] ) && 'all' === $change['to'] ) {
				$row['email'] = '';
				$row['cc']    = '';
			} elseif ( isset( $change['to'] ) && 'own' === $change['to'] ) {
				$raw = isset( $change['email'] ) && is_string( $change['email'] ) ? trim( $change['email'] ) : '';
				if ( '' === $raw ) {
					return new WP_Error( 'own_needs_email', __( 'Enter the address this email goes to.', 'sitestaffr' ) );
				}
				$email = self::valid( $raw );
				if ( '' === $email ) {
					return self::invalid();
				}
				$copies = array();
				foreach ( self::split( isset( $change['cc'] ) && is_string( $change['cc'] ) ? $change['cc'] : '' ) as $copy ) {
					$copy = self::valid( $copy );
					if ( '' === $copy ) {
						return self::invalid();
					}
					$copies[] = $copy;
				}
				$row['email'] = $email;
				$row['cc']    = implode( ', ', $copies );
			}
			$table['events'][ $key ] = $row;
		}

		return $table;
	}

	/**
	 * Every address on a table, lowercased.
	 *
	 * @param array $table table() shape.
	 * @return string[]
	 */
	public static function addresses( array $table ) {
		$all = array_merge( array( $table['default_email'] ), self::split( $table['default_cc'] ) );
		foreach ( $table['events'] as $row ) {
			$all[] = isset( $row['email'] ) ? $row['email'] : '';
			$all   = array_merge( $all, self::split( isset( $row['cc'] ) ? $row['cc'] : '' ) );
		}
		$out = array();
		foreach ( $all as $email ) {
			$email = strtolower( trim( (string) $email ) );
			if ( '' !== $email ) {
				$out[ $email ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * The addresses a change puts on the table that are not anywhere on it yet. Moving an address
	 * already on the table to another email adds nobody.
	 *
	 * @param array $before table().
	 * @param array $after  apply().
	 * @return string[]
	 */
	public static function added( array $before, array $after ) {
		return array_values( array_diff( self::addresses( $after ), self::addresses( $before ) ) );
	}

	/**
	 * A masked address, as the middleware's Who can sign in list labels it
	 * (services/app-change-code.js maskEmail()).
	 *
	 * @param string $email Address.
	 * @param bool   $long  With the local part's last letter, as when two short labels collide.
	 * @return string
	 */
	public static function mask( $email, $long = false ) {
		$parts = explode( '@', strtolower( (string) $email ), 2 );
		$local = $parts[0];
		$end   = $long && strlen( $local ) > 1 ? substr( $local, -1 ) : '';
		return substr( $local, 0, 1 ) . '•••' . $end . '@' . ( isset( $parts[1] ) ? $parts[1] : '' );
	}

	/**
	 * The Emails screen's address, unlocked (with this request's `v`).
	 *
	 * @param string $view An event key, `add`, or '' for the list.
	 * @return string
	 */
	public static function url( $view = '' ) {
		$url = add_query_arg( 'tab', 'emails', SiteStaffr_App::page_url() );
		return '' === $view ? $url : add_query_arg( 'view', $view, $url );
	}

	/**
	 * What the screens show. Only SiteStaffr_Leads_Page::render_emails() calls this, behind the pass.
	 *
	 * @return array
	 */
	public static function screen_data() {
		$config   = SiteStaffr_Email_Recipients::config();
		$settings = get_option( 'sitestaffr_settings', array() );
		$access   = SiteStaffr_App::access();
		return array(
			'config'     => $config,
			'cc'         => self::split( $config['default']['cc'] ),
			'scope'      => SiteStaffr_Notification_Scope::from_settings( $settings ),
			'events'     => SiteStaffr_Email_Recipients::events(),
			'groups'     => SiteStaffr_Email_Recipients::groups(),
			'falls_back' => SiteStaffr_Email_Recipients::health_is_falling_back(),
			'wp_admin'   => SiteStaffr_Email_Recipients::wp_admin_email(),
			// Whether adding someone will ask for a code ("Next, we'll ask you for a code.").
			'needs_code' => empty( $access['admin'] ) && ! self::is_fresh( SiteStaffr_App_Grants::from_request() ),
			'flash'      => self::take_flash(),
		);
	}

	/* ---------------------------------------------------------------------------------------------
	 * The request.
	 * ------------------------------------------------------------------------------------------- */

	/** `save_emails`, after dispatch() decided `ok`. Ends the request. */
	public static function handle_save() {
		$access = SiteStaffr_App::access();
		if ( empty( $access['can_change'] ) ) {
			// dispatch() already refused this; never save on a link alone, whoever calls.
			SiteStaffr_App::render_locked( false, SiteStaffr_App::message( 'locked' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatch() checked app_csrf.
		$post   = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$change = self::change_from( $post );
		$before = self::table();
		$after  = self::apply( $before, $change );
		if ( is_wp_error( $after ) ) {
			self::render_back( $change, $after->get_error_message() );
		}

		if ( self::added( $before, $after ) && empty( $access['admin'] ) ) {
			$grant = SiteStaffr_App_Grants::from_request();
			if ( ! self::is_fresh( $grant ) ) {
				self::step_up( $grant, $change, $post ); // Returns only once a code from the pass's own address checked out.
				// The code took minutes: apply the change to the table as it stands now, so a change
				// saved meanwhile (here or on wp-admin) is kept rather than overwritten.
				$after = self::apply( self::table(), $change );
				if ( is_wp_error( $after ) ) {
					self::render_back( $change, $after->get_error_message() );
				}
			}
		}

		$saved = SiteStaffr_Email_Recipients::save_from_input( wp_slash( $after ) );
		if ( is_wp_error( $saved ) ) {
			self::render_back( $change, $saved->get_error_message() );
		}

		if ( isset( $change['add'] ) ) {
			self::set_flash( 'added', self::valid( $change['add'] ) );
			self::redirect( self::url() );
		}
		if ( isset( $change['remove'] ) ) {
			self::set_flash( 'removed', trim( $change['remove'] ) );
			self::redirect( self::url() );
		}
		if ( isset( $change['em_event'] ) ) {
			self::set_flash( 'saved', '' );
			self::redirect( self::url( $change['em_event'] ) );
		}
		self::redirect( self::url() );
	}

	/**
	 * The step-up: a code to the pass's own address, then that code. Returns when the code checked
	 * out; otherwise renders the code screen (or the screen the change came from) and ends.
	 *
	 * @param array|null $grant  The pass.
	 * @param array      $change change_from().
	 * @param array      $post   The submitted fields (unslashed).
	 */
	private static function step_up( $grant, array $change, array $post ) {
		if ( ! is_array( $grant ) || empty( $grant['email'] ) ) {
			SiteStaffr_App::render_locked( false, SiteStaffr_App::message( 'locked' ) );
		}
		$mine      = strtolower( (string) $grant['email'] );
		$code      = isset( $post['code'] ) && is_string( $post['code'] ) ? preg_replace( '/\D/', '', $post['code'] ) : '';
		$challenge = isset( $post['challenge_id'] ) && is_string( $post['challenge_id'] ) ? sanitize_key( $post['challenge_id'] ) : '';

		if ( '' !== $code ) {
			$email = SiteStaffr_App_Codes::verify( $challenge, $code );
			if ( is_wp_error( $email ) ) {
				if ( 'codes_paused' === $email->get_error_code() ) {
					self::render_back( $change, SiteStaffr_App::message( 'codes_paused' ) );
				}
				$why = 'invalid_or_expired_code' === $email->get_error_code() ? 'bad_code' : 'unreachable';
				self::render_confirm( self::mask( $mine ), $challenge, $change, SiteStaffr_App::message( $why ) );
			}
			if ( ! hash_equals( $mine, strtolower( (string) $email ) ) ) {
				// A code someone else on Who can sign in received does not vouch for this phone.
				self::render_confirm( self::mask( $mine ), '', $change, __( 'That code was for someone else. Send a new code to yourself.', 'sitestaffr' ) );
			}
			return;
		}

		// By address, never by matching masked labels: two signers whose masks look alike sent the
		// code to the wrong inbox or none (middleware #494). The middleware sends only to a signer.
		$sent = SiteStaffr_App_Codes::send_to_email( $mine );
		if ( is_wp_error( $sent ) ) {
			$why = in_array( $sent->get_error_code(), array( 'too_many_codes', 'codes_paused' ), true ) ? $sent->get_error_code() : 'unreachable';
			self::render_back( $change, SiteStaffr_App::message( $why ) );
		}
		self::render_confirm( '' !== $sent['sent_to'] ? $sent['sent_to'] : self::mask( $mine ), $sent['challenge_id'], $change, '' );
	}

	/**
	 * The fields a screen may post, as strings.
	 *
	 * @param array $post The submitted fields (unslashed).
	 * @return array<string,string>
	 */
	public static function change_from( array $post ) {
		$change = array();
		foreach ( self::FIELDS as $field ) {
			if ( ! isset( $post[ $field ] ) || ! is_string( $post[ $field ] ) ) {
				continue;
			}
			$change[ $field ] = in_array( $field, array( 'em_event', 'scope', 'to', 'enabled', 'warn' ), true )
				? sanitize_key( $post[ $field ] )
				: sanitize_text_field( $post[ $field ] );
		}
		return $change;
	}

	/**
	 * Back to the screen a refused change came from, saying why.
	 *
	 * @param array  $change  change_from().
	 * @param string $message Why.
	 */
	private static function render_back( array $change, $message ) {
		$view = isset( $change['add'] ) ? 'add' : ( isset( $change['em_event'] ) ? $change['em_event'] : '' );
		SiteStaffr_Leads_Page::render_emails(
			$view,
			array(
				'message' => $message,
				'values'  => $change,
			)
		);
	}

	/**
	 * The step-up code screen.
	 *
	 * @param string $sent_to      The masked address.
	 * @param string $challenge_id From send(), '' to offer only "Send a new code".
	 * @param array  $change       change_from(), carried through the code.
	 * @param string $message      A message above the boxes.
	 */
	private static function render_confirm( $sent_to, $challenge_id, array $change, $message ) {
		SiteStaffr_Leads_Page::render_emails(
			'confirm',
			array(
				'sent_to'      => $sent_to,
				'challenge_id' => $challenge_id,
				'values'       => $change,
				'message'      => $message,
			)
		);
	}

	/* ---------------------------------------------------------------------------------------------
	 * The banner after a change, for this pass only.
	 * ------------------------------------------------------------------------------------------- */

	private static function flash_key() {
		$grant = SiteStaffr_App_Grants::from_request();
		$who   = is_array( $grant ) ? 'grant|' . $grant['id'] : 'user|' . get_current_user_id();
		return 'sitestaffr_app_emails_flash_' . md5( $who );
	}

	private static function set_flash( $kind, $email ) {
		set_transient(
			self::flash_key(),
			array(
				'kind'  => $kind,
				'email' => (string) $email,
			),
			self::FLASH_TTL
		);
	}

	/** The banner waiting for this pass, once. */
	private static function take_flash() {
		$key   = self::flash_key();
		$flash = get_transient( $key );
		if ( false === $flash ) {
			return null;
		}
		delete_transient( $key );
		return is_array( $flash ) && isset( $flash['kind'], $flash['email'] ) ? $flash : null;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------------------------------- */

	/** wp-admin's word for an address it would not take. */
	private static function invalid() {
		return new WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'sitestaffr' ) );
	}

	/**
	 * An address as typed, if WordPress takes it unchanged.
	 *
	 * @param string $raw Typed address.
	 * @return string '' when invalid.
	 */
	private static function valid( $raw ) {
		$raw = trim( (string) $raw );
		return '' !== $raw && sanitize_email( $raw ) === $raw && is_email( $raw ) ? $raw : '';
	}

	/** The same reading of on/off as save_from_input(). */
	private static function on( $value ) {
		return ! empty( $value ) && 'false' !== $value && '0' !== (string) $value;
	}

	/**
	 * A comma or line separated list, trimmed, empties dropped.
	 *
	 * @param string $raw List.
	 * @return string[]
	 */
	private static function split( $raw ) {
		$out = array();
		foreach ( preg_split( '/[,\r\n]+/', (string) $raw ) as $item ) {
			$item = trim( $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Where an address sits in a list, ignoring case.
	 *
	 * @param string[] $list  Addresses.
	 * @param string   $email Address.
	 * @return int|null
	 */
	private static function index_of( array $list, $email ) {
		$email = strtolower( trim( (string) $email ) );
		foreach ( $list as $i => $item ) {
			if ( '' !== $email && strtolower( trim( (string) $item ) ) === $email ) {
				return $i;
			}
		}
		return null;
	}

	private static function redirect( $url ) {
		wp_safe_redirect( $url, 303 );
		exit;
	}
}
