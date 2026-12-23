<?php
/**
 * The field type library for Guided Forms.
 *
 * A type is a bundle of behavior (how to ask, whether voice reads it back, how the card renders
 * it, what the owner's recap calls it), not a validation rule.
 *
 * ⚠️ This library is the ONLY place a field's behavior is described. The middleware is kept
 * ignorant of field names: it receives a RESOLVED descriptor per field (`wire()`) and behaves
 * from that. Field-name lists elsewhere silently drop whatever falls outside the list.
 *
 * Readers: middleware `services/prompt-sections/form-field-rules.js` and
 * `normalizeTypedValue()` in public/js/sitestaffr-core.js.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Form_Fields {

	/**
	 * The validator ids the middleware also knows. A type the middleware does not recognize
	 * degrades to free text, so the plugin can add a type before the middleware does.
	 *
	 * @var string[]
	 */
	const VALIDATORS = array( 'text', 'email', 'phone', 'url', 'date', 'number', 'choice' );

	/**
	 * Types that WOULD need a spell-back on a surface that collects without showing a card.
	 *
	 * ⚠️ A record, not a switch: `resolve()` sends `read_back => false` for every field, because
	 * every field reaching this library belongs to a button that shows the card.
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
	 * agent does not read them aloud, and the card shows only the answer.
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
				// `scope` lets an owner who needs only a city stop the agent demanding a postcode.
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
			// #466: a few sentences, mainly for page forms. The `text` validator is deliberate: the
			// middleware already accepts any `text` field, so the same form keeps working in a chat
			// with no middleware release. `hint` is shown under the picker only.
			'long_answer'   => array(
				'label'       => __( 'Long answer', 'sitestaffr' ),
				'key'         => 'details',
				'phrase'      => __( 'the details', 'sitestaffr' ),
				'question'    => __( "Could you tell me what's going on, in your own words?", 'sitestaffr' ),
				'validate'    => 'text',
				'card_render' => 'text',
				'recap_label' => __( 'Details', 'sitestaffr' ),
				'settings'    => array(),
				'hint'        => __( 'A few sentences. In a chat the agent lets the visitor explain, then moves on.', 'sitestaffr' ),
			),
			// #466: one box to tick on a page; a yes or no question in a chat. Its answers are
			// fixed (CHECKBOX_OPTIONS) and it travels to the chat as a Choice (wire()).
			'checkbox'      => array(
				'label'       => __( 'Checkbox', 'sitestaffr' ),
				'key'         => 'agreed',
				'phrase'      => __( 'a yes or no', 'sitestaffr' ),
				'question'    => __( 'Is that okay?', 'sitestaffr' ),
				'validate'    => 'choice',
				'card_render' => 'text',
				'recap_label' => __( 'Checkbox', 'sitestaffr' ),
				'settings'    => array( 'options' => array( 'Yes', 'No' ) ),
				'hint'        => __( 'One box to tick, such as agreeing to be contacted. In a chat the agent asks it as a yes or no question.', 'sitestaffr' ),
			),
		);
	}

	const DEFAULT_TYPE = 'text';

	/** A Checkbox's only answers, stored exactly like this in every language (#466). */
	const CHECKBOX_OPTIONS = array( 'Yes', 'No' );

	public static function is_type( $type ) {
		$types = self::types();

		return isset( $types[ (string) $type ] );
	}

	/**
	 * One type's definition, falling back to Custom text.
	 */
	public static function type( $type ) {
		$types = self::types();
		$type  = (string) $type;

		return isset( $types[ $type ] ) ? $types[ $type ] : $types[ self::DEFAULT_TYPE ];
	}

	/**
	 * Turn a stored field into the descriptor every consumer reads.
	 *
	 * ⚠️ Everything downstream (middleware prompt, JSON schema, card, recap, browser contact
	 * memory) reads this descriptor and only this, so none of them needs a field name.
	 *
	 * @param array $field Stored field: { type, key, label, required, settings }.
	 */
	public static function resolve( $field, $lang = '' ) {
		$field = is_array( $field ) ? $field : array();
		$lang  = (string) $lang;

		// #701: a page in a supported language other than the owner's own words. Today's English
		// resolve below stays untouched for every other page, so those render as they always did.
		if ( '' !== $lang && class_exists( 'SiteStaffr_Page_Language' ) && SiteStaffr_Page_Language::is_supported( $lang ) ) {
			$own = self::own_words( $field, $lang );
			if ( 'es' === $lang ) {
				return self::resolve_spanish( $field, $own );
			}
			if ( 'en' !== $lang ) {
				return self::resolve_in( $field, $own, $lang );
			}
			if ( '' !== $own['label'] || ! empty( $own['options'] ) ) {
				return self::with_own_words( self::resolve( array_merge( $field, array( 'label' => '' !== $own['label'] ? $own['label'] : ( isset( $field['label'] ) ? $field['label'] : '' ) ) ) ), $field, $own, 'or' );
			}
		}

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

		// A renamed label derives its question from the new name; otherwise "Practice name"
		// would still be asked for as "your business name".
		$renamed = 0 !== strcasecmp( $raw_label, $type['label'] );

		// ⚠️ The DISPLAY label is not the raw one: pre-Forms labels are phrased from the AI's side
		// ("their job title"), which is nonsense on the visitor's card. The question keeps the raw
		// wording; the card and the recap get the tidied form.
		$label = self::display_label( $raw_label );

		$settings = self::resolve_settings( $type_id, isset( $field['settings'] ) ? $field['settings'] : array() );

		$question = $renamed ? self::derive_question( $raw_label, $type_id ) : $type['question'];

		// A Choice question names its options, so a voice visitor need not ask for them.
		if ( 'choice' === $type_id ) {
			$question = self::with_options( $question, isset( $settings['options'] ) ? $settings['options'] : array() );
		}

		// A Checkbox's label is the statement the visitor agrees to, so the chat asks it as is.
		if ( 'checkbox' === $type_id ) {
			$settings['options'] = self::CHECKBOX_OPTIONS;
			$question            = self::with_options( $renamed ? $raw_label : $type['question'], self::CHECKBOX_OPTIONS );
		}

		return array(
			'key'         => $key,
			'type'        => $type_id,
			'label'       => $label,
			'required'    => ! isset( $field['required'] ) || ! empty( $field['required'] ),
			// A Checkbox's label is a whole sentence of consent; its phrase stays the type's, so the wire
			// does not carry that sentence a second time.
			'phrase'      => $renamed && 'checkbox' !== $type_id ? self::derive_phrase( $raw_label ) : $type['phrase'],
			'question'    => $question,
			'validate'    => $type['validate'],
			// ⚠️ ALWAYS false: a field reaching this library is one the visitor can SEE. Every path
			// that resolves a descriptor belongs to a button with declared fields, which renders the
			// captured-details card (class-sitestaffr-button-widget.php). The card shows the SAVED
			// value; a spell-back is the model re-deriving it aloud, a weaker check that costs a turn.
			// The middleware reads this flag and, when nothing is read back, replaces the spell-back
			// apparatus with ONE closing check over the card (`anyReadBack()`,
			// services/prompt-sections/contact-collection.js). The floating widget never carries
			// declared fields and keeps its read-backs. If a card-less surface ever declares fields,
			// this line must consult READ_BACK_TYPES again.
			'read_back'   => false,
			'card_render' => $type['card_render'],
			'recap_label' => $renamed ? $label : $type['recap_label'],
			'settings'    => $settings,
		);
	}

	public static function resolve_all( $fields, $lang = '' ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$out  = array();
		$seen = array();

		foreach ( $fields as $field ) {
			$resolved = self::resolve( $field, $lang );

			if ( '' === $resolved['key'] || isset( $seen[ $resolved['key'] ] ) ) {
				// A shared key would collide in the tool enum and in contact memory.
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
	 * ⚠️ One builder for both the form path and the legacy button path; two paths producing almost
	 * the same array drift into "works on text but not voice".
	 *
	 * `format` is emitted alongside the new keys so a middleware that predates Guided Forms keeps
	 * working; the two repos ship on different cadences.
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
				// The middleware's type rules know Choice (ask, then save one option exactly);
				// a Checkbox is a two-option Choice there, so it needs no middleware release.
				'type'      => 'checkbox' === $field['type'] ? 'choice' : $field['type'],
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
	 * Resolve a pre-Forms button field list — `{ key, label, format }` — into descriptors, so a
	 * button that never migrated travels the same code path as a form.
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
			// Length-bounded as well as counted: the list is read aloud on voice AND rendered into
			// the schema's enum, so a long option costs twice.
			if ( function_exists( 'mb_substr' ) ) {
				$option = mb_substr( $option, 0, 80 );
			} else {
				$option = substr( $option, 0, 80 );
			}

			if ( '' !== $option && ! in_array( $option, $out, true ) ) {
				$out[] = $option;
			}
		}

		// A long list is not read aloud (LIST_ALOUD_MAX), so this only keeps the prompt sane. It must
		// still fit the 50 US states.
		return array_slice( $out, 0, self::MAX_OPTIONS );
	}

	/**
	 * A label fit to show a visitor, from one written for the AI to say: "their job title"
	 * becomes "Job title".
	 *
	 * Deliberately conservative (only a LEADING possessive is removed, only the first letter is
	 * capitalized): a clever rewrite that mangles "LLC number" or "Salesforce ID" costs more than
	 * the tidy-up is worth.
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
	 * ⚠️ Labels arrive written from the AI's side ("their business name"). The possessive is
	 * REWRITTEN in place, not stripped from the front: stripping a leading "their " produced
	 * "what's your the size of their property?", because the possessive is not always first.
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
	 * Name a Choice's options in its question: "Which service would you like: Repair, Install or
	 * Maintenance?".
	 */
	public static function with_options( $question, $options, $or = 'or', $lang = '' ) {
		$options = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $options ) ) ) );
		if ( empty( $options ) || count( $options ) > self::LIST_ALOUD_MAX || '' === trim( (string) $question ) ) {
			return (string) $question;
		}
		// Japanese and Chinese list with full-width marks and no spaces; Arabic script has its own comma (#806).
		$wide  = in_array( $lang, array( 'ja', 'zh' ), true );
		$comma = $wide ? '、' : ( in_array( $lang, array( 'ar', 'fa' ), true ) ? '، ' : ', ' );
		$gap   = $wide ? '' : ' ';
		$list  = 1 === count( $options )
			? $options[0]
			: implode( $comma, array_slice( $options, 0, -1 ) ) . $gap . $or . $gap . end( $options );

		// The question keeps its own mark: "?", or the full-width and Arabic ones (#766), and French its space before it (#806).
		$question = trim( (string) $question );
		preg_match( '/(\s*)([?？؟])$/u', $question, $m );
		$space = isset( $m[1] ) ? $m[1] : '';
		$mark  = isset( $m[2] ) ? $m[2] : '?';
		$stem  = preg_replace( '/\s*[?？؟]+$/u', '', $question );
		return $stem . ( $wide ? '：' : $space . ': ' ) . $list . $space . $mark;
	}

	/**
	 * The owner's own words for a field in one language (#701): its label, and its Choice options
	 * matched by position to the main list. Empty when the owner wrote none.
	 */
	public static function own_words( $field, $lang ) {
		$lang = class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::owner_slot( (string) $lang ) : '';
		$slot = '' !== $lang && isset( $field['i18n'][ $lang ] ) && is_array( $field['i18n'][ $lang ] ) ? $field['i18n'][ $lang ] : array();
		return array(
			'label'   => isset( $slot['label'] ) && is_string( $slot['label'] ) ? trim( $slot['label'] ) : '',
			'options' => isset( $slot['options'] ) && is_array( $slot['options'] ) ? array_values( $slot['options'] ) : array(),
		);
	}

	/**
	 * A field's shown options in a page language: the owner's word at each position, else the main
	 * option. The main options stay the VALUES (`option_values`), so a page form posts the same
	 * answer whatever the page's language and every answer lands in one lead list.
	 */
	private static function with_own_words( $resolved, $field, $own, $or, $lang = '' ) {
		if ( 'choice' !== $resolved['type'] || empty( $resolved['settings']['options'] ) ) {
			return $resolved;
		}
		$values = $resolved['settings']['options'];
		$shown  = array();
		foreach ( $values as $i => $value ) {
			$word    = isset( $own['options'][ $i ] ) ? trim( (string) $own['options'][ $i ] ) : '';
			$shown[] = '' !== $word ? $word : $value;
		}
		$resolved['option_values']       = $values;
		$resolved['settings']['options'] = $shown;
		if ( $shown !== $values ) {
			$base                 = preg_replace( '/:[^:]*\?$/u', '?', $resolved['question'] );
			$resolved['question'] = self::with_options( $base, $shown, $or, $lang );
		}
		return $resolved;
	}

	/**
	 * A field on a Spanish page (#701, mockup 1 and 4). The label is the owner's Spanish one, else
	 * their main one. A label that is still the type's own word (in English or Spanish) gets the
	 * type's Spanish wording; a renamed one gets its question built in Spanish. The recap label
	 * stays the main-language one: the owner reads the lead.
	 */
	private static function resolve_spanish( $field, $own ) {
		$main    = self::resolve( $field );
		$type_id = $main['type'];
		$type    = self::type( $type_id );
		$es      = SiteStaffr_Page_Language::field_types( 'es' );
		$es      = isset( $es[ $type_id ] ) ? $es[ $type_id ] : array( 'label' => $type['label'], 'phrase' => '', 'question' => '' );

		$raw = '' !== $own['label'] ? $own['label'] : ( isset( $field['label'] ) ? trim( (string) $field['label'] ) : '' );
		if ( '' === $raw ) {
			$raw = $es['label'];
		}
		$renamed = ! self::same_words( $raw, $type['label'] ) && ! self::same_words( $raw, $es['label'] );

		$out             = $main;
		$out['label']    = $renamed ? self::display_label( $raw ) : $es['label'];
		$out['phrase']   = $renamed ? ( 'checkbox' === $type_id ? $es['phrase'] : self::derive_phrase_es( $raw ) ) : $es['phrase'];
		$out['question'] = $renamed ? self::derive_question_es( $raw, $type_id ) : $es['question'];

		if ( 'checkbox' === $type_id ) {
			// Asked as is; the stored answer stays Yes or No.
			$out['question'] = $renamed ? self::as_spanish_question( $raw ) : $es['question'];
			return $out;
		}

		if ( 'choice' === $type_id ) {
			$asked           = $out['question'];
			$out             = self::with_own_words( $out, $field, $own, 'o' );
			$out['question'] = self::with_options( $asked, isset( $out['settings']['options'] ) ? $out['settings']['options'] : array(), 'o' );
		}

		return $out;
	}

	/**
	 * A field on a page in any other language SiteStaffr carries (#766): the Spanish rule without
	 * the Spanish grammar. A label that is still the type's own word (in English or that language)
	 * gets the type's wording there; a label the owner wrote is shown as written and asked as a
	 * question, with no phrase, so its error asks for an answer. The recap label stays the main one.
	 */
	private static function resolve_in( $field, $own, $lang ) {
		$main    = self::resolve( $field );
		$type_id = $main['type'];
		$type    = self::type( $type_id );
		$all     = SiteStaffr_Page_Language::field_types( $lang );
		$words   = isset( $all[ $type_id ] ) ? $all[ $type_id ] : array( 'label' => $type['label'], 'phrase' => '', 'question' => '' );
		$or      = SiteStaffr_Page_Language::text( 'or', $lang, 'or' );

		$raw = '' !== $own['label'] ? $own['label'] : ( isset( $field['label'] ) ? trim( (string) $field['label'] ) : '' );
		if ( '' === $raw ) {
			$raw = $words['label'];
		}
		$renamed = ! self::same_words( $raw, $type['label'] ) && ! self::same_words( $raw, $words['label'] );
		$mark    = preg_match( '/([?？؟])$/u', $words['question'], $m ) ? $m[1] : '?';

		$out             = $main;
		$out['label']    = $renamed ? self::display_label( $raw ) : $words['label'];
		$out['phrase']   = $renamed && 'checkbox' !== $type_id ? '' : $words['phrase'];
		$out['question'] = $renamed ? self::as_question( $raw, $mark ) : $words['question'];

		if ( 'choice' === $type_id ) {
			$asked           = $out['question'];
			$out             = self::with_own_words( $out, $field, $own, $or, $lang );
			$out['question'] = self::with_options( $asked, isset( $out['settings']['options'] ) ? $out['settings']['options'] : array(), $or, $lang );
		}

		return $out;
	}

	/** A label the owner wrote, as the assistant asks it: as written when it is a sentence, else with the language's question mark. */
	private static function as_question( $raw, $mark ) {
		$flat = trim( preg_replace( '/\s+/u', ' ', (string) $raw ) );
		if ( '' === $flat || preg_match( '/[?？؟.!。！]$/u', $flat ) ) {
			return $flat;
		}
		return count( explode( ' ', $flat ) ) >= 4 ? $flat . '.' : $flat . $mark;
	}

	private static function same_words( $a, $b ) {
		$lower = function ( $s ) {
			$s = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		};
		return '' !== $lower( $a ) && $lower( $a ) === $lower( $b );
	}

	private static function lc_first( $text ) {
		if ( ! function_exists( 'mb_substr' ) ) {
			return lcfirst( $text );
		}
		$rest = mb_substr( $text, 1, null, 'UTF-8' );
		// "Nombre" becomes "nombre"; "WhatsApp" and "DNI" keep their shape.
		if ( $rest !== mb_strtolower( $rest, 'UTF-8' ) ) {
			return $text;
		}
		return mb_strtolower( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . $rest;
	}

	private static function uc_first( $text ) {
		if ( ! function_exists( 'mb_substr' ) ) {
			return ucfirst( $text );
		}
		return mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' );
	}

	/** Spanish question words that open a question written without its marks: "Qué servicio necesitas". */
	const ES_QUESTION_START = '/^(qu[eé]|cu[aá]l(es)?|cu[aá]ndo|d[oó]nde|c[oó]mo|cu[aá]nt[oa]s?|qui[eé]n(es)?|por qu[eé]|tienes|tiene|hay|puedes|necesitas|quieres|prefieres)(?=[\s,.!?]|$)/iu';

	/** A label as a Spanish question: "¿...?" marks added where the owner left them off. */
	private static function as_spanish_question( $flat ) {
		$flat = trim( (string) $flat );
		if ( preg_match( '/\?$/u', $flat ) ) {
			return 0 === strpos( $flat, '¿' ) ? $flat : '¿' . self::uc_first( $flat );
		}
		if ( 0 === strpos( $flat, '¿' ) ) {
			return $flat . '?';
		}
		return $flat;
	}

	/** Is this label a whole sentence (a question, or an instruction like "Cuéntanos qué pasa con tu auto")? */
	private static function is_sentence_es( $flat ) {
		return (bool) preg_match( '/[?.!]$/u', $flat )
			|| 0 === strpos( $flat, '¿' )
			|| (bool) preg_match( self::ES_QUESTION_START, $flat )
			|| count( preg_split( '/\s+/u', $flat ) ) >= 4;
	}

	/** Spanish twin of derive_question(): "Teléfono de casa" asks "¿Cuál es tu teléfono de casa?". */
	public static function derive_question_es( $label, $type_id = '' ) {
		$flat = trim( preg_replace( '/\s+/u', ' ', (string) $label ) );
		if ( '' === $flat ) {
			return '';
		}
		if ( preg_match( '/\?$/u', $flat ) || 0 === strpos( $flat, '¿' ) ) {
			return self::as_spanish_question( $flat );
		}
		if ( preg_match( self::ES_QUESTION_START, $flat ) ) {
			return '¿' . self::uc_first( rtrim( $flat, '.!' ) ) . '?';
		}
		if ( self::is_sentence_es( $flat ) ) {
			return self::uc_first( preg_match( '/[.!]$/u', $flat ) ? $flat : $flat . '.' );
		}
		$noun = self::lc_first( $flat );
		if ( 'choice' === $type_id ) {
			return '¿Qué ' . $noun . ' prefieres?';
		}
		return preg_match( '/^(tu|su|el|la|los|las)\s/iu', $noun ) ? '¿Cuál es ' . $noun . '?' : '¿Cuál es tu ' . $noun . '?';
	}

	/** What "Escribe %s." completes: "tu nombre". '' for a sentence label, which gets its own message. */
	public static function derive_phrase_es( $label ) {
		$flat = trim( preg_replace( '/\s+/u', ' ', (string) $label ) );
		if ( '' === $flat || self::is_sentence_es( $flat ) ) {
			return '';
		}
		$noun = self::lc_first( $flat );
		return preg_match( '/^(tu|su|el|la|los|las|un|una)\s/iu', $noun ) ? $noun : 'tu ' . $noun;
	}

	public static function derive_question( $label, $type_id = '' ) {
		// ⚠️ A label that is already a question is the question. Prefixing "What's your" to every
		// label produced "What's your how many locations?", and the owner has no box to fix it.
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

		// A Choice asks the visitor to pick: "Which service would you like?", not "What's your service?".
		if ( 'choice' === $type_id ) {
			return 'Which ' . preg_replace( '/^your\s+/i', '', $phrase ) . ' would you like?';
		}

		return "What's " . $phrase . '?';
	}

	/**
	 * Map a legacy button `format` onto a type, for migration.
	 *
	 * The key is consulted too: the old screen had no Name or Business name, so an owner
	 * collecting either produced a formatless field whose key is the only surviving evidence.
	 *
	 * @param string $format Legacy format: '' | 'url' | 'email' | 'us_phone'.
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

		// ⚠️ `email` and `phone` MUST be here. The old screen defaulted its "Kind" dropdown to Text,
		// so a live button can carry `{ key: 'email', format: '' }`. Mapping that to Custom text drops
		// the email format guard and voice read-back, and the conversation stops counting as a lead
		// (the lead bar is judged by type). The migration freezes the wrong type, so it never
		// self-heals. The middleware shim for this shape only fires when a field carries NEITHER
		// `validate` nor `format`, and the plugin now always sends `validate`.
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
