<?php
/**
 * Settings > Spam protection (#466). Always-on protection needs no setup; this card only adds
 * the optional extra check for forms on pages. The secret key is never printed: the field is
 * empty with a "Saved" placeholder, and an empty field on save keeps the stored key.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

$sitestaffr_spam        = SiteStaffr_Spam_Check::admin_view( SiteStaffr_Spam_Check::settings() );
$sitestaffr_spam_status = SiteStaffr_Spam_Check::status_text();
$sitestaffr_spam_nonce  = wp_create_nonce( 'sitestaffr_ajax_nonce' );
// Leads saved without an email because of high volume in the last 24 hours (see the form route).
$sitestaffr_spam_busy = SiteStaffr_Form_Submissions::throttled_recently() > 0;
// Visitors in the last 24 hours whose page could not load the check (#775: kept or refused).
$sitestaffr_spam_failed = SiteStaffr_Spam_Check::check_failure_warning();
$sitestaffr_spam_grace  = SiteStaffr_Spam_Check::in_grace();
$sitestaffr_spam_names  = array(
	'turnstile' => array(
		'label' => __( 'Cloudflare Turnstile', 'sitestaffr' ),
		'help'  => __( 'Free. Most visitors see nothing; a few get a one-click check. Get keys at dash.cloudflare.com under Turnstile.', 'sitestaffr' ),
	),
	'recaptcha' => array(
		'label' => __( 'Google reCAPTCHA v3', 'sitestaffr' ),
		'help'  => __( 'Free. Invisible; a short notice appears under the button. Get v3 keys at google.com/recaptcha/admin.', 'sitestaffr' ),
	),
);
?>
            <section class="sitestaffr-settings-card sitestaffr-settings-card-spam" id="sitestaffr-spam-protection">
                <header class="sitestaffr-settings-card-header">
                    <h2>
                        <span class="dashicons dashicons-shield" aria-hidden="true"></span>
                        <?php esc_html_e( 'Spam protection', 'sitestaffr' ); ?>
                    </h2>
                </header>
                <div class="sitestaffr-settings-card-body">
                    <p class="description"><?php esc_html_e( 'Every form already has a hidden trap field, a minimum fill time and send limits.', 'sitestaffr' ); ?> <?php esc_html_e( 'For forms on your pages you can add one more check.', 'sitestaffr' ); ?></p>

                    <?php if ( $sitestaffr_spam_busy ) : ?>
                        <p class="description sitestaffr-spam-busy" role="status"><?php esc_html_e( 'Your forms got a lot of requests recently, so some leads were saved without an email. Turning on Cloudflare Turnstile or Google reCAPTCHA below stops this.', 'sitestaffr' ); ?></p>
                    <?php endif; ?>
                    <?php if ( 'none' === $sitestaffr_spam['provider'] ) : ?>
                        <p class="description sitestaffr-spam-recommend"><?php esc_html_e( 'We recommend turning on one of the extra checks below. It is free and keeps automated spam out of your forms.', 'sitestaffr' ); ?></p>
                    <?php endif; ?>

                    <?php if ( $sitestaffr_spam_failed ) : ?>
                        <div class="sitestaffr-integration-notice is-warning sitestaffr-spam-failed" role="status" data-outcome="<?php echo esc_attr( $sitestaffr_spam_failed['outcome'] ); ?>">
                            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                            <p><b><?php echo esc_html( $sitestaffr_spam_failed['headline'] ); ?></b> <?php echo esc_html( $sitestaffr_spam_failed['detail'] ); ?></p>
                        </div>
                    <?php endif; ?>

                    <fieldset class="sitestaffr-spam-providers">
                        <legend class="screen-reader-text"><?php esc_html_e( 'Extra check', 'sitestaffr' ); ?></legend>
                        <label><input type="radio" name="sitestaffr_spam_provider" value="none"<?php checked( $sitestaffr_spam['provider'], 'none' ); ?> /> <?php esc_html_e( 'None', 'sitestaffr' ); ?></label>
                        <?php foreach ( $sitestaffr_spam_names as $sitestaffr_name => $sitestaffr_info ) : ?>
                            <label><input type="radio" name="sitestaffr_spam_provider" value="<?php echo esc_attr( $sitestaffr_name ); ?>"<?php checked( $sitestaffr_spam['provider'], $sitestaffr_name ); ?> /> <?php echo esc_html( $sitestaffr_info['label'] ); ?></label>
                        <?php endforeach; ?>
                    </fieldset>

                    <?php foreach ( $sitestaffr_spam_names as $sitestaffr_name => $sitestaffr_info ) : ?>
                        <div class="sitestaffr-spam-keys" data-provider="<?php echo esc_attr( $sitestaffr_name ); ?>"<?php echo $sitestaffr_spam['provider'] === $sitestaffr_name ? '' : ' hidden'; ?>>
                            <p class="description"><?php echo esc_html( $sitestaffr_info['help'] ); ?></p>
                            <p>
                                <label for="sitestaffr-spam-<?php echo esc_attr( $sitestaffr_name ); ?>-site"><?php esc_html_e( 'Site key', 'sitestaffr' ); ?></label><br />
                                <input type="text" class="regular-text code" id="sitestaffr-spam-<?php echo esc_attr( $sitestaffr_name ); ?>-site" autocomplete="off" value="<?php echo esc_attr( $sitestaffr_spam['keys'][ $sitestaffr_name ]['site_key'] ); ?>" />
                            </p>
                            <p class="sitestaffr-spam-keyerror description" id="sitestaffr-spam-<?php echo esc_attr( $sitestaffr_name ); ?>-site-error" role="alert" hidden></p>
                            <p>
                                <label for="sitestaffr-spam-<?php echo esc_attr( $sitestaffr_name ); ?>-secret"><?php esc_html_e( 'Secret key', 'sitestaffr' ); ?></label><br />
                                <input type="password" class="regular-text code" id="sitestaffr-spam-<?php echo esc_attr( $sitestaffr_name ); ?>-secret" autocomplete="new-password" value=""
                                    placeholder="<?php echo $sitestaffr_spam['keys'][ $sitestaffr_name ]['has_secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'sitestaffr' ) : ''; ?>" />
                            </p>
                        </div>
                    <?php endforeach; ?>

                    <p class="sitestaffr-spam-note description"><?php esc_html_e( 'If your key is wrong or the service is down, forms still send, marked Not verified. If a visitor\'s browser can\'t run the check, the form asks them to try again.', 'sitestaffr' ); ?></p>

                    <p class="description sitestaffr-spam-grace" id="sitestaffr-spam-grace"<?php echo $sitestaffr_spam_grace ? '' : ' hidden'; ?>>
                        <?php esc_html_e( 'You changed this check in the last 48 hours. Until those 48 hours pass, a form sent from a page that a cache saved before the change is kept and marked Not verified. If your pages are already showing the new check, you can end this now.', 'sitestaffr' ); ?>
                        <button type="button" class="button-link" id="sitestaffr-spam-grace-end"><?php esc_html_e( 'My pages are refreshed', 'sitestaffr' ); ?></button>
                    </p>

                    <p>
                        <button type="button" class="button button-primary" id="sitestaffr-spam-save"><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
                        <button type="button" class="button" id="sitestaffr-spam-check"<?php echo 'none' === $sitestaffr_spam['provider'] ? ' hidden' : ''; ?>><?php esc_html_e( 'Check keys', 'sitestaffr' ); ?></button>
                        <span class="sitestaffr-inline-status" id="sitestaffr-spam-status" role="status"><?php echo esc_html( $sitestaffr_spam_status ); ?></span>
                    </p>
                </div>
                <script>
                ( function () {
                    var card = document.getElementById( 'sitestaffr-spam-protection' );
                    if ( ! card ) { return; }
                    var nonce = <?php echo wp_json_encode( $sitestaffr_spam_nonce ); ?>;
                    var statusEl = document.getElementById( 'sitestaffr-spam-status' );
                    var checkBtn = document.getElementById( 'sitestaffr-spam-check' );
                    var failed = <?php echo wp_json_encode( __( 'That did not work. Try again.', 'sitestaffr' ) ); ?>;
                    var savedHint = <?php echo wp_json_encode( __( 'Saved. Leave empty to keep it.', 'sitestaffr' ) ); ?>;
                    var badKey = <?php echo wp_json_encode( __( "That key had characters we can't use. Paste it again from your Cloudflare or Google dashboard.", 'sitestaffr' ) ); ?>;
                    var checking = <?php echo wp_json_encode( __( 'Checking with Google...', 'sitestaffr' ) ); ?>;
                    var reloadFirst = <?php echo wp_json_encode( __( 'Reload this page, then use Check keys again.', 'sitestaffr' ) ); ?>;
                    var checkAction = <?php echo wp_json_encode( SiteStaffr_Spam_Check::CHECK_ACTION ); ?>;
                    // Check keys tests what is saved, so it needs the saved provider and site key, not what is typed.
                    var saved = <?php echo wp_json_encode( array( 'provider' => $sitestaffr_spam['provider'], 'recaptcha_site_key' => $sitestaffr_spam['keys']['recaptcha']['site_key'] ) ); ?>;

                    function provider() {
                        var on = card.querySelector( 'input[name="sitestaffr_spam_provider"]:checked' );
                        return on ? on.value : 'none';
                    }
                    function sync() {
                        var p = provider();
                        card.querySelectorAll( '.sitestaffr-spam-keys' ).forEach( function ( box ) {
                            if ( box.getAttribute( 'data-provider' ) === p ) { box.removeAttribute( 'hidden' ); } else { box.setAttribute( 'hidden', 'hidden' ); }
                        } );
                        if ( 'none' === p ) { checkBtn.setAttribute( 'hidden', 'hidden' ); } else { checkBtn.removeAttribute( 'hidden' ); }
                    }
                    function post( action, extra, done ) {
                        var body = new FormData();
                        body.append( 'action', action );
                        body.append( 'nonce', nonce );
                        Object.keys( extra ).forEach( function ( k ) { body.append( k, extra[ k ] ); } );
                        fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
                            .then( function ( r ) { return r.json(); } )
                            .then( done, function () { checkBtn.disabled = false; statusEl.textContent = failed; } );
                    }

                    var graceEl = document.getElementById( 'sitestaffr-spam-grace' );
                    document.getElementById( 'sitestaffr-spam-grace-end' ).addEventListener( 'click', function () {
                        post( 'sitestaffr_end_spam_grace', {}, function ( res ) {
                            if ( ! res || ! res.success ) { statusEl.textContent = ( res && res.data && res.data.message ) || failed; return; }
                            graceEl.setAttribute( 'hidden', 'hidden' );
                            statusEl.textContent = res.data.message;
                        } );
                    } );

                    card.addEventListener( 'change', function ( e ) {
                        if ( 'sitestaffr_spam_provider' === e.target.name ) { sync(); }
                    } );

                    document.getElementById( 'sitestaffr-spam-save' ).addEventListener( 'click', function () {
                        var data = { provider: provider() };
                        [ 'turnstile', 'recaptcha' ].forEach( function ( n ) {
                            data[ n + '_site_key' ] = document.getElementById( 'sitestaffr-spam-' + n + '-site' ).value;
                            data[ n + '_secret_key' ] = document.getElementById( 'sitestaffr-spam-' + n + '-secret' ).value;
                        } );
                        post( 'sitestaffr_save_spam_protection', data, function ( res ) {
                            if ( ! res || ! res.success ) { statusEl.textContent = ( res && res.data && res.data.message ) || failed; return; }
                            [ 'turnstile', 'recaptcha' ].forEach( function ( n ) {
                                var site = document.getElementById( 'sitestaffr-spam-' + n + '-site' );
                                var siteError = document.getElementById( 'sitestaffr-spam-' + n + '-site-error' );
                                var posted = data[ n + '_site_key' ].trim();
                                var kept = res.data.settings.keys[ n ].site_key || '';
                                site.value = kept;
                                if ( '' !== posted && '' === kept ) {
                                    siteError.textContent = badKey;
                                    siteError.removeAttribute( 'hidden' );
                                } else {
                                    siteError.textContent = '';
                                    siteError.setAttribute( 'hidden', 'hidden' );
                                }
                                var secret = document.getElementById( 'sitestaffr-spam-' + n + '-secret' );
                                secret.value = '';
                                secret.placeholder = res.data.settings.keys[ n ].has_secret ? savedHint : '';
                            } );
                            if ( res.data.grace ) { graceEl.removeAttribute( 'hidden' ); } else { graceEl.setAttribute( 'hidden', 'hidden' ); }
                            saved.provider = res.data.settings.provider;
                            saved.recaptcha_site_key = res.data.settings.keys.recaptcha.site_key || '';
                            statusEl.textContent = res.data.status || res.data.message;
                        } );
                    } );

                    // reCAPTCHA gives a secret key no way to be tested without a real token, so on click (never on
                    // page load) load Google's script for the saved site key and ask for one. No token within
                    // 10 seconds, a script that fails to load, or a refused site key all send an empty token.
                    var loadedKey = '';
                    function getToken( siteKey, done ) {
                        var finished = false;
                        function finish( token ) {
                            if ( finished ) { return; }
                            finished = true;
                            clearTimeout( timer );
                            done( 'string' === typeof token ? token : '' );
                        }
                        var timer = setTimeout( finish, 10000 );
                        function run() {
                            try {
                                window.grecaptcha.ready( function () {
                                    window.grecaptcha.execute( siteKey, { action: checkAction } ).then( finish, function () { finish( '' ); } );
                                } );
                            } catch ( err ) { finish( '' ); }
                        }
                        if ( loadedKey === siteKey && window.grecaptcha ) { run(); return; }
                        loadedKey = siteKey;
                        // The same key again after a script that never loaded: replace the dead tag, never stack two.
                        var dead = document.getElementById( 'sitestaffr-spam-recaptcha-script' );
                        if ( dead ) { dead.parentNode.removeChild( dead ); }
                        var script = document.createElement( 'script' );
                        script.id = 'sitestaffr-spam-recaptcha-script';
                        script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent( siteKey );
                        script.async = true;
                        script.onload = function () { if ( window.grecaptcha ) { run(); } else { finish( '' ); } };
                        script.onerror = function () { finish( '' ); };
                        document.head.appendChild( script );
                    }

                    checkBtn.addEventListener( 'click', function () {
                        function send( extra ) {
                            post( 'sitestaffr_check_spam_keys', extra, function ( res ) {
                                checkBtn.disabled = false;
                                statusEl.textContent = ( res && res.data && res.data.message ) || failed;
                            } );
                        }
                        if ( 'recaptcha' !== saved.provider || '' === saved.recaptcha_site_key ) { send( {} ); return; }
                        // Google's script is bound to the site key it was loaded with, and swapping it in place
                        // leaves two copies running. A different key than the one already loaded needs a fresh page.
                        if ( '' !== loadedKey && loadedKey !== saved.recaptcha_site_key ) { statusEl.textContent = reloadFirst; return; }
                        checkBtn.disabled = true;
                        statusEl.textContent = checking;
                        getToken( saved.recaptcha_site_key, function ( token ) { send( { token: token } ); } );
                    } );
                } )();
                </script>
            </section>
