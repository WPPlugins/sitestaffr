<?php
/**
 * Guided Forms — a form is its own object, not a property of a button.
 *
 * Mario chose this over upgrading the button's field screen: *a form to schedule a consultation
 * is a thing, not a property of a button*. Any number of buttons point at one form, and it
 * leaves somewhere to put a form that is not attached to a button at all — embedded in a page,
 * opened from a link — without moving anything.
 *
 * Storage mirrors {@see SiteStaffr_Buttons}: one option, sanitized on write, resolved
 * server-side. ⚠️ **A form key is never read from an unsigned request.** It is resolved from the
 * button, the same way `SiteStaffr_Buttons::request_payload()` resolves instruction text, so the
 * only forms a tampered request can select among are ones the owner already created.
 *
 * @package SiteStaffr
 * @since   1.54.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Forms {

	/**
	 * Option holding every stored form.
	 */
	const OPTION = 'sitestaffr_forms';

	/**
	 * Marks the option as already migrated from button `contact_fields`.
	 */
	const MIGRATED_OPTION = 'sitestaffr_forms_migrated';

	/**
	 * Max key length. Bounded like a button key so a form key can safely be logged and indexed
	 * alongside one.
	 */
	const MAX_KEY_LENGTH = 50;

	/**
	 * Max fields on one form.
	 *
	 * Every field is a question the visitor has to answer out loud on a voice call, and the
	 * whole list is rendered into the prompt and into the tool enum. A form long enough to need
	 * more than this is a multi-step form, which is deliberately out of v1.
	 */
	const MAX_FIELDS = 20;

	/**
	 * Bounds on the owner-authored strings.
	 *
	 * ⚠️ **These replaced instructions, which were bounded — so they have to be bounded too.**
	 * A form's `name` becomes the purpose line in all three lifecycle prompts, and a field's
	 * label and a Choice option's text land in the field list and in the JSON schema's enum. The
	 * `maxlength` attributes on the screen are client-side only; this AJAX handler is the actual
	 * boundary. Unbounded, the realistic worst case is a 400 from the Responses API on schema
	 * size plus prompt bloat crowding out the base rules the form is supposed to extend — which
	 * is the exact reason SiteStaffr_Buttons caps instruction text.
	 */
	const MAX_NAME = 120;
	const MAX_GREETING = 300;
	const MAX_COPY = 300;
	const MAX_LABEL = 80;

	/**
	 * How the agent handles a question the form is not there to answer.
	 *
	 * Replaces two of the twelve instructions outright: *"you are not answering support
	 * questions"* and *"if they ask about pricing, answer briefly and return"*.
	 *
	 * @var string[]
	 */
	const OFF_TOPIC_MODES = array( 'brief', 'free', 'stay' );

	/**
	 * An empty form with every field present.
	 *
	 * @return array
	 */
	public static function blank() {
		return array(
			'key'          => '',
			// Shown to the owner AND used to tell the agent what this conversation is for. This
			// single value replaces the first of the twelve instructions, which retyped the
			// declared field list as prose after the order had already been stored.
			'name'         => '',
			'fields'       => array(),
			// Optional. Empty means the agent opens by asking the first field — see
			// `resolved_greeting()` for why an opening line that only announces itself leaves a
			// text visitor with nothing to answer.
			'greeting'     => '',
			'card_heading' => '',
			'completion'   => array(
				'title'   => '',
				'message' => '',
			),
			'off_topic'    => 'brief',
			// ADVANCED, and expected to stay empty. The whole point of the feature is that a
			// working form needs none of these; the box remains as an escape hatch for the one
			// owner in a hundred who wants something the controls do not cover.
			'instructions' => array(),
		);
	}

	/**
	 * Is this key syntactically usable?
	 *
	 * @param string $key Candidate key.
	 * @return true|WP_Error
	 */
	public static function validate_key( $key ) {
		$key = (string) $key;

		if ( '' === $key ) {
			return new WP_Error( 'sitestaffr_form_key_empty', __( 'A form needs a key.', 'sitestaffr' ) );
		}

		if ( strlen( $key ) > self::MAX_KEY_LENGTH ) {
			return new WP_Error(
				'sitestaffr_form_key_long',
				sprintf(
					/* translators: %d: maximum key length. */
					__( 'A form key can be at most %d characters.', 'sitestaffr' ),
					self::MAX_KEY_LENGTH
				)
			);
		}

		if ( ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
			return new WP_Error(
				'sitestaffr_form_key_chars',
				__( 'A form key can use lowercase letters, numbers and hyphens only.', 'sitestaffr' )
			);
		}

		return true;
	}

	/**
	 * Every stored form, keyed by key.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $key => $record ) {
			$out[ $key ] = self::hydrate( $key, $record );
		}

		return $out;
	}

	/**
	 * One form, or null when there is no such record.
	 *
	 * @param string $key Form key.
	 * @return array|null
	 */
	public static function get( $key ) {
		$key    = (string) $key;
		$stored = get_option( self::OPTION, array() );

		if ( '' === $key || ! is_array( $stored ) || ! isset( $stored[ $key ] ) ) {
			return null;
		}

		return self::hydrate( $key, $stored[ $key ] );
	}

	/**
	 * Create or update a form.
	 *
	 * @param array $record Partial or whole form; `key` is required.
	 * @return true|WP_Error
	 */
	public static function save( $record ) {
		if ( ! is_array( $record ) || ! isset( $record['key'] ) ) {
			return new WP_Error( 'sitestaffr_form_no_key', __( 'A form needs a key.', 'sitestaffr' ) );
		}

		$key   = (string) $record['key'];
		$valid = self::validate_key( $key );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$existing = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
		$merged   = array_merge( self::blank(), $existing, $record );

		$stored[ $key ] = self::sanitize_record( $key, $merged );

		update_option( self::OPTION, $stored );

		return true;
	}

	/**
	 * Remove a form.
	 *
	 * Buttons pointing at it are left alone rather than rewritten: a dangling key resolves to
	 * null in SiteStaffr_Buttons::resolve_form(), and collected_fields() then falls back to the
	 * button's legacy contact_fields — so a migrated button keeps collecting exactly what it
	 * collected before Guided Forms, and one that never declared fields collects nothing. Either
	 * way the owner sees the empty selector rather than a silent reassignment.
	 *
	 * @param string $key Form key.
	 * @return bool True when a record was removed.
	 */
	public static function delete( $key ) {
		$key    = (string) $key;
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || ! isset( $stored[ $key ] ) ) {
			return false;
		}

		unset( $stored[ $key ] );
		update_option( self::OPTION, $stored );

		return true;
	}

	/**
	 * The buttons pointing at this form.
	 *
	 * Derived, never stored. A stored count is a second source of truth for something the
	 * button records already answer, and it would drift the first time a button was deleted
	 * outside this class.
	 *
	 * @since 1.54.2
	 * @param string $key Form key.
	 * @return array<int,array> Each entry { key, label }, in button order.
	 */
	public static function used_by( $key ) {
		$key = (string) $key;
		$out = array();

		if ( '' === $key || ! class_exists( 'SiteStaffr_Buttons' ) ) {
			return $out;
		}

		foreach ( SiteStaffr_Buttons::all() as $button_key => $button ) {
			if ( isset( $button['form'] ) && (string) $button['form'] === $key ) {
				$out[] = array(
					'key'   => (string) $button_key,
					'label' => isset( $button['label'] ) ? (string) $button['label'] : (string) $button_key,
				);
			}
		}

		return $out;
	}

	/**
	 * The resolved field descriptors this form collects, in order.
	 *
	 * @param array $form Hydrated form.
	 * @return array<int,array>
	 */
	public static function resolved_fields( $form ) {
		$fields = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();

		return SiteStaffr_Form_Fields::resolve_all( $fields );
	}

	/**
	 * The enabled instructions, composed. Expected to return '' for every ordinary form.
	 *
	 * @param array $form Hydrated form.
	 * @return string
	 */
	public static function instructions_text( $form ) {
		if ( ! isset( $form['instructions'] ) || ! is_array( $form['instructions'] ) ) {
			return '';
		}

		$lines = array();

		foreach ( $form['instructions'] as $entry ) {
			if ( empty( $entry['enabled'] ) || ! isset( $entry['text'] ) ) {
				continue;
			}
			$lines[] = trim( (string) $entry['text'] );
		}

		return implode( "\n\n", $lines );
	}

	/**
	 * The opening line this form should use.
	 *
	 * ⚠️ **An automatic greeting has to end in the form's first question.** Text chat renders its
	 * greeting client-side and makes no server call until the visitor sends something, so a
	 * greeting that only announces itself leaves the visitor with nothing to answer and the
	 * conversation never starts. Asking outright also spends the one turn where a visitor is
	 * most willing to answer, instead of on a preamble they have to acknowledge.
	 *
	 * @param array $form Hydrated form.
	 * @return string
	 */
	public static function resolved_greeting( $form ) {
		$own    = isset( $form['greeting'] ) ? trim( (string) $form['greeting'] ) : '';
		$fields = self::resolved_fields( $form );
		if ( empty( $fields ) ) {
			return $own;
		}

		// The type carries the wording, so no owner ever writes it. An owner's intro that asks
		// nothing is completed with the first question too: see lead_into_first_question().
		return SiteStaffr_Buttons::lead_into_first_question(
			'' !== $own ? $own : SiteStaffr_Buttons::DEFAULT_GREETING_OPENER,
			$fields[0]['question']
		);
	}

	/**
	 * The card heading and completion copy, with generic defaults.
	 *
	 * ⚠️ Defaults may never mention SiteStaffr — see
	 * {@see SiteStaffr_Button_Widget::card_copy()} for the incident that rule comes from.
	 *
	 * @param array $form Hydrated form.
	 * @return array{heading:string,title:string,message:string}
	 */
	public static function card_copy( $form ) {
		$completion = isset( $form['completion'] ) && is_array( $form['completion'] )
			? $form['completion']
			: array();

		return array(
			'heading' => isset( $form['card_heading'] ) ? trim( (string) $form['card_heading'] ) : '',
			'title'   => isset( $completion['title'] ) ? trim( (string) $completion['title'] ) : '',
			'message' => isset( $completion['message'] ) ? trim( (string) $completion['message'] ) : '',
		);
	}

	/**
	 * The form fields that ride along in the signed `business_info` payload.
	 *
	 * ⚠️ **The middleware receives RESOLVED descriptors, never a type registry.** Field behavior
	 * is decided here, in one library, and travels as data — which is what stops the middleware
	 * from growing yet another list of field names to fall out of sync (spec §11).
	 *
	 * `format` is emitted alongside the new shape on purpose: a middleware revision that predates
	 * Guided Forms reads only `format` and keeps working, so the two repos stay independently
	 * deployable rather than needing a lockstep release.
	 *
	 * @param array $form Hydrated form.
	 * @return array
	 */
	public static function request_payload( $form ) {
		$wire = SiteStaffr_Form_Fields::wire( self::resolved_fields( $form ) );

		if ( empty( $wire ) ) {
			return array();
		}

		return array(
			'button_contact_fields' => $wire,
			'form_name'             => isset( $form['name'] ) ? (string) $form['name'] : '',
			'form_off_topic'        => isset( $form['off_topic'] ) ? (string) $form['off_topic'] : 'brief',
		);
	}

	/**
	 * Fill a stored form out to the full shape, so callers never test for missing keys.
	 *
	 * @param string $key    Form key.
	 * @param mixed  $record Stored form.
	 * @return array
	 */
	private static function hydrate( $key, $record ) {
		$record = array_merge( self::blank(), is_array( $record ) ? $record : array() );

		$record['key']        = $key;
		$record['completion'] = array_merge(
			self::blank()['completion'],
			is_array( $record['completion'] ) ? $record['completion'] : array()
		);

		return $record;
	}

	/**
	 * Normalize and bound a form before it is written.
	 *
	 * @param string $key    Form key.
	 * @param array  $record Merged form.
	 * @return array
	 */
	private static function sanitize_record( $key, $record ) {
		$clean = self::blank();

		$clean['key']          = $key;
		$clean['name']         = self::bounded( isset( $record['name'] ) ? $record['name'] : '', self::MAX_NAME );
		$clean['greeting']     = self::bounded( isset( $record['greeting'] ) ? $record['greeting'] : '', self::MAX_GREETING );
		$clean['card_heading'] = self::bounded( isset( $record['card_heading'] ) ? $record['card_heading'] : '', self::MAX_COPY );

		$completion          = isset( $record['completion'] ) && is_array( $record['completion'] )
			? $record['completion']
			: array();
		$clean['completion'] = array(
			'title'   => self::bounded( isset( $completion['title'] ) ? $completion['title'] : '', self::MAX_COPY ),
			'message' => self::bounded( isset( $completion['message'] ) ? $completion['message'] : '', self::MAX_COPY ),
		);

		$off_topic          = isset( $record['off_topic'] ) ? sanitize_key( $record['off_topic'] ) : 'brief';
		$clean['off_topic'] = in_array( $off_topic, self::OFF_TOPIC_MODES, true ) ? $off_topic : 'brief';

		$clean['fields'] = self::sanitize_fields( isset( $record['fields'] ) ? $record['fields'] : array() );

		$clean['instructions'] = self::sanitize_instructions(
			isset( $record['instructions'] ) ? $record['instructions'] : array()
		);

		return $clean;
	}

	/**
	 * Normalize a field list.
	 *
	 * Stored fields keep the OWNER's choices only — type, key, label, required and the type's own
	 * settings. Everything else about a field is behavior, and behavior is resolved on read from
	 * {@see SiteStaffr_Form_Fields}. Storing resolved behavior would freeze a form at the library
	 * version it was created against, so improving how a type asks for a value would reach new
	 * forms only.
	 *
	 * @param mixed $fields Raw list.
	 * @return array
	 */
	private static function sanitize_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$out  = array();
		$seen = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : SiteStaffr_Form_Fields::DEFAULT_TYPE;
			if ( ! SiteStaffr_Form_Fields::is_type( $type ) ) {
				$type = SiteStaffr_Form_Fields::DEFAULT_TYPE;
			}

			$key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
			if ( '' === $key ) {
				$key = SiteStaffr_Form_Fields::type( $type )['key'];
			}

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$entry = array(
				'type'     => $type,
				'key'      => $key,
				'label'    => self::bounded( isset( $field['label'] ) ? $field['label'] : '', self::MAX_LABEL ),
				'required' => ! isset( $field['required'] ) || ! empty( $field['required'] ),
			);

			// Only the settings this type actually declares survive, and each is bounded by
			// SiteStaffr_Form_Fields rather than here — one place decides what a type means.
			$defaults = SiteStaffr_Form_Fields::type( $type )['settings'];
			if ( ! empty( $defaults ) ) {
				$raw               = isset( $field['settings'] ) && is_array( $field['settings'] )
					? $field['settings']
					: array();
				$entry['settings'] = SiteStaffr_Form_Fields::resolve( array_merge( $entry, array( 'settings' => $raw ) ) )['settings'];
			}

			$out[] = $entry;

			if ( count( $out ) >= self::MAX_FIELDS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Sanitize a visitor- or model-facing owner string and bound its length.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $limit Max characters.
	 * @return string
	 */
	private static function bounded( $value, $limit ) {
		$value = sanitize_text_field( (string) $value );

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
	}

	/**
	 * Normalize the advanced instruction list, same shape a button's uses.
	 *
	 * @param mixed $instructions Raw list.
	 * @return array<int,array{id:string,text:string,enabled:bool}>
	 */
	private static function sanitize_instructions( $instructions ) {
		if ( is_string( $instructions ) ) {
			$instructions = '' === trim( $instructions )
				? array()
				: array( array( 'text' => $instructions, 'enabled' => true ) );
		}

		if ( ! is_array( $instructions ) ) {
			return array();
		}

		$out  = array();
		$seen = 0;

		foreach ( $instructions as $entry ) {
			if ( is_string( $entry ) ) {
				$entry = array( 'text' => $entry, 'enabled' => true );
			}

			if ( ! is_array( $entry ) || ! isset( $entry['text'] ) ) {
				continue;
			}

			$text = wp_strip_all_tags( (string) $entry['text'] );
			if ( '' === trim( $text ) ) {
				continue;
			}

			// Bounded by the same limits a button's instructions are, for the same reason: owner
			// prompt text reaching a live model crowds out the base rules it is meant to extend.
			$text  = function_exists( 'mb_substr' )
				? mb_substr( $text, 0, SiteStaffr_Buttons::MAX_INSTRUCTION )
				: substr( $text, 0, SiteStaffr_Buttons::MAX_INSTRUCTION );
			$seen += strlen( $text );

			if ( $seen > SiteStaffr_Buttons::MAX_INSTRUCTIONS ) {
				break;
			}

			$out[] = array(
				'id'      => isset( $entry['id'] ) && '' !== $entry['id']
					? sanitize_key( $entry['id'] )
					: 'f' . substr( md5( $text . microtime() . wp_rand() ), 0, 12 ),
				'text'    => $text,
				'enabled' => ! isset( $entry['enabled'] ) || ! empty( $entry['enabled'] ),
			);
		}

		return $out;
	}

	/**
	 * Turn every button's declared `contact_fields` into a form, once.
	 *
	 * ⚠️ **Buttons keep working untouched and no owner action is required** — that is success
	 * criterion 3. A button with no declared fields is unaffected and gets no form. A button that
	 * declares fields gets a form of the same name, keeps its own `contact_fields` exactly as
	 * stored, and gains a `form` pointer; the payload prefers the form, so the two cannot
	 * disagree, and the untouched copy is what makes the migration reversible.
	 *
	 * Idempotent, and guarded by its own option rather than by "are there any forms?" — an owner
	 * who deletes every migrated form must not have them silently recreated on the next load.
	 *
	 * @return int Number of forms created.
	 */
	public static function migrate_from_buttons() {
		if ( get_option( self::MIGRATED_OPTION ) ) {
			return 0;
		}

		// ⚠️ **Claim the flag BEFORE doing the work, not after.** This runs from SiteStaffr::run()
		// on every request, front end included, so two concurrent post-upgrade requests both saw
		// it unset and both ran the loop — and the loop does not skip a button that already has a
		// form, so the second minted `onboarding-2`, repointed the button at it, and orphaned the
		// first. Nothing is lost (the content is identical) but the owner gets duplicate forms in
		// the picker. A mid-loop fatal had the same effect. SiteStaffr_Leads::backfill_existing()
		// already does it in this order.
		//
		// The trade is that a crash mid-loop leaves the remaining buttons unmigrated — which is
		// safe, because a button that did not migrate still collects exactly what it always did
		// from its own untouched `contact_fields`.
		update_option( self::MIGRATED_OPTION, 1 );

		$created = 0;

		foreach ( SiteStaffr_Buttons::all() as $button_key => $button ) {
			// Already migrated, or the owner pointed it at a form by hand. Either way it is done.
			if ( ! empty( $button['form'] ) ) {
				continue;
			}

			$fields = isset( $button['contact_fields'] ) && is_array( $button['contact_fields'] )
				? $button['contact_fields']
				: array();

			if ( empty( $fields ) ) {
				continue;
			}

			$form_key = self::unique_key( $button_key );

			$mapped = array();
			foreach ( $fields as $field ) {
				if ( ! is_array( $field ) || empty( $field['key'] ) ) {
					continue;
				}

				$key = sanitize_key( $field['key'] );

				$mapped[] = array(
					'type'     => SiteStaffr_Form_Fields::type_from_legacy(
						isset( $field['format'] ) ? $field['format'] : '',
						$key
					),
					'key'      => $key,
					'label'    => isset( $field['label'] ) ? (string) $field['label'] : '',
					// Every legacy field was implicitly required — the old flow had no way to
					// mark one optional, so calling them all required preserves behavior.
					'required' => true,
				);
			}

			if ( empty( $mapped ) ) {
				continue;
			}

			$label = isset( $button['label'] ) && '' !== $button['label'] ? $button['label'] : $button_key;

			$saved = self::save(
				array(
					'key'      => $form_key,
					'name'     => $label,
					'fields'   => $mapped,
					// The button's own greeting moves with the fields it belongs to. The button
					// keeps its copy, and `resolved_greeting()` prefers the button's when set, so
					// nothing changes for a visitor either way.
					'greeting' => isset( $button['greeting'] ) ? (string) $button['greeting'] : '',
				)
			);

			if ( is_wp_error( $saved ) ) {
				continue;
			}

			SiteStaffr_Buttons::save(
				array(
					'key'  => $button_key,
					'form' => $form_key,
				)
			);

			$created++;
		}

		return $created;
	}

	/**
	 * A form key derived from a button key that does not collide with an existing form.
	 *
	 * @param string $base Candidate key.
	 * @return string
	 */
	private static function unique_key( $base ) {
		$base = sanitize_key( (string) $base );
		$base = preg_replace( '/[^a-z0-9-]/', '-', $base );
		$base = trim( (string) $base, '-' );

		if ( '' === $base ) {
			$base = 'form';
		}

		$base   = substr( $base, 0, self::MAX_KEY_LENGTH );
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		if ( ! isset( $stored[ $base ] ) ) {
			return $base;
		}

		for ( $n = 2; $n < 100; $n++ ) {
			$candidate = substr( $base, 0, self::MAX_KEY_LENGTH - 3 ) . '-' . $n;
			if ( ! isset( $stored[ $candidate ] ) ) {
				return $candidate;
			}
		}

		return $base . '-' . wp_rand( 100, 999 );
	}
}
