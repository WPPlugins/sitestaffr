<?php
/**
 * Who gets which notification email.
 *
 * Before 1.42.12 this answer lived in three places and two of them were nobody's
 * decision: the AI-Visibility report silently borrowed the BLOG agent's recipient
 * list (and went nowhere at all when blog email was blank), and the health alert —
 * the one that says the agent has stopped answering — fell back to WordPress
 * `admin_email`, which on an agency-built site is the developer rather than the
 * business. Neither was configurable anywhere in wp-admin.
 *
 * There is now one option, one default address, and one row per event. The old
 * options are still written on migration but no longer read; they are left in
 * place deliberately so a rollback has something to roll back to.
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

	/** Most CC addresses any one event may carry. */
	const MAX_CC = 5;

	/**
	 * Every configurable event, in the order the screen shows them.
	 *
	 * The welcome email and the test email are deliberately absent: the first is a
	 * one-shot lifecycle email at signup and the second is a button, not an event.
	 * Listing them as settings would offer control over things nobody schedules.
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
	 * Not tabs. The split is real — agent email goes to whoever handles leads,
	 * content email to whoever handles marketing, which is the separation the
	 * migration preserves — but with five rows total, hiding half of them behind
	 * navigation would re-hide the two events this screen exists to expose.
	 *
	 * @return array<string,string>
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

	/**
	 * Fill in anything a stored config is missing, without inventing addresses.
	 *
	 * @param array $stored Raw stored value.
	 * @return array
	 */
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
	 *
	 * @return array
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
				self::EVENT_HEALTH         => array( 'enabled' => true, 'email' => '', 'cc' => '' ),
				self::EVENT_BLOG_READY     => $blog_content,
				self::EVENT_BLOG_PUBLISHED => $blog_content,
				self::EVENT_VISIBILITY     => $blog_content,
			),
		);

		update_option( self::OPTION, $config, false );

		return $config;
	}

	/**
	 * Store a configuration, sanitized. Returns what was actually stored.
	 *
	 * @param array $input Raw input, same shape as config().
	 * @return array
	 */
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
		}

		update_option( self::OPTION, $config, false );

		return $config;
	}

	/**
	 * Normalize a comma-separated CC list: valid, deduped, never the primary, capped.
	 *
	 * @param string $raw     Raw comma-separated list.
	 * @param string $primary Primary address to exclude.
	 * @return string
	 */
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

	/**
	 * Whether an event is switched on AND has somewhere to go.
	 *
	 * @param string $event Event key.
	 * @return bool
	 */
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
	 * @param string $event Event key.
	 * @return array{0:string,1:array<int,string>}
	 */
	public static function resolve( $event ) {
		$config = self::config();
		if ( ! isset( $config['events'][ $event ] ) ) {
			return array( '', array() );
		}

		$own = $config['events'][ $event ];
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
	 *
	 * @param string $event Event key.
	 * @return array<int,string>
	 */
	public static function all_for( $event ) {
		list( $to, $cc ) = self::resolve( $event );
		if ( '' === $to ) {
			return array();
		}
		return array_merge( array( $to ), $cc );
	}

	/**
	 * The WordPress admin address, used only as the health alert's last resort.
	 *
	 * @return string
	 */
	public static function wp_admin_email() {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Health alerts keep the WordPress-admin fallback, and the screen says so.
	 *
	 * Removing it outright was tempting — on an agency-built site `admin_email` is
	 * the developer, which is the complaint. But the alternative to the wrong
	 * person is nobody, and this is the email that says the agent has stopped
	 * answering visitors. The defect was that the fallback was SILENT, so it is
	 * kept and named on the screen instead.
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
	 *
	 * @return bool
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
