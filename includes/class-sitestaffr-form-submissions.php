<?php
/**
 * Forms sent from a page (#466): answers in, one lead row out.
 *
 * A submission is a calls row with service_type 'form'. It is never billable, never reaches
 * the AI (the recap is the answers, built here) and never fires sitestaffr_call_completed,
 * so no conversation pipeline runs. Only the lead email and the Salesforce push follow, after
 * the response. Every decision keys off the field TYPE from SiteStaffr_Form_Fields::resolve(),
 * never a field key name.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- one insert into the plugin's own table.
class SiteStaffr_Form_Submissions {

	const MAX_LENGTHS = array(
		'name'          => 120,
		'email'         => 191,
		'phone'         => 40,
		'website'       => 255,
		'business_name' => 150,
		'address'       => 300,
		'date'          => 40,
		'number'        => 30,
		'choice'        => 200,
		'text'          => 500,
		'long_answer'   => 5000,
		'checkbox'      => 10,
	);
	const DEFAULT_MAX    = 500;
	const MIN_FILL_MS    = 3000;
	const MAX_BODY_BYTES = 32768;
	const PREVIEW_CHARS  = 140;
	const LABEL_CHARS    = 120;
	/** Not autoloaded: array( 'last' => unix time, 'count' => leads saved without an email in the last 24 hours ). */
	const THROTTLE_OPTION = 'sitestaffr_form_throttle_notice';

	public static function max_length( $field ) {
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		return isset( self::MAX_LENGTHS[ $type ] ) ? self::MAX_LENGTHS[ $type ] : self::DEFAULT_MAX;
	}

	/**
	 * The visitor-facing message for one field. The renderer prints the same strings into the
	 * page (data-msg-*), so the browser and the server always say the same thing.
	 */
	public static function message( $field, $kind, $lang = '' ) {
		$validate = isset( $field['validate'] ) ? (string) $field['validate'] : 'text';
		$say      = function ( $key, $fallback ) use ( $lang ) {
			return class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::text( $key, (string) $lang, $fallback ) : $fallback;
		};
		$phrase   = isset( $field['phrase'] ) && '' !== $field['phrase'] ? (string) $field['phrase'] : '';

		if ( 'required' === $kind && isset( $field['type'] ) && 'checkbox' === $field['type'] ) {
			return $say( 'tick_box', __( 'Please tick the box to continue.', 'sitestaffr' ) );
		}

		if ( 'too_long' === $kind ) {
			/* translators: %d: maximum number of characters. */
			return sprintf( $say( 'too_long', __( 'This answer is too long. Please keep it under %d characters.', 'sitestaffr' ) ), self::max_length( $field ) );
		}

		if ( 'invalid' === $kind ) {
			$invalid = array(
				'email'  => array( 'invalid_email', __( 'This email looks incomplete.', 'sitestaffr' ) ),
				'phone'  => array( 'invalid_phone', __( 'This phone number looks incomplete.', 'sitestaffr' ) ),
				'url'    => array( 'invalid_url', __( "This web address doesn't look right.", 'sitestaffr' ) ),
				'number' => array( 'invalid_number', __( 'Please enter a number.', 'sitestaffr' ) ),
				'choice' => array( 'invalid_choice', __( 'Please pick one of the options.', 'sitestaffr' ) ),
			);
			if ( isset( $invalid[ $validate ] ) ) {
				return $say( $invalid[ $validate ][0], $invalid[ $validate ][1] );
			}
		}

		if ( 'choice' === $validate ) {
			return $say( 'pick_one', __( 'Please pick one.', 'sitestaffr' ) );
		}
		// A label that is a whole question, or any label the owner wrote themselves on a page in a
		// language other than English, has no phrase to complete "Escribe %s." with (#701, #766).
		if ( '' === $phrase && '' !== (string) $lang && 'en' !== $lang && class_exists( 'SiteStaffr_Page_Language' ) && SiteStaffr_Page_Language::is_supported( $lang ) ) {
			return $say( 'answer_question', __( 'Please answer this question.', 'sitestaffr' ) );
		}
		if ( '' === $phrase ) {
			$phrase = $say( 'an_answer', __( 'an answer', 'sitestaffr' ) );
		}
		/* translators: %s: what is missing, e.g. "your phone number". */
		return sprintf( $say( 'add', __( 'Please add %s.', 'sitestaffr' ) ), $phrase );
	}

	/**
	 * Check the answers against the form. Only the form's own fields are read; anything else in
	 * the request is ignored. Values are stored exactly as typed (trimmed; single-line fields
	 * lose line breaks) and escaped wherever they are shown.
	 *
	 * @return array{clean:array,errors:array} Both keyed by field key.
	 */
	public static function validate( $form, $answers, $lang = '' ) {
		$answers = is_array( $answers ) ? $answers : array();
		$clean   = array();
		$errors  = array();

		foreach ( SiteStaffr_Forms::resolved_fields( $form, $lang ) as $field ) {
			$key   = $field['key'];
			$value = isset( $answers[ $key ] ) && is_scalar( $answers[ $key ] ) ? (string) $answers[ $key ] : '';
			$value = str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), wp_check_invalid_utf8( $value ) );
			$value = 'long_answer' === $field['type'] ? trim( $value ) : trim( str_replace( "\n", ' ', $value ) );

			// A Checkbox is Yes or No. Required means the box must be ticked, so No is the same as
			// nothing; optional and unticked is stored as No, never as blank.
			if ( 'checkbox' === $field['type'] && ( '' === $value || 'No' === $value ) ) {
				if ( ! empty( $field['required'] ) ) {
					$errors[ $key ] = self::message( $field, 'required', $lang );
					$clean[ $key ]  = '';
				} else {
					$clean[ $key ] = 'No';
				}
				continue;
			}

			if ( '' === $value ) {
				if ( ! empty( $field['required'] ) ) {
					$errors[ $key ] = self::message( $field, 'required', $lang );
				}
				$clean[ $key ] = '';
				continue;
			}

			if ( mb_strlen( $value, 'UTF-8' ) > self::max_length( $field ) ) {
				$errors[ $key ] = self::message( $field, 'too_long', $lang );
				continue;
			}

			if ( ! self::passes( $field, $value ) ) {
				$errors[ $key ] = self::message( $field, 'invalid', $lang );
				continue;
			}

			$clean[ $key ] = $value;
		}

		return array(
			'clean'  => $clean,
			'errors' => $errors,
		);
	}

	private static function passes( $field, $value ) {
		switch ( $field['validate'] ) {
			case 'email':
				return sanitize_email( $value ) === $value && false !== is_email( $value );
			case 'phone':
				// A phone number has no tags in it; the value reaches emails and a CRM.
				if ( false !== strpos( $value, '<' ) || false !== strpos( $value, '>' ) ) {
					return false;
				}
				$digits = strlen( preg_replace( '/\D+/', '', $value ) );
				return $digits >= 7 && $digits <= 15;
			case 'url':
				$candidate = preg_match( '#^https?://#i', $value ) ? $value : 'https://' . $value;
				$host      = (string) wp_parse_url( $candidate, PHP_URL_HOST );
				return false === strpos( $value, ' ' ) && false !== filter_var( $candidate, FILTER_VALIDATE_URL ) && false !== strpos( $host, '.' );
			case 'number':
				return is_numeric( str_replace( array( ',', ' ' ), '', $value ) );
			case 'choice':
				// The page form posts the main-language option whatever language it shows (#701).
				$options = isset( $field['option_values'] ) ? $field['option_values'] : ( isset( $field['settings']['options'] ) && is_array( $field['settings']['options'] ) ? $field['settings']['options'] : array() );
				return empty( $options ) || in_array( $value, $options, true );
		}
		return true;
	}

	/** Lead columns, found by field TYPE (a form may call its phone field `mobile`). */
	public static function lead_fields( $form, $clean ) {
		$lead = array(
			'lead_name'     => '',
			'lead_phone'    => '',
			'lead_email'    => '',
			'lead_interest' => '',
		);

		foreach ( SiteStaffr_Forms::resolved_fields( $form ) as $field ) {
			$value = isset( $clean[ $field['key'] ] ) ? (string) $clean[ $field['key'] ] : '';
			if ( '' === $value ) {
				continue;
			}
			if ( 'name' === $field['type'] && '' === $lead['lead_name'] ) {
				$lead['lead_name'] = mb_substr( class_exists( 'SiteStaffr_Leads' ) ? SiteStaffr_Leads::normalize_name( $value ) : $value, 0, 191, 'UTF-8' );
			} elseif ( 'phone' === $field['type'] && '' === $lead['lead_phone'] ) {
				$lead['lead_phone'] = mb_substr( class_exists( 'SiteStaffr_Leads' ) ? SiteStaffr_Leads::normalize_phone( $value ) : $value, 0, 64, 'UTF-8' );
			} elseif ( 'email' === $field['type'] && '' === $lead['lead_email'] ) {
				$lead['lead_email'] = mb_substr( $value, 0, 191, 'UTF-8' );
			} elseif ( 'choice' === $field['type'] && '' === $lead['lead_interest'] ) {
				$lead['lead_interest'] = $value;
			}
		}

		if ( '' === $lead['lead_interest'] ) {
			$lead['lead_interest'] = isset( $form['name'] ) ? (string) $form['name'] : '';
		}

		return $lead;
	}

	/**
	 * The recap: one sentence, then one flat list of the answers. The middleware's lead email
	 * turns a trailing flat <ul> into its detail rows (labels up to 40 characters, no ':' or
	 * '<'; values may hold <br>), so this shape needs no middleware change.
	 */
	public static function recap_html( $form, $clean, $context ) {
		$name = isset( $form['name'] ) && '' !== $form['name'] ? (string) $form['name'] : __( 'contact', 'sitestaffr' );
		$url  = isset( $context['page_url'] ) ? (string) $context['page_url'] : '';

		if ( '' !== $url ) {
			$page = SiteStaffr_Call_Manager::source_page_name( $url, isset( $context['page_title'] ) ? $context['page_title'] : '', array( get_bloginfo( 'name' ) ), home_url( '/' ) );
			/* translators: 1: form name, 2: linked page name. */
			$lead_in = sprintf( __( 'Sent the %1$s form on %2$s.', 'sitestaffr' ), esc_html( $name ), '<a href="' . esc_url( $url ) . '">' . esc_html( $page ) . '</a>' );
		} else {
			/* translators: %s: form name. */
			$lead_in = sprintf( __( 'Sent the %s form.', 'sitestaffr' ), esc_html( $name ) );
		}
		if ( isset( $context['check'] ) && SiteStaffr_Spam_Check::NOT_VERIFIED === $context['check'] ) {
			$lead_in .= ' ' . esc_html__( 'Not verified: the spam check could not run, so check this one before you call.', 'sitestaffr' );
		}

		$items = '';
		foreach ( SiteStaffr_Forms::resolved_fields( $form ) as $field ) {
			$value = isset( $clean[ $field['key'] ] ) ? (string) $clean[ $field['key'] ] : '';
			if ( '' === $value ) {
				continue;
			}
			$label  = self::recap_label( (string) $field['label'] );
			$items .= '<li><strong>' . esc_html( $label ) . ':</strong> ' . str_replace( "\n", '<br>', esc_html( $value ) ) . '</li>';
		}

		return '<p>' . $lead_in . '</p>' . ( '' !== $items ? '<ul>' . $items . '</ul>' : '' );
	}

	/**
	 * A question's label for the recap. It is kept whole: a consent sentence cut at 40 characters
	 * read "I agree to receive calls and text messag: No" (found on staging, 1.72.0). Only a label
	 * past LABEL_CHARS is shortened, at a word, with an ellipsis. A closing period is dropped
	 * before the colon. ':' and '<' are removed so a label cannot fake a second answer row.
	 * The middleware links phone and email rows only for short plain labels, which still holds.
	 */
	private static function recap_label( $label ) {
		$label = rtrim( trim( str_replace( array( ':', '<' ), '', $label ) ), '.' );
		if ( mb_strlen( $label, 'UTF-8' ) <= self::LABEL_CHARS ) {
			return $label;
		}
		$cut   = mb_substr( $label, 0, self::LABEL_CHARS, 'UTF-8' );
		$space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false !== $space && $space > 0 ) {
			$cut = mb_substr( $cut, 0, $space, 'UTF-8' );
		}
		return rtrim( $cut, ' ,;.-' ) . "\u{2026}";
	}

	/**
	 * The calls row. `extra` holds the columns a not-yet-upgraded database may lack; submit()
	 * retries without them rather than lose the lead.
	 */
	public static function build_row( $form, $clean, $context ) {
		$now   = current_time( 'mysql' );
		$ip    = isset( $context['ip'] ) ? (string) $context['ip'] : '';
		$check = isset( $context['check'] ) ? (string) $context['check'] : SiteStaffr_Spam_Check::OFF;
		$url   = isset( $context['page_url'] ) ? (string) $context['page_url'] : '';
		$title = isset( $context['page_title'] ) ? mb_substr( (string) $context['page_title'], 0, 255, 'UTF-8' ) : '';

		$row = array_merge(
			array(
				'session_id'        => 'form_' . str_replace( '-', '', wp_generate_uuid4() ),
				'service_type'      => SiteStaffr_Call_Manager::FORM_SERVICE_TYPE,
				'persona'           => 'form',
				'visitor_ip'        => false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null,
				'call_status'       => 'completed',
				'is_billable'       => 0,
				'call_duration'     => 0,
				'started_at'        => time(),
				'ended_at'          => $now,
				'is_read'           => 0,
				'is_test_call'      => 0,
				'ai_summary'        => self::recap_html( $form, $clean, $context ),
				'is_qualified_lead' => 1,
				'source_page_url'   => '' !== $url ? $url : null,
				'source_page_title' => '' !== $title ? $title : null,
				'created_at'        => $now,
			),
			self::lead_fields( $form, $clean )
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		$answers = array();
		foreach ( SiteStaffr_Forms::resolved_fields( $form ) as $field ) {
			$answers[] = array(
				'key'   => $field['key'],
				'label' => $field['label'],
				'type'  => $field['type'],
				'value' => isset( $clean[ $field['key'] ] ) ? (string) $clean[ $field['key'] ] : '',
			);
		}

		$extra = array(
			'source_form'     => isset( $form['key'] ) ? (string) $form['key'] : '',
			'insights_at'     => $now,
			'form_submission' => wp_json_encode( self::submission_json( $answers, $check, $context ) ),
		);
		$visitor_id = isset( $context['visitor_id'] ) ? (string) $context['visitor_id'] : '';
		if ( '' !== $visitor_id ) {
			$extra['visitor_id'] = $visitor_id;
		}

		return array(
			'row'           => $row,
			'formats'       => $formats,
			'extra'         => $extra,
			'extra_formats' => array_fill( 0, count( $extra ), '%s' ),
		);
	}

	/** The stored JSON: the answers, the spam check result, and which side effects were skipped for volume. */
	private static function submission_json( $answers, $check, $context ) {
		$data = array( 'answers' => $answers, 'check' => $check );
		if ( ! empty( $context['throttled'] ) ) {
			$data['throttled'] = true; // Saved, but no email and no CRM push (site budget spent, or the 31-120 an hour unclear-refusal tier).
		}
		if ( ! empty( $context['email_skipped'] ) ) {
			$data['email_skipped'] = true; // Saved and pushed to the CRM, but no email (form emails capped at 30 an hour).
		}
		return $data;
	}

	/**
	 * Remember that a lead was saved without its email because of volume: only a timestamp and a
	 * count, in a non-autoloaded option, for the one calm line on the Spam protection card.
	 */
	public static function note_throttled() {
		$now   = time();
		$state = self::throttle_notice();
		$count = $state['count'] > 0 && $now - $state['last'] < DAY_IN_SECONDS ? $state['count'] + 1 : 1;
		update_option( self::THROTTLE_OPTION, array( 'last' => $now, 'count' => $count ), false );
	}

	/** @return array{last:int,count:int} */
	public static function throttle_notice() {
		$state = get_option( self::THROTTLE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'last'  => isset( $state['last'] ) ? (int) $state['last'] : 0,
			'count' => isset( $state['count'] ) ? (int) $state['count'] : 0,
		);
	}

	/** Leads saved without an email in the last 24 hours (0 when none). */
	public static function throttled_recently() {
		$state = self::throttle_notice();
		return $state['last'] > 0 && time() - $state['last'] < DAY_IN_SECONDS ? $state['count'] : 0;
	}

	/** @return int|WP_Error The new row id. */
	public static function submit( $form, $clean, $context ) {
		global $wpdb;
		$table = $wpdb->prefix . 'phoneease_calls';
		$built = self::build_row( $form, $clean, $context );

		// wpdb writes the whole failed query (the visitor's answers) to the PHP error log when an
		// insert fails, and the first attempt can fail on a column an old database lacks. Quiet it
		// for both attempts; our own log lines carry only the short database error, never the query.
		$was_suppressed = $wpdb->suppress_errors( true );
		try {
			$ok = $wpdb->insert( $table, $built['row'] + $built['extra'], array_merge( $built['formats'], $built['extra_formats'] ) );
			if ( false === $ok ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr Form: insert with the newer columns failed, retrying without them - ' . $wpdb->last_error );
				$ok = $wpdb->insert( $table, $built['row'], $built['formats'] );
			}
		} finally {
			$wpdb->suppress_errors( $was_suppressed );
		}
		if ( false === $ok ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Form: could not save a form submission - ' . $wpdb->last_error );
			return new WP_Error( 'sitestaffr_form_save', 'Could not save the submission' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * The lead email and the Salesforce push, after the visitor has their answer. A lead saved
	 * above the site's hourly budget skips one or both (see the endpoint).
	 */
	public static function follow_up( $call_id, $send_email = true, $push_crm = true ) {
		$call_id = (int) $call_id;
		$steps   = array();
		if ( $send_email ) {
			$steps[] = static function () use ( $call_id ) {
				if ( class_exists( 'SiteStaffr_Email_Notifications' ) ) {
					( new SiteStaffr_Email_Notifications() )->send_call_notification( $call_id, 'completed' );
				}
			};
		}
		if ( $push_crm ) {
			$steps[] = static function () use ( $call_id ) {
				if ( class_exists( 'SiteStaffr_Salesforce' ) ) {
					SiteStaffr_Salesforce::schedule_push( $call_id );
				}
			};
		}
		if ( empty( $steps ) ) {
			return;
		}
		SiteStaffr_Public_Conversation_Usage::run_after_response( $steps, $call_id );
	}

	/** The stored answers of a form row, or an empty list. */
	public static function answers( $call ) {
		$raw  = is_object( $call ) && isset( $call->form_submission ) ? (string) $call->form_submission : '';
		$data = '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || ! isset( $data['answers'] ) || ! is_array( $data['answers'] ) ) {
			return array();
		}

		$out = array();
		foreach ( $data['answers'] as $answer ) {
			if ( ! is_array( $answer ) || ! isset( $answer['key'], $answer['value'] ) ) {
				continue;
			}
			$out[] = array(
				'key'   => (string) $answer['key'],
				'label' => isset( $answer['label'] ) ? (string) $answer['label'] : (string) $answer['key'],
				'type'  => isset( $answer['type'] ) ? (string) $answer['type'] : 'text',
				'value' => (string) $answer['value'],
			);
		}
		return $out;
	}

	/**
	 * The answers the conversation page lists under Answers: everything but the contact (the
	 * contact card shows it) and blank answers. `display` is raw text; escape on output. A
	 * checkbox's display is 'yes' or 'no', and an unticked optional box is kept: "they said no".
	 */
	public static function display_answers( $call ) {
		$out = array();
		foreach ( self::answers( $call ) as $answer ) {
			if ( '' === $answer['value'] || in_array( $answer['type'], array( 'name', 'phone', 'email', 'business_name' ), true ) ) {
				continue;
			}
			$answer['label']   = rtrim( trim( $answer['label'] ), ':' );
			$answer['display'] = $answer['value'];
			if ( 'checkbox' === $answer['type'] ) {
				$answer['display'] = 'Yes' === $answer['value'] ? 'yes' : 'no';
			} elseif ( 'date' === $answer['type'] && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $answer['value'] ) ) {
				$ts = strtotime( $answer['value'] . ' 12:00:00 UTC' );
				if ( false !== $ts ) {
					$answer['display'] = wp_date( gmdate( 'Y', $ts ) === wp_date( 'Y' ) ? 'l, F j' : 'l, F j, Y', $ts, new DateTimeZone( 'UTC' ) ); // A calendar day, not a moment: never shifted by the site's time zone.
				}
			}
			$out[] = $answer;
		}
		return $out;
	}

	/** The company the visitor gave on the form, or ''. Raw text; escape on output. */
	public static function company( $call ) {
		foreach ( self::answers( $call ) as $answer ) {
			if ( 'business_name' === $answer['type'] && '' !== trim( $answer['value'] ) ) {
				return trim( $answer['value'] );
			}
		}
		return '';
	}

	/** The line under the name in the Conversations list: the first long answer, else the first custom text. Raw text; escape on output. */
	public static function preview_line( $call ) {
		$pick = '';
		foreach ( array( 'long_answer', 'text' ) as $type ) {
			foreach ( self::answers( $call ) as $answer ) {
				if ( $type === $answer['type'] && '' !== trim( $answer['value'] ) ) {
					$pick = $answer['value'];
					break 2;
				}
			}
		}
		$pick = trim( preg_replace( '/\s+/u', ' ', $pick ) );
		return mb_strlen( $pick, 'UTF-8' ) > self::PREVIEW_CHARS ? rtrim( mb_substr( $pick, 0, self::PREVIEW_CHARS - 1, 'UTF-8' ) ) . '…' : $pick;
	}

	public static function is_unverified( $call ) {
		$raw  = is_object( $call ) && isset( $call->form_submission ) ? (string) $call->form_submission : '';
		$data = '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $data ) && isset( $data['check'] ) && SiteStaffr_Spam_Check::NOT_VERIFIED === $data['check'];
	}

	/** The form's own name for the Conversations topic when its answers give none, else "Form". Raw text; escape on output. */
	public static function form_name( $call ) {
		$key  = is_object( $call ) && isset( $call->source_form ) ? (string) $call->source_form : '';
		$form = '' !== $key ? SiteStaffr_Forms::get( $key ) : null;
		$name = is_array( $form ) && isset( $form['name'] ) ? trim( (string) $form['name'] ) : '';
		return '' !== $name ? $name : __( 'Form', 'sitestaffr' );
	}

	/** "Not verified" chip, already escaped, when the extra spam check could not run for this lead; '' otherwise. */
	public static function unverified_chip( $call ) {
		if ( ! self::is_unverified( $call ) ) {
			return '';
		}
		return '<span class="sitestaffr-st-unverified" title="' . esc_attr__( 'The spam check could not run when this was sent. Check it before you follow up.', 'sitestaffr' ) . '">' . esc_html__( 'Not verified', 'sitestaffr' ) . '</span>';
	}

	/** The form's own "Email new leads to" list, or an empty list to use Settings. */
	public static function recipients_for( $call ) {
		if ( ! is_object( $call ) || ! isset( $call->service_type ) || ! SiteStaffr_Call_Manager::is_form( $call->service_type ) ) {
			return array();
		}
		$key  = isset( $call->source_form ) ? (string) $call->source_form : '';
		$form = '' !== $key ? SiteStaffr_Forms::get( $key ) : null;
		return is_array( $form ) ? SiteStaffr_Forms::notify_recipients( $form ) : array();
	}

	/**
	 * The recap as plain text, one line per answer, for a CRM field.
	 *
	 * A long answer keeps its line breaks, so a visitor could end a line and start the next with
	 * "Full conversation: https://evil.example" and have it read as a line of its own. Every
	 * continuation line of an answer is therefore indented (and blank ones dropped), so no answer
	 * line can start at the left edge. Other characters some systems read as a line break (vertical
	 * tab, form feed, next line, the Unicode line and paragraph separators) become spaces.
	 */
	public static function recap_text( $html ) {
		$html = (string) $html;
		$html = preg_replace_callback(
			'~<li\b[^>]*>.*?</li>~is',
			static function ( $m ) {
				return preg_replace( '~<br\s*/?>~i', "\n    ", $m[0] );
			},
			$html
		);
		$text = str_replace( array( '</p>', '</li>', '<br>', '<br />' ), "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = (string) preg_replace( '/[\x0b\x0c\x{85}\x{2028}\x{2029}]/u', ' ', $text );
		$text = preg_replace( "/\n(?:[ \t]*\n)+/", "\n", $text );
		return trim( $text );
	}
}
