<?php
/**
 * Who gets which notification email.
 *
 * One option, one default address, and one row per event. The old options
 * (sitestaffr_settings notification_email, sitestaffr_blog_notifications) are
 * still written on migration but no longer read; they are left in place
 * deliberately so a rollback has something to roll back to.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.42.12
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Email_Recipients {

	const OPTION = 'sitestaffr_email_notifications';

	/** Conversation finished, lead captured. */
	const EVENT_CONVERSATION = 'conversation';

	/** A blog post is waiting to be reviewed. */
	const EVENT_BLOG_READY = 'blog_ready';

	/** A blog post went live. */
	const EVENT_BLOG_PUBLISHED = 'blog_published';

	/** The periodic AI-Visibility report. */
	const EVENT_VISIBILITY = 'visibility';

	/** The agent has stopped answering, or can again. */
	const EVENT_HEALTH = 'health';

	/** The Monday "This week at your business" summary (#533). Goes to the lead list unless it has its own address. */
	const EVENT_WEEKLY = 'weekly';

	/** Most CC addresses any one event may carry. */
	const MAX_CC = 5;

	/**
	 * Every configurable event, in the order the screen shows them.
	 *
	 * The welcome and test emails are deliberately absent: one is a one-shot signup
	 * email, the other a button, not an event.
	 *
	 * @return array<string,array{label:string,description:string,group:string}>
	 */
	public static function events() {
		return array(
			self::EVENT_CONVERSATION   => array(
				'label'       => __( 'Conversation finished', 'sitestaffr' ),
				'description' => __( 'Transcript, summary and any contact details left.', 'sitestaffr' ),
				'group'       => 'agent',
			),
			self::EVENT_HEALTH         => array(
				'label'       => __( 'Agent stopped answering', 'sitestaffr' ),
				'description' => __( 'A failed payment, an expired trial, no voice minutes left, or the Free plan\'s monthly limit.', 'sitestaffr' ),
				'group'       => 'agent',
			),
			self::EVENT_WEEKLY         => array(
				'label'       => __( 'Weekly summary', 'sitestaffr' ),
				'description' => __( 'Mondays at 8 AM: conversations, leads, who is still waiting and what your agent could not answer. Skipped in a week with no conversations.', 'sitestaffr' ),
				'group'       => 'agent',
			),
			self::EVENT_BLOG_READY     => array(
				'label'       => __( 'Blog post ready to review', 'sitestaffr' ),
				'description' => __( 'A post is written and waiting for your approval.', 'sitestaffr' ),
				'group'       => 'content',
			),
			self::EVENT_BLOG_PUBLISHED => array(
				'label'       => __( 'Blog post published', 'sitestaffr' ),
				'description' => __( 'A post went live on your site.', 'sitestaffr' ),
				'group'       => 'content',
			),
			self::EVENT_VISIBILITY     => array(
				'label'       => __( 'AI visibility report', 'sitestaffr' ),
				'description' => __( 'How often AI assistants mention your business.', 'sitestaffr' ),
				'group'       => 'content',
			),
		);
	}

	/**
	 * The two audiences these emails have, in display order.
	 *
	 * Not tabs: with five rows total, hiding half of them behind navigation would
	 * re-hide the two events this screen exists to expose.
	 */
	public static function groups() {
		return array(
			'agent'   => __( 'Your agent', 'sitestaffr' ),
			'content' => __( 'Content', 'sitestaffr' ),
		);
	}

	/**
	 * The stored configuration, migrated on first read if it is not there yet.
	 *
	 * @return array{default:array{email:string,cc:string},events:array<string,array{enabled:bool,email:string,cc:string}>}
	 */
	public static function config() {
		$stored = get_option( self::OPTION, null );
		if ( ! is_array( $stored ) || ! isset( $stored['events'] ) ) {
			$stored = self::migrate();
		}
		return self::normalize( $stored );
	}

	/** Fill in anything a stored config is missing, without inventing addresses. */
	private static function normalize( $stored ) {
		$stored = is_array( $stored ) ? $stored : array();

		$default = isset( $stored['default'] ) && is_array( $stored['default'] ) ? $stored['default'] : array();
		$config  = array(
			'default' => array(
				'email' => isset( $default['email'] ) ? (string) $default['email'] : '',
				'cc'    => isset( $default['cc'] ) ? (string) $default['cc'] : '',
			),
			'events'  => array(),
		);

		$events = isset( $stored['events'] ) && is_array( $stored['events'] ) ? $stored['events'] : array();
		foreach ( array_keys( self::events() ) as $key ) {
			$event                   = isset( $events[ $key ] ) && is_array( $events[ $key ] ) ? $events[ $key ] : array();
			$config['events'][ $key ] = array(
				// A brand-new event key on an upgraded site defaults to ON, matching
				// the behavior of every event that existed before this screen.
				'enabled' => ! isset( $event['enabled'] ) || (bool) $event['enabled'],
				'email'   => isset( $event['email'] ) ? (string) $event['email'] : '',
				'cc'      => isset( $event['cc'] ) ? (string) $event['cc'] : '',
			);
			if ( self::EVENT_HEALTH === $key ) {
				// "Warn me before it happens" (#533): on unless the owner turned it off.
				$config['events'][ $key ]['warn'] = ! isset( $event['warn'] ) || (bool) $event['warn'];
			}
		}

		return $config;
	}

	/**
	 * Build the first config from what the site is already doing.
	 *
	 * The rule is that nobody's email changes destination or starts arriving
	 * somewhere new because of this upgrade:
	 *
	 * - The conversation address becomes the default, because it is the one every
	 *   site sets during onboarding.
	 * - Blog email set   → the three content events keep it as an override.
	 * - Blog email blank → those events start OFF, because today they go nowhere.
	 *   They are one click from working, which is the point, but the click is the
	 *   owner's. Silently repointing blog mail at the conversation address would
	 *   send drafts to whoever answers leads.
	 * - The visibility report followed the blog list, so it migrates with the blog
	 *   events. It has its own row now and can be pointed anywhere.
	 */
	public static function migrate() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$blog     = get_option( 'sitestaffr_blog_notifications', array() );
		$blog     = is_array( $blog ) ? $blog : array();

		$default_email = isset( $settings['notification_email'] ) ? (string) $settings['notification_email'] : '';
		$default_cc    = isset( $settings['notification_cc_emails'] ) ? (string) $settings['notification_cc_emails'] : '';

		$blog_email   = isset( $blog['email'] ) ? (string) $blog['email'] : '';
		$blog_cc      = isset( $blog['cc'] ) ? (string) $blog['cc'] : '';
		$blog_on      = ( ! isset( $blog['enabled'] ) || $blog['enabled'] ) && '' !== trim( $blog_email );
		$blog_content = array(
			'enabled' => $blog_on,
			'email'   => $blog_email,
			'cc'      => $blog_cc,
		);

		$config = array(
			'default' => array(
				'email' => $default_email,
				'cc'    => $default_cc,
			),
			'events'  => array(
				self::EVENT_CONVERSATION   => array( 'enabled' => true, 'email' => '', 'cc' => '' ),
				self::EVENT_HEALTH         => array( 'enabled' => true, 'email' => '', 'cc' => '', 'warn' => true ),
				self::EVENT_WEEKLY         => array( 'enabled' => true, 'email' => '', 'cc' => '' ),
				self::EVENT_BLOG_READY     => $blog_content,
				self::EVENT_BLOG_PUBLISHED => $blog_content,
				self::EVENT_VISIBILITY     => $blog_content,
			),
		);

		update_option( self::OPTION, $config, false );

		return $config;
	}

	/** Store a configuration, sanitized. Returns what was actually stored. */
	public static function save( array $input ) {
		$default_email = isset( $input['default']['email'] ) ? sanitize_email( (string) $input['default']['email'] ) : '';
		$config        = array(
			'default' => array(
				'email' => is_email( $default_email ) ? $default_email : '',
				'cc'    => self::clean_cc( isset( $input['default']['cc'] ) ? $input['default']['cc'] : '', $default_email ),
			),
			'events'  => array(),
		);

		$events = isset( $input['events'] ) && is_array( $input['events'] ) ? $input['events'] : array();
		foreach ( array_keys( self::events() ) as $key ) {
			$event = isset( $events[ $key ] ) && is_array( $events[ $key ] ) ? $events[ $key ] : array();
			$email = isset( $event['email'] ) ? sanitize_email( (string) $event['email'] ) : '';
			$email = is_email( $email ) ? $email : '';

			$config['events'][ $key ] = array(
				'enabled' => ! empty( $event['enabled'] ),
				'email'   => $email,
				'cc'      => self::clean_cc( isset( $event['cc'] ) ? $event['cc'] : '', $email ),
			);
			if ( self::EVENT_HEALTH === $key ) {
				// Only an explicit "off" turns the heads-up off: a save from an older screen has no field.
				$config['events'][ $key ]['warn'] = ! isset( $event['warn'] ) || ! empty( $event['warn'] );
			}
		}

		update_option( self::OPTION, $config, false );

		return $config;
	}

	/**
	 * Saves the whole table from a submitted form: wp-admin's Email Notifications screen (its ajax
	 * handler checks the nonce and capability first) and the SiteStaffr App's Emails screen (plugin
	 * #658, after SiteStaffr_App::dispatch() decided `ok`). Moved here verbatim from
	 * ajax_save_email_notifications().
	 *
	 * Takes the full table, not a delta: an event missing from $post is switched OFF, so a caller
	 * that changes one event must post every event (SiteStaffr_App_Emails::table() does).
	 *
	 * @param array $post Slashed, as in $_POST: default_email, default_cc, events[<key>][enabled,
	 *                    email, cc, warn], and optionally notification_scope.
	 * @return array|WP_Error What was stored (save()); WP_Error( 'invalid_email', wp-admin's message )
	 *                        with nothing written when an address is invalid.
	 */
	public static function save_from_input( array $post ) {
		$default_email_raw = isset( $post['default_email'] ) ? sanitize_text_field( wp_unslash( $post['default_email'] ) ) : '';
		if ( '' !== trim( $default_email_raw ) && ! is_email( sanitize_email( $default_email_raw ) ) ) {
			return new WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'sitestaffr' ) );
		}

		$input = array(
			'default' => array(
				'email' => $default_email_raw,
				'cc'    => isset( $post['default_cc'] ) ? sanitize_textarea_field( wp_unslash( $post['default_cc'] ) ) : '',
			),
			'events'  => array(),
		);

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		$posted = isset( $post['events'] ) && is_array( $post['events'] ) ? wp_unslash( $post['events'] ) : array();

		foreach ( array_keys( self::events() ) as $event_key ) {
			$row       = isset( $posted[ $event_key ] ) && is_array( $posted[ $event_key ] ) ? $posted[ $event_key ] : array();
			$row_email = isset( $row['email'] ) ? sanitize_text_field( $row['email'] ) : '';

			// A present but invalid address is a typo, not a request for the default.
			// Reject it rather than silently redirecting the event.
			if ( '' !== trim( $row_email ) && ! is_email( sanitize_email( $row_email ) ) ) {
				/* translators: %s: the notification event name. */
				return new WP_Error( 'invalid_email', sprintf( __( 'Please enter a valid email address for "%s".', 'sitestaffr' ), $event_key ) );
			}

			$input['events'][ $event_key ] = array(
				'enabled' => ! empty( $row['enabled'] ) && 'false' !== $row['enabled'] && '0' !== (string) $row['enabled'],
				'email'   => $row_email,
				'cc'      => isset( $row['cc'] ) ? sanitize_textarea_field( $row['cc'] ) : '',
			);
			// "Warn me before it happens" (#533) belongs to the health row alone.
			if ( self::EVENT_HEALTH === $event_key ) {
				$input['events'][ $event_key ]['warn'] = ! isset( $row['warn'] ) || ( 'false' !== $row['warn'] && '0' !== (string) $row['warn'] && ! empty( $row['warn'] ) );
			}
		}

		$saved = self::save( $input );

		// The scope stays in sitestaffr_settings, where the sender reads it. Merged
		// directly: sanitize_settings() is on admin_init and does not fire for admin-ajax.php.
		if ( isset( $post['notification_scope'] ) ) {
			$scope    = SiteStaffr_Notification_Scope::sanitize( sanitize_text_field( wp_unslash( $post['notification_scope'] ) ) );
			$settings = get_option( 'sitestaffr_settings', array() );
			$settings = is_array( $settings ) ? $settings : array();

			$settings[ SiteStaffr_Notification_Scope::SETTING_KEY ] = $scope;
			update_option( 'sitestaffr_settings', $settings );
		}

		return $saved;
	}

	/** Normalize a comma-separated CC list: valid, deduped, never the primary, capped. */
	private static function clean_cc( $raw, $primary ) {
		$out     = array();
		$seen    = array();
		$primary = strtolower( trim( (string) $primary ) );

		foreach ( preg_split( '/[,\r\n]+/', (string) $raw ) as $candidate ) {
			$email = sanitize_email( trim( (string) $candidate ) );
			if ( empty( $email ) || ! is_email( $email ) ) {
				continue;
			}
			$key = strtolower( $email );
			if ( $key === $primary || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $email;
			if ( count( $out ) >= self::MAX_CC ) {
				break;
			}
		}

		return implode( ', ', $out );
	}

	/** Whether an event is switched on AND has somewhere to go. */
	public static function is_enabled( $event ) {
		$config = self::config();
		if ( empty( $config['events'][ $event ]['enabled'] ) ) {
			return false;
		}
		list( $to ) = self::resolve( $event );
		return '' !== $to;
	}

	/**
	 * Resolve an event to [ primary, cc[] ].
	 *
	 * An event with its own address uses it; otherwise it uses the default. An
	 * event's override replaces the default entirely rather than adding to it —
	 * "send this one somewhere else" is what an override means, and merging the two
	 * would quietly copy the owner in on mail they redirected.
	 *
	 * @return array{0:string,1:array<int,string>}
	 */
	public static function resolve( $event ) {
		$config = self::config();
		if ( ! isset( $config['events'][ $event ] ) ) {
			return array( '', array() );
		}

		$own = $config['events'][ $event ];
		// The weekly summary goes where the leads go, unless it was given an address of its own.
		if ( self::EVENT_WEEKLY === $event && '' === trim( (string) $own['email'] ) ) {
			// Lead emails switched off means no lead details leave by the side door either.
			return empty( $config['events'][ self::EVENT_CONVERSATION ]['enabled'] ) ? array( '', array() ) : self::resolve( self::EVENT_CONVERSATION );
		}
		$to  = '' !== trim( (string) $own['email'] ) ? $own['email'] : $config['default']['email'];
		$cc  = '' !== trim( (string) $own['email'] ) ? $own['cc'] : $config['default']['cc'];

		$to = sanitize_email( (string) $to );
		if ( empty( $to ) || ! is_email( $to ) ) {
			return array( '', array() );
		}

		$list = array();
		foreach ( preg_split( '/[,\r\n]+/', (string) $cc ) as $candidate ) {
			$email = sanitize_email( trim( (string) $candidate ) );
			if ( $email && is_email( $email ) && strtolower( $email ) !== strtolower( $to ) ) {
				$list[] = $email;
			}
		}

		return array( $to, array_slice( array_values( array_unique( $list ) ), 0, self::MAX_CC ) );
	}

	/**
	 * Every address an event resolves to, primary first. Used by the manual
	 * "Email this" pickers, which only ever offer addresses already configured.
	 */
	public static function all_for( $event ) {
		list( $to, $cc ) = self::resolve( $event );
		if ( '' === $to ) {
			return array();
		}
		return array_merge( array( $to ), $cc );
	}

	/**
	 * Whether the heads-ups before the agent stops (trial ending, voice minutes running out) are
	 * on: the "Warn me before it happens" box under "Agent stopped answering" (#533). They go
	 * where the alerts go and need that switch on as well.
	 */
	public static function warns_before_stop() {
		$config = self::config();
		return ! empty( $config['events'][ self::EVENT_HEALTH ]['warn'] ) && self::is_enabled( self::EVENT_HEALTH );
	}

	/**
	 * Which trial emails the owner left on, for the server's backstop (#833): `warn` for the two
	 * heads-ups before the trial ends, `ended` for the trial-ended note. The owner's switches, not
	 * whether an address resolves: switched on with nowhere to send, the server's copy to the
	 * billing email is still wanted.
	 *
	 * @return array{warn:bool,ended:bool}
	 */
	public static function trial_emails_report() {
		$health = self::config()['events'][ self::EVENT_HEALTH ];
		return array(
			'warn'  => ! empty( $health['enabled'] ) && ! empty( $health['warn'] ),
			'ended' => ! empty( $health['enabled'] ),
		);
	}

	/**
	 * Whether lead emails are on and reach the account email, as one word for the server (#837).
	 * No address, part of one or hash of one may ever be returned here: the word leaves the site.
	 * It covers the Email Notifications settings only: a form with its own lead address (#466)
	 * sends there whatever this says.
	 *
	 * @return string 'off'; 'none' (on, with no address to send to); 'owner' (the account email is
	 *                among the recipients, copies included); 'other' (it is not); or 'unknown' (no
	 *                account email is saved here. The WordPress admin address may be the web
	 *                designer's, so it never stands in for it).
	 */
	public static function lead_emails_report() {
		if ( empty( self::config()['events'][ self::EVENT_CONVERSATION ]['enabled'] ) ) {
			return 'off';
		}
		$recipients = self::all_for( self::EVENT_CONVERSATION );
		if ( empty( $recipients ) ) {
			return 'none';
		}
		$account = get_option( 'sitestaffr_account_email', '' );
		$account = is_string( $account ) ? sanitize_email( $account ) : '';
		if ( '' === $account || ! is_email( $account ) ) {
			return 'unknown';
		}
		return in_array( strtolower( $account ), array_map( 'strtolower', $recipients ), true ) ? 'owner' : 'other';
	}

	/** The WordPress admin address, used only as the health alert's last resort. */
	public static function wp_admin_email() {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Health alerts keep the WordPress-admin fallback, and the screen says so.
	 *
	 * On an agency-built site `admin_email` is the developer, but the alternative to
	 * the wrong person is nobody, and this is the email that says the agent has
	 * stopped answering. The defect was that the fallback was SILENT, so it stays
	 * and is named on the screen.
	 *
	 * @return array{0:string,1:array<int,string>}
	 */
	public static function resolve_health() {
		list( $to, $cc ) = self::resolve( self::EVENT_HEALTH );
		if ( '' !== $to ) {
			return array( $to, $cc );
		}
		return array( self::wp_admin_email(), array() );
	}

	/**
	 * Whether health alerts are currently going to the WordPress admin because no
	 * address was configured for them. Drives the warning on the settings screen.
	 */
	public static function health_is_falling_back() {
		$config = self::config();
		if ( empty( $config['events'][ self::EVENT_HEALTH ]['enabled'] ) ) {
			return false;
		}
		list( $to ) = self::resolve( self::EVENT_HEALTH );
		return '' === $to && '' !== self::wp_admin_email();
	}
}
