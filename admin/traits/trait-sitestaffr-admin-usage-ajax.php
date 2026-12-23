<?php
/**
 * Usage dashboard rendering helpers for SiteStaffr admin.
 *
 * The page's channel and metric filters (and the AJAX endpoint behind them) went with the
 * Daily Trend chart in plugin #483: the approved page (mockup 2-rev1) has one chart, "Will
 * your voice minutes last?", and no filters.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      0.14.257
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Encapsulates Usage & Billing rendering helpers.
 */
trait SiteStaffr_Admin_Usage_Ajax_Trait {

	/**
	 * How a conversation started: voice or text, then chat widget or button.
	 *
	 * @since 1.62.0
	 * @param string $service_type Stored service_type.
	 * @param string $session_id   Stored session id; legacy widget sessions start "sess_".
	 * @return string
	 */
	public static function usage_conversation_how_label( $service_type, $session_id = '' ) {
		$service_type = sanitize_key( (string) $service_type );
		$labels       = array(
			'webrtc_button' => __( 'Voice · Button', 'sitestaffr' ),
			'webrtc_widget' => __( 'Voice · Chat widget', 'sitestaffr' ),
			'chat_button'   => __( 'Text · Button', 'sitestaffr' ),
			'chat_widget'   => __( 'Text · Chat widget', 'sitestaffr' ),
			'phone'         => __( 'Voice · Phone', 'sitestaffr' ),
		);
		if ( isset( $labels[ $service_type ] ) ) {
			return $labels[ $service_type ];
		}
		if ( 0 === strpos( (string) $session_id, 'sess_' ) || in_array( $service_type, array( '', 'webrtc', 'web', 'widget' ), true ) ) {
			return $labels['webrtc_widget'];
		}
		return ucwords( str_replace( '_', ' ', $service_type ) );
	}

	/**
	 * Where a voice conversation started, for the "Started from" column: "Button" or
	 * "Chat widget", the two rows of "Where the conversation started" (plugin #483).
	 *
	 * @since 1.63.0
	 * @param string $service_type Stored service_type.
	 * @return string
	 */
	public static function usage_started_from_label( $service_type ) {
		$service_type = sanitize_key( (string) $service_type );
		if ( 'webrtc_button' === $service_type || 'chat_button' === $service_type ) {
			return __( 'Button', 'sitestaffr' );
		}
		if ( 'phone' === $service_type ) {
			return __( 'Phone', 'sitestaffr' );
		}
		return __( 'Chat widget', 'sitestaffr' );
	}
}
