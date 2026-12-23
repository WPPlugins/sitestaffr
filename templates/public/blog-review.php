<?php
/**
 * Public Blog Review page (no login), outside-WordPress round 1 number 4 (plugin #535).
 *
 * Part of the leads app's page family (lp-*). On a phone the decision comes first and a
 * Publish bar stays at the bottom of the screen; on a computer the decision card sits
 * beside the post. Edit swaps the post for the editor and the decision card for Save.
 * After Publish the page shows the live state instead of the form.
 *
 * Variables set by SiteStaffr_Blog_Review::render_page():
 *
 * @var WP_Post $post, string $post_status, $business_name, $csrf, $permalink, $thumb,
 *      $meta_title, $meta_desc, $body_html, $form_action, $notice, $site_host,
 *      $google, $link_until, $written, $published_when.
 *
 * @package SiteStaffr
 * @since   1.28.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_draft = ( 'draft' === $post_status || 'pending' === $post_status );
$is_live  = ( 'publish' === $post_status );

$sitestaffr_page_title = $is_live ? __( 'Your post is live', 'sitestaffr' ) : __( 'Review your post', 'sitestaffr' );
if ( ! empty( $business_name ) ) {
	$sitestaffr_page_title = $business_name . ' — ' . $sitestaffr_page_title;
}

/**
 * One inline icon from the sprite below.
 *
 * @param string $name Symbol id without the `i-` prefix.
 * @return string
 */
$sitestaffr_icon = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};

$sitestaffr_banners = array(
	'saved' => array( 'ok', __( 'Saved. It is still not on your website until you press Publish.', 'sitestaffr' ) ),
	'csrf'  => array( 'warn', __( 'This page had been open a while, so nothing was changed. Please try again.', 'sitestaffr' ) ),
	'error' => array( 'warn', __( 'Something went wrong and nothing was changed. Please try again.', 'sitestaffr' ) ),
);
$sitestaffr_banner = isset( $sitestaffr_banners[ $notice ] ) ? $sitestaffr_banners[ $notice ] : null;
?><!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( $sitestaffr_page_title ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="sitestaffr-lp<?php echo $is_draft ? ' br-has-bar' : ''; ?>">
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
	<symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
	<symbol id="i-edit" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></symbol>
	<symbol id="i-trash" viewBox="0 0 24 24"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></symbol>
</svg>

<main class="lp-app">
	<header class="lp-head">
		<span class="lp-mark" aria-hidden="true"><?php echo esc_html( SiteStaffr_Leads_Page::initials( '' !== (string) $business_name ? $business_name : 'SiteStaffr' ) ); ?></span>
		<div>
			<b><?php echo esc_html( '' !== (string) $business_name ? $business_name : __( 'Your website', 'sitestaffr' ) ); ?></b>
			<small><?php esc_html_e( 'A new post from your Blog Agent', 'sitestaffr' ); ?></small>
		</div>
	</header>

	<?php if ( $sitestaffr_banner ) : ?>
		<div class="lp-banner br-banner-<?php echo esc_attr( $sitestaffr_banner[0] ); ?>" role="status">
			<?php echo 'ok' === $sitestaffr_banner[0] ? $sitestaffr_icon( 'check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			<p><?php echo esc_html( $sitestaffr_banner[1] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $is_live ) : ?>
		<section class="lp-card br-done">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1><?php esc_html_e( 'It’s live on your website', 'sitestaffr' ); ?></h1>
			<p>
				<?php
				if ( '' !== $published_when ) {
					/* translators: %s: when, e.g. "today at 10:42 AM". */
					echo esc_html( sprintf( __( 'Published %s. Visitors and search engines can find it now.', 'sitestaffr' ), $published_when ) );
				} else {
					esc_html_e( 'Visitors and search engines can find it now.', 'sitestaffr' );
				}
				?>
			</p>
			<div class="br-thumb">
				<?php if ( $thumb ) : ?>
					<img src="<?php echo esc_url( $thumb ); ?>" alt="">
				<?php endif; ?>
				<b><?php echo esc_html( get_the_title( $post ) ); ?></b>
			</div>
			<?php if ( $permalink ) : ?>
				<a class="lp-btn" href="<?php echo esc_url( $permalink ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the post', 'sitestaffr' ); ?><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></a>
			<?php endif; ?>
			<p class="br-small"><?php esc_html_e( 'Need a change later? Edit it in WordPress under Posts.', 'sitestaffr' ); ?></p>
		</section>

	<?php elseif ( 'trash' === $post_status ) : ?>
		<section class="lp-card br-done">
			<span class="lp-big br-big-quiet"><?php echo $sitestaffr_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1><?php esc_html_e( 'This post was discarded', 'sitestaffr' ); ?></h1>
			<p><?php esc_html_e( 'It never went live. It is in the Trash in WordPress, under Posts, if you want it back.', 'sitestaffr' ); ?></p>
			<div class="br-thumb">
				<?php if ( $thumb ) : ?>
					<img src="<?php echo esc_url( $thumb ); ?>" alt="">
				<?php endif; ?>
				<b><?php echo esc_html( get_the_title( $post ) ); ?></b>
			</div>
		</section>

	<?php elseif ( $is_draft ) : ?>
		<div class="br-wrap">
			<!-- The decision. The buttons sit outside the form and bind to it with form="". -->
			<aside class="lp-card br-decide" aria-label="<?php esc_attr_e( 'Your decision', 'sitestaffr' ); ?>">
				<div class="br-mode" data-br-mode="preview">
					<p class="lp-label"><?php esc_html_e( 'Ready for your review', 'sitestaffr' ); ?></p>
					<h2><?php esc_html_e( 'Publish this post?', 'sitestaffr' ); ?></h2>
					<p>
						<?php
						echo esc_html(
							'' !== $site_host
								/* translators: %s: the website's address, e.g. example.com. */
								? sprintf( __( 'It is not on your website yet. It goes live on %s only when you press Publish.', 'sitestaffr' ), $site_host )
								: __( 'It is not on your website yet. It goes live only when you press Publish.', 'sitestaffr' )
						);
						?>
					</p>
					<button type="submit" form="sitestaffr-br-form" class="lp-btn lp-wide" data-action="publish"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Publish now', 'sitestaffr' ); ?></button>
					<button type="button" class="lp-btn lp-ghost" data-br-edit><?php echo $sitestaffr_icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Edit first', 'sitestaffr' ); ?></button>
					<button type="submit" form="sitestaffr-br-form" class="br-link br-discard" data-action="discard"><?php esc_html_e( 'Discard this post', 'sitestaffr' ); ?></button>
				</div>
				<div class="br-mode" data-br-mode="edit" hidden>
					<p class="lp-label"><?php esc_html_e( 'Editing', 'sitestaffr' ); ?></p>
					<h2><?php esc_html_e( 'Make your changes', 'sitestaffr' ); ?></h2>
					<p><?php esc_html_e( 'Save keeps it as a draft. Nothing goes live until you press Publish.', 'sitestaffr' ); ?></p>
					<button type="submit" form="sitestaffr-br-form" class="lp-btn lp-wide" data-action="save"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Save changes', 'sitestaffr' ); ?></button>
					<button type="button" class="lp-btn lp-ghost" data-br-cancel><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
				</div>
				<p class="br-small">
					<?php
					$sitestaffr_small = array();
					if ( '' !== $written ) {
						/* translators: %s: when the post was written, e.g. "today". */
						$sitestaffr_small[] = sprintf( __( 'Written %s.', 'sitestaffr' ), $written );
					}
					$sitestaffr_small[] = __( 'No login needed.', 'sitestaffr' );
					if ( '' !== $link_until ) {
						/* translators: %s: a date, e.g. "November 21". */
						$sitestaffr_small[] = sprintf( __( 'This link works until %s.', 'sitestaffr' ), $link_until );
					}
					echo esc_html( implode( ' ', $sitestaffr_small ) );
					?>
				</p>
			</aside>

			<form method="post" action="<?php echo esc_url( $form_action ); ?>" enctype="multipart/form-data" class="br-form" id="sitestaffr-br-form">
				<input type="hidden" name="csrf" value="<?php echo esc_attr( $csrf ); ?>" />
				<input type="hidden" name="review_action" id="sitestaffr-br-action" value="save" />

				<!-- ============ THE POST, AS IT WILL READ (default) ============ -->
				<article id="sitestaffr-br-preview" class="lp-card br-post">
					<?php if ( $thumb ) : ?>
						<img src="<?php echo esc_url( $thumb ); ?>" alt="" class="br-hero" />
					<?php endif; ?>
					<div class="br-imgtools">
						<span><?php echo esc_html( $thumb ? __( 'Not the right image?', 'sitestaffr' ) : __( 'No featured image yet.', 'sitestaffr' ) ); ?></span>
						<button type="button" class="lp-btn lp-ghost lp-small" data-br-upload><?php echo esc_html( $thumb ? __( 'Upload my own', 'sitestaffr' ) : __( 'Upload an image', 'sitestaffr' ) ); ?></button>
						<small><?php esc_html_e( 'JPG, PNG, GIF or WebP, up to 8 MB', 'sitestaffr' ); ?></small>
					</div>
					<h1 class="br-title"><?php echo esc_html( get_the_title( $post ) ); ?></h1>
					<div class="br-body sitestaffr-blog-content"><?php echo wp_kses_post( $body_html ); ?></div>

					<div class="br-google">
						<p class="lp-label"><?php esc_html_e( 'How it can look in Google', 'sitestaffr' ); ?></p>
						<?php if ( '' !== $site_host ) : ?>
							<p class="br-g-url"><?php echo esc_html( $site_host ); ?></p>
						<?php endif; ?>
						<p class="br-g-title"><?php echo esc_html( $google['title'] ); ?></p>
						<?php if ( '' !== $google['desc'] ) : ?>
							<p class="br-g-desc"><?php echo esc_html( $google['desc'] ); ?></p>
						<?php endif; ?>
						<p class="br-g-edit"><?php esc_html_e( 'Change these two lines with Edit first.', 'sitestaffr' ); ?></p>
					</div>
				</article>

				<!-- ============ EDIT MODE (hidden until Edit first) ============ -->
				<div id="sitestaffr-br-edit" class="lp-card br-post br-edit" hidden>
					<label class="br-label" for="sitestaffr-br-title"><?php esc_html_e( 'Title', 'sitestaffr' ); ?></label>
					<input type="text" id="sitestaffr-br-title" name="post_title" class="br-input br-input-title" value="<?php echo esc_attr( get_the_title( $post ) ); ?>" />

					<label class="br-label" for="sitestaffr-br-file"><?php esc_html_e( 'Featured image', 'sitestaffr' ); ?></label>
					<img src="<?php echo $thumb ? esc_url( $thumb ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" alt="" class="br-edit-thumb" id="sitestaffr-br-thumb"<?php echo $thumb ? '' : ' hidden'; ?> />
					<input type="file" name="featured_image" id="sitestaffr-br-file" accept="image/jpeg,image/png,image/gif,image/webp" class="br-file" />
					<p class="br-hint"><?php esc_html_e( 'Upload a JPG, PNG, GIF, or WebP (max 8 MB) to replace the featured image.', 'sitestaffr' ); ?></p>

					<label class="br-label" for="sitestaffr-br-body-textarea"><?php esc_html_e( 'Body', 'sitestaffr' ); ?></label>
					<textarea id="sitestaffr-br-body-textarea" name="body_html" class="br-textarea-body sitestaffr-blog-content"><?php echo esc_textarea( $body_html ); ?></textarea>

					<label class="br-label" for="sitestaffr-br-meta-title"><?php esc_html_e( 'Title in Google', 'sitestaffr' ); ?></label>
					<input type="text" id="sitestaffr-br-meta-title" name="meta_title" class="br-input" value="<?php echo esc_attr( $meta_title ); ?>" />

					<label class="br-label" for="sitestaffr-br-meta"><?php esc_html_e( 'Description in Google', 'sitestaffr' ); ?></label>
					<textarea id="sitestaffr-br-meta" name="meta_description" class="br-input" rows="3"><?php echo esc_textarea( (string) $meta_desc ); ?></textarea>
				</div>
			</form>
		</div>

		<!-- Phones: the decision stays reachable at the bottom of the screen. -->
		<div class="br-bar">
			<div class="br-mode" data-br-mode="preview">
				<button type="submit" form="sitestaffr-br-form" class="lp-btn" data-action="publish"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Publish now', 'sitestaffr' ); ?></button>
				<button type="button" class="lp-btn lp-ghost" data-br-edit><?php esc_html_e( 'Edit first', 'sitestaffr' ); ?></button>
			</div>
			<div class="br-mode" data-br-mode="edit" hidden>
				<button type="submit" form="sitestaffr-br-form" class="lp-btn" data-action="save"><?php esc_html_e( 'Save changes', 'sitestaffr' ); ?></button>
				<button type="button" class="lp-btn lp-ghost" data-br-cancel><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			</div>
		</div>

		<script>
		( function () {
			var form = document.getElementById( 'sitestaffr-br-form' );
			var preview = document.getElementById( 'sitestaffr-br-preview' );
			var edit = document.getElementById( 'sitestaffr-br-edit' );
			var textarea = document.getElementById( 'sitestaffr-br-body-textarea' );
			var actionField = document.getElementById( 'sitestaffr-br-action' );
			var fileInput = document.getElementById( 'sitestaffr-br-file' );
			var thumbImg = document.getElementById( 'sitestaffr-br-thumb' );
			var confirmDiscard = <?php echo wp_json_encode( __( 'Discard this post? It will be moved to Trash.', 'sitestaffr' ) ); ?>;
			var editorId = 'sitestaffr-br-body-textarea';
			var editorReady = false;

			// Initialize WordPress's bundled TinyMCE on first Edit. Done lazily (and
			// only after the edit panel is visible) so the editor mounts into a sized
			// container. If wp.editor is unavailable on this logged-out front-end page,
			// the plain <textarea> stays usable as a graceful fallback.
			function initEditor() {
				if ( editorReady ) { return; }
				editorReady = true;
				if ( window.wp && wp.editor && typeof wp.editor.initialize === 'function' ) {
					wp.editor.initialize( editorId, {
						tinymce: {
							toolbar1: 'formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo',
							block_formats: 'Paragraph=p;Heading 2=h2;Heading 3=h3',
							menubar: false,
							height: 480,
							// Keep the status bar so the editor gets a drag-to-resize grip in
							// its bottom-right corner (like the meta-description textarea).
							statusbar: true,
							resize: true,
							branding: false,
							content_style: 'body{font-family:"DM Sans",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:17px;line-height:1.7;color:#1D2327;} h2{color:#00838F;font-weight:700;} h3{color:#004D40;font-weight:700;} a{color:#00838F;} blockquote{background:#E0F7FA;padding:10px 18px;margin:1.2em 0;color:#004D40;border-radius:8px;}'
						},
						quicktags: { buttons: 'strong,em,link,ul,ol,li,blockquote,close' },
						mediaButtons: false
					} );
				}
			}

			// Both the decision card and the phone bar carry a preview and an edit group.
			function showEdit( on ) {
				edit.hidden = ! on;
				preview.hidden = on;
				document.querySelectorAll( '[data-br-mode]' ).forEach( function ( el ) {
					el.hidden = ( 'edit' === el.getAttribute( 'data-br-mode' ) ) !== on;
				} );
				if ( on ) {
					initEditor();
					edit.scrollIntoView( { block: 'start' } );
				}
			}
			document.querySelectorAll( '[data-br-edit]' ).forEach( function ( b ) {
				b.addEventListener( 'click', function () { showEdit( true ); } );
			} );
			document.querySelectorAll( '[data-br-cancel]' ).forEach( function ( b ) {
				b.addEventListener( 'click', function () { showEdit( false ); } );
			} );

			// Every submit button binds to the form with form="", so query the document.
			function prepare( act ) {
				actionField.value = act;
				if ( edit.hidden ) {
					// Submitted from the read-only preview: leave the body untouched
					// (a disabled field is not posted, so handle_write keeps the content).
					textarea.disabled = true;
				} else {
					// Flush TinyMCE's content back into the textarea before submit.
					if ( window.tinymce ) { window.tinymce.triggerSave(); }
					textarea.disabled = false;
				}
			}
			document.querySelectorAll( 'button[type=submit][form="sitestaffr-br-form"]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function ( e ) {
					var act = btn.getAttribute( 'data-action' );
					if ( 'discard' === act && ! window.confirm( confirmDiscard ) ) {
						e.preventDefault();
						return;
					}
					prepare( act );
				} );
			} );

			// Upload my own: from the post, pick a file and save it straight away (the post
			// stays a draft). In edit mode the pick only previews until Save.
			document.querySelectorAll( '[data-br-upload]' ).forEach( function ( b ) {
				b.addEventListener( 'click', function () { fileInput.click(); } );
			} );
			fileInput.addEventListener( 'change', function () {
				var file = fileInput.files && fileInput.files[0];
				if ( ! file ) { return; }
				if ( edit.hidden ) {
					prepare( 'save' );
					form.submit();
					return;
				}
				if ( thumbImg && window.FileReader ) {
					var reader = new FileReader();
					reader.onload = function ( e ) {
						thumbImg.src = e.target.result;
						thumbImg.hidden = false;
					};
					reader.readAsDataURL( file );
				}
			} );
		} )();
		</script>
	<?php endif; ?>

	<p class="lp-foot"><?php esc_html_e( 'Private to your team', 'sitestaffr' ); ?> · <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png' ); ?>" alt="SiteStaffr"></p>
</main>
<?php wp_footer(); ?>
</body>
</html>
