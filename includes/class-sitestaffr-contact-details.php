<?php
/**
 * What the agent collects from a visitor: the owner's Contact details choice (middleware #488).
 *
 * Stored as `ai_contact_details`, and always saved together with the older `ai_collect_contact`
 * switch (on for every choice except Don't ask), so the code that still reads that switch keeps
 * working. When asking is off the older switch wins, which is how a site that switched it off
 * before this setting existed reads as Don't ask.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Contact_Details {

	const CHOICES = array( 'off', 'phone', 'phone_email', 'email' );

	const KEY = 'ai_contact_details';

	/**
	 * The choice in force for a settings array.
	 *
	 * @param array $settings The sitestaffr_settings option.
	 * @return string One of CHOICES.
	 */
	public static function get( array $settings ) {
		if ( isset( $settings['ai_collect_contact'] ) && ! $settings['ai_collect_contact'] ) {
			return 'off';
		}

		$stored = isset( $settings[ self::KEY ] ) ? $settings[ self::KEY ] : '';
		if ( in_array( $stored, self::CHOICES, true ) && 'off' !== $stored ) {
			return $stored;
		}

		return 'phone';
	}

	/**
	 * Save a choice, writing both keys.
	 *
	 * @param mixed $choice One of CHOICES.
	 * @return bool False, with nothing written, when the choice is not one of them.
	 */
	public static function save( $choice ) {
		if ( ! is_string( $choice ) || ! in_array( $choice, self::CHOICES, true ) ) {
			return false;
		}

		$settings = get_option( 'sitestaffr_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings[ self::KEY ]           = $choice;
		$settings['ai_collect_contact'] = ( 'off' !== $choice );
		update_option( 'sitestaffr_settings', $settings );

		return true;
	}

	/**
	 * The value sent to the middleware as contact_policy. Never "off": with asking off the
	 * middleware is told collect_contact is false, and a missing policy there means phone.
	 *
	 * @param array $settings The sitestaffr_settings option.
	 * @return string phone, phone_email or email.
	 */
	public static function policy( array $settings ) {
		$choice = self::get( $settings );

		return 'off' === $choice ? 'phone' : $choice;
	}

	/**
	 * The sentence shown under the control for a choice.
	 *
	 * @param string $choice One of CHOICES.
	 * @return string
	 */
	public static function line( $choice ) {
		switch ( $choice ) {
			case 'phone_email':
				return __( 'Your agent gets a name, a phone number and an email before it wraps up.', 'sitestaffr' );
			case 'email':
				return __( "Your agent gets a name and an email. If they'd rather not, it asks for a phone number.", 'sitestaffr' );
			case 'off':
				return __( "Your agent answers questions and doesn't ask for contact details.", 'sitestaffr' );
			default:
				return __( "Your agent gets a name and a phone number. If they'd rather not, it asks for an email.", 'sitestaffr' );
		}
	}

	/**
	 * The App row's value for a choice.
	 *
	 * @param string $choice One of CHOICES.
	 * @return string
	 */
	public static function app_value( $choice ) {
		switch ( $choice ) {
			case 'phone_email':
				return __( 'Name, phone and email', 'sitestaffr' );
			case 'email':
				return __( 'Name and email', 'sitestaffr' );
			case 'off':
				return __( 'Off in WordPress', 'sitestaffr' );
			default:
				return __( 'Name and phone', 'sitestaffr' );
		}
	}

	/**
	 * The enabled buttons whose own form or own switch replaces the site's choice.
	 *
	 * @return array<int,array{key:string,label:string,text:string,url:string}>
	 */
	public static function buttons_that_differ() {
		$settings  = get_option( 'sitestaffr_settings', array() );
		$site_asks = 'off' !== self::get( is_array( $settings ) ? $settings : array() );
		$rows      = array();

		foreach ( SiteStaffr_Buttons::all() as $key => $record ) {
			if ( empty( $record['enabled'] ) ) {
				continue;
			}

			if ( ! empty( SiteStaffr_Buttons::collected_fields( $record ) ) ) {
				$text = __( "asks its own form's questions", 'sitestaffr' );
			} elseif ( 'off' === $record['collect_contact'] && $site_asks ) {
				$text = __( "doesn't ask for contact details", 'sitestaffr' );
			} elseif ( 'on' === $record['collect_contact'] && ! $site_asks ) {
				$text = __( 'asks for contact details', 'sitestaffr' );
			} else {
				continue;
			}

			$rows[] = array(
				'key'   => (string) $key,
				'label' => '' !== $record['label'] ? (string) $record['label'] : (string) $key,
				'text'  => $text,
				'url'   => admin_url( 'admin.php?page=sitestaffr-widget-settings&button=' . rawurlencode( (string) $key ) . '#ws-tab-button' ),
			);
		}

		return $rows;
	}

	/**
	 * The details a visitor preferred not to give, from the browser's JSON list.
	 *
	 * @param string $json Raw JSON, e.g. ["email"].
	 * @return string Comma list of name, phone, email in that order, or ''.
	 */
	public static function parse_declined( $json ) {
		$decoded = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : null;
		if ( ! is_array( $decoded ) || array_values( $decoded ) !== $decoded ) {
			return '';
		}
		$seen = array();
		foreach ( $decoded as $value ) {
			if ( is_string( $value ) ) {
				$seen[] = strtolower( trim( $value ) );
			}
		}
		return implode( ',', array_values( array_intersect( array( 'name', 'phone', 'email' ), $seen ) ) );
	}

	/**
	 * Both lists together, in parse_declined()'s order: a later part of a chat (voice then text)
	 * starts its own list, so storing only the newest would erase an earlier refusal.
	 *
	 * @param string|null $stored What the conversation already holds.
	 * @param string      $new    This save's parsed list.
	 * @return string
	 */
	public static function merge_declined( $stored, $new ) {
		$all = array_merge( explode( ',', (string) $stored ), explode( ',', (string) $new ) );
		return implode( ',', array_values( array_intersect( array( 'name', 'phone', 'email' ), array_map( 'trim', $all ) ) ) );
	}

	/**
	 * The notes to show on a lead: a declined phone or email with none on file.
	 *
	 * @param string|null $declined Stored comma list.
	 * @param string      $phone    The phone on file.
	 * @param string      $email    The email on file.
	 * @return string[]
	 */
	public static function declined_lines( $declined, $phone, $email ) {
		$declined = array_map( 'trim', explode( ',', (string) $declined ) );
		$lines    = array();
		if ( in_array( 'phone', $declined, true ) && '' === trim( (string) $phone ) ) {
			$lines[] = __( 'Preferred not to give a phone number', 'sitestaffr' );
		}
		if ( in_array( 'email', $declined, true ) && '' === trim( (string) $email ) ) {
			$lines[] = __( 'Preferred not to give an email', 'sitestaffr' );
		}
		return $lines;
	}
}
