<?php
/**
 * Who may do what in the SiteStaffr App (workspace #67, plugin #653). The link alone shows a
 * locked page and can unlock it; a pass (a grant from an emailed code, later a passkey) or a
 * logged-in WordPress admin reads and changes everything (Mario, 2026-11-02: customer details are
 * never readable from the link alone). Every POST action is listed here; anything else is refused,
 * so a new handler cannot ship without picking a side.
 *
 * Kinds (second security review, finding 9):
 * - `unlock`: the link (send_code, verify_code, passkey_options, passkey_unlock). A pass holder or admin
 *   may also use them, with app_csrf, for the fresh-code step-up.
 * - `read`: a pass or an admin, always with app_csrf. Mark followed up, undo, the row toggle.
 * - `change`: a pass or an admin, always with app_csrf.
 * - `enroll`: a pass with the ticket from the code it just confirmed, and app_csrf (passkey_setup).
 * - `own`: a pass acting on itself (end_grant), with app_csrf and no signer check.
 * - `public`: the tokenless page and the shell's own open.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Access {

	const KINDS = array( 'unlock', 'read', 'change', 'enroll', 'own', 'public' );

	const ACTIONS = array(
		// The link alone: unlock only.
		'send_code'          => 'unlock',
		'verify_code'        => 'unlock',
		'passkey_options'    => 'unlock', // P9: the challenge for "Unlock with this phone".
		'passkey_unlock'     => 'unlock', // P9: the phone's answer; a new pass when the middleware says yes.
		// A pass or an admin, always with app_csrf.
		'followed_up'        => 'read',
		'undo_followed_up'   => 'read',
		'toggle_handled'     => 'read',
		// Changes.
		'save_hours'         => 'change',
		'save_contact_details' => 'change', // Agent: what the agent collects, saved as wp-admin saves it.
		'add_note'           => 'change',
		'answer_question'    => 'change',
		'dismiss_question'   => 'change',
		'remove_note'        => 'change', // Agent (P6): remove a fact or an instruction.
		'read_again'         => 'change', // Agent (P6): read changed pages again, through wp-admin's own job.
		'save_emails'        => 'change',
		'reset_link'         => 'change',
		'send_link_team'     => 'change',
		'remove_device'      => 'change', // Account → Phones and computers (P7): a pass, or a passkey and its passes (P9).
		'remove_all_devices' => 'change', // Account → Remove every phone and computer (P9).
		'accept_health_terms' => 'change', // Account → Health data terms (#765): accept, with a fresh code for a pass.
		'send_health_terms'   => 'change', // Account → Health data terms (#765): send them to the person who can accept.
		// This phone's own pass: ending it never waits on the signer check.
		'end_grant'          => 'own',
		// P9: "Use this phone's lock next time", right after a code; the handler needs that code's ticket.
		'passkey_setup'      => 'enroll',
		// The shell and the tokenless page.
		'open'               => 'public',
		'email_link'         => 'public',
	);

	/**
	 * What this request may do.
	 *
	 * @param bool       $link_ok  The link token in the URL verified.
	 * @param array|null $grant    A live grant (SiteStaffr_App_Grants::from_request()).
	 * @param bool       $is_admin A logged-in user with manage_options.
	 * @return array{can_read:bool, can_change:bool, has_grant:bool, link:bool, admin:bool, via:string}
	 */
	public static function resolve( $link_ok, $grant, $is_admin ) {
		// Only a grant shaped like SiteStaffr_App_Grants::find()'s answer counts.
		$grant = is_array( $grant ) && isset( $grant['id'], $grant['email'] ) && is_string( $grant['id'] ) && preg_match( '/^[0-9a-f]{16}\z/', $grant['id'] ) ? $grant : null;
		$pass  = null !== $grant || (bool) $is_admin;
		return array(
			'can_read'   => $pass, // The link alone reads nothing.
			'can_change' => $pass,
			'has_grant'  => null !== $grant,
			'link'       => (bool) $link_ok,
			'admin'      => (bool) $is_admin,
			'via'        => $is_admin ? 'admin' : ( $grant ? 'grant' : ( $link_ok ? 'link' : 'none' ) ),
		);
	}

	/**
	 * The kind of an action, or '' for an action not on the list.
	 *
	 * @param mixed $action App action.
	 * @return string
	 */
	public static function kind( $action ) {
		return is_string( $action ) && isset( self::ACTIONS[ $action ] ) ? self::ACTIONS[ $action ] : '';
	}

	/**
	 * Whether an action may run for this access. Unknown actions never may. CSRF is checked by
	 * SiteStaffr_App::decide() on top of this.
	 *
	 * @param string $action App action.
	 * @param array  $access What resolve() returned.
	 * @return bool
	 */
	public static function allowed( $action, array $access ) {
		switch ( self::kind( $action ) ) {
			case 'public':
				return true;
			case 'unlock':
				return ! empty( $access['link'] ) || ! empty( $access['can_read'] );
			case 'read':
				return ! empty( $access['can_read'] );
			case 'change':
				return ! empty( $access['can_change'] );
			case 'enroll':
			case 'own':
				return ! empty( $access['has_grant'] );
			default:
				return false;
		}
	}
}
