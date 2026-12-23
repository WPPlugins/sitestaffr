<?php
/**
 * The optional setup question "How did you find SiteStaffr?" (#312).
 *
 * The keys are shared with the middleware; keep both lists in step.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Found_Via {

	const OPTION       = 'sitestaffr_found_via';
	const OTHER_OPTION = 'sitestaffr_found_via_other';
	const OTHER_MAX    = 80;
	const KEYS         = array( 'wporg', 'search', 'email', 'referral', 'social', 'other' );

	/**
	 * Choice key => label, in display order.
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'wporg'    => __( 'WordPress.org plugin search', 'sitestaffr' ),
			'search'   => __( 'Google or another search engine', 'sitestaffr' ),
			'email'    => __( 'An email from SiteStaffr', 'sitestaffr' ),
			'referral' => __( 'My web designer, an agency or a friend', 'sitestaffr' ),
			'social'   => __( 'Social media or YouTube', 'sitestaffr' ),
			'other'    => __( 'Something else', 'sitestaffr' ),
		);
	}

	/**
	 * A posted choice, or '' when it is not one of the listed keys.
	 *
	 * @param mixed $value Unslashed value.
	 * @return string
	 */
	public static function sanitize_choice( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		$key = strtolower( trim( sanitize_text_field( $value ) ) );
		return in_array( $key, self::KEYS, true ) ? $key : '';
	}

	/**
	 * The free text for "Something else": plain text, at most 80 characters.
	 *
	 * @param mixed $value Unslashed value.
	 * @return string
	 */
	public static function sanitize_other( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		$text = sanitize_text_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::OTHER_MAX ) : substr( $text, 0, self::OTHER_MAX );
	}

	/**
	 * Store the wizard's answer. A post without the field leaves the stored answer alone.
	 *
	 * @param array $post Raw $_POST (nonce and capability are checked by the caller).
	 */
	public static function save_from_post( $post ) {
		if ( ! is_array( $post ) || ! array_key_exists( 'found_via', $post ) ) {
			return;
		}

		$choice = self::sanitize_choice( wp_unslash( $post['found_via'] ) );
		if ( '' === $choice ) {
			delete_option( self::OPTION );
			delete_option( self::OTHER_OPTION );
			return;
		}

		update_option( self::OPTION, $choice, false );

		$other = 'other' === $choice && isset( $post['found_via_other'] ) ? self::sanitize_other( wp_unslash( $post['found_via_other'] ) ) : '';
		if ( '' === $other ) {
			delete_option( self::OTHER_OPTION );
		} else {
			update_option( self::OTHER_OPTION, $other, false );
		}
	}

	/**
	 * Fields merged into the billing registration payload.
	 *
	 * @return array
	 */
	public static function registration_fields() {
		$choice = self::sanitize_choice( get_option( self::OPTION, '' ) );
		if ( '' === $choice ) {
			return array();
		}

		$fields = array( 'found_via' => $choice );
		if ( 'other' === $choice ) {
			$other = self::sanitize_other( get_option( self::OTHER_OPTION, '' ) );
			if ( '' !== $other ) {
				$fields['found_via_other'] = $other;
			}
		}
		return $fields;
	}
}
