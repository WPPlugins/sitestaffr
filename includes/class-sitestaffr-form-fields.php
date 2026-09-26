<?php
/**
 * The field type library — the heart of Guided Forms.
 *
 * **A type is not a validation rule; it is a bundle of behavior.** That distinction is the
 * whole feature. SiteStaffr's own Get Started button needed twelve hand-written instructions to
 * behave, and ten of them described generic form behavior that a type can carry instead: how to
 * ask for the value, whether voice reads it back, how the card renders it, what the owner's
 * recap calls it. Expressed as a rule library the instructions do not move somewhere else —
 * they disappear.
 *
 * ⚠️ **This library is the ONLY place a field's behavior is described.** The middleware is
 * deliberately kept ignorant of field names: it receives a RESOLVED descriptor per field and
 * behaves from that. Twelve separate lists have enumerated field names across this codebase and
 * each one was invisible until something outside its list arrived (see the
 * `project_button_field_whitelists` memory, and §11 of the design spec). The one thing the two
 * repos share is the descriptor itself (`wire()`): type, ask, required, options, scope.
 *
 * ⚠️ CORRECTED 2026-09-26. This said `tests/unit/form-field-types.test.js` kept the two repos'
 * validator sets identical. That file never existed, and the middleware read none of the
 * descriptor except key and label, so none of the type behavior below reached the AI until
 * middleware f145438. What reads it now: middleware `services/prompt-sections/form-field-rules.js`
 * (prompt rules, plus Choice/Number/Date normalization for text chat), and
 * `normalizeTypedValue()` in public/js/sitestaffr-core.js for voice.
 *
 * @package SiteStaffr
 * @since   1.54.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Form_Fields {

	/**
	 * The validator ids the middleware also knows.
	 *
	 * Keep it small and keyed by type. The middleware checks by field TYPE (see the class
	 * header for where), and a type it does not recognize degrades to free text rather than
	 * dropping the value, so the plugin can add a type before the middleware ships one.
	 *
	 * @var string[]
	 */
	const VALIDATORS = array( 'text', 'email', 'phone', 'url', 'date', 'number', 'choice' );

	/**
	 * Types whose value voice reads back to the visitor before moving on.
	 *
	 * ⚠️ **A record, not a switch.** `resolve()` sends `read_back => false` for every field, because
	 * every field that reaches this library belongs to a button that shows the card, and the card is
	 * the confirmation (Mario, 2026-09-16, reaffirmed 2026-09-24: "Everything is visual and I can see
	 * it and tell it to fix it"). This list records which types WOULD need a spell-back on a surface
	 * that collects them without showing them: a misheard business name is cosmetic, a misheard
	 * email is a dead lead.
	 *
	 * @var string[]
	 */
	const READ_BACK_TYPES = array( 'email', 'phone' );

	/**
	 * The most options a Choice keeps. Covers the US states, DC and the territories.
	 */
	const MAX_OPTIONS = 60;

	/**
	 * A Choice with more options than this is a LONG list: its question does not name them, the
	 * agent does not read them aloud, and the card shows only the answer. Nobody wants fifty
	 * states read to them, or fifty pills on a card.
	 */
	const LIST_ALOUD_MAX = 6;

	/**
	 * Every field type, in the order the picker offers them.
	 *
	 * Each entry:
	 *   label       — default owner-facing label, and what the card shows
	 *   key         — default storage key
	 *   phrase      — noun phrase that can follow "what's", used to build the opening question
	 *   question    — the complete question, for when the owner keeps the default label
	 *   validate    — a VALIDATORS id
	 *   card_render — how the captured value displays: text | email | phone | url | date
	 *   recap_label — how the owner's recap names it
	 *   settings    — per-type extras the field may carry (Choice's options, Address's scope)
	 *
	 * @return array<string,array>
	 */
	public static function types() {
		return array(
			'name'          => array(
				'label'       => __( 'Name', 'sitestaffr' ),
				'key'         => 'name',
				'phrase'      => __( 'your name', 'sitestaffr' ),
				'question'    => __( "What's your name?", 'sitestaffr' ),
				'validate'    => 'text',
				'card_render' => 'text',
				'recap_label' => __( 'Name', 'sitestaffr' ),
				'settings'    => array(),
			),
			'email'         => array(
				'label'       => __( 'Email', 'sitestaffr' ),
				'key'         => 'email',
				'phrase'      => __( 'your email address', 'sitestaffr' ),
				'question'    => __( "What's your email address?", 'sitestaffr' ),
				'validate'    => 'email',
				'card_render' => 'email',
				'recap_label' => __( 'Email', 'sitestaffr' ),
				'settings'    => array(),
			),
			'phone'         => array(
				'label'       => __( 'Phone', 'sitestaffr' ),
				'key'         => 'phone',
				'phrase'      => __( 'your phone number', 'sitestaffr' ),
				'question'    => __( "What's the best phone number to reach you on?", 'sitestaffr' ),
				'validate'    => 'phone',
				'card_render' => 'phone',
				'recap_label' => __( 'Phone', 'sitestaffr' ),
				'settings'    => array(),
			),
			'website'       => array(
				'label'       => __( 'Website', 'sitestaffr' ),
				'key'         => 'website',
				'phrase'      => __( 'your website', 'sitestaffr' ),
				'question'    => __( "What's your website?", 'sitestaffr' ),
				'validate'    => 'url',
				'card_render' => 'url',
				'recap_label' => __( 'Website', 'sitestaffr' ),
				'settings'    => array(),
			),
			'business_name' => array(
				'label'       => __( 'Business name', 'sitestaffr' ),
				'key'         => 'business_name',
				'phrase'      => __( 'your business name', 'sitestaffr' ),
				'question'    => __( "What's the name of your business?", 'sitestaffr' ),
				'validate'    => 'text',
				'card_render' => 'text',
				'recap_label' => __( 'Business', 'sitestaffr' ),
				'settings'    => array(),
			),
			'address'       => array(
				'label'       => __( 'Address', 'sitestaffr' ),
				'key'         => 'address',
				'phrase'      => __( 'your address', 'sitestaffr' ),
				'question'    => __( "What's your address?", 'sitestaffr' ),
				'validate'    => 'text',
				'card_render' => 'text',
				'recap_label' => __( 'Address', 'sitestaffr' ),
				// An owner who needs a city should not have the agent demand a postcode. `scope`
				// is what stops "just tell me your city" having to be written as an instruction.
				'settings'    => array( 'scope' => 'full' ),
			),
			'date'          => array(
				'label'       => __( 'Date', 'sitestaffr' ),
				'key'         => 'date',
				'phrase'      => __( 'the date you have in mind', 'sitestaffr' ),
				'question'    => __( 'What date did you have in mind?', 'sitestaffr' ),
				'validate'    => 'date',
				'card_render' => 'date',
				'recap_label' => __( 'Date', 'sitestaffr' ),
				'settings'    => array(),
			),
			'number'        => array(
				'label'       => __( 'Number', 'sitestaffr' ),
				'key'         => 'number',
				'phrase'      => __( 'the number', 'sitestaffr' ),
				'question'    => __( 'How many?', 'sitestaffr' ),
				'validate'    => 'number',
				'card_render' => 'text',
				'recap_label' => __( 'Number', 'sitestaffr' ),
				'settings'    => array(),
			),
			'choice'        => array(
				'label'       => __( 'Choice', 'sitestaffr' ),
				'key'         => 'choice',
				'phrase'      => __( 'your preference', 'sitestaffr' ),
				'question'    => __( 'Which would you prefer?', 'sitestaffr' ),
				'validate'    => 'choice',
				'card_render' => 'text',
				'recap_label' => __( 'Choice', 'sitestaffr' ),
				// The options travel with the field so the agent never invents one.
				'settings'    => array( 'options' => array() ),
			),
			'text'          => array(
				'label'       => __( 'Custom text', 'sitestaffr' ),
				'key'         => 'detail',
				'phrase'      => __( 'that detail', 'sitestaffr' ),
				'question'    => __( 'Could you tell me a bit more?', 'sitestaffr' ),
				'validate'    => 'text',
				'card_render' => 'text',
				'recap_label' => __( 'Detail', 'sitestaffr' ),
				'settings'    => array(),
			),
		);
	}

	/**
	 * The fallback type for anything unrecognized.
	 */
	const DEFAULT_TYPE = 'text';

	/**
	 * Does this type exist?
	 *
	 * @param string $type Candidate type id.
	 * @return bool
	 */
	public static function is_type( $type ) {
		$types = self::types();

		return isset( $types[ (string) $type ] );
	}

	/**
	 * One type's definition, falling back to Custom text.
	 *
	 * @param string $type Type id.
	 * @return array
	 */
	public static function type( $type ) {
		$types = self::types();
		$type  = (string) $type;

		return isset( $types[ $type ] ) ? $types[ $type ] : $types[ self::DEFAULT_TYPE ];
	}

	/**
	 * Turn a stored field into the descriptor every consumer reads.
	 *
	 * ⚠️ **Everything downstream reads this and only this.** The middleware prompt, the JSON
	 * schema, the card, the recap and the browser's contact memory are all driven by the
	 * resolved descriptor, which is why none of them needs to know a field name. Adding a type
	 * to the library above is genuinely all that adding a type takes.
	 *
	 * @param array $field Stored field: { type, key, label, required, settings }.
	 * @return array Resolved descriptor.
	 */
	public static function resolve( $field ) {
		$field = is_array( $field ) ? $field : array();

		$type_id = isset( $field['type'] ) ? (string) $field['type'] : self::DEFAULT_TYPE;
		if ( ! self::is_type( $type_id ) ) {
			$type_id = self::DEFAULT_TYPE;
		}

		$type = self::type( $type_id );

		$key = isset( $field['key'] ) && '' !== $field['key']
			? sanitize_key( $field['key'] )
			: $type['key'];

		$raw_label = isset( $field['label'] ) ? trim( (string) $field['label'] ) : '';
		if ( '' === $raw_label ) {
			$raw_label = $type['label'];
		}

		// The owner keeping the default label gets the type's own wording, which is written to
		// sound like a person. Renaming the label derives from the new name instead — otherwise
		// a field relabelled "Practice name" would still be asked for as "your business name".
		$renamed = 0 !== strcasecmp( $raw_label, $type['label'] );

		// ⚠️ **The DISPLAY label is not the raw one.** Labels written on the pre-Forms field
		// screen are phrased from the AI's side of the conversation — "their job title" — because
		// that screen's only job was to tell the model what to ask for. Rendered straight onto the
		// visitor's card that reads "their job title", which is nonsense to the person looking at
		// it. The question keeps the raw wording, because that is what it was written for; the
		// card and the recap get the tidied form.
		$label = self::display_label( $raw_label );

		$settings = self::resolve_settings( $type_id, isset( $field['settings'] ) ? $field['settings'] : array() );

		$question = $renamed ? self::derive_question( $raw_label, $type_id ) : $type['question'];

		// A Choice question names its options. On a voice call the visitor had to ask "What
		// options do you have?" before hearing them (Mario, staging, 2026-09-26).
		if ( 'choice' === $type_id ) {
			$question = self::with_options( $question, isset( $settings['options'] ) ? $settings['options'] : array() );
		}

		return array(
			'key'         => $key,
			'type'        => $type_id,
			'label'       => $label,
			'required'    => ! isset( $field['required'] ) || ! empty( $field['required'] ),
			'phrase'      => $renamed ? self::derive_phrase( $raw_label ) : $type['phrase'],
			'question'    => $question,
			'validate'    => $type['validate'],
			// ⚠️ ALWAYS false, because a field that reaches this library is a field the
			// visitor can SEE.
			//
			// Every path that resolves a descriptor belongs to a button with declared
			// fields, and `! empty( $preset_contact_fields )` is the same condition that
			// renders the captured-details card (class-sitestaffr-button-widget.php).
			// The card types each value in as `update_contact_field` lands
			// (`handleFieldUpdate`), so the visitor watches their email appear exactly as
			// it was stored. The floating widget never carries declared fields, so it is
			// untouched and keeps its read-backs — it has no card either.
			//
			// That screen is a BETTER confirmation than a spell-back, which is the point:
			// the card shows the value that was SAVED, while a spell-back is the model
			// re-deriving it out loud. On 2026-09-16 a voice agent stored
			// `…@techsupport.net` and read back "teksupport … dot com" — the card could
			// not have done that. Voice was paying a confirmation turn per field for a
			// weaker check than the one already on the visitor's screen, and every one of
			// those turns is a turn the visitor can hang up in.
			//
			// The middleware reads this flag and, when nothing is read back, replaces the
			// whole spell-back apparatus with ONE closing check over the card
			// (`anyReadBack()`, services/prompt-sections/contact-collection.js).
			//
			// READ_BACK_TYPES is kept: it still records WHICH types would need a spell-back
			// if a surface ever collects them without showing them, and the day a card-less
			// surface declares fields, this is the line that has to consult it again.
			'read_back'   => false,
			'card_render' => $type['card_render'],
			'recap_label' => $renamed ? $label : $type['recap_label'],
			'settings'    => $settings,
		);
	}

	/**
	 * Resolve a whole ordered list.
	 *
	 * @param mixed $fields Stored field list.
	 * @return array<int,array>
	 */
	public static function resolve_all( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$out  = array();
		$seen = array();

		foreach ( $fields as $field ) {
			$resolved = self::resolve( $field );

			if ( '' === $resolved['key'] || isset( $seen[ $resolved['key'] ] ) ) {
				// Two fields sharing a key would collide in the tool enum and in contact memory,
				// where the second silently overwrites the first.
				continue;
			}

			$seen[ $resolved['key'] ] = true;
			$out[]                    = $resolved;
		}

		return $out;
	}

	/**
	 * Resolved descriptors as the signed payload carries them.
	 *
	 * ⚠️ **One builder, used by both the form path and the legacy button path.** They were two
	 * code paths that produced almost the same array, which is exactly the shape of every
	 * boundary bug this feature has had: the two drift, and the difference shows up as "it works
	 * on text but not voice" or "standard fields work, custom ones do not".
	 *
	 * `format` is emitted alongside the new keys so a middleware revision that predates Guided
	 * Forms reads what it already understands and keeps working — the plugin and the middleware
	 * ship on different cadences and must not need a lockstep release.
	 *
	 * @param array<int,array> $resolved Resolved descriptors.
	 * @return array<int,array>
	 */
	public static function wire( $resolved ) {
		$legacy_format = array(
			'email' => 'email',
			'phone' => 'us_phone',
			'url'   => 'url',
		);

		$wire = array();

		foreach ( (array) $resolved as $field ) {
			if ( ! is_array( $field ) || empty( $field['key'] ) ) {
				continue;
			}

			$wire[] = array(
				'key'       => $field['key'],
				'label'     => $field['label'],
				'type'      => $field['type'],
				'ask'       => $field['question'],
				'phrase'    => $field['phrase'],
				'required'  => ! empty( $field['required'] ),
				'read_back' => ! empty( $field['read_back'] ),
				'validate'  => $field['validate'],
				'options'   => isset( $field['settings']['options'] ) && is_array( $field['settings']['options'] )
					? $field['settings']['options']
					: array(),
				'scope'     => isset( $field['settings']['scope'] ) ? $field['settings']['scope'] : '',
				'format'    => isset( $legacy_format[ $field['validate'] ] ) ? $legacy_format[ $field['validate'] ] : '',
			);
		}

		return $wire;
	}

	/**
	 * Resolve a pre-Forms button field list — `{ key, label, format }` — into descriptors.
	 *
	 * Lets a button that never migrated travel the same single code path as a form, so nothing
	 * downstream has to know which of the two it is looking at.
	 *
	 * @param mixed $fields Legacy `contact_fields`.
	 * @return array<int,array>
	 */
	public static function resolve_legacy( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$mapped = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || empty( $field['key'] ) ) {
				continue;
			}

			$key = sanitize_key( $field['key'] );

			$mapped[] = array(
				'type'  => self::type_from_legacy( isset( $field['format'] ) ? $field['format'] : '', $key ),
				'key'   => $key,
				'label' => isset( $field['label'] ) ? (string) $field['label'] : '',
				// The old screen had no optional, so every legacy field stays required.
				'required' => true,
			);
		}

		return self::resolve_all( $mapped );
	}

	/**
	 * Bound a field's per-type settings to what its type actually understands.
	 *
	 * @param string $type_id Type id.
	 * @param mixed  $raw     Stored settings.
	 * @return array
	 */
	private static function resolve_settings( $type_id, $raw ) {
		$defaults = self::type( $type_id )['settings'];
		$raw      = is_array( $raw ) ? $raw : array();
		$out      = array();

		foreach ( $defaults as $name => $fallback ) {
			if ( ! isset( $raw[ $name ] ) ) {
				$out[ $name ] = $fallback;
				continue;
			}

			if ( 'options' === $name ) {
				$out[ $name ] = self::sanitize_options( $raw[ $name ] );
				continue;
			}

			if ( 'scope' === $name ) {
				$scope        = sanitize_key( (string) $raw[ $name ] );
				$out[ $name ] = in_array( $scope, array( 'city', 'full' ), true ) ? $scope : $fallback;
				continue;
			}

			$out[ $name ] = sanitize_text_field( (string) $raw[ $name ] );
		}

		return $out;
	}

	/**
	 * Normalize a Choice field's option list.
	 *
	 * @param mixed $options Raw options.
	 * @return string[]
	 */
	private static function sanitize_options( $options ) {
		if ( is_string( $options ) ) {
			$options = preg_split( '/\r\n|\r|\n/', $options );
		}

		if ( ! is_array( $options ) ) {
			return array();
		}

		$out = array();

		foreach ( $options as $option ) {
			$option = sanitize_text_field( (string) $option );
			$option = trim( $option );
			// Bounded as well as counted: the whole list is read aloud on a voice call AND
			// rendered into the schema's enum, so a long option costs twice.
			if ( function_exists( 'mb_substr' ) ) {
				$option = mb_substr( $option, 0, 80 );
			} else {
				$option = substr( $option, 0, 80 );
			}

			if ( '' !== $option && ! in_array( $option, $out, true ) ) {
				$out[] = $option;
			}
		}

		// ⚠️ Was 12, silently: an owner entering the 50 US states kept Alabama through Idaho and
		// nobody from Florida could answer (Mario, 2026-09-26: "what happens if there's a wide
		// selection of options such as the 50 US states?"). A long list is no longer read aloud
		// (see LIST_ALOUD_MAX), so the bound only has to keep the prompt sane.
		return array_slice( $out, 0, self::MAX_OPTIONS );
	}

	/**
	 * A label fit to show a visitor, from one written for the AI to say.
	 *
	 * "their job title" becomes "Job title". Only a LEADING possessive is removed and only the
	 * first letter is capitalized, which is deliberately conservative: this runs over labels an
	 * owner typed, and a clever rewrite that mangles "LLC number" or "Salesforce ID" costs more
	 * than the tidy-up is worth.
	 *
	 * @param string $label Owner-written label.
	 * @return string
	 */
	public static function display_label( $label ) {
		$label = trim( (string) $label );
		$label = preg_replace( '/^(their|your|the\s+visitor\'?s|visitor\'?s)\s+/i', '', $label );
		$label = trim( preg_replace( '/\s+/', ' ', (string) $label ) );

		if ( '' === $label ) {
			return '';
		}

		return function_exists( 'mb_strtoupper' )
			? mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 )
			: ucfirst( $label );
	}

	/**
	 * A noun phrase that can follow "what's", derived from a label the owner wrote.
	 *
	 * ⚠️ Labels arrive written from the AI's side of the conversation ("their business name"),
	 * because that is how the old field screen asked for them. The possessive is REWRITTEN in
	 * place rather than stripped from the front: stripping a leading "their " produced
	 * "what's your the size of their property?", because the possessive is not always first.
	 *
	 * @param string $label Owner-written label.
	 * @return string
	 */
	public static function derive_phrase( $label ) {
		$phrase = trim( (string) $label );

		$phrase = preg_replace( '/\b(the\s+visitor\'?s|visitor\'?s|their)\b/i', 'your', $phrase );
		$phrase = trim( preg_replace( '/\s+/', ' ', (string) $phrase ) );

		if ( '' === $phrase ) {
			return '';
		}

		// Lower-case a leading capital only when nothing else is capitalized: "Name" becomes
		// "name", while "LLC number" and "Salesforce ID" keep their shape.
		if ( $phrase === ucfirst( strtolower( $phrase ) ) ) {
			$phrase = lcfirst( $phrase );
		}

		if ( ! preg_match( '/\byour\b/i', $phrase ) ) {
			$phrase = 'your ' . $phrase;
		}

		return $phrase;
	}

	/**
	 * A Choice question with its options named: "Which service would you like: Repair,
	 * Install or Maintenance?".
	 *
	 * @param string   $question The question.
	 * @param string[] $options  The owner's options.
	 * @return string
	 */
	public static function with_options( $question, $options ) {
		$options = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $options ) ) ) );
		if ( empty( $options ) || count( $options ) > self::LIST_ALOUD_MAX || '' === trim( (string) $question ) ) {
			return (string) $question;
		}
		$list = 1 === count( $options )
			? $options[0]
			: implode( ', ', array_slice( $options, 0, -1 ) ) . ' or ' . end( $options );

		return rtrim( trim( (string) $question ), '?' ) . ': ' . $list . '?';
	}

	/**
	 * A complete question derived from a label the owner wrote.
	 *
	 * @param string $label   Owner-written label.
	 * @param string $type_id The field's type.
	 * @return string
	 */
	public static function derive_question( $label, $type_id = '' ) {
		// ⚠️ A label that is already a question is the question. Prefixing "What's your" to every
		// label produced "What's your how many locations?" and "What's your anything we should
		// know?" on staging (2026-09-26), and the owner has no separate box to fix the wording.
		$flat = trim( preg_replace( '/\s+/', ' ', (string) $label ) );
		$flat = preg_replace( '/\b(the\s+visitor\'?s|visitor\'?s|their)\b/i', 'your', $flat );
		if ( '' === $flat ) {
			return '';
		}
		if ( preg_match( '/\?$/', $flat ) ) {
			return ucfirst( $flat );
		}
		if ( preg_match( '/^(how|what|when|where|which|who|why|is|are|do|does|did|can|could|would|will|should|have|has|any|anything)\b/i', $flat ) ) {
			return ucfirst( rtrim( $flat, '.!' ) ) . '?';
		}

		$phrase = self::derive_phrase( $label );
		if ( '' === $phrase ) {
			return '';
		}

		// A Choice question asks the visitor to pick: "Which service would you like?", not
		// "What's your service?".
		if ( 'choice' === $type_id ) {
			return 'Which ' . preg_replace( '/^your\s+/i', '', $phrase ) . ' would you like?';
		}

		return "What's " . $phrase . '?';
	}

	/**
	 * Map a legacy button `format` onto a type, for migration.
	 *
	 * A field's key is consulted too, because the old screen had no concept of Name or Business
	 * name — an owner collecting either produced a formatless field whose key is the only
	 * surviving evidence of what it was.
	 *
	 * @param string $format Legacy format: '' | 'url' | 'email' | 'us_phone'.
	 * @param string $key    Stored field key.
	 * @return string Type id.
	 */
	public static function type_from_legacy( $format, $key ) {
		$format = (string) $format;
		$key    = (string) $key;

		$by_format = array(
			'email'    => 'email',
			'us_phone' => 'phone',
			'url'      => 'website',
		);

		if ( isset( $by_format[ $format ] ) ) {
			return $by_format[ $format ];
		}

		// ⚠️ **`email` and `phone` MUST be here, and leaving them out was a silent lead-killer.**
		// The old field screen defaulted its "Kind" dropdown to Text, so a live button can carry
		// `{ key: 'email', label: 'their email address', format: '' }` — and mapping that to
		// Custom text takes away the email format guard, takes away voice read-back, and (because
		// the lead bar is judged by type) stops the conversation counting as a lead at all. The
		// migration then freezes the wrong type into the new form, so it never self-heals.
		//
		// The middleware has a shim for the same shape, but it only fires when a field carries
		// NEITHER `validate` nor `format`, and the plugin now always sends `validate`. This map
		// is the only place left that can get it right.
		$by_key = array(
			'name'          => 'name',
			'full_name'     => 'name',
			'first_name'    => 'name',
			'contact_name'  => 'name',
			'email'         => 'email',
			'email_address' => 'email',
			'work_email'    => 'email',
			'phone'         => 'phone',
			'phone_number'  => 'phone',
			'mobile'        => 'phone',
			'telephone'     => 'phone',
			'business_name' => 'business_name',
			'company'       => 'business_name',
			'company_name'  => 'business_name',
			'website'       => 'website',
			'website_url'   => 'website',
			'address'       => 'address',
			'location'      => 'address',
			'date'          => 'date',
		);

		return isset( $by_key[ $key ] ) ? $by_key[ $key ] : self::DEFAULT_TYPE;
	}
}
