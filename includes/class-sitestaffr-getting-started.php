<?php
/**
 * The Dashboard's Getting started checklist (#721).
 *
 * It holds only the owner's own steps: setup is always done by the time the Dashboard opens
 * (every SiteStaffr page redirects to the wizard until it is), and nobody can tick "first visitor".
 * The report card replaces it as soon as both steps are done or a real visitor has talked to the
 * agent. An owner can skip it sooner; the skip is per WordPress user, so an agency's skip does not
 * hide the steps from the owner, and per site on a multisite network (a user option, not plain meta).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Getting_Started {

	const ACTION    = 'sitestaffr_getting_started';
	const SKIP_META = 'sitestaffr_getting_started_skipped';

	/**
	 * @param int  $knowledge_total Synced knowledge entries.
	 * @param bool $has_test_call   Whether a practice conversation has happened.
	 */
	public static function steps( $knowledge_total, $has_test_call ) {
		return array(
			array(
				'key'   => 'knowledge',
				'done'  => (int) $knowledge_total > 0,
				'label' => __( 'Sync your website knowledge so your agent can answer from it', 'sitestaffr' ),
			),
			array(
				'key'   => 'practice',
				'done'  => (bool) $has_test_call,
				'label' => __( 'Try your agent with a practice conversation', 'sitestaffr' ),
			),
		);
	}

	/**
	 * 'checklist', 'report', or 'report_steps_link' (the report card with "Show setup steps").
	 */
	public static function view( $has_real_conversations, $knowledge_total, $has_test_call, $skipped ) {
		if ( $has_real_conversations ) {
			return 'report';
		}
		foreach ( self::steps( $knowledge_total, $has_test_call ) as $step ) {
			if ( ! $step['done'] ) {
				return $skipped ? 'report_steps_link' : 'checklist';
			}
		}
		return 'report';
	}

	public static function is_skipped( $user_id ) {
		return (bool) get_user_option( self::SKIP_META, (int) $user_id );
	}

	public static function set_skipped( $user_id, $skipped ) {
		if ( $skipped ) {
			update_user_option( (int) $user_id, self::SKIP_META, 1 );
		} else {
			delete_user_option( (int) $user_id, self::SKIP_META );
		}
	}

	/** admin-post handler for "Skip these steps" and "Show setup steps". */
	public static function handle_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
		}
		check_admin_referer( self::ACTION );

		$choice = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		if ( in_array( $choice, array( 'skip', 'show' ), true ) ) {
			self::set_skipped( get_current_user_id(), 'skip' === $choice );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=sitestaffr' ) );
		exit;
	}
}
