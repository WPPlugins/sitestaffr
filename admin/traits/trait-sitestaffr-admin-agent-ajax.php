<?php
/**
 * My AI Agent page AJAX handlers.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      1.17.0
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

trait SiteStaffr_Admin_Agent_Ajax_Trait {

    /**
     * Save an individual AI instruction toggle.
     *
     * @since 1.17.0
     */
    public function ajax_save_agent_instruction() {
        if ( ! check_ajax_referer( 'sitestaffr_agent_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $allowed_keys = array( 'ai_contact_details', 'ai_disregard_personal_info' );
        $setting_key = isset( $_POST['setting_key'] ) ? sanitize_key( wp_unslash( $_POST['setting_key'] ) ) : '';
        if ( ! in_array( $setting_key, $allowed_keys, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid setting.', 'sitestaffr' ) ) );
            return;
        }

        $value = isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '0';

        if ( SiteStaffr_Contact_Details::KEY === $setting_key ) {
            if ( ! SiteStaffr_Contact_Details::save( $value ) ) {
                wp_send_json_error( array( 'message' => __( 'Invalid value.', 'sitestaffr' ) ) );
                return;
            }
            wp_send_json_success( array( 'line' => SiteStaffr_Contact_Details::line( $value ) ) );
            return;
        }

        $bool_value = ( '1' === $value );

        $settings = get_option( 'sitestaffr_settings', array() );
        $settings[ $setting_key ] = $bool_value;
        update_option( 'sitestaffr_settings', $settings );

        wp_send_json_success();
    }

    /**
     * Save voice, greeting, and tone from the My AI Agent page.
     *
     * @since 1.17.0
     */
    public function ajax_save_agent_voice() {
        if ( ! check_ajax_referer( 'sitestaffr_agent_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $settings = get_option( 'sitestaffr_settings', array() );

        // AI Voice — validate against allowed voices for plan.
        if ( isset( $_POST['ai_voice'] ) ) {
            $ai_voice = sanitize_key( wp_unslash( $_POST['ai_voice'] ) );
            $plan_key = $this->get_current_plan_key();
            $allowed = self::get_voices_for_plan( $plan_key );
            if ( in_array( $ai_voice, $allowed, true ) ) {
                $settings['ai_voice'] = $ai_voice;
                // Sync to widget settings.
                $widget_settings = get_option( 'sitestaffr_widget_settings', array() );
                $widget_settings['ai_voice'] = $ai_voice;
                update_option( 'sitestaffr_widget_settings', $widget_settings );
            }
        }

        // Custom Greeting — only for Pro plan.
        if ( isset( $_POST['custom_greeting'] ) && $this->is_custom_greeting_allowed_for_plan( $this->get_current_plan_key() ) ) {
            $custom_greeting_result = $this->sanitize_custom_greeting( wp_unslash( $_POST['custom_greeting'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_custom_greeting()
            $settings['custom_greeting'] = $custom_greeting_result['value'];
        }

        // Custom Greeting Tone.
        if ( isset( $_POST['custom_greeting_tone'] ) ) {
            $settings['custom_greeting_tone'] = $this->sanitize_custom_greeting_tone( sanitize_key( wp_unslash( $_POST['custom_greeting_tone'] ) ) );
        }

        update_option( 'sitestaffr_settings', $settings );
        wp_send_json_success( array( 'message' => __( 'Voice settings saved.', 'sitestaffr' ) ) );
    }

    /**
     * Save (create or update) a custom instruction.
     *
     * @since 1.20.0
     */
    public function ajax_save_custom_instruction() {
        if ( ! check_ajax_referer( 'sitestaffr_agent_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        // The save body lives in SiteStaffr_Custom_Instructions::save(), shared with the SiteStaffr App.
        $result = SiteStaffr_Custom_Instructions::save(
            isset( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by save().
            isset( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '' // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key() in save().
        );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        wp_send_json_success( $result );
    }

    /**
     * The stored instruction list with the plan allowance written into it.
     *
     * Every write starts here. After a move to a smaller plan the extras are still stored as
     * switched on and only the send path holds them back; settling them as off before the
     * owner's change means turning one instruction off never silently wakes a hidden one.
     *
     * Not on a 0 allowance (Free): settling there would save every instruction as off, from a
     * stale tab, and a later upgrade would come back with none of them on. Nothing is sent on
     * Free regardless, and the toggle check still refuses turning one on.
     *
     * @since 1.62.0
     * @param array $settings sitestaffr_settings.
     * @param int   $limit    The plan allowance.
     * @return array
     */
    private function settled_custom_instructions( $settings, $limit ) {
        return SiteStaffr_Custom_Instructions::settle( $settings, $limit );
    }

    /**
     * What an owner is told when the plan allowance is the reason something was refused.
     *
     * @since 1.62.0
     * @param int $limit The plan allowance.
     * @return string
     */
    private static function custom_instructions_limit_message( $limit ) {
        return sprintf(
            /* translators: %d: custom instructions the plan includes */
            _n( 'Your plan includes %d instruction. Turn one off to turn this on.', 'Your plan includes %d instructions. Turn one off to turn this on.', (int) $limit, 'sitestaffr' ),
            (int) $limit
        );
    }

    /**
     * Toggle a custom instruction on/off.
     *
     * @since 1.20.0
     */
    public function ajax_toggle_custom_instruction() {
        if ( ! check_ajax_referer( 'sitestaffr_agent_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
        $value = isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '0';

        $settings = get_option( 'sitestaffr_settings', array() );
        $limit    = self::current_custom_instructions_limit();
        $list     = $this->settled_custom_instructions( $settings, $limit );

        $active = count( array_filter( $list, static function ( $item ) {
            return ! empty( $item['enabled'] );
        } ) );

        $found = false;
        foreach ( $list as &$item ) {
            if ( strtolower( $item['id'] ) === $id ) {
                if ( '1' === $value && empty( $item['enabled'] ) && $active >= $limit ) {
                    unset( $item );
                    wp_send_json_error( array( 'message' => self::custom_instructions_limit_message( $limit ) ) );
                    return;
                }
                $item['enabled'] = ( '1' === $value );
                $found = true;
                break;
            }
        }
        unset( $item );

        if ( ! $found ) {
            wp_send_json_error( array( 'message' => __( 'Instruction not found.', 'sitestaffr' ) ) );
            return;
        }

        $settings['custom_instructions_list'] = $list;
        update_option( 'sitestaffr_settings', $settings );

        wp_send_json_success();
    }

    /**
     * Delete a custom instruction.
     *
     * @since 1.20.0
     */
    public function ajax_delete_custom_instruction() {
        if ( ! check_ajax_referer( 'sitestaffr_agent_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        // The delete body lives in SiteStaffr_Custom_Instructions::delete(), shared with the SiteStaffr App.
        $result = SiteStaffr_Custom_Instructions::delete( isset( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key() in delete().
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        wp_send_json_success();
    }
}
