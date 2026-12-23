<?php
/**
 * Global Admin Header Partial
 *
 * The header on every SiteStaffr admin page (plugin #448, approved mockup 2 of the 2026-10-17
 * round): one quiet line with the business and site, a truthful agent status,
 * and Help; tabs for the six SiteStaffr pages; then the page's own title row.
 *
 * Also renders a global low-balance alert banner (between header and
 * page content) when the AI minute balance drops below threshold.
 * Dismissible via user meta — stays hidden until balance is replenished
 * and drops low again.
 *
 * Usage: set $sitestaffr_page_title (and optionally $sitestaffr_page_intro, one sentence) before
 * including this partial; $sitestaffr_page_action_url and $sitestaffr_page_action_label add a button at
 * the right of the title row. A page that renders its own title passes no title. The setup wizard
 * sets $sitestaffr_header_minimal for the logo alone.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      0.14.49
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/partials
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Page title and one-line intro passed by the including view; both optional.
$sitestaffr_page_title = isset( $sitestaffr_page_title ) ? $sitestaffr_page_title : '';
$sitestaffr_page_intro = isset( $sitestaffr_page_intro ) ? $sitestaffr_page_intro : '';
// Optional button at the right of the title row (the Conversations list's export).
$sitestaffr_page_action_url   = isset( $sitestaffr_page_action_url ) ? $sitestaffr_page_action_url : '';
$sitestaffr_page_action_label = isset( $sitestaffr_page_action_label ) ? $sitestaffr_page_action_label : '';
$header_minimal        = ! empty( $sitestaffr_header_minimal );

$header_cache = class_exists( 'SiteStaffr_Billing_State' ) ? SiteStaffr_Billing_State::get_cache() : array();

if ( ! $header_minimal ) {
	$header_settings = get_option( 'sitestaffr_settings', array() );
	$header_business = is_array( $header_settings ) && ! empty( $header_settings['business_name'] ) ? (string) $header_settings['business_name'] : get_bloginfo( 'name' );
	$header_site     = preg_replace( '/^www\./', '', (string) wp_parse_url( sitestaffr_canonical_site_url(), PHP_URL_HOST ) );

	// Every page reads the result of the last billing refresh; the Dashboard forces one before
	// including this, so its header and its Attendance card describe the same request.
	$header_status  = SiteStaffr_Header_Status::resolve( SiteStaffr_Header_Status::signals() );
	$header_targets = array(
		'dashboard' => admin_url( 'admin.php?page=sitestaffr' ),
		'usage'     => admin_url( 'admin.php?page=sitestaffr-usage' ),
		'buy'       => admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' ),
		'widget'    => admin_url( 'admin.php?page=sitestaffr-widget-settings' ),
	);
	$header_status_url = $header_targets[ $header_status['target'] ];
	$header_warn       = 'warn' === $header_status['tone'] ? ' is-warn' : '';
	// Only a state that needs the owner links, to where they fix it, and never from that very screen
	// (#460). A healthy state is plain status on every page, so it never reloads the Dashboard (#605).
	$header_target_pages = array(
		'dashboard' => 'sitestaffr',
		'usage'     => 'sitestaffr-usage',
		'widget'    => 'sitestaffr-widget-settings',
	);
	$header_here         = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, compared to a slug.
	$header_status_link  = 'warn' === $header_status['tone'] && ! ( isset( $header_target_pages[ $header_status['target'] ] ) && $header_target_pages[ $header_status['target'] ] === $header_here && empty( $_GET['view'] ) && empty( $_GET['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
	$header_status_tag   = $header_status_link ? 'a' : 'span';
	$header_status_href  = $header_status_link ? ' href="' . esc_url( $header_status_url ) . '"' : '';
	$header_help_url   = 'https://sitestaffr.com/help/';

	// The same six pages as the WordPress menu, in the same order (2026-08 admin IA ruling).
	$header_tabs = array(
		'sitestaffr'                 => __( 'Dashboard', 'sitestaffr' ),
		'sitestaffr-view-calls'      => __( 'Conversations', 'sitestaffr' ),
		'sitestaffr-my-agent'        => __( 'My AI Agent', 'sitestaffr' ),
		'sitestaffr-usage'           => __( 'Usage & Billing', 'sitestaffr' ),
		'sitestaffr-widget-settings' => __( 'Widget & Button', 'sitestaffr' ),
		'sitestaffr-settings'        => __( 'Settings', 'sitestaffr' ),
	);
	// Read-only routing params, matched against the tab list and allowlists only.
	$header_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab highlight.
	$header_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab highlight.
	$header_act  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab highlight.
	// The Conversations list and a single conversation are also served under page=sitestaffr.
	if ( 'sitestaffr' === $header_page && ( 'view' === $header_act || in_array( $header_view, array( 'all', 'leads', 'waiting', 'followed', 'trash', 'banned' ), true ) ) ) {
		$header_page = 'sitestaffr-view-calls';
	}
	// People waiting, the same number as the Dashboard's "N people are waiting" banner (one
	// person who wrote three times is one person). The Dashboard has already counted them.
	if ( isset( $report_banner['total'] ) ) {
		$header_waiting = (int) $report_banner['total'];
	} elseif ( class_exists( 'SiteStaffr_Admin_View_Query_Service' ) && class_exists( 'SiteStaffr_Dashboard_Report' ) ) {
		$header_waiting_query = new SiteStaffr_Admin_View_Query_Service();
		$header_waiting       = count( SiteStaffr_Dashboard_Report::group_people( $header_waiting_query->get_waiting_rows() ) );
	} else {
		$header_waiting = 0;
	}
}

$header_logo_trim = SITESTAFFR_PLUGIN_URL . 'assets/images/logo-trim.png?v=' . SITESTAFFR_VERSION;
$header_logo_icon = SITESTAFFR_PLUGIN_URL . 'assets/images/logo-icon.png?v=' . SITESTAFFR_VERSION;
$header_icon_help = '<svg class="sitestaffr-gh-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/></svg>';
$header_svg_kses  = array(
	'svg'    => array( 'class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true ),
	'rect'   => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ),
	'path'   => array( 'd' => true ),
	'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ),
);
?>
<header class="sitestaffr-gh<?php echo $header_minimal ? ' is-minimal' : ''; ?>">
	<div class="sitestaffr-gh-line">
		<a class="sitestaffr-gh-logo" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr' ) ); ?>">
			<img class="sitestaffr-gh-logo-full" src="<?php echo esc_url( $header_logo_trim ); ?>" alt="<?php esc_attr_e( 'SiteStaffr', 'sitestaffr' ); ?>" width="107" height="26" />
			<img class="sitestaffr-gh-logo-icon" src="<?php echo esc_url( $header_logo_icon ); ?>" alt="<?php esc_attr_e( 'SiteStaffr', 'sitestaffr' ); ?>" width="31" height="30" />
		</a>
		<?php if ( ! $header_minimal ) : ?>
		<span class="sitestaffr-gh-sep" aria-hidden="true"></span>
		<div class="sitestaffr-gh-biz">
			<b><?php echo esc_html( $header_business ); ?></b>
			<span class="sitestaffr-gh-site"><?php echo esc_html( $header_site ); ?></span>
			<<?php echo esc_html( $header_status_tag ); ?> class="sitestaffr-gh-st<?php echo esc_attr( $header_warn ); ?>"<?php echo $header_status_href; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url. ?> title="<?php echo esc_attr( $header_status['title'] ); ?>"><span class="sitestaffr-gh-dot" aria-hidden="true"></span><?php echo esc_html( $header_status['label'] ); ?></<?php echo esc_html( $header_status_tag ); ?>>
		</div>
		<div class="sitestaffr-gh-right">
			<<?php echo esc_html( $header_status_tag ); ?> class="sitestaffr-gh-status<?php echo esc_attr( $header_warn ); ?><?php echo $header_status_link ? '' : ' is-static'; ?>"<?php echo $header_status_href; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url. ?> title="<?php echo esc_attr( $header_status['title'] ); ?>" data-status="<?php echo esc_attr( $header_status['key'] ); ?>">
				<span class="sitestaffr-gh-dot" aria-hidden="true"></span><?php echo esc_html( $header_status['label'] ); ?> <small><?php echo esc_html( $header_status['detail'] ); ?></small>
			</<?php echo esc_html( $header_status_tag ); ?>>
			<a class="sitestaffr-gh-help" href="<?php echo esc_url( $header_help_url ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( $header_icon_help, $header_svg_kses ); ?><?php esc_html_e( 'Help', 'sitestaffr' ); ?></a>
			<a class="sitestaffr-gh-icon-btn" href="<?php echo esc_url( $header_help_url ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>"><?php echo wp_kses( $header_icon_help, $header_svg_kses ); ?></a>
		</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $header_minimal ) : ?>
	<nav class="sitestaffr-gh-tabs" aria-label="<?php esc_attr_e( 'SiteStaffr pages', 'sitestaffr' ); ?>">
		<?php foreach ( $header_tabs as $header_slug => $header_tab_label ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $header_slug ) ); ?>"<?php echo $header_slug === $header_page ? ' class="is-on" aria-current="page"' : ''; ?>>
				<?php echo esc_html( $header_tab_label ); ?>
				<?php if ( 'sitestaffr-view-calls' === $header_slug && $header_waiting > 0 ) : ?>
					<?php /* translators: %d: number of people waiting for a reply. */ ?>
					<span class="sitestaffr-gh-n" aria-label="<?php echo esc_attr( sprintf( _n( '%d waiting', '%d waiting', $header_waiting, 'sitestaffr' ), $header_waiting ) ); ?>"><?php echo esc_html( number_format_i18n( $header_waiting ) ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php endif; ?>
</header>
<hr class="wp-header-end" style="display:none;">
<?php
// -------------------------------------------------------------------------
// Global Low Balance Alert Banner
// Rendered between header and page content on ALL SiteStaffr admin pages.
// Dismissible per billing cycle via user meta.
// -------------------------------------------------------------------------
$_pe_show_global_alert = false;
$_pe_alert_level       = 'none';
$_pe_alert_dismiss_key = 'none';
$_pe_alert_title       = '';
$_pe_alert_message     = '';
$_pe_alert_button_text = '';
$_pe_total_minutes     = 0;
$_pe_show_upgrade_cta  = false;
$_pe_upgrade_url       = admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' );

// Allow individual pages to suppress the alert (e.g. Dashboard has its own inline CTA).
$_pe_suppress_alert = ! empty( $sitestaffr_suppress_low_balance_alert );

/*
 * A comped account has no balance to run out of. `checkEntitlement()` returns
 * `reason: 'exempt'` before it ever reads the seconds counter, so the number on the record
 * is inert — it can sit at 57 of 600 forever while voice answers every call. Warning that
 * "voice conversations pause if your balance runs out", above a button offering to sell
 * minutes, is then simply untrue, and nothing resets it either: the middleware's refill
 * requires an active Stripe subscription, which an exempt trial does not have.
 *
 * Observed on staging 2026-09-16 and reported as a bug, which it was. Same guard, same
 * reason, as `SiteStaffr_Agent_Health_Alerts::evaluate_state()`.
 */
if ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_exempt( isset( $header_cache ) ? $header_cache : null ) ) {
	$_pe_suppress_alert = true;
}

/*
 * Free plan (plugin #365): the site has no voice minutes to run low on and cannot buy add-ons,
 * so the balance alert and the purchase modal would both be untrue. The Free notice takes the
 * alert's place, with the same markup, the same close button and the same SiteStaffr-screens-only
 * placement.
 */
$_pe_free_notice = null;
if ( class_exists( 'SiteStaffr_Free_Plan' ) && class_exists( 'SiteStaffr_Billing_State' ) ) {
	$_pe_free_notice = SiteStaffr_Free_Plan::notice( isset( $header_cache ) ? $header_cache : SiteStaffr_Billing_State::get_cache() );
}
$_pe_is_free = class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_free_plan( isset( $header_cache ) ? $header_cache : null );

// Allow focused onboarding pages to skip rendering unrelated purchase UI.
$_pe_suppress_buy_modal = ! empty( $sitestaffr_suppress_buy_minutes_modal );
if ( $_pe_is_free ) {
	$_pe_suppress_buy_modal = true;
}

if ( ! $_pe_suppress_alert && ! $_pe_is_free && class_exists( 'SiteStaffr_Usage_Manager' ) && class_exists( 'SiteStaffr_Billing_State' ) ) {
	$_pe_usage   = SiteStaffr_Usage_Manager::get_instance();
	$_pe_balance = $_pe_usage->get_minutes_balance();
	$_pe_total_minutes = (int) $_pe_balance['total'];

	$_pe_bcache  = isset( $header_cache ) ? $header_cache : SiteStaffr_Billing_State::get_cache();
	$_pe_plan    = isset( $_pe_bcache['plan_name'] ) ? sanitize_key( $_pe_bcache['plan_name'] ) : 'starter';
	$_pe_iq      = (int) SiteStaffr_Usage_Manager::plan_quota_minutes( $_pe_plan );
	$_pe_tq      = $_pe_iq + (int) $_pe_balance['purchased'];
	$_pe_pct     = ( $_pe_tq > 0 ) ? ( $_pe_total_minutes / $_pe_tq ) * 100 : 0;

	// Determine alert level. Minutes are voice only, so the alerts say "voice minutes" (they
	// used to say "AI" minutes): text chat never spends them and keeps answering at zero.
	if ( $_pe_pct < 5 || $_pe_total_minutes < 2 ) {
		$_pe_alert_level = 'critical';
		if ( $_pe_total_minutes <= 0 ) {
			// One calm notice (Usage & Billing round 1, mockup 1): it says when voice comes back,
			// and on the Usage page it replaces the second, core-styled notice that said the same.
			$_pe_alert_level       = 'exhausted';
			$_pe_alert_dismiss_key = 'exhausted';
			$_pe_alert_title       = __( 'Voice minutes used up.', 'sitestaffr' );
			$_pe_reset_ts          = ! empty( $_pe_bcache['subscription_current_period_end'] ) ? strtotime( $_pe_bcache['subscription_current_period_end'] ) : false;
			$_pe_alert_message     = ( $_pe_reset_ts && $_pe_reset_ts > time() && 'trial' !== $_pe_plan )
				? sprintf(
					/* translators: %s: the day the plan's voice minutes reset, like "November 1". */
					__( 'Voice is off until you add minutes or they reset %s. Text chat is still answering.', 'sitestaffr' ),
					wp_date( 'F j', $_pe_reset_ts, new DateTimeZone( 'America/New_York' ) )
				)
				: __( 'Voice is off until you add minutes. Text chat is still answering.', 'sitestaffr' );
			$_pe_alert_button_text = __( 'Add voice minutes', 'sitestaffr' );
		} else {
			$_pe_alert_dismiss_key = 'critical';
			$_pe_alert_title = __( 'Almost out of voice minutes', 'sitestaffr' );
			$_pe_alert_message = sprintf(
				// translators: %1$d: remaining minutes, %2$d: total quota, %3$d: percentage remaining.
				__( 'Only %1$d of %2$d voice minutes left (%3$d%%). Voice conversations pause when the balance reaches zero. Text chat keeps answering.', 'sitestaffr' ),
				$_pe_total_minutes, $_pe_tq, round( $_pe_pct )
			);
			$_pe_alert_button_text = __( 'Add voice minutes', 'sitestaffr' );
		}
	} elseif ( $_pe_pct < 15 || $_pe_total_minutes < 5 ) {
		$_pe_alert_level = 'low';
		$_pe_alert_dismiss_key = 'low';
		$_pe_alert_title = __( 'Voice minutes running low', 'sitestaffr' );
		$_pe_alert_message = sprintf(
			// translators: %1$d: remaining minutes, %2$d: total quota, %3$d: percentage remaining.
			__( 'Only %1$d of %2$d voice minutes left (%3$d%%). Voice conversations pause if they run out. Text chat keeps answering.', 'sitestaffr' ),
			$_pe_total_minutes, $_pe_tq, round( $_pe_pct )
		);
		$_pe_alert_button_text = __( 'Add voice minutes', 'sitestaffr' );
	} elseif ( $_pe_pct < 25 || $_pe_total_minutes < 15 ) {
		$_pe_alert_level = 'warning';
		$_pe_alert_dismiss_key = 'warning';
		$_pe_alert_title = __( 'Voice minutes getting low', 'sitestaffr' );
		$_pe_alert_message = sprintf(
			// translators: %1$d: remaining minutes, %2$d: total quota, %3$d: percentage remaining.
			__( 'You have %1$d of %2$d voice minutes left (%3$d%%). Add more to keep voice answering.', 'sitestaffr' ),
			$_pe_total_minutes, $_pe_tq, round( $_pe_pct )
		);
		$_pe_alert_button_text = __( 'Add voice minutes', 'sitestaffr' );
	}

	$_pe_show_upgrade_cta = ( 'critical' === $_pe_alert_level )
		&& in_array( $_pe_plan, array( 'trial', 'starter', 'business' ), true );

	if ( 'none' !== $_pe_alert_level ) {
		$_pe_show_global_alert = true;

		// One-time migration: remove old balance-based dismiss meta if present.
		$_pe_user_id = get_current_user_id();
		if ( '' !== get_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_balance', true ) ) {
			delete_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_balance' );
		}

		// Check timestamp-based dismiss: suppress only for the same alert level.
		// This allows escalation paths (warning -> low -> critical) to re-surface immediately.
		$_pe_dismissed_until = get_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_until', true );
		$_pe_dismissed_level = get_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_level', true );
		if ( '' !== $_pe_dismissed_until && time() < (int) $_pe_dismissed_until ) {
			if ( empty( $_pe_dismissed_level ) ) {
				// Legacy dismiss entries had no level metadata. Clear them so banners render again.
				delete_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_until' );
				delete_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_level' );
			} elseif ( $_pe_dismissed_level === $_pe_alert_dismiss_key ) {
				$_pe_show_global_alert = false;
			}
		}
	}
}

if ( ! $_pe_suppress_alert && null !== $_pe_free_notice ) {
	$_pe_alert_level       = 'warning';
	$_pe_alert_dismiss_key = $_pe_free_notice['level'];
	$_pe_alert_title       = '';
	$_pe_alert_message     = $_pe_free_notice['message'];
	$_pe_show_global_alert = true;

	$_pe_user_id         = get_current_user_id();
	$_pe_dismissed_until = get_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_until', true );
	$_pe_dismissed_level = get_user_meta( $_pe_user_id, 'sitestaffr_alert_dismissed_level', true );
	if ( '' !== $_pe_dismissed_until && time() < (int) $_pe_dismissed_until && $_pe_dismissed_level === $_pe_alert_dismiss_key ) {
		$_pe_show_global_alert = false;
	}
}

if ( $_pe_show_global_alert ) : ?>
<!-- Global Low Balance Alert (between header and content) -->
<div class="sitestaffr-alert sitestaffr-alert-global sitestaffr-alert-<?php echo esc_attr( $_pe_alert_level ); ?>" id="sitestaffr-global-low-balance-alert" data-alert-level="<?php echo esc_attr( $_pe_alert_dismiss_key ); ?>">
	<div class="sitestaffr-alert-content">
		<span class="sitestaffr-alert-icon dashicons dashicons-warning"></span>
		<div class="sitestaffr-alert-text">
			<?php if ( '' !== $_pe_alert_title ) : ?>
				<strong class="sitestaffr-alert-title"><?php echo esc_html( $_pe_alert_title ); ?></strong>
			<?php endif; ?>
			<p class="sitestaffr-alert-message"><?php echo esc_html( $_pe_alert_message ); ?></p>
		</div>
		<div class="sitestaffr-alert-actions">
			<?php if ( null !== $_pe_free_notice ) : ?>
				<a href="<?php echo esc_url( $_pe_free_notice['cta_url'] ); ?>" class="sitestaffr-alert-button"><?php echo esc_html( $_pe_free_notice['cta_label'] ); ?></a>
			<?php else : ?>
				<button type="button" class="sitestaffr-alert-button" data-open-buy-modal>
					<?php echo esc_html( $_pe_alert_button_text ); ?>
				</button>
				<?php if ( $_pe_show_upgrade_cta ) : ?>
					<a href="<?php echo esc_url( $_pe_upgrade_url ); ?>" class="sitestaffr-alert-button sitestaffr-alert-button-secondary">
						<?php esc_html_e( 'Upgrade Plan', 'sitestaffr' ); ?>
					</a>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<button type="button" class="sitestaffr-alert-dismiss" title="<?php esc_attr_e( 'Dismiss', 'sitestaffr' ); ?>" aria-label="<?php esc_attr_e( 'Dismiss alert', 'sitestaffr' ); ?>">
			<span class="dashicons dashicons-no-alt"></span>
		</button>
	</div>
</div>
<!-- Alert dismiss JS enqueued via class-sitestaffr-admin.php (wp_add_inline_script on tooltips) -->
<?php endif; ?>
<?php if ( '' !== $sitestaffr_page_title && ! $header_minimal ) : ?>
<div class="sitestaffr-page-titlerow">
	<div>
		<h1 class="sitestaffr-page-title"><?php echo esc_html( $sitestaffr_page_title ); ?></h1>
		<?php if ( '' !== $sitestaffr_page_intro ) : ?>
			<p class="sitestaffr-page-intro"><?php echo esc_html( $sitestaffr_page_intro ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $sitestaffr_page_action_url && '' !== $sitestaffr_page_action_label ) : ?>
		<a class="button" href="<?php echo esc_url( $sitestaffr_page_action_url ); ?>"><?php echo esc_html( $sitestaffr_page_action_label ); ?></a>
	<?php endif; ?>
</div>
<?php endif; ?>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>

<?php
if ( ! $_pe_suppress_buy_modal && ! defined( 'SITESTAFFR_BUY_MODAL_RENDERED' ) ) {
	define( 'SITESTAFFR_BUY_MODAL_RENDERED', true );
	include SITESTAFFR_PLUGIN_DIR . 'admin/partials/buy-minutes-modal.php';
}
?>
