<?php
/**
 * Call detail view.
 *
 * One conversation: who it was, the recap, the transcript, and what you can do next.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Check user capability
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
}

// Verify nonce for call detail navigation.
if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sitestaffr_view_call' ) ) {
	wp_die( esc_html__( 'This link has expired. Please navigate from the conversation list.', 'sitestaffr' ) );
}

if ( ! isset( $sitestaffr_admin_view_query_service ) || ! ( $sitestaffr_admin_view_query_service instanceof SiteStaffr_Admin_View_Query_Service ) ) {
	$sitestaffr_admin_view_query_service = new SiteStaffr_Admin_View_Query_Service();
}

// Shared recap formatter (also used by public transcript viewer).
require_once SITESTAFFR_PLUGIN_DIR . 'includes/sitestaffr-format-recap.php';

// Get and validate call_id (nonce verified above).
$call_id = isset( $_GET['call_id'] ) ? absint( wp_unslash( $_GET['call_id'] ) ) : 0;

if ( ! $call_id ) {
	echo '<div class="wrap sitestaffr-wrap">';
	echo '<h1>' . esc_html__( 'Conversation Details', 'sitestaffr' ) . '</h1>';
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Invalid conversation ID.', 'sitestaffr' ) . '</p></div>';
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=sitestaffr' ) ) . '" class="button button-primary">' . esc_html__( 'Back to Conversations', 'sitestaffr' ) . '</a></p>';
	echo '</div>';
	return;
}

// Load call data
$call = SiteStaffr_Call_Manager::get_call_by_id( $call_id );

if ( ! $call ) {
	echo '<div class="wrap sitestaffr-wrap">';
	echo '<h1>' . esc_html__( 'Conversation Details', 'sitestaffr' ) . '</h1>';
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Conversation not found.', 'sitestaffr' ) . '</p></div>';
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=sitestaffr' ) ) . '" class="button button-primary">' . esc_html__( 'Back to Conversations', 'sitestaffr' ) . '</a></p>';
	echo '</div>';
	return;
}

// Block access to trashed conversations — redirect to list with message
if ( ! empty( $call->deleted_at ) ) {
	wp_safe_redirect( add_query_arg( 'message', 'trashed', wp_nonce_url( admin_url( 'admin.php?page=sitestaffr&view=trash' ), 'sitestaffr_view' ) ) );
	exit;
}

// Mark call as read when detail page is viewed
if ( ! $call->is_read ) {
	SiteStaffr_Call_Manager::mark_as_read( array( $call_id ) );
	$call->is_read = 1;
}

// Load transcript data
$transcripts = $sitestaffr_admin_view_query_service->get_call_transcripts( $call_id );

// Detect if this call used fallback voicemail mode
$is_fallback_voicemail = false;
if ( ! empty( $transcripts ) ) {
	foreach ( $transcripts as $transcript ) {
		if ( $transcript->speaker === 'assistant' && stripos( $transcript->message_text, 'technical difficulties' ) !== false ) {
			$is_fallback_voicemail = true;
			break;
		}
	}
}

$visitor_ip = isset( $call->visitor_ip ) ? sanitize_text_field( $call->visitor_ip ) : '';
$can_ban_ip = ! empty( $visitor_ip ) && filter_var( $visitor_ip, FILTER_VALIDATE_IP );
$is_ip_banned = false;
if ( $can_ban_ip && class_exists( 'SiteStaffr_Ban_Manager' ) ) {
	$is_ip_banned = SiteStaffr_Ban_Manager::is_banned( 'ip', $visitor_ip );
}

// The device this conversation came from. When it has one, banning bans the device for good and
// the IP for 24 hours (#647), so the device alone says whether the visitor is banned; older
// conversations have none and keep the IP-only ban.
$visitor_id = isset( $call->visitor_id ) ? (string) $call->visitor_id : '';
if ( class_exists( 'SiteStaffr_Ban_Manager' ) && ! SiteStaffr_Ban_Manager::is_valid_visitor_id( $visitor_id ) ) {
	$visitor_id = '';
}
$can_ban_device = '' !== $visitor_id;
// The phone and email a ban also covers, so the question names them before the owner says yes.
$ban_contacts = implode( ', ', array_filter( array( isset( $call->lead_phone ) ? trim( (string) $call->lead_phone ) : '', isset( $call->lead_email ) ? trim( (string) $call->lead_email ) : '' ) ) );
$is_device_banned = $can_ban_device && SiteStaffr_Ban_Manager::is_banned( 'visitor', $visitor_id );

// When it happened, in Eastern Time (America/New_York).
$eastern_tz = new DateTimeZone( 'America/New_York' );
$detail_ts  = 0;
if ( $call->started_at && $call->started_at > 0 ) {
	// started_at is BIGINT (Unix timestamp in milliseconds for WebRTC, seconds for phone)
	$detail_ts = $call->started_at;
	if ( $detail_ts > 9999999999 ) {
		$detail_ts = floor( $detail_ts / 1000 );
	}
} elseif ( $call->created_at ) {
	$detail_ts = ( new DateTime( $call->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
}
$when_text = $detail_ts > 0 ? SiteStaffr_Call_Manager::format_when_et( $detail_ts ) . ' ET' : '';

// Channel label — shared taxonomy (same vocabulary as the old list's Channel column).
$service_type  = isset( $call->service_type ) ? (string) $call->service_type : '';
$channel_label = SiteStaffr_Call_Manager::get_channel_label( $service_type );
if ( '' === $channel_label ) {
	$channel_label = __( 'Voice · Widget', 'sitestaffr' ); // Legacy rows predate service_type detail.
}
$is_text_chat = 'text' === SiteStaffr_Call_Manager::get_channel_mode( $service_type );

// How long it lasted ("2 min 20 s"); a chat still going has no duration yet.
$duration_secs = SiteStaffr_Conversation_Thread::seconds( $call );
$duration_text = '';
if ( $duration_secs >= 60 ) {
	$duration_text = ( $duration_secs % 60 )
		/* translators: 1: minutes, 2: seconds. */
		? sprintf( __( '%1$d min %2$d s', 'sitestaffr' ), intdiv( $duration_secs, 60 ), $duration_secs % 60 )
		/* translators: %d: minutes. */
		: sprintf( __( '%d min', 'sitestaffr' ), intdiv( $duration_secs, 60 ) );
} elseif ( $duration_secs > 0 ) {
	/* translators: %d: seconds. */
	$duration_text = sprintf( __( '%d s', 'sitestaffr' ), $duration_secs );
} elseif ( 'in-progress' === ( isset( $call->call_status ) ? $call->call_status : '' ) ) {
	$duration_text = __( 'In progress', 'sitestaffr' );
}
// A form lead shows its answers in place of the recap and an empty transcript (#702). A form row
// saved before the answers were stored keeps the recap page.
$is_form      = SiteStaffr_Call_Manager::is_form( $service_type );
$form_answers = $is_form ? SiteStaffr_Form_Submissions::display_answers( $call ) : array();
$form_view    = $is_form && ! empty( $form_answers );
$form_company = $is_form ? SiteStaffr_Form_Submissions::company( $call ) : '';

$placement_text = '';
if ( 'phone' !== $service_type && ! $is_form ) {
	$placement_text = false !== strpos( $service_type, 'button' ) ? __( 'Button', 'sitestaffr' ) : __( 'Widget', 'sitestaffr' );
}

// Who they are (structured fields are the source of truth).
$lead_fields = array(
	'name'  => isset( $call->lead_name ) ? trim( (string) $call->lead_name ) : '',
	'phone' => isset( $call->lead_phone ) ? trim( (string) $call->lead_phone ) : '',
	'email' => isset( $call->lead_email ) ? trim( (string) $call->lead_email ) : '',
);
$lead_tel = preg_replace( '/[^0-9+]/', '', $lead_fields['phone'] );
$declined_notes = SiteStaffr_Contact_Details::declined_lines( isset( $call->declined_fields ) ? $call->declined_fields : '', $lead_fields['phone'], $lead_fields['email'] );

// Waiting: a way to reach them, and nobody has followed up (the same rule as the Waiting filter).
// The chip is always there for such a conversation and hidden once it is followed up, so Undo can bring it back.
$has_contact           = SiteStaffr_Call_Manager::row_has_contact( $call );
$sitestaffr_is_handled = SiteStaffr_Leads::is_handled( $call );
$can_wait              = $has_contact && empty( $call->is_test_call );

// Conversation source page (blank for rows saved before the field existed).
$source_page_url   = isset( $call->source_page_url ) ? trim( (string) $call->source_page_url ) : '';
$source_page_title = isset( $call->source_page_title ) ? trim( (string) $call->source_page_title ) : '';
$source_page_name  = SiteStaffr_Call_Manager::source_page_name(
	$source_page_url,
	$source_page_title,
	array( get_bloginfo( 'name' ), SiteStaffr_Call_Manager::agent_speaker_label() ),
	home_url( '/' )
);

// Salesforce: the mark once the lead is synced, and the retry for one that is not (or needs a refresh).
$sf_sync      = isset( $call->salesforce_sync ) ? sanitize_key( $call->salesforce_sync ) : '';
$sf_can_retry = class_exists( 'SiteStaffr_Salesforce' ) && SiteStaffr_Salesforce::can_repush( $call );
$sf_problem   = class_exists( 'SiteStaffr_Salesforce' ) ? SiteStaffr_Salesforce::sync_problem_text( $call ) : '';
// A refusal carries a sentence, too long for a chip: it gets its own line under the name.
$sf_refusal   = ( 'failed' === $sf_sync && ! empty( $call->salesforce_error ) ) ? $sf_problem : '';
$sf_retry_url = wp_nonce_url(
	add_query_arg(
		array(
			'page'    => 'sitestaffr',
			'view'    => 'all',
			'action'  => 'sf_retry_single',
			'call_id' => $call_id,
		),
		admin_url( 'admin.php' )
	),
	'sitestaffr_sf_retry_' . $call_id
);

// Prev/next navigation, scoped to the view you came from (ctx=leads keeps the walk inside
// qualified leads, waiting inside Waiting, followed inside Followed up). Read-only routing param.
$detail_ctx = isset( $_GET['ctx'] ) ? sanitize_key( wp_unslash( $_GET['ctx'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation scope; page nonce verified above.
$detail_ctx = in_array( $detail_ctx, array( 'leads', 'waiting', 'followed' ), true ) ? $detail_ctx : 'all';
$prev_call_id = $sitestaffr_admin_view_query_service->get_adjacent_call_id( $call, 'prev', 'leads' === $detail_ctx, 'waiting' === $detail_ctx, 'followed' === $detail_ctx );
$next_call_id = $sitestaffr_admin_view_query_service->get_adjacent_call_id( $call, 'next', 'leads' === $detail_ctx, 'waiting' === $detail_ctx, 'followed' === $detail_ctx );

/**
 * Build a nonce-carrying detail URL preserving the navigation scope.
 *
 * @param int    $target_id Conversation id.
 * @param string $ctx       Navigation scope (all|leads|waiting|followed).
 * @return string
 */
function sitestaffr_call_detail_url( $target_id, $ctx ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'page'    => 'sitestaffr',
				'action'  => 'view',
				'call_id' => $target_id,
				'ctx'     => $ctx,
			),
			admin_url( 'admin.php' )
		),
		'sitestaffr_view_call'
	);
}

$detail_back_url = wp_nonce_url( admin_url( 'admin.php?page=sitestaffr&view=' . $detail_ctx ), 'sitestaffr_view' );

// The same person's other conversations (same email, or the same phone digits).
$other_conversations = $sitestaffr_admin_view_query_service->get_other_conversations( $call );

// The tokenized transcript view IS the branded record: Print / Download prints that page
// (rendered offscreen), and Copy share link hands the same page to someone without a WordPress login.
$transcript_share_url = class_exists( 'SiteStaffr_Magic_Link' ) ? SiteStaffr_Magic_Link::generate_transcript_url( $call_id, 14 * DAY_IN_SECONDS ) : '';

?>

<div class="wrap sitestaffr-wrap sitestaffr-call-detail">
	<?php
	$sitestaffr_page_title = '';
	include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
	?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Conversation Details', 'sitestaffr' ); ?></h1>
	<div id="sitestaffr-call-detail-notice-anchor"></div>

	<!-- Back to the list, and the next and previous conversation within it -->
	<div class="sitestaffr-detail-nav">
		<a href="<?php echo esc_url( $detail_back_url ); ?>" class="sitestaffr-back-link">
			<span class="dashicons dashicons-arrow-left-alt" aria-hidden="true"></span><?php esc_html_e( 'Every conversation', 'sitestaffr' ); ?>
		</a>
		<span class="sitestaffr-detail-nav-arrows">
			<?php if ( $next_call_id ) : ?>
				<a class="sitestaffr-nav-btn" href="<?php echo esc_url( sitestaffr_call_detail_url( $next_call_id, $detail_ctx ) ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'Newer', 'sitestaffr' ); ?></a>
			<?php else : ?>
				<span class="sitestaffr-nav-btn is-disabled" aria-disabled="true"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'Newer', 'sitestaffr' ); ?></span>
			<?php endif; ?>
			<?php if ( $prev_call_id ) : ?>
				<a class="sitestaffr-nav-btn" href="<?php echo esc_url( sitestaffr_call_detail_url( $prev_call_id, $detail_ctx ) ); ?>"><?php esc_html_e( 'Older', 'sitestaffr' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
			<?php else : ?>
				<span class="sitestaffr-nav-btn is-disabled" aria-disabled="true"><?php esc_html_e( 'Older', 'sitestaffr' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></span>
			<?php endif; ?>
		</span>
	</div>

	<div class="sitestaffr-detail">
		<!-- The person and the recap, side by side: who to follow up with, and what to say. A form lead
		     has no transcript, so this card takes its place beside the actions. -->
		<?php ob_start(); ?>
		<section class="sitestaffr-conv-card sitestaffr-sumcard">
			<div class="sitestaffr-person-card">
				<?php $can_copy_person = '' !== $lead_fields['name'] || '' !== $lead_fields['phone'] || '' !== $lead_fields['email']; ?>
				<div class="sitestaffr-pp<?php echo $can_copy_person ? ' has-copy' : ''; ?>">
					<?php if ( $can_copy_person ) : ?>
						<button type="button" class="sitestaffr-icon-copy sitestaffr-copy-person-btn" title="<?php esc_attr_e( 'Copy contact info', 'sitestaffr' ); ?>" aria-label="<?php esc_attr_e( 'Copy contact info', 'sitestaffr' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
					<?php endif; ?>
					<div class="sitestaffr-pp-top">
						<h2 class="sitestaffr-pp-name<?php echo '' === $lead_fields['name'] ? ' is-unnamed' : ''; ?>"><?php echo '' !== $lead_fields['name'] ? esc_html( $lead_fields['name'] ) : esc_html__( 'Visitor', 'sitestaffr' ); ?></h2>
						<?php if ( $can_wait ) : ?>
							<span class="sitestaffr-chip is-warn sitestaffr-detail-waiting"<?php echo $sitestaffr_is_handled ? ' hidden' : ''; ?>>
								<?php
								echo esc_html( sprintf(
									/* translators: %s: when the visitor reached out, e.g. "yesterday 12:15 PM". */
									__( 'Waiting since %s', 'sitestaffr' ),
									SiteStaffr_Call_Manager::format_when_et( $detail_ts, true )
								) );
								?>
							</span>
						<?php endif; ?>
						<?php if ( 'synced' === $sf_sync ) : ?>
							<span class="sitestaffr-sf-pill"><img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/salesforce-logo.svg?v=' . SITESTAFFR_VERSION ); ?>" alt="" width="16" height="11" /><?php esc_html_e( 'In Salesforce', 'sitestaffr' ); ?></span>
						<?php elseif ( 'queued' === $sf_sync || 'held' === $sf_sync || ( 'failed' === $sf_sync && '' === $sf_refusal ) ) : ?>
							<span class="sitestaffr-chip is-warn"><?php echo esc_html( $sf_problem ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( '' !== $form_company ) : ?>
						<p class="sitestaffr-pp-org"><span class="dashicons dashicons-building" aria-hidden="true"></span><?php echo esc_html( $form_company ); ?></p>
					<?php endif; ?>

					<?php if ( '' !== $sf_refusal ) : ?>
						<p class="sitestaffr-sf-refusal"><?php echo esc_html( $sf_problem ); ?></p>
					<?php endif; ?>

					<?php if ( '' !== $lead_fields['phone'] || '' !== $lead_fields['email'] ) : ?>
						<div class="sitestaffr-pp-reach">
							<?php if ( '' !== $lead_fields['phone'] ) : ?>
								<?php if ( '' !== $lead_tel ) : ?>
									<a class="button sitestaffr-pp-reach-btn" href="<?php echo esc_url( 'tel:' . $lead_tel, array( 'tel' ) ); ?>"><span class="dashicons dashicons-phone" aria-hidden="true"></span><span class="sitestaffr-pp-reach-label"><?php echo esc_html( $lead_fields['phone'] ); ?></span></a>
								<?php else : ?>
									<span class="sitestaffr-pp-reach-text"><span class="dashicons dashicons-phone" aria-hidden="true"></span><span class="sitestaffr-pp-reach-label"><?php echo esc_html( $lead_fields['phone'] ); ?></span></span>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( '' !== $lead_fields['email'] ) : ?>
								<?php if ( '' !== SiteStaffr_Leads::mailto_email( $lead_fields['email'] ) ) : ?>
									<a class="button sitestaffr-pp-reach-btn" href="<?php echo esc_url( 'mailto:' . $lead_fields['email'], array( 'mailto' ) ); ?>"><span class="dashicons dashicons-email" aria-hidden="true"></span><span class="sitestaffr-pp-reach-label"><?php echo esc_html( $lead_fields['email'] ); ?></span></a>
								<?php else : ?>
									<span class="sitestaffr-pp-reach-text"><span class="dashicons dashicons-email" aria-hidden="true"></span><span class="sitestaffr-pp-reach-label"><?php echo esc_html( $lead_fields['email'] ); ?></span></span>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					<?php else : ?>
						<p class="sitestaffr-empty-value"><?php esc_html_e( 'No contact captured in this conversation.', 'sitestaffr' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $declined_notes as $declined_note ) : ?>
						<p class="sitestaffr-empty-value"><?php echo esc_html( $declined_note ); ?></p>
					<?php endforeach; ?>

					<?php
					// What they were interested in is not repeated here (#634): the recap says it. It still
					// feeds the list topic, the leads app, the CSV, search and Salesforce.
					if ( $other_conversations['count'] > 0 ) {
						$other_latest = $other_conversations['latest'];
						if ( 1 === $other_conversations['count'] ) {
							$other_when  = SiteStaffr_Call_Manager::format_when_et( ( new DateTime( $other_latest->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp(), true, false );
							$other_modes = array(
								'form'  => __( 'form', 'sitestaffr' ),
								'text'  => __( 'text', 'sitestaffr' ),
								'voice' => __( 'voice', 'sitestaffr' ),
							);
							$other_mode  = $other_modes[ SiteStaffr_Call_Manager::get_channel_mode( (string) $other_latest->service_type ) ];
							/* translators: 1: the day, e.g. "yesterday". 2: "voice", "text" or "form". */
							$other_label = sprintf( __( 'Their other conversation (%1$s, %2$s)', 'sitestaffr' ), $other_when, $other_mode );
						} else {
							/* translators: %d: how many other conversations. */
							$other_label = sprintf( __( 'Their %d other conversations', 'sitestaffr' ), $other_conversations['count'] );
						}
						// One other: open it. Several: the list of everything with this person, because the
						// newest one alone looked like this page reloading (#631).
						$other_url       = 1 === $other_conversations['count']
							? sitestaffr_call_detail_url( (int) $other_latest->id, 'all' )
							: wp_nonce_url( add_query_arg( array( 'view' => 'all', 'person' => $call_id ), admin_url( 'admin.php?page=sitestaffr' ) ), 'sitestaffr_view' );
						?>
						<a class="sitestaffr-pp-other" href="<?php echo esc_url( $other_url ); ?>"><span class="dashicons dashicons-backup" aria-hidden="true"></span><?php echo esc_html( $other_label ); ?></a>
						<?php
					}
					?>

					<?php if ( $sf_can_retry ) : ?>
						<a class="sitestaffr-conv-sublink" href="<?php echo esc_url( $sf_retry_url ); ?>"><?php echo 'synced' === $sf_sync ? esc_html__( 'Re-sync to Salesforce', 'sitestaffr' ) : esc_html__( 'Retry Salesforce', 'sitestaffr' ); ?></a>
					<?php endif; ?>

					<?php if ( $has_contact || $sitestaffr_is_handled ) : ?>
						<button type="button" class="button button-primary sitestaffr-detail-followed-up sitestaffr-pp-btn<?php echo $sitestaffr_is_handled ? ' is-done' : ''; ?>"
							data-call-id="<?php echo esc_attr( $call->id ); ?>" aria-pressed="<?php echo $sitestaffr_is_handled ? 'true' : 'false'; ?>">
							<span class="dashicons dashicons-yes" aria-hidden="true"></span>
							<span class="sitestaffr-detail-followed-up-label"><?php echo $sitestaffr_is_handled ? esc_html__( 'Followed up · Undo', 'sitestaffr' ) : esc_html__( 'Mark followed up', 'sitestaffr' ); ?></span>
						</button>
					<?php endif; ?>

					<?php if ( $form_view ) : ?>
						<dl class="sitestaffr-pp-visit">
							<div><dt><?php esc_html_e( 'Form', 'sitestaffr' ); ?></dt><dd><?php echo esc_html( SiteStaffr_Form_Submissions::form_name( $call ) ); ?></dd></div>
							<?php if ( '' !== $when_text ) : ?>
								<div><dt><?php esc_html_e( 'Sent', 'sitestaffr' ); ?></dt><dd><?php echo esc_html( $when_text ); ?></dd></div>
							<?php endif; ?>
							<?php if ( '' !== $source_page_name ) : ?>
								<div><dt><?php esc_html_e( 'Page', 'sitestaffr' ); ?></dt><dd>
									<?php if ( '' !== $source_page_url ) : ?>
										<a href="<?php echo esc_url( $source_page_url ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( '' !== $source_page_title ? $source_page_title : $source_page_url ); ?>"><?php echo esc_html( $source_page_name ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'sitestaffr' ); ?></span></a>
									<?php else : ?>
										<?php echo esc_html( $source_page_name ); ?>
									<?php endif; ?>
								</dd></div>
							<?php endif; ?>
						</dl>
						<?php echo SiteStaffr_Form_Submissions::unverified_chip( $call ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the chip escapes every string it writes. ?>
					<?php endif; ?>
				</div>
			</div>

			<div class="sitestaffr-rcside">
				<?php if ( $form_view ) : ?>
				<div class="sitestaffr-rc-head">
					<h3 class="sitestaffr-rc-label"><?php esc_html_e( 'Answers', 'sitestaffr' ); ?></h3>
					<button type="button" class="sitestaffr-icon-copy sitestaffr-copy-recap-btn" title="<?php esc_attr_e( 'Copy the answers as text', 'sitestaffr' ); ?>" aria-label="<?php esc_attr_e( 'Copy the answers as text', 'sitestaffr' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
				</div>
				<div class="sitestaffr-summary-body">
					<?php
					$form_ticks = array_filter( $form_answers, static function ( $a ) { return 'checkbox' === $a['type']; } );
					$form_lines = array_filter( $form_answers, static function ( $a ) { return 'checkbox' !== $a['type']; } );
					?>
					<?php if ( $form_lines ) : ?>
						<dl class="sitestaffr-answers">
							<?php foreach ( $form_lines as $form_answer ) : ?>
								<div><dt><?php echo esc_html( $form_answer['label'] ); ?></dt><dd><?php echo nl2br( esc_html( $form_answer['display'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then only <br> added. ?></dd></div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
					<?php foreach ( $form_ticks as $form_answer ) : ?>
						<?php if ( 'yes' === $form_answer['display'] ) : ?>
							<p class="sitestaffr-answers-tick"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php echo esc_html( $form_answer['label'] ); ?></span></p>
						<?php else : ?>
							<p class="sitestaffr-answers-tick is-no"><span class="dashicons dashicons-minus" aria-hidden="true"></span><span><?php echo esc_html( $form_answer['label'] ); ?> <?php esc_html_e( '(not ticked)', 'sitestaffr' ); ?></span></p>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<?php else : ?>
				<div class="sitestaffr-rc-head">
					<h3 class="sitestaffr-rc-label"><?php esc_html_e( 'Recap', 'sitestaffr' ); ?></h3>
					<?php if ( ! empty( $call->ai_summary ) ) : ?>
						<button type="button" class="sitestaffr-icon-copy sitestaffr-copy-recap-btn" title="<?php esc_attr_e( 'Copy the recap as text', 'sitestaffr' ); ?>" aria-label="<?php esc_attr_e( 'Copy the recap as text', 'sitestaffr' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
					<?php endif; ?>
				</div>
				<?php if ( ! empty( $call->ai_summary ) ) : ?>
					<div class="sitestaffr-summary-body">
						<?php echo SiteStaffr_Leads::unlink_unsafe_mailto( wp_kses_post( sitestaffr_format_recap_html( $call->ai_summary, false, isset( $call->service_type ) ? $call->service_type : '' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses'd, then only <a> attributes are removed. ?>
					</div>
				<?php else : ?>
					<p class="sitestaffr-empty-copy">
						<?php echo esc_html__( 'Conversation recap not yet generated.', 'sitestaffr' ); ?>
					</p>
				<?php endif; ?>
				<?php endif; ?>
			</div>
		</section>
		<?php
		$sumcard_html = ob_get_clean();
		if ( ! $form_view ) {
			echo $sumcard_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built above, every value escaped there.
		}
		?>

		<!-- The transcript, with the conversation's actions in a slim strip beside it -->
		<div class="sitestaffr-detail-split">
		<?php if ( $form_view ) : ?>
			<?php echo $sumcard_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built above, every value escaped there. ?>
		<?php else : ?>
		<section class="sitestaffr-conv-card sitestaffr-transcript-card">
			<div class="sitestaffr-conv-cardhead">
				<h3><?php esc_html_e( 'Transcript', 'sitestaffr' ); ?></h3>
				<?php if ( count( $transcripts ) > 12 ) : ?>
					<button type="button" class="sitestaffr-jump-latest-btn" title="<?php esc_attr_e( 'Jump to the latest message', 'sitestaffr' ); ?>">
						<span class="dashicons dashicons-arrow-down-alt" aria-hidden="true"></span><?php esc_html_e( 'Latest', 'sitestaffr' ); ?>
					</button>
				<?php endif; ?>
			</div>

			<!-- One small chip per fact; the page it started on is the link. -->
			<div class="sitestaffr-conv-chips">
				<?php $how_text = SiteStaffr_Call_Manager::how_label( $service_type ); ?>
				<span class="sitestaffr-conv-chip"><span class="dashicons <?php echo esc_attr( SiteStaffr_Call_Manager::how_dashicon( $service_type ) ); ?>" aria-hidden="true"></span><?php echo esc_html( implode( ' · ', array_filter( array( $how_text, $placement_text ) ) ) ); ?></span>
				<?php echo SiteStaffr_Form_Submissions::unverified_chip( $call ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the chip escapes every string it writes. ?>
				<?php if ( '' !== $when_text ) : ?>
					<span class="sitestaffr-conv-chip"><span class="dashicons dashicons-clock" aria-hidden="true"></span><?php echo esc_html( $when_text ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $duration_text ) : ?>
					<span class="sitestaffr-conv-chip"><span class="dashicons dashicons-backup" aria-hidden="true"></span><?php echo esc_html( $duration_text ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $source_page_name && '' !== $source_page_url ) : ?>
					<a class="sitestaffr-conv-chip" href="<?php echo esc_url( $source_page_url ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( '' !== $source_page_title ? $source_page_title : $source_page_url ); ?>">
						<span class="dashicons dashicons-location" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Started on', 'sitestaffr' ); ?> </span><span class="sitestaffr-conv-chip-text"><?php echo esc_html( $source_page_name ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'sitestaffr' ); ?></span>
					</a>
				<?php elseif ( '' !== $source_page_name ) : ?>
					<span class="sitestaffr-conv-chip" title="<?php echo esc_attr( $source_page_title ); ?>"><span class="dashicons dashicons-location" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Started on', 'sitestaffr' ); ?> </span><span class="sitestaffr-conv-chip-text"><?php echo esc_html( $source_page_name ); ?></span></span>
				<?php endif; ?>
			</div>

			<?php if ( empty( $transcripts ) ) : ?>
				<p class="sitestaffr-empty-copy"><?php echo SiteStaffr_Call_Manager::is_form( $service_type ) ? esc_html__( 'This came from a form on your site, so there is no conversation. The answers are in the recap.', 'sitestaffr' ) : esc_html__( 'No transcript available for this conversation.', 'sitestaffr' ); ?></p>
			<?php else : ?>
				<div class="sitestaffr-transcript">
					<?php $agent_label = SiteStaffr_Call_Manager::agent_speaker_label(); ?>
					<?php $switches = SiteStaffr_Conversation_Thread::switches( $call ); ?>
					<?php foreach ( array_values( $transcripts ) as $turn_index => $transcript ) : ?>
						<?php
						if ( isset( $switches[ $turn_index ] ) ) {
							echo sitestaffr_transcript_divider( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes the text; the icon is allowlisted.
								SiteStaffr_Conversation_Thread::switch_label( $switches[ $turn_index ] ),
								'voice' === $switches[ $turn_index ] ? 'microphone' : 'chat'
							);
						}
						$is_visitor = ( $transcript->speaker === 'caller' );
						$speaker_label = $is_visitor ? __( 'Visitor', 'sitestaffr' ) : $agent_label;
						$msg_dt = new DateTime( $transcript->timestamp, new DateTimeZone( 'UTC' ) );
						$msg_dt->setTimezone( $eastern_tz );
						$timestamp = $msg_dt->format( 'g:i A' );
						?>
						<div class="sitestaffr-transcript-item <?php echo $is_visitor ? 'is-visitor' : 'is-ai'; ?>">
							<div class="sitestaffr-transcript-bubble">
								<div class="sitestaffr-transcript-item-head">
									<span class="sitestaffr-transcript-speaker"><?php echo esc_html( $speaker_label ); ?></span>
									<span class="sitestaffr-transcript-time"><?php echo esc_html( $timestamp ); ?></span>
									<?php if ( $is_visitor && $transcript->confidence_score ) : ?>
										<span class="sitestaffr-transcript-confidence">
											<?php // translators: %d: confidence percentage. ?>
											<?php echo sprintf( esc_html__( 'Confidence: %d%%', 'sitestaffr' ), intval( $transcript->confidence_score * 100 ) ); ?>
										</span>
									<?php endif; ?>
								</div>
								<div class="sitestaffr-transcript-item-body">
									<?php echo esc_html( stripslashes( $transcript->message_text ) ); ?>
									<?php
									if ( ! $is_visitor && ! empty( $transcript->source_chunks ) ) {
										echo wp_kses_post( sitestaffr_render_source_chunks( $transcript->source_chunks ) );
									}
									?>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
					<?php
					// Chat-ended indicator: allowlisted values only; legacy/ambiguous rows render nothing.
					$ended_by_labels = array(
						'ai_ended'     => __( 'your agent wrapped up', 'sitestaffr' ),
						'visitor_left' => __( 'the visitor left', 'sitestaffr' ),
						'timed_out'    => __( 'it timed out from inactivity', 'sitestaffr' ),
						'link_clicked' => __( 'the visitor clicked a link', 'sitestaffr' ),
						'abuse'        => __( 'the AI ended it (abusive messages)', 'sitestaffr' ),
					);
					$call_ended_by = isset( $call->ended_by ) ? $call->ended_by : '';
					if ( isset( $ended_by_labels[ $call_ended_by ] ) ) {
						echo sitestaffr_transcript_divider( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes the text; the icon is allowlisted.
							sprintf(
								/* translators: %s: how the conversation ended (e.g. "the visitor left"). */
								__( 'Conversation ended: %s', 'sitestaffr' ),
								$ended_by_labels[ $call_ended_by ]
							),
							'exit'
						);
					}
					?>
				</div>
			<?php endif; ?>

			<?php if ( $call->recording_url ) : ?>
				<div class="sitestaffr-conv-recording">
					<strong><?php echo esc_html__( 'Voicemail Recording', 'sitestaffr' ); ?></strong>
					<audio controls class="sitestaffr-recording-player">
						<source src="<?php echo esc_url( $call->recording_url ); ?>" type="audio/mpeg">
						<?php echo esc_html__( 'Your browser does not support the audio element.', 'sitestaffr' ); ?>
					</audio>
					<a href="<?php echo esc_url( $call->recording_url ); ?>" download class="button button-small sitestaffr-recording-download">
						<span class="dashicons dashicons-download"></span>
						<?php echo esc_html__( 'Download Recording', 'sitestaffr' ); ?>
					</a>
					<?php if ( $is_fallback_voicemail ) : ?>
						<p class="sitestaffr-meta-note">
							<?php echo esc_html__( 'This voicemail was left during a system outage. AI service has been restored.', 'sitestaffr' ); ?>
						</p>
					<?php endif; ?>
				</div>
			<?php elseif ( $is_fallback_voicemail ) : ?>
				<div class="sitestaffr-conv-recording">
					<strong><?php echo esc_html__( 'Voicemail Recording', 'sitestaffr' ); ?></strong>
					<div class="notice notice-warning inline sitestaffr-inline-warning">
						<p>
							<span class="dashicons dashicons-warning"></span>
							<strong><?php echo esc_html__( 'Recording Not Available', 'sitestaffr' ); ?></strong>
						</p>
						<p>
							<?php echo esc_html__( 'A voicemail was expected for this conversation, but the recording is not accessible. This may indicate a technical issue with the recording callback. Check error logs for details.', 'sitestaffr' ); ?>
						</p>
					</div>
				</div>
			<?php endif; ?>

		</section>
		<?php endif; ?>

		<!-- Every action for this conversation, as icons that stay in view and are named on hover and
		     focus. On a phone this is a bar along the bottom, and More holds the four rare actions. -->
		<aside class="sitestaffr-rail" aria-label="<?php esc_attr_e( 'Actions for this conversation', 'sitestaffr' ); ?>">
			<div class="sitestaffr-rail-grp">
				<?php if ( ! empty( $transcripts ) ) : ?>
					<button type="button" class="sitestaffr-rail-btn sitestaffr-copy-transcript-btn" aria-label="<?php esc_attr_e( 'Copy transcript', 'sitestaffr' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="sitestaffr-rail-label" data-short="<?php esc_attr_e( 'Copy', 'sitestaffr' ); ?>"><?php esc_html_e( 'Copy transcript', 'sitestaffr' ); ?></span></button>
				<?php endif; ?>
				<?php if ( '' !== $transcript_share_url ) : ?>
					<button type="button" class="sitestaffr-rail-btn sitestaffr-print-page" data-print-url="<?php echo esc_attr( $transcript_share_url ); ?>" aria-label="<?php esc_attr_e( 'Print or save as PDF', 'sitestaffr' ); ?>"><span class="dashicons dashicons-printer" aria-hidden="true"></span><span class="sitestaffr-rail-label" data-short="<?php esc_attr_e( 'Print or PDF', 'sitestaffr' ); ?>"><?php esc_html_e( 'Print or save as PDF', 'sitestaffr' ); ?></span></button>
					<button type="button" class="sitestaffr-rail-btn sitestaffr-action-share" data-share-url="<?php echo esc_attr( $transcript_share_url ); ?>" aria-label="<?php esc_attr_e( 'Copy share link', 'sitestaffr' ); ?>"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><span class="sitestaffr-rail-label" data-short="<?php esc_attr_e( 'Share link', 'sitestaffr' ); ?>"><?php esc_html_e( 'Copy share link', 'sitestaffr' ); ?></span></button>
				<?php endif; ?>
				<button type="button" class="sitestaffr-rail-btn sitestaffr-action-email-conversation" data-sitestaffr-email="conversation" data-id="<?php echo esc_attr( $call_id ); ?>" aria-label="<?php esc_attr_e( 'Email this conversation', 'sitestaffr' ); ?>"><span class="dashicons dashicons-email" aria-hidden="true"></span><span class="sitestaffr-rail-label" data-short="<?php esc_attr_e( 'Email', 'sitestaffr' ); ?>"><?php esc_html_e( 'Email this conversation', 'sitestaffr' ); ?></span></button>
				<button type="button" class="sitestaffr-rail-btn sitestaffr-rail-more" aria-label="<?php esc_attr_e( 'More actions', 'sitestaffr' ); ?>" aria-expanded="false" aria-controls="sitestaffr-rail-quiet"><span class="dashicons dashicons-ellipsis" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'More', 'sitestaffr' ); ?></span></button>
			</div>
			<div class="sitestaffr-rail-grp sitestaffr-rail-quiet" id="sitestaffr-rail-quiet">
				<button type="button" class="sitestaffr-rail-btn sitestaffr-action-unread" data-call-id="<?php echo esc_attr( $call_id ); ?>" aria-label="<?php esc_attr_e( 'Mark as unread', 'sitestaffr' ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'Mark as unread', 'sitestaffr' ); ?></span></button>
				<button type="button" class="sitestaffr-rail-btn sitestaffr-action-report" data-call-id="<?php echo esc_attr( $call_id ); ?>" aria-label="<?php esc_attr_e( 'Report a problem', 'sitestaffr' ); ?>"><span class="dashicons dashicons-flag" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'Report a problem', 'sitestaffr' ); ?></span></button>
				<?php if ( $can_ban_device || $can_ban_ip ) : ?>
					<?php if ( $can_ban_device ? $is_device_banned : $is_ip_banned ) : ?>
						<button type="button" class="sitestaffr-rail-btn sitestaffr-rail-banned" aria-disabled="true" aria-label="<?php esc_attr_e( 'Visitor banned', 'sitestaffr' ); ?>"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'Visitor banned', 'sitestaffr' ); ?></span></button>
					<?php elseif ( $can_ban_device ) : ?>
						<button type="button" class="sitestaffr-rail-btn sitestaffr-ban-ip-btn" data-identifier="<?php echo esc_attr( $can_ban_ip ? $visitor_ip : '' ); ?>" data-visitor-id="<?php echo esc_attr( $visitor_id ); ?>" data-call-id="<?php echo esc_attr( $call_id ); ?>" data-ban-contacts="<?php echo esc_attr( $ban_contacts ); ?>" aria-label="<?php esc_attr_e( 'Ban visitor', 'sitestaffr' ); ?>"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'Ban visitor', 'sitestaffr' ); ?></span></button>
					<?php else : ?>
						<button type="button" class="sitestaffr-rail-btn sitestaffr-ban-ip-btn" data-identifier="<?php echo esc_attr( $visitor_ip ); ?>" data-call-id="<?php echo esc_attr( $call_id ); ?>" data-ban-contacts="<?php echo esc_attr( $ban_contacts ); ?>" aria-label="<?php esc_attr_e( 'Ban this visitor', 'sitestaffr' ); ?>"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'Ban this visitor', 'sitestaffr' ); ?></span></button>
					<?php endif; ?>
				<?php endif; ?>
				<button type="button" class="sitestaffr-rail-btn sitestaffr-action-delete" data-call-id="<?php echo esc_attr( $call_id ); ?>" aria-label="<?php esc_attr_e( 'Move to Trash', 'sitestaffr' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span class="sitestaffr-rail-label"><?php esc_html_e( 'Move to Trash', 'sitestaffr' ); ?></span></button>
			</div>
		</aside>
		</div><!-- .sitestaffr-detail-split -->
	</div><!-- .sitestaffr-detail -->

</div><!-- .wrap -->

<!-- Report a problem modal -->
<div class="sitestaffr-modal-overlay" id="sitestaffr-report-issue-modal" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-report-issue-title" aria-hidden="true" style="display:none;">
	<div class="sitestaffr-modal" role="document">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-report-issue-title"><?php esc_html_e( 'Report a problem', 'sitestaffr' ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<div class="sitestaffr-report-issue-error" style="display:none;"></div>
			<div class="sitestaffr-form-field">
				<label for="sitestaffr-report-issue-type"><?php esc_html_e( 'Issue Type', 'sitestaffr' ); ?></label>
				<select id="sitestaffr-report-issue-type">
					<option value=""><?php esc_html_e( 'Select an issue type...', 'sitestaffr' ); ?></option>
					<option value="incorrect_information"><?php esc_html_e( 'Incorrect information', 'sitestaffr' ); ?></option>
					<option value="inappropriate_response"><?php esc_html_e( 'Inappropriate response', 'sitestaffr' ); ?></option>
					<option value="cut_off_early"><?php esc_html_e( 'Cut off early', 'sitestaffr' ); ?></option>
					<option value="lost_context"><?php esc_html_e( 'Lost context', 'sitestaffr' ); ?></option>
					<option value="other"><?php esc_html_e( 'Other', 'sitestaffr' ); ?></option>
				</select>
			</div>
			<div class="sitestaffr-form-field">
				<label for="sitestaffr-report-issue-note"><?php esc_html_e( 'Note (optional)', 'sitestaffr' ); ?></label>
				<textarea id="sitestaffr-report-issue-note" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'Describe what went wrong...', 'sitestaffr' ); ?>"></textarea>
			</div>
			<div class="sitestaffr-form-field sitestaffr-report-issue-consent">
				<label for="sitestaffr-report-issue-include-link">
					<input type="checkbox" id="sitestaffr-report-issue-include-link" checked="checked" />
					<?php esc_html_e( 'Include a secure link to this conversation so SiteStaffr support can review it (expires in 14 days)', 'sitestaffr' ); ?>
				</label>
			</div>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button sitestaffr-modal-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary sitestaffr-report-issue-submit"><?php esc_html_e( 'Submit Report', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>

<!-- Call detail JS enqueued via class-sitestaffr-admin.php (sitestaffr-call-detail.js) -->
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
