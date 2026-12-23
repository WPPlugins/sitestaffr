<?php
/**
 * Auto-display handler module for SiteStaffr widget.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Widget_Auto_Display_Handler {

	private static $suppressed = false;

	/**
	 * SiteStaffr's standalone report pages print wp_footer(), which would otherwise
	 * drop the chat widget into the corner of a printed report.
	 */
	public static function suppress() {
		self::$suppressed = true;
	}

	private static function get_widget_allowed_html() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$allowed = wp_kses_allowed_html( 'post' );

		$allowed['button'] = array(
			'type'       => true,
			'class'      => true,
			'aria-label' => true,
			'style'      => true,
		);
		$allowed['audio'] = array(
			'id'    => true,
			'style' => true,
		);

		$svg_tags = SiteStaffr_Button_Widget::get_svg_allowed_html();
		foreach ( $svg_tags as $tag => $attrs ) {
			$allowed[ $tag ] = $attrs;
		}
		// The chat button's own icons (#707) and its blend (#808): without these the filled icons lose their
		// fill and cut-outs here, after the render handler already let them through, and show as outlines.
		foreach ( array( SiteStaffr_Launcher_Icon::allowed_html(), SiteStaffr_Launcher_Icon::blend_allowed_html() ) as $list ) {
			foreach ( $list as $tag => $attrs ) {
				$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $attrs );
			}
		}

		if ( ! isset( $allowed['div'] ) ) {
			$allowed['div'] = array();
		}
		$allowed['div']['id']    = true;
		$allowed['div']['class'] = true;
		$allowed['div']['style'] = true;
		$allowed['div']['role']  = true;

		$cache = $allowed;
		return $cache;
	}

	public static function maybe_auto_display( callable $is_rendered, callable $render_widget ) {
		if ( self::$suppressed || ! SiteStaffr_Widget_Render_Handler::chat_is_ready() ) {
			return;
		}

		// Already rendered via shortcode on this page.
		if ( $is_rendered() ) {
			return;
		}

		// Defaults to ON.
		$widget_settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();
		$auto_display    = ! isset( $widget_settings['fixed_auto_display'] ) || $widget_settings['fixed_auto_display'];

		if ( ! $auto_display ) {
			return;
		}

		// render_widget returns HTML with all values escaped internally.
		$widget_html = $render_widget();
		echo wp_kses( $widget_html, self::get_widget_allowed_html() );
	}
}
