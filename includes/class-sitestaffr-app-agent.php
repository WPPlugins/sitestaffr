<?php
/**
 * The SiteStaffr App's Agent tab (plugin #656, task P6; Agent round 1, mockups 2, 3, 4 and 5):
 * one row per job, and the screens those rows open.
 *
 * - The tab (mockup 2): Needs you (questions the agent couldn't answer, a blog post to review), then
 *   Your agent (Hours, What it knows, Answers by, Emails), then "Tell it something new".
 * - Hours (mockup 3): Set hours or Open 24/7, one row per day, one Save.
 * - Questions, and Add an answer (mockup 4): saving teaches the agent and clears the question.
 * - What it knows (mockup 5): facts and instructions with Edit, and Read again for changed pages.
 *
 * Every screen renders only after SiteStaffr_App::gate_get() (a pass, at its own `v`). Every change
 * runs only through SiteStaffr_App::dispatch(): a pass or an admin, this action's app_csrf, and the
 * signer check. Each change calls the same code wp-admin does (SiteStaffr_Business_Hours::save(),
 * SiteStaffr_Custom_Instructions, SiteStaffr_Manual_Knowledge, SiteStaffr_Coaching and
 * SiteStaffr_Identity_Job::start()), so the rules, the limits and the words are wp-admin's own.
 *
 * Visitors' questions are visitor-typed text: every value is escaped where it is printed.
 *
 * @package SiteStaffr
 * @since   1.73.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Agent {

	/** The screens the tab's rows open. Anything else is the tab itself. */
	const SCREENS = array( 'hours', 'contact', 'questions', 'answer', 'knows', 'note' );

	/** Days in the order the editors write them, with the short names the string uses. */
	const DAYS = array(
		'mon' => 'Mon',
		'tue' => 'Tue',
		'wed' => 'Wed',
		'thu' => 'Thu',
		'fri' => 'Fri',
		'sat' => 'Sat',
		'sun' => 'Sun',
	);

	/** How long the "Blog post to review" link opens the review page. The email's lasts 30 days. */
	const REVIEW_LINK_TTL = DAY_IN_SECONDS;

	/** Questions are counted over the same seven days Home counts. */
	const QUESTION_DAYS = 7;

	/** The App's change actions this tab owns, and their handlers. */
	const HANDLERS = array(
		'save_hours'       => 'handle_save_hours',
		'save_contact_details' => 'handle_save_contact_details',
		'add_note'         => 'handle_add_note',
		'remove_note'      => 'handle_remove_note',
		'answer_question'  => 'handle_answer_question',
		'dismiss_question' => 'handle_dismiss_question',
		'read_again'       => 'handle_read_again',
	);

	/* ---------------------------------------------------------------------------------------------
	 * Screens (GET, after SiteStaffr_App::gate_get()).
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Render the tab, or the screen its `view` names. Ends the request.
	 *
	 * @param string $view The `view` query value.
	 */
	public static function render( $view ) {
		self::show( in_array( $view, self::SCREENS, true ) ? $view : 'agent' );
	}

	/**
	 * Render one screen. Ends the request.
	 *
	 * @param string $screen 'agent' or one of SCREENS.
	 * @param array  $form   What was posted, to show again with a refusal.
	 * @param string $error  The refusal, in wp-admin's words.
	 * @param int    $status HTTP status.
	 */
	private static function show( $screen, array $form = array(), $error = '', $status = 200 ) {
		$agent = self::data( $screen, $form );
		// A question that is no longer waiting, or a fact that is gone: the list it came from.
		if ( 'answer' === $screen && null === $agent['question'] ) {
			$screen = 'questions';
			$agent  = self::data( $screen );
		}
		if ( 'note' === $screen && null === $agent['note'] ) {
			$screen = 'knows';
			$agent  = self::data( $screen );
		}
		$chrome = SiteStaffr_Leads_Page::agent_chrome();
		$saved  = self::saved_text( self::get_key( 'saved' ) );
		if ( 200 !== (int) $status ) {
			status_header( (int) $status );
		}

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-agent.php';
		exit;
	}

	/**
	 * What one screen shows. Each screen reads only what it prints.
	 *
	 * @param string $screen 'agent' or one of SCREENS.
	 * @param array  $form   Posted values to show again.
	 * @return array
	 */
	public static function data( $screen, array $form = array() ) {
		$agent = array(
			'questions' => array(),
			'question'  => null,
			'post'      => null,
			'hours'     => null,
			'contact'   => null,
			'knows'     => null,
			'note'      => null,
			'mode'      => '',
			'emails'    => array(),
			'form'      => $form,
		);

		if ( 'agent' === $screen || 'questions' === $screen || 'answer' === $screen ) {
			$agent['questions'] = self::open_questions();
		}
		if ( 'answer' === $screen ) {
			$hash              = isset( $form['question'] ) ? (string) $form['question'] : self::get_key( 'question' );
			$agent['question'] = self::find_question( $agent['questions'], $hash );
		}
		if ( 'agent' === $screen ) {
			$agent['post']   = self::post_to_review();
			$agent['hours']  = array( 'line' => self::hours_line() );
			$agent['knows']  = array(
				'facts' => SiteStaffr_Manual_Knowledge::count(),
				'rules' => count( SiteStaffr_Custom_Instructions::stored() ),
				'pages' => self::pages_read(),
			);
			$agent['contact'] = array( 'value' => SiteStaffr_Contact_Details::app_value( self::contact_choice() ) );
			$agent['mode']   = self::mode_label();
			$agent['emails'] = class_exists( 'SiteStaffr_Email_Recipients' ) ? SiteStaffr_Email_Recipients::all_for( SiteStaffr_Email_Recipients::EVENT_CONVERSATION ) : array();
		}
		if ( 'hours' === $screen ) {
			$agent['hours'] = array(
				'form' => isset( $form['hours'] ) ? $form['hours'] : self::hours_form(),
				'tz'   => self::timezone_label(),
			);
		}
		if ( 'contact' === $screen ) {
			$choice           = self::contact_choice();
			$agent['contact'] = array( 'choice' => isset( $form['choice'] ) ? (string) $form['choice'] : ( 'off' === $choice ? '' : $choice ) );
			$agent['contact']['off'] = 'off' === $choice;
		}
		if ( 'knows' === $screen ) {
			$agent['knows'] = array(
				'facts'   => SiteStaffr_Manual_Knowledge::facts(),
				'total'   => SiteStaffr_Manual_Knowledge::count(),
				'rules'   => SiteStaffr_Custom_Instructions::stored(),
				'limit'   => (int) SiteStaffr_Admin::current_custom_instructions_limit(),
				'pages'   => self::pages_read(),
				'changed' => self::pages_changed(),
				'reading' => SiteStaffr_Identity_Job::is_running(),
			);
		}
		if ( 'note' === $screen ) {
			$agent['note'] = self::note( $form );
		}
		return $agent;
	}

	/**
	 * The fact or instruction the note screen adds or edits; null when the one named is gone.
	 *
	 * @param array $form Posted values to show again.
	 * @return array|null {kind, id, title, text, limit}
	 */
	private static function note( array $form ) {
		$kind = isset( $form['kind'] ) ? (string) $form['kind'] : self::get_key( 'kind' );
		$kind = 'rule' === $kind ? 'rule' : 'fact';
		$id   = isset( $form['id'] ) ? (string) $form['id'] : self::get_key( 'id' );
		$note = array(
			'kind'  => $kind,
			'id'    => '',
			'title' => '',
			'text'  => '',
			'limit' => 'rule' === $kind ? (int) SiteStaffr_Admin::current_custom_instructions_limit() : 0,
			'count' => 'rule' === $kind ? count( SiteStaffr_Custom_Instructions::stored() ) : 0,
		);
		if ( '' !== $id ) {
			$found = 'rule' === $kind ? self::find_rule( $id ) : SiteStaffr_Manual_Knowledge::find( $id );
			if ( null === $found ) {
				return null;
			}
			$note['id']    = (string) $found['id'];
			$note['title'] = isset( $found['title'] ) ? (string) $found['title'] : '';
			$note['text']  = (string) $found['text'];
		}
		if ( isset( $form['text'] ) ) {
			$note['title'] = isset( $form['title'] ) ? (string) $form['title'] : '';
			$note['text']  = (string) $form['text'];
		}
		return $note;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Changes (POST, only through SiteStaffr_App::dispatch()).
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The handlers SiteStaffr_App::boot() registers, one per action.
	 *
	 * @return array<string,callable>
	 */
	public static function handlers() {
		$out = array();
		foreach ( self::HANDLERS as $action => $method ) {
			$out[ $action ] = array( __CLASS__, $method );
		}
		return $out;
	}

	/** `save_hours`: Set hours or Open 24/7, saved as wp-admin saves them. */
	public static function handle_save_hours() {
		$post  = self::post();
		$hours = self::hours_from_post( $post );
		if ( is_wp_error( $hours ) ) {
			self::show( 'hours', array( 'hours' => self::posted_hours_form( $post ) ), $hours->get_error_message(), 422 );
		}
		$saved = SiteStaffr_Business_Hours::save( $hours );
		if ( is_wp_error( $saved ) ) {
			self::show( 'hours', array( 'hours' => self::posted_hours_form( $post ) ), $saved->get_error_message(), 422 );
		}
		self::back( '', 'hours' );
	}

	/** `save_contact_details`: Phone, Phone and email or Email, saved as wp-admin saves it. Turning asking off stays in WordPress. */
	public static function handle_save_contact_details() {
		$post   = self::post();
		$choice = isset( $post['choice'] ) && is_string( $post['choice'] ) ? $post['choice'] : '';
		if ( 'off' === $choice || ! SiteStaffr_Contact_Details::save( $choice ) ) {
			self::show( 'contact', array( 'choice' => '' ), __( 'Pick one of the three.', 'sitestaffr' ), 422 );
		}
		self::back( 'contact', 'contact' );
	}

	/** `add_note`: add or change a fact ("Facts you added") or an instruction ("How it should act"). */
	public static function handle_add_note() {
		$post  = self::post();
		$kind  = isset( $post['kind'] ) && 'rule' === $post['kind'] ? 'rule' : 'fact';
		$id    = isset( $post['id'] ) && is_scalar( $post['id'] ) ? (string) $post['id'] : '';
		$title = isset( $post['title'] ) && is_string( $post['title'] ) ? $post['title'] : '';
		$text  = isset( $post['text'] ) && is_string( $post['text'] ) ? $post['text'] : '';

		if ( 'rule' === $kind ) {
			$result = SiteStaffr_Custom_Instructions::save( $text, $id );
		} elseif ( '' !== $id ) {
			$result = SiteStaffr_Manual_Knowledge::replace( $id, $title, $text );
		} else {
			$result = SiteStaffr_Manual_Knowledge::add( 0, $title, $text );
		}
		if ( is_wp_error( $result ) ) {
			self::show(
				'note',
				array(
					'kind'  => $kind,
					'id'    => $id,
					'title' => $title,
					'text'  => $text,
				),
				$result->get_error_message(),
				422
			);
		}
		self::back( 'knows', $kind );
	}

	/** `remove_note`: remove a fact or an instruction. */
	public static function handle_remove_note() {
		$post   = self::post();
		$kind   = isset( $post['kind'] ) && 'rule' === $post['kind'] ? 'rule' : 'fact';
		$id     = isset( $post['id'] ) && is_scalar( $post['id'] ) ? (string) $post['id'] : '';
		$result = 'rule' === $kind ? SiteStaffr_Custom_Instructions::delete( $id ) : SiteStaffr_Manual_Knowledge::remove( $id );
		if ( is_wp_error( $result ) ) {
			self::show( 'knows', array(), $result->get_error_message(), 422 );
		}
		self::back( 'knows', 'removed' );
	}

	/**
	 * `answer_question`: the answer becomes a fact, which clears the question. Its title is the Title
	 * field, filled in with the question as wp-admin's form is; a page sent without the field (an
	 * older page) takes the question, cut to fit.
	 */
	public static function handle_answer_question() {
		$post     = self::post();
		$hash     = isset( $post['question'] ) && is_string( $post['question'] ) ? $post['question'] : '';
		$text     = isset( $post['text'] ) && is_string( $post['text'] ) ? $post['text'] : '';
		$question = self::find_question( self::open_questions(), $hash );
		if ( null === $question ) {
			self::show( 'questions', array(), __( 'That question could not be found.', 'sitestaffr' ), 409 );
		}
		$title  = isset( $post['title'] ) && is_string( $post['title'] ) ? $post['title'] : SiteStaffr_Manual_Knowledge::title_from( $question['text'] );
		$result = SiteStaffr_Manual_Knowledge::add( 0, $title, $text, $question['text'] );
		if ( is_wp_error( $result ) ) {
			self::show(
				'answer',
				array(
					'question' => $hash,
					'title'    => $title,
					'text'     => $text,
				),
				$result->get_error_message(),
				422
			);
		}
		self::back( 'questions', 'answer' );
	}

	/** `dismiss_question` ("Not needed"): it leaves the list for good, as on the Dashboard. */
	public static function handle_dismiss_question() {
		$post     = self::post();
		$hash     = isset( $post['question'] ) && is_string( $post['question'] ) ? $post['question'] : '';
		$question = self::find_question( self::open_questions(), $hash );
		if ( null === $question || ! SiteStaffr_Coaching::dismiss( $question['text'] ) ) {
			self::show( 'questions', array(), __( 'That question could not be found.', 'sitestaffr' ), 409 );
		}
		self::back( 'questions', 'dismissed' );
	}

	/**
	 * `read_again`: the same job wp-admin's "update from your website" starts, for changed pages only
	 * and writing no summary or profile, so it spends nothing a page edit would not. Its own guards
	 * hold: a run in flight is not started again, the daily limit refuses, and nothing changed is
	 * "up to date".
	 */
	public static function handle_read_again() {
		$state  = SiteStaffr_Identity_Job::start( false, 'changed', 'none' );
		$status = isset( $state['status'] ) ? (string) $state['status'] : '';
		$code   = isset( $state['error_code'] ) ? (string) $state['error_code'] : '';
		if ( 'up_to_date' === $status ) {
			self::back( 'knows', 'up_to_date' );
		}
		if ( 'failed' === $status ) {
			self::back( 'knows', 'scan_rate_limited' === $code ? 'limited' : 'not_read' );
		}
		self::back( 'knows', 'reading' );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Hours.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Every time the editors offer, every half hour: "12:00 AM" to "11:30 PM".
	 *
	 * @return string[]
	 */
	public static function times() {
		$out = array();
		for ( $h = 0; $h < 24; $h++ ) {
			foreach ( array( 0, 30 ) as $m ) {
				$out[] = sprintf( '%d:%02d %s', 0 === $h % 12 ? 12 : $h % 12, $m, $h < 12 ? 'AM' : 'PM' );
			}
		}
		return $out;
	}

	/**
	 * The display string a Save posts: "24/7", or "Mon: 7:30 AM-6:00 PM, …, Sun: Closed", the
	 * format the wp-admin editors write. A time must be a clock time, as the editors' lists hold.
	 *
	 * @param array $post Posted fields.
	 * @return string|WP_Error
	 */
	public static function hours_from_post( array $post ) {
		if ( isset( $post['mode'] ) && 'always' === $post['mode'] ) {
			return '24/7';
		}
		$parts = array();
		foreach ( self::DAYS as $key => $name ) {
			if ( empty( $post['open'][ $key ] ) ) {
				$parts[] = $name . ': Closed';
				continue;
			}
			$start = isset( $post['start'][ $key ] ) && is_string( $post['start'][ $key ] ) ? trim( $post['start'][ $key ] ) : '';
			$end   = isset( $post['end'][ $key ] ) && is_string( $post['end'][ $key ] ) ? trim( $post['end'][ $key ] ) : '';
			if ( ! self::is_clock( $start ) || ! self::is_clock( $end ) ) {
				/* translators: %s: short day name, e.g. "Mon". */
				return new WP_Error( 'invalid_time', sprintf( __( 'Pick an opening and a closing time for %s.', 'sitestaffr' ), $name ) );
			}
			$parts[] = $name . ': ' . $start . '-' . $end;
		}
		return implode( ', ', $parts );
	}

	/** "7:30 AM" and the like. */
	private static function is_clock( $value ) {
		return 1 === preg_match( '/^(1[0-2]|[1-9]):[0-5][0-9] (AM|PM)\z/', (string) $value );
	}

	/**
	 * What the Hours screen starts from: the saved hours when they read as days or 24/7, else
	 * weekdays 9 to 5 with a note that the saved words will be replaced.
	 *
	 * @return array{mode:string,days:array,unread:string}
	 */
	public static function hours_form() {
		$form = array(
			'mode'   => 'set',
			'days'   => array(),
			'unread' => '',
		);
		foreach ( array_keys( self::DAYS ) as $key ) {
			$weekday              = ! in_array( $key, array( 'sat', 'sun' ), true );
			$form['days'][ $key ] = array(
				'open'  => $weekday,
				'start' => '9:00 AM',
				'end'   => '5:00 PM',
			);
		}
		$state = SiteStaffr_Business_Hours::get_state();
		if ( SiteStaffr_Business_Hours::ALWAYS_OPEN === $state ) {
			$form['mode'] = 'always';
		} elseif ( 'configured' === $state ) {
			foreach ( SiteStaffr_Business_Hours::get_schedule() as $key => $day ) {
				if ( ! isset( $form['days'][ $key ] ) ) {
					continue;
				}
				$form['days'][ $key ]['open'] = ! empty( $day['open'] );
				if ( ! empty( $day['open'] ) ) {
					$form['days'][ $key ]['start'] = self::clock( $day['start'] );
					$form['days'][ $key ]['end']   = self::clock( $day['end'] );
				}
			}
		} else {
			$form['unread'] = SiteStaffr_Business_Hours::get_display_string();
		}
		return $form;
	}

	/**
	 * The Hours screen as it was posted, to show again with a refusal.
	 *
	 * @param array $post Posted fields.
	 * @return array hours_form() shape.
	 */
	private static function posted_hours_form( array $post ) {
		$form = array(
			'mode'   => isset( $post['mode'] ) && 'always' === $post['mode'] ? 'always' : 'set',
			'days'   => array(),
			'unread' => '',
		);
		foreach ( array_keys( self::DAYS ) as $key ) {
			$form['days'][ $key ] = array(
				'open'  => ! empty( $post['open'][ $key ] ),
				'start' => isset( $post['start'][ $key ] ) && is_string( $post['start'][ $key ] ) ? $post['start'][ $key ] : '9:00 AM',
				'end'   => isset( $post['end'][ $key ] ) && is_string( $post['end'][ $key ] ) ? $post['end'][ $key ] : '5:00 PM',
			);
		}
		return $form;
	}

	/** "08:30" to "8:30 AM". */
	private static function clock( $hm ) {
		$parts = explode( ':', (string) $hm );
		$hour  = (int) $parts[0];
		$min   = isset( $parts[1] ) ? (int) $parts[1] : 0;
		return sprintf( '%d:%02d %s', $hour % 12 ? $hour % 12 : 12, $min, $hour >= 12 ? 'PM' : 'AM' );
	}

	/**
	 * The Hours row's second line: "Open now · until 6 PM", "Closed now · opens tomorrow at
	 * 7:30 AM", "Open 24/7", the saved words when they are not days, or "Not set".
	 *
	 * @param DateTimeImmutable|null $now Test hook.
	 * @return string
	 */
	public static function hours_line( $now = null ) {
		$state = SiteStaffr_Business_Hours::get_state();
		if ( SiteStaffr_Business_Hours::ALWAYS_OPEN === $state ) {
			return __( 'Open 24/7', 'sitestaffr' );
		}
		if ( 'configured' !== $state ) {
			$raw = SiteStaffr_Business_Hours::get_display_string();
			return '' === $raw ? __( 'Not set', 'sitestaffr' ) : ( mb_strlen( $raw ) > 60 ? mb_substr( $raw, 0, 59 ) . '…' : $raw );
		}
		if ( SiteStaffr_Business_Hours::timezone_unset() ) {
			return __( 'Set · pick a time zone in WordPress', 'sitestaffr' );
		}
		$status = SiteStaffr_Business_Hours::open_status_for( SiteStaffr_Business_Hours::get_schedule(), null === $now ? new DateTimeImmutable( 'now', wp_timezone() ) : $now );
		if ( null === $status ) {
			return __( 'Set', 'sitestaffr' );
		}
		$line = rtrim( (string) $status['summary'], '.' );
		$line = preg_replace( '/^(Open now|Closed now)\.?\s+/', '$1 · ', $line );
		$line = str_replace( '· Opens', '· opens', $line );
		return preg_replace( '/\b(\d{1,2}):00 (AM|PM)\b/', '$1 $2', $line );
	}

	/**
	 * "Mountain Time" and the like for the line under the days; '' while the site has no zone.
	 *
	 * @return string
	 */
	public static function timezone_label() {
		if ( SiteStaffr_Business_Hours::timezone_unset() ) {
			return '';
		}
		$zone  = trim( (string) get_option( 'timezone_string', '' ) );
		$names = array(
			'America/New_York'             => __( 'Eastern Time', 'sitestaffr' ),
			'America/Detroit'              => __( 'Eastern Time', 'sitestaffr' ),
			'America/Indiana/Indianapolis' => __( 'Eastern Time', 'sitestaffr' ),
			'America/Kentucky/Louisville'  => __( 'Eastern Time', 'sitestaffr' ),
			'America/Chicago'              => __( 'Central Time', 'sitestaffr' ),
			'America/Denver'               => __( 'Mountain Time', 'sitestaffr' ),
			'America/Boise'                => __( 'Mountain Time', 'sitestaffr' ),
			'America/Phoenix'              => __( 'Mountain Time', 'sitestaffr' ),
			'America/Los_Angeles'          => __( 'Pacific Time', 'sitestaffr' ),
			'America/Anchorage'            => __( 'Alaska Time', 'sitestaffr' ),
			'Pacific/Honolulu'             => __( 'Hawaii Time', 'sitestaffr' ),
			'America/Puerto_Rico'          => __( 'Atlantic Time', 'sitestaffr' ),
		);
		if ( isset( $names[ $zone ] ) ) {
			return $names[ $zone ];
		}
		if ( '' !== $zone ) {
			$parts = explode( '/', $zone );
			/* translators: %s: a city, e.g. "London". */
			return sprintf( __( '%s time', 'sitestaffr' ), str_replace( '_', ' ', end( $parts ) ) );
		}
		$offset = (float) get_option( 'gmt_offset', 0 );
		$hours  = (int) floor( abs( $offset ) );
		$mins   = (int) round( ( abs( $offset ) - $hours ) * 60 );
		return 'UTC' . ( $offset < 0 ? '-' : '+' ) . $hours . ( $mins ? sprintf( ':%02d', $mins ) : '' );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Questions.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The questions the agent couldn't answer in the last seven days, still open: the Dashboard's
	 * own tally over the window Home counts, without the ones answered or marked Not needed.
	 *
	 * @return array<int,array{text:string,count:int,last_ts:int,hash:string}>
	 */
	public static function open_questions() {
		if ( ! class_exists( 'SiteStaffr_Admin_View_Query_Service' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		}
		$now   = time();
		$since = $now - self::QUESTION_DAYS * DAY_IN_SECONDS;
		$hours = SiteStaffr_Weekly_Summary::closed_checker();
		$asked = SiteStaffr_Dashboard_Report::tally_start( wp_timezone(), $hours['fn'] );
		$query = new SiteStaffr_Admin_View_Query_Service();
		$query->each_report_chunk(
			$since,
			$now,
			function ( array $rows ) use ( &$asked ) {
				SiteStaffr_Dashboard_Report::tally_add( $asked, $rows );
			}
		);
		$out = array();
		foreach ( SiteStaffr_Dashboard_Report::tally_questions( $asked, SiteStaffr_Coaching::resolved(), PHP_INT_MAX, SiteStaffr_Coaching::dismissed() ) as $q ) {
			$q['hash'] = self::question_hash( $q['text'] );
			$out[]     = $q;
		}
		return $out;
	}

	/**
	 * A question's name in URLs and forms: never its words.
	 *
	 * @param string $text The question.
	 * @return string 32 hex characters.
	 */
	public static function question_hash( $text ) {
		return md5( 'sitestaffr-question|' . SiteStaffr_Dashboard_Report::question_key( $text ) );
	}

	/**
	 * One open question by its hash; null when it is not waiting.
	 *
	 * @param array $questions open_questions().
	 * @param mixed $hash      The posted or linked hash.
	 * @return array|null
	 */
	public static function find_question( array $questions, $hash ) {
		if ( ! is_string( $hash ) || ! preg_match( '/^[0-9a-f]{32}\z/', $hash ) ) {
			return null;
		}
		foreach ( $questions as $q ) {
			if ( hash_equals( $q['hash'], $hash ) ) {
				return $q;
			}
		}
		return null;
	}

	/**
	 * "Asked by 3 visitors, yesterday".
	 *
	 * @param array $q   A question.
	 * @param int   $now Clock, for tests.
	 * @return string
	 */
	public static function asked_line( array $q, $now = 0 ) {
		$tz    = wp_timezone();
		$today = new DateTimeImmutable( '@' . ( $now ? (int) $now : time() ) );
		$then  = new DateTimeImmutable( '@' . (int) $q['last_ts'] );
		$days  = (int) $today->setTimezone( $tz )->setTime( 0, 0 )->diff( $then->setTimezone( $tz )->setTime( 0, 0 ) )->days;
		if ( 0 === $days ) {
			$when = __( 'today', 'sitestaffr' );
		} elseif ( 1 === $days ) {
			$when = __( 'yesterday', 'sitestaffr' );
		} else {
			/* translators: %d: days ago. */
			$when = sprintf( __( '%d days ago', 'sitestaffr' ), $days );
		}
		/* translators: 1: visitors who asked, 2: "yesterday" or "3 days ago". */
		return sprintf( _n( 'Asked by %1$d visitor, %2$s', 'Asked by %1$d visitors, %2$s', (int) $q['count'], 'sitestaffr' ), (int) $q['count'], $when );
	}

	/* ---------------------------------------------------------------------------------------------
	 * The rest of the tab.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The newest finished draft, with a review link that lasts a day; null for none (or Free, which
	 * has no Blog Agent). The link opens the Blog Agent's own no-login review page.
	 *
	 * @return array{count:int,title:string,url:string}|null
	 */
	private static function post_to_review() {
		if ( SiteStaffr_Billing_State::is_free_plan() ) {
			return null;
		}
		if ( ! class_exists( 'SiteStaffr_Admin_View_Query_Service' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		}
		$month = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'first day of this month' )->setTime( 0, 0, 0 )->format( 'Y-m-d H:i:s' );
		$blog  = ( new SiteStaffr_Admin_View_Query_Service() )->get_blog_dashboard_counts( $month );
		$count = isset( $blog['waiting'] ) ? max( 0, (int) $blog['waiting'] ) : 0;
		if ( $count < 1 ) {
			return null;
		}
		$id  = isset( $blog['latest_id'] ) ? (int) $blog['latest_id'] : 0;
		// The App's own scope: Reset the App link ends this link with the App's others (plugin #723).
		$url = $id > 0 && class_exists( 'SiteStaffr_Magic_Link' ) && class_exists( 'SiteStaffr_Blog_Review' )
			? SiteStaffr_Magic_Link::generate_scoped_url( SiteStaffr_Blog_Review::APP_SCOPE, $id, SiteStaffr_Blog_Review::QUERY_KEY, self::REVIEW_LINK_TTL )
			: '';
		return array(
			'count' => $count,
			'title' => isset( $blog['latest_title'] ) ? trim( (string) $blog['latest_title'] ) : '',
			'url'   => (string) $url,
		);
	}

	/** Pages the agent has read (hand-added facts are not pages). */
	private static function pages_read() {
		$stats = SiteStaffr_Knowledge_Manager::get_stats();
		return isset( $stats['total_posts'] ) ? (int) $stats['total_posts'] : 0;
	}

	/**
	 * Pages new or edited since the agent read them: Settings' own cached count.
	 *
	 * @return int
	 */
	private static function pages_changed() {
		$cached = get_transient( SiteStaffr_Admin::NEEDS_INDEX_COUNT_TRANSIENT );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$admin = new SiteStaffr_Admin( 'sitestaffr', SITESTAFFR_VERSION );
		return (int) $admin->count_content_needing_index();
	}

	/** The choice in force: what the Contact details row and screen start from. */
	private static function contact_choice() {
		$settings = get_option( 'sitestaffr_settings', array() );
		return SiteStaffr_Contact_Details::get( is_array( $settings ) ? $settings : array() );
	}

	/** "Text and voice", "Text chat" or "Voice chat": how the widget answers. */
	private static function mode_label() {
		$signals = SiteStaffr_Header_Status::signals();
		$mode    = isset( $signals['mode'] ) ? (string) $signals['mode'] : 'both';
		return 'text' === $mode ? __( 'Text chat', 'sitestaffr' ) : ( 'voice' === $mode ? __( 'Voice chat', 'sitestaffr' ) : __( 'Text and voice', 'sitestaffr' ) );
	}

	/**
	 * One instruction by id; null when there is none.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	private static function find_rule( $id ) {
		$id = sanitize_key( (string) $id );
		foreach ( SiteStaffr_Custom_Instructions::stored() as $rule ) {
			if ( '' !== $id && strtolower( $rule['id'] ) === $id ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * The line a finished change shows, from a fixed list; '' for anything else.
	 *
	 * @param string $key The `saved` query value.
	 * @return string
	 */
	public static function saved_text( $key ) {
		$lines = array(
			'hours'      => __( 'Hours saved. Your agent uses them from the next conversation.', 'sitestaffr' ),
			'contact'    => __( 'Saved. Your agent uses it from the next conversation.', 'sitestaffr' ),
			'fact'       => __( 'Saved. Your agent uses it from the next conversation.', 'sitestaffr' ),
			'rule'       => __( 'Saved. Your agent follows it from the next conversation.', 'sitestaffr' ),
			'answer'     => __( 'Answer saved. Your agent uses it from the next conversation.', 'sitestaffr' ),
			'removed'    => __( 'Removed.', 'sitestaffr' ),
			'dismissed'  => __( 'Done. That question won\'t come back.', 'sitestaffr' ),
			'reading'    => __( 'Reading your changed pages now. This takes a few minutes.', 'sitestaffr' ),
			'up_to_date' => __( 'Nothing changed since it last read your pages.', 'sitestaffr' ),
			'limited'    => __( 'It has read your pages as often as it can today. Try again tomorrow.', 'sitestaffr' ),
			'not_read'   => __( 'It couldn\'t read your pages just now. Try again later.', 'sitestaffr' ),
		);
		return isset( $lines[ $key ] ) ? $lines[ $key ] : '';
	}

	/* ---------------------------------------------------------------------------------------------
	 * Request helpers.
	 * ------------------------------------------------------------------------------------------- */

	/** @return array The posted fields, unslashed. dispatch() already checked app_csrf. */
	private static function post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- SiteStaffr_App::dispatch() checked app_csrf before any handler runs.
		$post = wp_unslash( $_POST );
		return is_array( $post ) ? $post : array();
	}

	/**
	 * One plain query value: letters, digits, `_` and `-` only.
	 *
	 * @param string $key Query key.
	 * @return string
	 */
	private static function get_key( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, reduced to a key.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * Back to a screen after a change (303), with the line that says what happened.
	 *
	 * @param string $view  '' for the tab, or a screen.
	 * @param string $saved A saved_text() key.
	 */
	private static function back( $view, $saved ) {
		$args = array( 'tab' => 'agent' );
		if ( '' !== $view ) {
			$args['view'] = $view;
		}
		$args['saved'] = $saved;
		wp_safe_redirect( add_query_arg( $args, SiteStaffr_App::page_url() ), 303 );
		exit;
	}
}
