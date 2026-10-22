<?php
/**
 * Public AJAX route registry for WebRTC widget endpoints.
 *
 * Registers shared endpoints once, so SiteStaffr_Widget and SiteStaffr_Button_Widget
 * never both attach the same callback.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/public
 * @since      0.14.256
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Public_Ajax_Router {

	private static $shared_registered = false;

	/**
	 * @param object $owner Handler owner object (widget or button widget).
	 */
	public static function register_shared_handlers( $owner ) {
		if ( self::$shared_registered ) {
			return;
		}

		self::register_route_pair( 'sitestaffr_get_token', $owner, 'ajax_get_token' );
		self::register_route_pair( 'sitestaffr_webrtc_session', $owner, 'ajax_webrtc_session' );
		self::register_route_pair( 'sitestaffr_save_conversation', $owner, 'ajax_save_conversation' );
		self::register_route_pair( 'sitestaffr_finalize_usage', $owner, 'ajax_finalize_usage' );

		require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-chat-message-handler.php';
		self::register_static_route_pair( 'sitestaffr_chat_message', 'SiteStaffr_Chat_Message_Handler', 'ajax_chat_message' );

		// Voice RAG relay: browser DataChannel → WP AJAX → middleware embed → local search.
		require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-knowledge-search-handler.php';
		self::register_static_route_pair( 'sitestaffr_knowledge_search', 'SiteStaffr_Knowledge_Search_Handler', 'ajax_knowledge_search' );

		// "Test your widget" sessions (token-authenticated).
		self::register_static_route_pair( 'sitestaffr_flag_test_session', 'SiteStaffr_Test_Mode', 'ajax_flag_test_session' );

		add_action( 'wp_ajax_sitestaffr_refresh_nonces', array( __CLASS__, 'ajax_refresh_nonces' ) );
		add_action( 'wp_ajax_nopriv_sitestaffr_refresh_nonces', array( __CLASS__, 'ajax_refresh_nonces' ) );

		self::$shared_registered = true;
	}

	public static function register_button_alias_handlers( $owner ) {
		self::register_route_pair( 'sitestaffr_button_save_conversation', $owner, 'ajax_save_conversation' );
		self::register_route_pair( 'sitestaffr_button_finalize_usage', $owner, 'ajax_finalize_usage' );
	}

	private static function register_route_pair( $action, $owner, $method ) {
		if ( ! is_object( $owner ) || ! method_exists( $owner, $method ) ) {
			return;
		}

		add_action( 'wp_ajax_' . $action, array( $owner, $method ) );
		add_action( 'wp_ajax_nopriv_' . $action, array( $owner, $method ) );
	}

	/**
	 * Page caching (LiteSpeed, Cloudflare, etc.) serves stale nonces embedded by
	 * wp_localize_script; the JS fetches fresh ones here before the first interaction.
	 * No nonce verification: generating nonces is safe (they're per-session and only
	 * valid for the current user/visitor).
	 *
	 * @since 1.6.0
	 */
	public static function ajax_refresh_nonces() {
		wp_send_json_success( array(
			'token_nonce'    => wp_create_nonce( 'sitestaffr_widget_token' ),
			'save_nonce'     => wp_create_nonce( 'sitestaffr_save_conversation' ),
			'finalize_nonce' => wp_create_nonce( 'sitestaffr_finalize_usage' ),
			'webrtc_nonce'   => wp_create_nonce( 'sitestaffr_webrtc_session' ),
			'chat_nonce'              => wp_create_nonce( 'sitestaffr_chat_message' ),
			'knowledge_search_nonce' => wp_create_nonce( 'sitestaffr_knowledge_search' ),
		) );
	}

	private static function register_static_route_pair( $action, $class_name, $method ) {
		if ( ! class_exists( $class_name ) || ! method_exists( $class_name, $method ) ) {
			return;
		}

		add_action( 'wp_ajax_' . $action, array( $class_name, $method ) );
		add_action( 'wp_ajax_nopriv_' . $action, array( $class_name, $method ) );
	}
}

