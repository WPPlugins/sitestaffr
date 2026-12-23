<?php
/**
 * Widget Settings → Chat Window: the tab's three windows (#598, round 2 mockups 1, 2 and 3).
 *
 * - "Color, logo and font": the logo (Replace, or the WordPress one), what sits beside the name, any
 *   color (the site's, the Brand colors, a picker and a hex code) and the font. Its changes are part
 *   of the unpublished draft; Publish also writes the logo and color to Settings → Brand. Cancel puts
 *   back what the window opened with.
 * - "Switch to <look>?": choosing another look while the owner has changes from the current one lists
 *   what it would replace.
 * - "Leave without publishing?": leaving the page, or the Chat Window tab, with an unpublished change.
 *
 * Every string the script fills is a translated template in a data attribute. Included by
 * panel-settings.php, whose variables it reads; driven by admin/js/admin-panel-settings.js.
 *
 * @package SiteStaffr
 * @since   1.69.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}
?>
<div class="sitestaffr-modal-overlay sitestaffr-ws-panel-window" data-panel-brand-modal style="display:none;" aria-hidden="true" hidden>
	<div class="sitestaffr-modal sitestaffr-modal--panel-brand" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-panel-brand-title">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-panel-brand-title"><?php esc_html_e( 'Color, logo and font', 'sitestaffr' ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<div class="sitestaffr-ws-brand-row">
				<span class="sitestaffr-ws-brand-label" id="sitestaffr-panel-brand-logo-label"><?php esc_html_e( 'Logo', 'sitestaffr' ); ?></span>
				<div class="sitestaffr-ws-brand-logo">
					<span class="sitestaffr-ws-brand-logo-box">
						<img data-panel-brand-logo-img src="<?php echo esc_url( $sitestaffr_panel_logo ); ?>" alt="<?php esc_attr_e( 'Your logo', 'sitestaffr' ); ?>" <?php echo '' !== $sitestaffr_panel_logo ? '' : 'hidden'; ?> />
						<span data-panel-brand-logo-empty <?php echo '' !== $sitestaffr_panel_logo ? 'hidden' : ''; ?>><?php esc_html_e( 'No logo yet', 'sitestaffr' ); ?></span>
					</span>
					<span class="sitestaffr-ws-brand-logo-actions">
						<button type="button" class="button" data-panel-brand-logo-choose
							data-panel-media-title="<?php esc_attr_e( 'Choose your logo', 'sitestaffr' ); ?>"
							data-panel-media-button="<?php esc_attr_e( 'Use this logo', 'sitestaffr' ); ?>"><?php echo '' !== $sitestaffr_panel_logo ? esc_html__( 'Replace', 'sitestaffr' ) : esc_html__( 'Choose a logo', 'sitestaffr' ); ?></button>
						<button type="button" class="button-link" data-panel-brand-logo-site><?php esc_html_e( 'Use my WordPress logo', 'sitestaffr' ); ?></button>
					</span>
				</div>
			</div>

			<div class="sitestaffr-ws-brand-row">
				<span class="sitestaffr-ws-brand-label" id="sitestaffr-label-panel_mark"><?php esc_html_e( 'Beside the name', 'sitestaffr' ); ?></span>
				<div class="sitestaffr-ws-seg" role="group" data-panel-seg="panel_mark" aria-labelledby="sitestaffr-label-panel_mark">
					<?php foreach ( array( 'logo' => __( 'Logo', 'sitestaffr' ), 'initial' => __( 'Initial', 'sitestaffr' ), 'none' => __( 'Nothing', 'sitestaffr' ) ) as $sitestaffr_value => $sitestaffr_option ) : ?>
						<button type="button" data-value="<?php echo esc_attr( $sitestaffr_value ); ?>" aria-pressed="<?php echo $sitestaffr_value === $sitestaffr_panel_resolved['panel_mark'] ? 'true' : 'false'; ?>"><?php echo esc_html( $sitestaffr_option ); ?></button>
					<?php endforeach; ?>
				</div>
				<input type="hidden" data-panel-control="panel_mark" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_mark'] ); ?>" />
			</div>

			<div class="sitestaffr-ws-brand-row sitestaffr-ws-brand-row--top">
				<span class="sitestaffr-ws-brand-label" id="sitestaffr-label-panel_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></span>
				<div class="sitestaffr-ws-brand-color">
					<?php
					// One color or a two-color blend (#808, round 2026-11-21 mockup 5). The blends' names and the
					// lines under the sample are words for the script; the colors are SiteStaffrPanel.BLENDS.
					$sitestaffr_blend_words = array(
						'names' => array(
							'deep'   => __( 'Your color, deeper', 'sitestaffr' ),
							'sunset' => __( 'Sunset', 'sitestaffr' ),
							'berry'  => __( 'Berry', 'sitestaffr' ),
							'ocean'  => __( 'Ocean', 'sitestaffr' ),
							'forest' => __( 'Forest', 'sitestaffr' ),
							'dusk'   => __( 'Dusk', 'sitestaffr' ),
							'night'  => __( 'Night', 'sitestaffr' ),
							'own'    => __( 'Your own', 'sitestaffr' ),
						),
						/* translators: %s: a contrast ratio like 5.8 */
						'okDark'  => __( 'Dark text and icons, easy to read. Reads at %s to 1 where it is weakest.', 'sitestaffr' ),
						/* translators: %s: a contrast ratio like 5.8 */
						'okLight' => __( 'Light text and icons, easy to read. Reads at %s to 1 where it is weakest.', 'sitestaffr' ),
						/* translators: %s: a contrast ratio like 3.5 */
						'warn'    => __( 'Hard to read here: no text color reads well across this blend (%s to 1 where it is weakest). Visitors keep your one color until it does.', 'sitestaffr' ),
						/* translators: %s: a hex color like #DB340F */
						'fixFrom' => __( 'Darken the first color to %s', 'sitestaffr' ),
						/* translators: %s: a hex color like #DB340F */
						'fixTo'   => __( 'Darken the second color to %s', 'sitestaffr' ),
					);
					?>
					<div class="sitestaffr-ws-seg" role="group" data-panel-blend-seg aria-labelledby="sitestaffr-label-panel_color">
						<button type="button" data-value="one" aria-pressed="<?php echo '' === $sitestaffr_panel_resolved['panel_blend'] ? 'true' : 'false'; ?>"><?php esc_html_e( 'One color', 'sitestaffr' ); ?></button>
						<button type="button" data-value="blend" aria-pressed="<?php echo '' === $sitestaffr_panel_resolved['panel_blend'] ? 'false' : 'true'; ?>"><?php esc_html_e( 'Blend', 'sitestaffr' ); ?></button>
					</div>
					<div class="sitestaffr-ws-blends" role="group" aria-label="<?php esc_attr_e( 'Blends', 'sitestaffr' ); ?>" data-panel-blends data-panel-blend-words="<?php echo esc_attr( wp_json_encode( $sitestaffr_blend_words ) ); ?>" hidden></div>
					<div class="sitestaffr-ws-brand-swatches" data-panel-blend-one>
						<span role="group" aria-labelledby="sitestaffr-label-panel_color" data-panel-brand-swatches
							data-panel-swatch-site="<?php esc_attr_e( 'Your site’s color', 'sitestaffr' ); ?>"
							data-panel-swatch-brand="<?php echo esc_attr( /* translators: %s: a hex color, e.g. #b4461a */ __( 'Brand color %s', 'sitestaffr' ) ); ?>"></span>
						<span class="description"><?php esc_html_e( 'From your site and your Brand colors', 'sitestaffr' ); ?></span>
					</div>
					<div class="sitestaffr-ws-brand-picker" data-panel-brand-picker></div>
					<label class="sitestaffr-ws-brand-hex" data-panel-blend-one>
						<span class="sitestaffr-ws-brand-hex-chip" data-panel-brand-chip aria-hidden="true"></span>
						<span><?php esc_html_e( 'Hex', 'sitestaffr' ); ?></span>
						<input type="text" maxlength="7" spellcheck="false" autocomplete="off" data-panel-brand-hex aria-describedby="sitestaffr-panel-brand-hex-help" />
					</label>
					<span class="screen-reader-text" id="sitestaffr-panel-brand-hex-help"><?php esc_html_e( 'A color code like #b4461a.', 'sitestaffr' ); ?></span>
					<div class="sitestaffr-ws-blend-hexes" data-panel-blend-two hidden>
						<?php foreach ( array( 'from' => __( 'From', 'sitestaffr' ), 'to' => __( 'To', 'sitestaffr' ) ) as $sitestaffr_end => $sitestaffr_end_label ) : ?>
							<label class="sitestaffr-ws-brand-hex">
								<span class="sitestaffr-ws-brand-hex-chip" data-panel-blend-chip="<?php echo esc_attr( $sitestaffr_end ); ?>" aria-hidden="true"></span>
								<span><?php echo esc_html( $sitestaffr_end_label ); ?></span>
								<input type="text" maxlength="7" spellcheck="false" autocomplete="off" data-panel-blend-hex="<?php echo esc_attr( $sitestaffr_end ); ?>" aria-describedby="sitestaffr-panel-brand-hex-help" />
							</label>
						<?php endforeach; ?>
					</div>
					<div class="sitestaffr-ws-blend-sample" data-panel-blend-two hidden>
						<span class="sitestaffr-ws-blend-dot" data-panel-blend-paint aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M12 4.25c4.83 0 8.75 3.25 8.75 7.25s-3.92 7.25-8.75 7.25c-1.1 0-2.15-.17-3.12-.48L4 19.75l1.5-3.9C4.25 14.6 3.25 13.13 3.25 11.5c0-4 3.92-7.25 8.75-7.25z"/></svg></span>
						<span class="sitestaffr-ws-blend-talk" data-panel-blend-paint aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><path d="M12 19v3"/></svg><?php esc_html_e( 'Talk', 'sitestaffr' ); ?></span>
						<span class="description"><?php esc_html_e( 'How the button and Talk will look', 'sitestaffr' ); ?></span>
					</div>
					<p class="sitestaffr-ws-blend-ok" data-panel-blend-ok role="status" hidden></p>
					<div class="sitestaffr-ws-blend-warn" data-panel-blend-warn role="status" hidden>
						<p data-panel-blend-warn-text></p>
						<button type="button" class="button" data-panel-blend-fix></button>
					</div>
					<input type="hidden" id="panel_color" data-panel-control="panel_color" value="<?php echo esc_attr( $sitestaffr_panel_color ); ?>" />
					<input type="hidden" data-panel-control="panel_blend" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_blend'] ); ?>" />
					<?php
					// Match my site: what "your site's color" and "Like my site" use (#395). A block theme is read on
					// the server. A classic or page-builder theme is read from the home page by the owner's
					// browser, on request, and used once the owner says it looks right.
					$sitestaffr_site_style   = SiteStaffr_Site_Style::effective();
					// A sample the owner has not confirmed yet (taken before this page loaded): offer it again.
					$sitestaffr_site_pending = SiteStaffr_Site_Style::has_pending()
						? array_intersect_key( SiteStaffr_Site_Style::pending(), array_flip( array( 'color', 'font', 'radius' ) ) )
						: array();
					$sitestaffr_site_parts   = array_filter(
						array(
							'' !== $sitestaffr_site_style['color'] ? sprintf( /* translators: %s: hex color */ __( 'color %s', 'sitestaffr' ), $sitestaffr_site_style['color'] ) : '',
							'' !== $sitestaffr_site_style['font'] ? sprintf( /* translators: %s: font name */ __( 'font %s', 'sitestaffr' ), $sitestaffr_site_style['font'] ) : '',
							null !== $sitestaffr_site_style['radius'] ? sprintf( /* translators: %d: pixels */ __( 'corners %dpx', 'sitestaffr' ), $sitestaffr_site_style['radius'] ) : '',
						)
					);
					?>
					<div class="sitestaffr-ws-panel-match" data-site-style>
						<p class="description" data-site-style-status>
							<?php
							if ( $sitestaffr_site_parts && 'block' === $sitestaffr_site_style['source'] ) {
								echo esc_html( sprintf( /* translators: %s: what was read */ __( 'Read from your theme: %s.', 'sitestaffr' ), implode( ', ', $sitestaffr_site_parts ) ) );
							} elseif ( $sitestaffr_site_parts ) {
								echo esc_html( sprintf( /* translators: %s: what was read */ __( 'Using your site: %s.', 'sitestaffr' ), implode( ', ', $sitestaffr_site_parts ) ) );
							} elseif ( $sitestaffr_site_pending ) {
								$sitestaffr_site_found = array_filter(
									array(
										'' !== $sitestaffr_site_pending['color'] ? $sitestaffr_site_pending['color'] : '',
										'' !== $sitestaffr_site_pending['font'] ? $sitestaffr_site_pending['font'] : '',
										null !== $sitestaffr_site_pending['radius'] ? $sitestaffr_site_pending['radius'] . 'px' : '',
									)
								);
								echo esc_html( sprintf( /* translators: %s: what was read */ __( 'We read your home page earlier: %s. Use it?', 'sitestaffr' ), implode( ', ', $sitestaffr_site_found ) ) );
							} elseif ( wp_is_block_theme() ) {
								esc_html_e( 'Your theme does not set a brand color, so your Brand color is used.', 'sitestaffr' );
							} else {
								esc_html_e( 'Your theme is read from your home page, only when you ask. Until then your Brand color is used.', 'sitestaffr' );
							}
							?>
						</p>
						<?php if ( ! wp_is_block_theme() ) : ?>
							<span class="sitestaffr-ws-panel-match-actions">
								<button type="button" class="button" data-site-style-sample><?php esc_html_e( 'Read my home page', 'sitestaffr' ); ?></button>
								<button type="button" class="button" data-site-style-cancel <?php echo $sitestaffr_site_pending ? '' : 'hidden'; ?>><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
								<button type="button" class="button button-primary" data-site-style-confirm <?php echo $sitestaffr_site_pending ? 'data-site-style-pending="' . esc_attr( wp_json_encode( $sitestaffr_site_pending ) ) . '"' : 'hidden'; ?>><?php esc_html_e( 'Looks right', 'sitestaffr' ); ?></button>
							</span>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<div class="sitestaffr-ws-brand-row">
				<span class="sitestaffr-ws-brand-label" id="sitestaffr-label-panel_font"><?php esc_html_e( 'Font', 'sitestaffr' ); ?></span>
				<div class="sitestaffr-ws-seg" role="group" data-panel-seg="panel_font" aria-labelledby="sitestaffr-label-panel_font">
					<button type="button" data-value="site" aria-pressed="<?php echo 'site' === $sitestaffr_panel_resolved['panel_font'] ? 'true' : 'false'; ?>"><?php echo esc_html( '' !== $sitestaffr_panel_font ? sprintf( /* translators: %s: the theme's font, e.g. DM Sans */ __( 'Like my site (%s)', 'sitestaffr' ), $sitestaffr_panel_font ) : __( 'Like my site', 'sitestaffr' ) ); ?></button>
					<?php if ( isset( $sitestaffr_panel_fonts['text'] ) ) : ?>
						<button type="button" data-value="text" aria-pressed="<?php echo 'text' === $sitestaffr_panel_resolved['panel_font'] ? 'true' : 'false'; ?>"><?php echo esc_html( sprintf( /* translators: %s: the site's body text font, e.g. DM Sans */ __( 'My site\'s text (%s)', 'sitestaffr' ), $sitestaffr_panel_fonts['text'][0] ) ); ?></button>
					<?php endif; ?>
					<button type="button" data-value="clean" aria-pressed="<?php echo 'clean' === $sitestaffr_panel_resolved['panel_font'] ? 'true' : 'false'; ?>"><?php esc_html_e( 'Clean', 'sitestaffr' ); ?></button>
				</div>
				<input type="hidden" data-panel-control="panel_font" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_font'] ); ?>" />
			</div>
		</div>
		<div class="sitestaffr-modal-footer">
			<span class="sitestaffr-ws-brand-note"><?php esc_html_e( 'Live when you publish. Also updates Settings → Brand.', 'sitestaffr' ); ?></span>
			<button type="button" class="button" data-panel-brand-cancel><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary" data-panel-brand-done><?php esc_html_e( 'Done', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>

<div class="sitestaffr-modal-overlay sitestaffr-ws-panel-window" data-panel-switch-modal style="display:none;" aria-hidden="true" hidden>
	<div class="sitestaffr-modal sitestaffr-modal--panel-switch" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-panel-switch-title">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-panel-switch-title" data-panel-switch-title data-panel-text="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Concierge */ __( 'Switch to %s?', 'sitestaffr' ) ); ?>"></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<p data-panel-switch-lead
				data-panel-text-one="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Workshop */ __( 'Your change to %s will be replaced:', 'sitestaffr' ) ); ?>"
				data-panel-text-many="<?php echo esc_attr( /* translators: 1: how many changes, 2 or more, 2: name of the look, e.g. Workshop */ __( 'Your %1$s changes to %2$s will be replaced:', 'sitestaffr' ) ); ?>"></p>
			<dl class="sitestaffr-ws-panel-switch-list" data-panel-switch-list></dl>
			<p class="description"><?php esc_html_e( 'Your color, logo, font and questions stay.', 'sitestaffr' ); ?></p>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button" data-panel-switch-keep data-panel-text="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Workshop */ __( 'Keep %s', 'sitestaffr' ) ); ?>"></button>
			<button type="button" class="button button-primary" data-panel-switch-go data-panel-text="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Concierge */ __( 'Switch to %s', 'sitestaffr' ) ); ?>"></button>
		</div>
	</div>
</div>

<div class="sitestaffr-modal-overlay sitestaffr-ws-panel-window" data-panel-leave-modal style="display:none;" aria-hidden="true" hidden>
	<div class="sitestaffr-modal sitestaffr-modal--panel-leave" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-panel-leave-title" aria-describedby="sitestaffr-panel-leave-text">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-panel-leave-title"><?php esc_html_e( 'Leave without publishing?', 'sitestaffr' ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<p id="sitestaffr-panel-leave-text" data-panel-leave-text
				data-panel-text="<?php echo esc_attr( /* translators: %s: name of the look visitors see now, e.g. Front Desk */ __( 'Your chat window changes are not live. Visitors still see %s.', 'sitestaffr' ) ); ?>"
				data-panel-text-old="<?php esc_attr_e( 'Your chat window changes are not live. Visitors still see the old chat window.', 'sitestaffr' ); ?>"></p>
			<p class="sitestaffr-ws-panel-leave-error" data-panel-leave-error role="alert" hidden><?php esc_html_e( 'Could not publish. Check your connection and try again.', 'sitestaffr' ); ?></p>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button" data-panel-leave-stay><?php esc_html_e( 'Stay', 'sitestaffr' ); ?></button>
			<button type="button" class="button" data-panel-leave-go><?php esc_html_e( 'Leave anyway', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary" data-panel-leave-publish><?php esc_html_e( 'Publish and leave', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>
