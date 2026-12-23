<?php
/**
 * Forms on a page (#466): the one renderer behind the [sitestaffr_form] shortcode, the
 * SiteStaffr Form block and the Form tab's Look preview, so the three can never drift.
 *
 * Blends into the theme: it brings no font or text color, only the button color (the form's,
 * else Settings > Brand) and its readable ink. No AI, no billing check: a form works on every
 * plan and while the agent is paused.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Form_Renderer {

	const SHORTCODE       = 'sitestaffr_form';
	const BLOCK           = 'sitestaffr/form';
	const STYLE           = 'sitestaffr-form';
	const SCRIPT          = 'sitestaffr-form';
	const CAPTCHA_SCRIPT  = 'sitestaffr-form-captcha';
	const BLOCK_SCRIPT    = 'sitestaffr-form-block';
	const PAGE_CHIPS_MAX  = 5;
	const HALF_TYPES      = array( 'email', 'phone', 'date', 'number' );
	const PAGES_TRANSIENT = 'sitestaffr_form_pages';

	/** Unique ids when one page shows the same form twice. */
	private static $count = 0;

	/** True once the page config is printed; two forms on one page share it. Public so tests can reset it. */
	public static $localized = false;

	public static function register() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'localize_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_early' ), 20 );
	}

	public static function register_assets() {
		wp_register_style( self::STYLE, SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-form.css', array(), SITESTAFFR_VERSION );
		wp_register_script( self::SCRIPT, SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-form.js', array(), SITESTAFFR_VERSION, true );
	}

	/** Load the stylesheet in the head when the page clearly has a form, so it never flashes unstyled. */
	public static function maybe_enqueue_early() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( $post && ( has_shortcode( (string) $post->post_content, self::SHORTCODE ) || has_block( self::BLOCK, $post ) ) ) {
			wp_enqueue_style( self::STYLE );
		}
	}

	/** The SiteStaffr Form block: one attribute, drawn on the server by render_block(). */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		self::register_assets();
		wp_register_script(
			self::BLOCK_SCRIPT,
			SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-form-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-server-side-render' ),
			SITESTAFFR_VERSION,
			true
		);
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 2,
				'editor_script'   => self::BLOCK_SCRIPT,
				'editor_style'    => self::STYLE,
				'attributes'      => array(
					'formKey' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/** Forms the block can show: the ones with at least one question. */
	public static function block_choices() {
		$out = array();
		foreach ( SiteStaffr_Forms::all() as $key => $form ) {
			if ( empty( SiteStaffr_Forms::resolved_fields( $form ) ) ) {
				continue;
			}
			$name  = isset( $form['name'] ) ? trim( (string) $form['name'] ) : '';
			$out[] = array(
				'value' => (string) $key,
				'label' => '' !== $name ? $name : (string) $key,
			);
		}
		return $out;
	}

	/** Only in the block editor, so the front end never reads the form list for this. */
	public static function localize_block() {
		wp_localize_script(
			self::BLOCK_SCRIPT,
			'sitestaffrFormBlock',
			array(
				'forms'     => self::block_choices(),
				'manageUrl' => admin_url( 'admin.php?page=sitestaffr-widget-settings&tab=form' ),
			)
		);
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'key' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		return self::render_for_page( (string) $atts['key'] );
	}

	public static function render_block( $attributes ) {
		return self::render_for_page( isset( $attributes['formKey'] ) ? (string) $attributes['formKey'] : '' );
	}

	public static function render_for_page( $key ) {
		if ( class_exists( 'SiteStaffr_Site_Style' ) && SiteStaffr_Site_Style::is_sampling_request() ) {
			return '';
		}

		$key  = sanitize_key( $key );
		$form = '' !== $key ? SiteStaffr_Forms::get( $key ) : null;
		if ( ! is_array( $form ) || empty( SiteStaffr_Forms::resolved_fields( $form ) ) ) {
			if ( ! current_user_can( 'edit_posts' ) ) {
				return '';
			}
			/* translators: %s: the form key typed in the shortcode or block. */
			$note = sprintf( __( 'There is no SiteStaffr form with the key "%s". Pick a form in the block, or check the shortcode. Only editors see this note.', 'sitestaffr' ), $key );
			return '<p class="sitestaffr-form-missing">' . esc_html( $note ) . '</p>';
		}

		SiteStaffr_Forms::mark_on_page( $key );
		self::enqueue();
		return self::render( $form );
	}

	public static function enqueue() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		if ( ! self::$localized ) {
			self::$localized = true;
			$config          = SiteStaffr_Spam_Check::public_config();
			$lang            = self::page_language();
			wp_localize_script(
				self::SCRIPT,
				'sitestaffrFormConfig',
				array(
					'endpoint' => rest_url( 'sitestaffr/v1/form-submit' ),
					'failed'   => rest_url( 'sitestaffr/v1/form-check-failed' ),
					'provider' => $config['provider'],
					'siteKey'  => $config['site_key'],
					'action'   => SiteStaffr_Spam_Check::ACTION,
					'messages' => array(
						'generic'      => SiteStaffr_Forms::text( 'msg_generic', $lang, __( 'Something went wrong. Please try again.', 'sitestaffr' ) ),
						'network'      => SiteStaffr_Forms::text( 'msg_network', $lang, __( "We couldn't reach the site. Check your connection and try again.", 'sitestaffr' ) ),
						'check'        => SiteStaffr_Forms::text( 'msg_check', $lang, __( 'Please complete the check above, then send again.', 'sitestaffr' ) ),
						'check_failed' => SiteStaffr_Forms::text( 'msg_check_failed', $lang, __( "We couldn't load the spam check. Please try again in a moment.", 'sitestaffr' ) ),
					),
				)
			);
		}

		$script = SiteStaffr_Spam_Check::script_url();
		if ( '' !== $script ) {
			// Version null: the provider's URL must stay exactly as they publish it.
			wp_enqueue_script( self::CAPTCHA_SCRIPT, $script, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	/** The page's language (#701), or '' where the class is missing. */
	public static function page_language() {
		return class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::current() : '';
	}

	/** Form keys placed in a post's content, by shortcode or block. */
	public static function form_keys_in_content( $content ) {
		$content = (string) $content;
		$keys    = array();

		if ( preg_match_all( '/\[' . self::SHORTCODE . '\b[^\]]*?\bkey\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\]]+))/i', $content, $hits, PREG_SET_ORDER ) ) {
			foreach ( $hits as $hit ) {
				$keys[] = sanitize_key( $hit[1] . ( isset( $hit[2] ) ? $hit[2] : '' ) . ( isset( $hit[3] ) ? $hit[3] : '' ) );
			}
		}
		if ( preg_match_all( '#<!--\s+wp:' . preg_quote( self::BLOCK, '#' ) . '\s+(\{.*?\})\s+/?-->#s', $content, $blocks ) ) {
			foreach ( $blocks[1] as $json ) {
				$attrs = json_decode( $json, true );
				if ( is_array( $attrs ) && isset( $attrs['formKey'] ) && is_string( $attrs['formKey'] ) ) {
					$keys[] = sanitize_key( $attrs['formKey'] );
				}
			}
		}

		return array_values( array_unique( array_filter( $keys ) ) );
	}

	/**
	 * Which posts show each form, for the Form tab and its delete warning. Drafts count: deleting
	 * a form would break them too. Cached until any post is saved, trashed or deleted.
	 */
	public static function pages_by_form() {
		$cached = get_transient( self::PAGES_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_content FROM {$wpdb->posts}
				WHERE post_status IN ('publish', 'future', 'draft', 'pending', 'private')
				AND post_type NOT IN ('revision', 'nav_menu_item')
				AND ( post_content LIKE %s OR post_content LIKE %s )
				ORDER BY post_title ASC LIMIT 200",
				'%' . $wpdb->esc_like( '[' . self::SHORTCODE ) . '%',
				'%' . $wpdb->esc_like( '<!-- wp:' . self::BLOCK ) . '%'
			)
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$title = trim( wp_strip_all_tags( (string) $row->post_title ) );
			foreach ( self::form_keys_in_content( $row->post_content ) as $key ) {
				$out[ $key ][] = array(
					'id'       => (int) $row->ID,
					'title'    => '' !== $title ? $title : __( '(no title)', 'sitestaffr' ),
					'edit_url' => admin_url( 'post.php?post=' . (int) $row->ID . '&action=edit' ),
				);
			}
		}

		set_transient( self::PAGES_TRANSIENT, $out, DAY_IN_SECONDS );
		return $out;
	}

	public static function flush_pages_cache() {
		delete_transient( self::PAGES_TRANSIENT );
	}

	/**
	 * The form's HTML.
	 *
	 * @param array $form    A stored or cleaned form record.
	 * @param array $options preview (bool): the admin Look preview; sending shows the thank-you
	 *                       state and posts nothing. lang (string): the language to render in;
	 *                       the page's own language when absent, today's words in a preview.
	 */
	public static function render( $form, $options = array() ) {
		$preview = ! empty( $options['preview'] );
		$lang    = isset( $options['lang'] ) ? (string) $options['lang'] : ( $preview ? '' : self::page_language() );
		$key     = (string) $form['key'];
		$look    = SiteStaffr_Forms::look( $form, $lang );
		$thanks  = SiteStaffr_Forms::thank_you( $form, $lang );
		$inside  = 'inside' === $look['labels'];
		$uid     = 'sitestaffr-form-' . $key . '-' . ( ++self::$count );
		$config  = $preview ? array( 'provider' => 'none' ) : SiteStaffr_Spam_Check::public_config();

		$classes = array( 'sitestaffr-form', 'sitestaffr-form--' . $key );
		if ( 'square' === $look['corners'] ) {
			$classes[] = 'sitestaffr-form--square';
		}
		if ( $inside ) {
			$classes[] = 'sitestaffr-form--labels-inside';
		}
		// The settings below add a class only when they differ from the default, so a form saved
		// before they existed prints the same class list it always did.
		$colors  = $look['colors'];
		$choices = array(
			'sitestaffr-form--on-dark'          => 'dark' === $look['background'],
			'sitestaffr-form--has-bg'           => '' !== $colors['background'],
			'sitestaffr-form--fields-underline' => 'underline' === $look['fields'],
			'sitestaffr-form--fields-filled'    => 'filled' === $look['fields'],
			'sitestaffr-form--labels-caps'      => 'caps' === $look['labels'],
			'sitestaffr-form--button-outline'   => 'outline' === $look['button_shape'],
			'sitestaffr-form--button-caps'      => 'upper' === $look['button_case'],
			'sitestaffr-form--button-large'     => 'large' === $look['button_size'],
			'sitestaffr-form--button-wide'      => ! empty( $look['button_wide'] ),
			'sitestaffr-form--pill'             => 'pill' === $look['corners'],
			'sitestaffr-form--compact'          => 'compact' === $look['spacing'],
			'sitestaffr-form--roomy'            => 'roomy' === $look['spacing'],
		);
		foreach ( $choices as $class => $on ) {
			if ( $on ) {
				$classes[] = $class;
			}
		}

		// Inline variables: the button color and its ink, then each color the owner set. A color left
		// at the default prints nothing, so the form follows its Background setting.
		$vars = array();
		if ( '' !== $look['button_color'] ) {
			$ink = class_exists( 'SiteStaffr_Widget_Settings_Provider' ) ? SiteStaffr_Widget_Settings_Provider::wcag_ink( $look['button_color'] ) : '#ffffff';
			if ( '' !== $colors['button_text'] ) {
				$ink = $colors['button_text'];
			}
			$vars['--sitestaffr-form-accent']     = $look['button_color'];
			$vars['--sitestaffr-form-accent-ink'] = $ink;
		} elseif ( '' !== $colors['button_text'] ) {
			$vars['--sitestaffr-form-accent-ink'] = $colors['button_text'];
		}
		foreach ( array( 'background' => 'bg', 'text' => 'text', 'label' => 'label', 'line' => 'line' ) as $color_key => $var ) {
			if ( '' !== $colors[ $color_key ] ) {
				$vars[ '--sitestaffr-form-' . $var ] = $colors[ $color_key ];
			}
		}
		$style = '';
		if ( $vars ) {
			$parts = array();
			foreach ( $vars as $name => $value ) {
				$parts[] = $name . ':' . esc_attr( $value );
			}
			$style = ' style="' . implode( ';', $parts ) . '"';
		}

		$html = '';
		if ( '' !== $look['custom_css'] ) {
			// Sanitized on save (SiteStaffr_Forms::sanitize_css(): no '<', balanced braces), so it
			// cannot leave this <style> element. It is NOT contained to this form: a nested selector
			// with `&` can match elsewhere on the page. The wrapper is a convenience for an
			// administrator who may add raw HTML anyway (only unfiltered_html users can set it).
			// Printed as-is on purpose: escaping would break selectors like "a > b".
			$html .= '<style>.sitestaffr-form--' . $key . '{' . $look['custom_css'] . '}</style>';
		}

		$html .= '<form class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $style . ' novalidate data-form-key="' . esc_attr( $key ) . '" data-preview="' . ( $preview ? '1' : '0' ) . '" data-provider="' . esc_attr( $config['provider'] ) . '"' . ( class_exists( 'SiteStaffr_Page_Language' ) && SiteStaffr_Page_Language::is_supported( $lang ) ? ' data-lang="' . esc_attr( $lang ) . '" lang="' . esc_attr( $lang ) . '"' . ( 'rtl' === SiteStaffr_Page_Language::dir( $lang ) ? ' dir="rtl"' : '' ) : '' ) . '>';
		$html .= '<div class="sitestaffr-form__body">';
		$html .= '<div class="sitestaffr-form__alert" role="alert" hidden></div>';
		$html .= '<div class="sitestaffr-form__fields">' . self::fields_html( $form, $uid, $inside, $lang ) . '</div>';
		$html .= '<div class="sitestaffr-form__hp" aria-hidden="true"><label for="' . esc_attr( $uid ) . '-hp">' . esc_html( SiteStaffr_Forms::text( 'leave_empty', $lang, __( 'Leave this empty', 'sitestaffr' ) ) ) . '</label><input type="text" id="' . esc_attr( $uid ) . '-hp" name="sitestaffr_hp" tabindex="-1" autocomplete="off" value=""></div>';
		if ( 'turnstile' === $config['provider'] ) {
			$html .= '<div class="sitestaffr-form__check"></div>';
		}
		$html .= '<div class="sitestaffr-form__actions"><button type="submit" class="sitestaffr-form__submit">' . esc_html( $look['button_text'] ) . '</button>';
		if ( 'recaptcha' === $config['provider'] ) {
			$html .= '<p class="sitestaffr-form__note">' . sprintf(
				/* translators: 1: link to Google's Privacy Policy, 2: link to Google's Terms of Service. */
				esc_html( SiteStaffr_Forms::text( 'recaptcha', $lang, __( "Protected by reCAPTCHA. Google's %1\$s and %2\$s apply.", 'sitestaffr' ) ) ),
				'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html( SiteStaffr_Forms::text( 'privacy_policy', $lang, __( 'Privacy Policy', 'sitestaffr' ) ) ) . '</a>',
				'<a href="https://policies.google.com/terms" target="_blank" rel="noopener">' . esc_html( SiteStaffr_Forms::text( 'terms', $lang, __( 'Terms of Service', 'sitestaffr' ) ) ) . '</a>'
			) . '</p>';
		}
		$html .= '</div></div>';
		$html .= '<div class="sitestaffr-form__thanks" role="status" tabindex="-1" hidden>';
		$html .= '<span class="sitestaffr-form__thanks-mark"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span>';
		$html .= '<h3 class="sitestaffr-form__thanks-title">' . esc_html( $thanks['title'] ) . '</h3>';
		$html .= '<p class="sitestaffr-form__thanks-message">' . esc_html( $thanks['message'] ) . '</p>';
		$html .= '</div></form>';

		return $html;
	}

	/** Short answers pair up two to a row; a short answer with no partner, and every long one, takes the row. */
	private static function fields_html( $form, $uid, $inside, $lang = '' ) {
		$fields = array_values( SiteStaffr_Forms::resolved_fields( $form, $lang ) );
		$count  = count( $fields );
		$html   = '';

		for ( $i = 0; $i < $count; $i++ ) {
			$is_half = in_array( $fields[ $i ]['type'], self::HALF_TYPES, true );
			$paired  = false;
			if ( $is_half ) {
				$prev_half = $i > 0 && in_array( $fields[ $i - 1 ]['type'], self::HALF_TYPES, true ) && ! empty( $fields[ $i - 1 ]['_paired_next'] );
				$next_half = $i + 1 < $count && in_array( $fields[ $i + 1 ]['type'], self::HALF_TYPES, true );
				if ( $prev_half ) {
					$paired = true;
				} elseif ( $next_half ) {
					$paired                      = true;
					$fields[ $i ]['_paired_next'] = true;
				}
			}
			$html .= self::field_html( $fields[ $i ], $uid, $inside, ! $paired, $lang );
		}

		return $html;
	}

	private static function field_html( $field, $uid, $inside, $full, $lang = '' ) {
		$key      = $field['key'];
		$id       = $uid . '-' . $key;
		$required = ! empty( $field['required'] );
		$options  = isset( $field['settings']['options'] ) && is_array( $field['settings']['options'] ) ? $field['settings']['options'] : array();
		$values   = isset( $field['option_values'] ) ? $field['option_values'] : $options;
		$max      = SiteStaffr_Form_Submissions::max_length( $field );
		$chips    = 'choice' === $field['validate'] && ! empty( $options ) && count( $options ) <= self::PAGE_CHIPS_MAX;

		$data = ' data-key="' . esc_attr( $key ) . '" data-validate="' . esc_attr( $field['validate'] ) . '" data-required="' . ( $required ? '1' : '0' ) . '" data-max="' . (int) $max . '"'
			. ' data-msg-required="' . esc_attr( SiteStaffr_Form_Submissions::message( $field, 'required', $lang ) ) . '"'
			. ' data-msg-invalid="' . esc_attr( SiteStaffr_Form_Submissions::message( $field, 'invalid', $lang ) ) . '"'
			. ' data-msg-too-long="' . esc_attr( SiteStaffr_Form_Submissions::message( $field, 'too_long', $lang ) ) . '"';

		$class    = 'sitestaffr-form__field' . ( $full ? ' sitestaffr-form__field--full' : '' );
		$optional = $required ? '' : '<span class="sitestaffr-form__optional">' . esc_html( SiteStaffr_Forms::text( 'optional', $lang, __( 'Optional', 'sitestaffr' ) ) ) . '</span>';
		$label    = esc_html( $field['label'] ) . $optional;
		$aria     = $required ? ' aria-required="true"' : '';

		// A Checkbox never says "Optional" (it is optional by nature and its sentence reads as a choice).
		// It is one box with its label beside it, and the whole label ticks it. Unticked sends
		// "No" when the box is optional and nothing when it is required, so the required message shows
		// (sitestaffr-form.js). Not `sitestaffr-form__check`: that is the spam check's mount point.
		if ( 'checkbox' === $field['type'] ) {
			return '<div class="' . $class . ' sitestaffr-form__field--check"' . $data . '>'
				. '<label class="sitestaffr-form__tick" for="' . esc_attr( $id ) . '">'
				. '<input type="checkbox" class="sitestaffr-form__checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="Yes"' . $aria . '>'
				. '<span>' . esc_html( $field['label'] ) . '</span></label></div>';
		}

		if ( $chips ) {
			$html = '<fieldset class="' . $class . '"' . $data . '><legend class="sitestaffr-form__label">' . $label . '</legend><div class="sitestaffr-form__choices">';
			foreach ( $options as $n => $option ) {
				$html .= '<label class="sitestaffr-form__chip"><input type="radio" name="' . esc_attr( $key ) . '" value="' . esc_attr( isset( $values[ $n ] ) ? $values[ $n ] : $option ) . '" id="' . esc_attr( $id . '-' . $n ) . '"' . $aria . '><span>' . esc_html( $option ) . '</span></label>';
			}
			return $html . '</div></fieldset>';
		}

		$label_html = '<label class="sitestaffr-form__label" for="' . esc_attr( $id ) . '">' . $label . '</label>';
		$common     = ' class="sitestaffr-form__control" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"' . $aria;

		if ( 'choice' === $field['validate'] && ! empty( $options ) ) {
			$control = '<div class="sitestaffr-form__select"><select' . $common . '><option value="">' . ( $inside ? '' : esc_html( SiteStaffr_Forms::text( 'choose_one', $lang, __( 'Choose one', 'sitestaffr' ) ) ) ) . '</option>';
			foreach ( $options as $n => $option ) {
				$control .= '<option value="' . esc_attr( isset( $values[ $n ] ) ? $values[ $n ] : $option ) . '">' . esc_html( $option ) . '</option>';
			}
			$control .= '</select></div>';
		} elseif ( 'long_answer' === $field['type'] ) {
			$control = '<textarea' . $common . ' rows="4" maxlength="' . (int) $max . '"></textarea>';
		} else {
			$control = '<input' . $common . self::input_attrs( $field['type'] ) . ' maxlength="' . (int) $max . '" value="">';
		}

		return '<div class="' . $class . '"' . $data . '>' . $label_html . $control . '</div>';
	}

	/** Input type, keyboard and autofill hints per field type. */
	private static function input_attrs( $type ) {
		$map = array(
			'name'          => ' type="text" autocomplete="name"',
			'email'         => ' type="email" autocomplete="email" inputmode="email"',
			'phone'         => ' type="tel" autocomplete="tel" inputmode="tel"',
			'website'       => ' type="text" autocomplete="url" inputmode="url"',
			'business_name' => ' type="text" autocomplete="organization"',
			'address'       => ' type="text" autocomplete="street-address"',
			'date'          => ' type="date"',
			'number'        => ' type="text" inputmode="decimal"',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : ' type="text"';
	}
}
