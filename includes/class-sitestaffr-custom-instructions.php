<?php
/**
 * Saving the owner's custom instructions ("How it should act"): add, change and delete.
 *
 * The bodies of wp-admin's Agent tab handlers (SiteStaffr_Admin::ajax_save_custom_instruction() and
 * ajax_delete_custom_instruction()), moved here verbatim so the SiteStaffr App's Agent tab (plugin
 * #656) saves through the same rules: the same length limit, the same plan allowance, the same
 * words when it refuses. The wp-admin handlers keep their nonce and capability checks and call these.
 *
 * @package SiteStaffr
 * @since   1.73.1
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Custom_Instructions {

	/**
	 * Add an instruction, or change the text of one by id.
	 *
	 * @param mixed $text Raw text (unslashed); sanitized here as wp-admin does.
	 * @param mixed $id   Raw id (unslashed); '' adds a new instruction.
	 * @return array|WP_Error {id, text, enabled} on success; the refusal's message otherwise.
	 */
	public static function save( $text, $id = '' ) {
		$text = is_string( $text ) ? sanitize_text_field( $text ) : '';
		if ( '' === $text || mb_strlen( $text ) > SiteStaffr_Admin::CUSTOM_INSTRUCTION_MAX_LENGTH ) {
			/* translators: %d: characters allowed per instruction */
			return new WP_Error( 'invalid_instruction', sprintf( __( 'Instruction must be 1-%d characters.', 'sitestaffr' ), SiteStaffr_Admin::CUSTOM_INSTRUCTION_MAX_LENGTH ) );
		}

		$settings = get_option( 'sitestaffr_settings', array() );
		$limit    = SiteStaffr_Admin::current_custom_instructions_limit();
		$list     = self::settle( $settings, $limit );

		$id      = is_scalar( $id ) ? sanitize_key( (string) $id ) : '';
		$enabled = true;

		if ( '' === $id ) {
			if ( count( $list ) >= $limit ) {
				// Switched-off ones count toward the allowance, so only a delete frees a slot.
				return new WP_Error(
					'instruction_limit',
					sprintf(
						/* translators: %d: custom instructions the plan includes */
						_n( 'Your plan includes %d instruction. Delete one to add another.', 'Your plan includes %d instructions. Delete one to add another.', (int) $limit, 'sitestaffr' ),
						(int) $limit
					)
				);
			}
			$id     = 'ci_' . strtolower( wp_generate_password( 8, false ) );
			$list[] = array(
				'id'      => $id,
				'text'    => $text,
				'enabled' => true,
			);
		} else {
			$found = false;
			foreach ( $list as &$item ) {
				if ( strtolower( $item['id'] ) === $id ) {
					$item['text'] = $text;
					$enabled      = ! empty( $item['enabled'] );
					$found        = true;
					break;
				}
			}
			unset( $item );
			if ( ! $found ) {
				return new WP_Error( 'instruction_not_found', __( 'Instruction not found.', 'sitestaffr' ) );
			}
		}

		$settings['custom_instructions_list'] = $list;
		update_option( 'sitestaffr_settings', $settings );

		return array(
			'id'      => $id,
			'text'    => $text,
			'enabled' => $enabled,
		);
	}

	/**
	 * Delete an instruction by id.
	 *
	 * @param mixed $id Raw id (unslashed).
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		$id = is_scalar( $id ) ? sanitize_key( (string) $id ) : '';

		$settings = get_option( 'sitestaffr_settings', array() );
		$list     = self::settle( $settings, SiteStaffr_Admin::current_custom_instructions_limit() );

		$new_list = array();
		$found    = false;
		foreach ( $list as $item ) {
			if ( strtolower( $item['id'] ) === $id ) {
				$found = true;
				continue;
			}
			$new_list[] = $item;
		}

		if ( ! $found ) {
			return new WP_Error( 'instruction_not_found', __( 'Instruction not found.', 'sitestaffr' ) );
		}

		$settings['custom_instructions_list'] = $new_list;
		update_option( 'sitestaffr_settings', $settings );

		return true;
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
	public static function settle( $settings, $limit ) {
		$list = isset( $settings['custom_instructions_list'] ) && is_array( $settings['custom_instructions_list'] )
			? $settings['custom_instructions_list']
			: array();
		if ( (int) $limit <= 0 ) {
			return $list;
		}
		$list = SiteStaffr_Admin::cap_custom_instructions( $list, $limit );
		foreach ( $list as &$item ) {
			unset( $item['over_limit'] );
		}
		unset( $item );
		return $list;
	}

	/**
	 * The stored list as read, for display: no allowance applied, nothing written.
	 *
	 * @return array<int,array{id:string,text:string,enabled:bool}>
	 */
	public static function stored() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$out      = array();
		$list     = is_array( $settings ) && isset( $settings['custom_instructions_list'] ) && is_array( $settings['custom_instructions_list'] ) ? $settings['custom_instructions_list'] : array();
		foreach ( $list as $item ) {
			if ( is_array( $item ) && isset( $item['id'], $item['text'] ) ) {
				$out[] = array(
					'id'      => (string) $item['id'],
					'text'    => (string) $item['text'],
					'enabled' => ! empty( $item['enabled'] ),
				);
			}
		}
		return $out;
	}
}
