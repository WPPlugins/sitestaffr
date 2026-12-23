<?php
/**
 * The site's own Google searches, read through Google's Site Kit plugin, for Blog Agent
 * topic planning (#307).
 *
 * SiteStaffr never connects to the customer's Google account. Site Kit (Google's own
 * plugin) holds that connection on the customer's WordPress; this class asks Site Kit for
 * 28 days of Search Console searches by page, keeps them in this site's own database, and
 * hands them to the topic request. The middleware uses them to plan topics and stores
 * nothing.
 *
 * WHY THE READ HAPPENS WHILE AN ADMIN IS LOGGED IN: Site Kit only answers a user it has
 * Google access for. Measured on staging 2026-09-25: a logged-in admin gets rows in ~0.2s,
 * while WP-Cron (where the reservoir refill runs) is refused, 401 with no user and 403
 * `missing_required_scopes` even after switching to the Site Kit owner. So SiteStaffr admin
 * screens trigger a background refresh at most daily, and the refill sends the saved copy.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Google_Searches {

	const OPTION = 'sitestaffr_google_searches';

	/** Site Kit's own plugin file, for the "installed but inactive" state. */
	const SITE_KIT_FILE = 'google-site-kit/google-site-kit.php';

	/** A saved list older than this is refreshed on the next admin visit. */
	const REFRESH_AFTER = DAY_IN_SECONDS;

	/** After a failed read, wait this long before trying again. */
	const RETRY_AFTER = HOUR_IN_SECONDS;

	/** A list this old is no longer sent: topics should follow current searches. */
	const MAX_AGE = 45 * DAY_IN_SECONDS;

	/** Search Console reports 2-3 days late; same window as the middleware scoreboard. */
	const LAG_DAYS    = 3;
	const WINDOW_DAYS = 28;

	/** Rows kept and sent. The middleware accepts at most 1000. */
	const MAX_ROWS = 1000;

	/** Fewer usable searches than this reads as "not enough data yet". */
	const MIN_USEFUL_ROWS = 5;

	/**
	 * Saved state: enabled flag, fetched rows and the last attempt.
	 *
	 * @return array
	 */
	public static function get_state() {
		$state = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'enabled'      => true,
				'rows'         => array(),
				'fetched_at'   => 0,
				'last_attempt' => 0,
				'last_error'   => '',
			)
		);
	}

	private static function save_state( $state ) {
		update_option( self::OPTION, $state, false );
	}

	public static function set_enabled( $enabled ) {
		$state            = self::get_state();
		$state['enabled'] = (bool) $enabled;
		self::save_state( $state );
	}

	public static function is_site_kit_active() {
		return defined( 'GOOGLESITEKIT_VERSION' );
	}

	public static function is_site_kit_installed() {
		return self::is_site_kit_active() || file_exists( trailingslashit( WP_PLUGIN_DIR ) . self::SITE_KIT_FILE );
	}

	/** Site Kit's Search Console module has a property, i.e. setup finished. */
	public static function is_search_console_connected() {
		if ( ! self::is_site_kit_active() ) {
			return false;
		}
		$settings = get_option( 'googlesitekit_search-console_settings' );
		return is_array( $settings ) && ! empty( $settings['propertyID'] );
	}

	/**
	 * One word for the settings card.
	 *
	 * @return string not_installed | inactive | not_connected | off | waiting | no_data | ready
	 */
	public static function status() {
		if ( ! self::is_site_kit_installed() ) {
			return 'not_installed';
		}
		if ( ! self::is_site_kit_active() ) {
			return 'inactive';
		}
		if ( ! self::is_search_console_connected() ) {
			return 'not_connected';
		}
		$state = self::get_state();
		if ( ! $state['enabled'] ) {
			return 'off';
		}
		if ( ! $state['fetched_at'] ) {
			return 'waiting';
		}
		return count( $state['rows'] ) >= self::MIN_USEFUL_ROWS ? 'ready' : 'no_data';
	}

	/**
	 * The settings card's one-line state, for the connected states.
	 *
	 * @return string Plain text (escape on output).
	 */
	public static function status_message() {
		$status = self::status();
		$state  = self::get_state();
		if ( 'ready' === $status ) {
			$found = count( array_unique( wp_list_pluck( $state['rows'], 'query' ) ) );
			return sprintf(
				/* translators: 1: number of searches, 2: time since the last update, e.g. "2 days" */
				__( 'Found %1$d searches where Google shows your site past page 1. Updated %2$s ago.', 'sitestaffr' ),
				$found,
				human_time_diff( (int) $state['fetched_at'] )
			);
		}
		if ( 'no_data' === $status ) {
			return __( 'Connected. Google needs a few weeks of searches before we can use them.', 'sitestaffr' );
		}
		if ( 'waiting' === $status ) {
			return __( 'Connected. Reading your searches from Site Kit now.', 'sitestaffr' );
		}
		return __( 'Off. Topics are planned from web research only.', 'sitestaffr' );
	}

	/** True when the current admin visit should refresh the saved list. */
	public static function needs_refresh( $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$state = self::get_state();
		if ( ! $state['enabled'] || ! self::is_search_console_connected() ) {
			return false;
		}
		if ( $now - (int) $state['last_attempt'] < self::RETRY_AFTER ) {
			return false;
		}
		return $now - (int) $state['fetched_at'] >= self::REFRESH_AFTER;
	}

	/**
	 * Site Kit rows ({keys: [query, page], impressions, position}) → what the middleware
	 * takes. Only searches past page 1 are kept: they are all the planner uses, and
	 * less of the site's data leaves it.
	 *
	 * @param mixed $data Site Kit's search analytics response.
	 * @return array<int,array{query:string,page:string,impressions:int,position:float}>
	 */
	public static function normalize_rows( $data ) {
		$rows = array();
		foreach ( is_array( $data ) ? $data : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['keys'] ) || ! is_array( $row['keys'] ) || count( $row['keys'] ) < 2 ) {
				continue;
			}
			$query       = trim( preg_replace( '/\s+/', ' ', (string) $row['keys'][0] ) );
			$page        = wp_parse_url( (string) $row['keys'][1], PHP_URL_PATH );
			$impressions = isset( $row['impressions'] ) ? (int) $row['impressions'] : 0;
			$position    = isset( $row['position'] ) ? (float) $row['position'] : 0.0;
			if ( '' === $query || strlen( $query ) > 200 || $impressions < 1 || $position <= 10 ) {
				continue;
			}
			$rows[] = array(
				'query'       => $query,
				'page'        => $page ? $page : '/',
				'impressions' => $impressions,
				'position'    => round( $position, 1 ),
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['impressions'] - $a['impressions'];
			}
		);
		return array_slice( $rows, 0, self::MAX_ROWS );
	}

	/**
	 * Ask Site Kit for the searches, in-process, as the current user, and save them.
	 *
	 * @param int|null $now For tests.
	 * @return true|WP_Error
	 */
	public static function refresh( $now = null ) {
		$now                   = null === $now ? time() : (int) $now;
		$state                 = self::get_state();
		$state['last_attempt'] = $now;

		if ( ! self::is_search_console_connected() ) {
			$state['last_error'] = 'not_connected';
			self::save_state( $state );
			return new WP_Error( 'not_connected', 'Site Kit is not connected to Search Console.' );
		}

		$request = new WP_REST_Request( 'GET', '/google-site-kit/v1/modules/search-console/data/searchanalytics' );
		$request->set_param( 'startDate', gmdate( 'Y-m-d', $now - ( self::LAG_DAYS + self::WINDOW_DAYS - 1 ) * DAY_IN_SECONDS ) );
		$request->set_param( 'endDate', gmdate( 'Y-m-d', $now - self::LAG_DAYS * DAY_IN_SECONDS ) );
		$request->set_param( 'dimensions', 'query,page' );
		$request->set_param( 'limit', self::MAX_ROWS );
		$response = rest_do_request( $request );

		if ( $response->is_error() || $response->get_status() >= 400 ) {
			$data                = $response->get_data();
			$state['last_error'] = is_array( $data ) && ! empty( $data['code'] ) ? sanitize_key( $data['code'] ) : 'http_' . $response->get_status();
			self::save_state( $state );
			return new WP_Error( $state['last_error'], 'Site Kit did not return search data.' );
		}

		$state['rows']       = self::normalize_rows( $response->get_data() );
		$state['fetched_at'] = $now;
		$state['last_error'] = '';
		self::save_state( $state );
		return true;
	}

	/**
	 * The saved searches to send with a topic request; empty when off, never fetched or stale.
	 *
	 * @param int|null $now For tests.
	 * @return array
	 */
	public static function rows_for_request( $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$state = self::get_state();
		if ( ! $state['enabled'] || ! $state['fetched_at'] || $now - (int) $state['fetched_at'] > self::MAX_AGE ) {
			return array();
		}
		$locked = SiteStaffr_Blog_Manager::get_locked_urls();
		return array_values(
			array_filter(
				$state['rows'],
				function ( $row ) use ( $locked ) {
					return ! isset( $locked[ SiteStaffr_Blog_Manager::url_key( $row['page'] ) ] );
				}
			)
		);
	}

	/** Admin-ajax: refresh when due. Only admins, only with a nonce. */
	public static function ajax_refresh() {
		if ( ! check_ajax_referer( 'sitestaffr_google_searches', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		if ( self::needs_refresh() ) {
			self::refresh();
		}
		wp_send_json_success( array( 'status' => self::status(), 'message' => self::status_message() ) );
	}

	/** Admin-ajax: the owner's on/off switch. */
	public static function ajax_toggle() {
		if ( ! check_ajax_referer( 'sitestaffr_google_searches', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		self::set_enabled( $enabled );
		if ( $enabled && self::needs_refresh() ) {
			self::refresh();
		}
		wp_send_json_success( array( 'status' => self::status(), 'message' => self::status_message() ) );
	}

	/**
	 * On SiteStaffr admin screens, fire one background refresh when due. It runs as the
	 * logged-in admin, which is the only context Site Kit answers.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public static function enqueue_refresh( $hook ) {
		if ( false === strpos( (string) $hook, 'sitestaffr' ) || ! current_user_can( 'manage_options' ) || ! self::needs_refresh() ) {
			return;
		}
		wp_register_script( 'sitestaffr-google-searches', false, array(), SITESTAFFR_VERSION, true );
		wp_enqueue_script( 'sitestaffr-google-searches' );
		wp_add_inline_script(
			'sitestaffr-google-searches',
			sprintf(
				'(function(){var d=new FormData();d.append("action","sitestaffr_google_searches_refresh");d.append("nonce",%s);fetch(%s,{method:"POST",credentials:"same-origin",body:d}).catch(function(){});})();',
				wp_json_encode( wp_create_nonce( 'sitestaffr_google_searches' ) ),
				wp_json_encode( admin_url( 'admin-ajax.php' ) )
			)
		);
	}

	public static function init() {
		add_action( 'wp_ajax_sitestaffr_google_searches_refresh', array( __CLASS__, 'ajax_refresh' ) );
		add_action( 'wp_ajax_sitestaffr_google_searches_toggle', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_refresh' ) );
	}
}
