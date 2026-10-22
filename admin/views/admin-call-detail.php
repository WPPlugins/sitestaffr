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
$duration_secs = (int) $call->call_duration;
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
$placement_text = '';
if ( 'phone' !== $service_type ) {
	$placement_text = false !== strpos( $service_type, 'button' ) ? __( 'Button', 'sitestaffr' ) : __( 'Widget', 'sitestaffr' );
}

// Who they are (structured fields are the source of truth).
$lead_fields = array(
	'name'  => isset( $call->lead_name ) ? trim( (string) $call->lead_name ) : '',
	'phone' => isset( $call->lead_phone ) ? trim( (string) $call->lead_phone ) : '',
	'email' => isset( $call->lead_email ) ? trim( (string) $call->lead_email ) : '',
);
$lead_interest = isset( $call->lead_interest ) ? trim( (string) $call->lead_interest ) : '';
$lead_tel      = preg_replace( '/[^0-9+]/', '', $lead_fields['phone'] );

// Waiting: a way to reach them, and nobody has followed up (the same rule as the Waiting filter).
// The chip is always there for such a conversation and hidden once it is followed up, so Undo can bring it back.
$has_contact           = SiteStaffr_Call_Manager::row_has_contact( $call );
$sitestaffr_is_handled = SiteStaffr_Leads::is_handled( $call );
$can_wait              = $has_contact && empty( $call->is_test_call );

// Conversation source page (blank for rows saved before the field existed).
$source_page_url   = isset( $call->source_page_url ) ? trim( (string) $call->source_page_url ) : '';
$source_page_title = isset( $call->source_page_title ) ? trim( (string) $call->source_page_title ) : '';

// Salesforce: the mark once the lead is synced, and the retry for one that is not (or needs a refresh).
$sf_sync      = isset( $call->salesforce_sync ) ? sanitize_key( $call->salesforce_sync ) : '';
$sf_can_retry = class_exists( 'SiteStaffr_Salesforce' ) && SiteStaffr_Salesforce::can_repush( $call );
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
				<a href="<?php echo esc_url( sitestaffr_call_detail_url( $next_call_id, $detail_ctx ) ); ?>"><?php esc_html_e( 'Newer', 'sitestaffr' ); ?></a>
			<?php else : ?>
				<span><?php esc_html_e( 'Newer', 'sitestaffr' ); ?></span>
			<?php endif; ?>
			·
			<?php if ( $prev_call_id ) : ?>
				<a href="<?php echo esc_url( sitestaffr_call_detail_url( $prev_call_id, $detail_ctx ) ); ?>"><?php esc_html_e( 'Older', 'sitestaffr' ); ?></a>
			<?php else : ?>
				<span><?php esc_html_e( 'Older', 'sitestaffr' ); ?></span>
			<?php endif; ?>
		</span>
	</div>

	<div class="sitestaffr-detail">
		<!-- The person and the recap, side by side: who to follow up with, and what to say -->
		<section class="sitestaffr-conv-card sitestaffr-sumcard">
			<div class="sitestaffr-person-card">
				<div class="sitestaffr-pp">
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
						<?php elseif ( 'queued' === $sf_sync ) : ?>
							<span class="sitestaffr-chip is-warn"><?php esc_html_e( 'Salesforce: will retry', 'sitestaffr' ); ?></span>
						<?php elseif ( 'failed' === $sf_sync ) : ?>
							<span class="sitestaffr-chip is-warn"><?php esc_html_e( 'Salesforce: could not sync', 'sitestaffr' ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( '' !== $lead_fields['phone'] || '' !== $lead_fields['email'] ) : ?>
						<div class="sitestaffr-pp-reach">
							<?php if ( '' !== $lead_fields['phone'] ) : ?>
								<?php if ( '' !== $lead_tel ) : ?>
									<a href="<?php echo esc_url( 'tel:' . $lead_tel, array( 'tel' ) ); ?>"><span class="dashicons dashicons-phone" aria-hidden="true"></span><?php echo esc_html( $lead_fields['phone'] ); ?></a>
								<?php else : ?>
									<span><span class="dashicons dashicons-phone" aria-hidden="true"></span><?php echo esc_html( $lead_fields['phone'] ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( '' !== $lead_fields['email'] ) : ?>
								<?php if ( is_email( $lead_fields['email'] ) ) : ?>
									<a href="<?php echo esc_url( 'mailto:' . $lead_fields['email'], array( 'mailto' ) ); ?>"><span class="dashicons dashicons-email" aria-hidden="true"></span><?php echo esc_html( $lead_fields['email'] ); ?></a>
								<?php else : ?>
									<span><span class="dashicons dashicons-email" aria-hidden="true"></span><?php echo esc_html( $lead_fields['email'] ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					<?php else : ?>
						<p class="sitestaffr-empty-value"><?php esc_html_e( 'No contact captured in this conversation.', 'sitestaffr' ); ?></p>
					<?php endif; ?>

					<?php
					$other_link_html = '';
					if ( $other_conversations['count'] > 0 ) {
						$other_latest = $other_conversations['latest'];
						if ( 1 === $other_conversations['count'] ) {
							$other_when  = SiteStaffr_Call_Manager::format_when_et( ( new DateTime( $other_latest->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp(), true, false );
							$other_mode  = 'text' === SiteStaffr_Call_Manager::get_channel_mode( (string) $other_latest->service_type ) ? __( 'text', 'sitestaffr' ) : __( 'voice', 'sitestaffr' );
							/* translators: 1: the day, e.g. "yesterday". 2: "voice" or "text". */
							$other_label = sprintf( __( 'Their other conversation (%1$s, %2$s)', 'sitestaffr' ), $other_when, $other_mode );
						} else {
							/* translators: %d: how many other conversations. */
							$other_label = sprintf( __( 'Their %d other conversations', 'sitestaffr' ), $other_conversations['count'] );
						}
						$other_link_html = '<a href="' . esc_url( sitestaffr_call_detail_url( (int) $other_latest->id, 'all' ) ) . '">' . esc_html( $other_label ) . '</a>';
					}
					?>
					<?php if ( '' !== $lead_interest || '' !== $other_link_html ) : ?>
						<p class="sitestaffr-pp-int">
							<?php
							if ( '' !== $lead_interest ) {
								/* translators: %s: what the visitor said they are interested in. */
								echo esc_html( sprintf( __( 'Interested in %s', 'sitestaffr' ), $lead_interest ) );
								echo '' !== $other_link_html ? ' · ' : '';
							}
							echo wp_kses( $other_link_html, array( 'a' => array( 'href' => array() ) ) );
							?>
						</p>
					<?php endif; ?>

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
				</div>
			</div>

			<div class="sitestaffr-rcside">
				<h3 class="sitestaffr-rc-label"><?php esc_html_e( 'Recap', 'sitestaffr' ); ?></h3>
				<?php if ( ! empty( $call->ai_summary ) ) : ?>
					<div class="sitestaffr-summary-body">
						<?php echo wp_kses_post( sitestaffr_format_recap_html( $call->ai_summary ) ); ?>
					</div>
					<div class="sitestaffr-conv-tools">
						<button type="button" class="sitestaffr-copy-recap-btn" title="<?php esc_attr_e( 'Copy the recap as text', 'sitestaffr' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e( 'Copy recap', 'sitestaffr' ); ?></button>
					</div>
				<?php else : ?>
					<p class="sitestaffr-empty-copy">
						<?php echo esc_html__( 'Conversation recap not yet generated.', 'sitestaffr' ); ?>
					</p>
				<?php endif; ?>
			</div>
		</section>

		<section class="sitestaffr-conv-card sitestaffr-transcript-card">
			<div class="sitestaffr-conv-cardhead">
				<h3><?php esc_html_e( 'Transcript', 'sitestaffr' ); ?></h3>
				<?php if ( count( $transcripts ) > 12 ) : ?>
					<button type="button" class="sitestaffr-jump-latest-btn" title="<?php esc_attr_e( 'Jump to the latest message', 'sitestaffr' ); ?>">
						<span class="dashicons dashicons-arrow-down-alt" aria-hidden="true"></span><?php esc_html_e( 'Latest', 'sitestaffr' ); ?>
					</button>
				<?php endif; ?>
			</div>

			<div class="sitestaffr-conv-meta">
				<span class="sitestaffr-how"><span class="dashicons <?php echo $is_text_chat ? 'dashicons-format-chat' : 'dashicons-microphone'; ?>" aria-hidden="true"></span><?php echo $is_text_chat ? esc_html__( 'Text chat', 'sitestaffr' ) : esc_html__( 'Voice chat', 'sitestaffr' ); ?></span>
				<?php if ( '' !== $when_text ) : ?>
					<strong><?php echo esc_html( $when_text ); ?></strong>
				<?php endif; ?>
				<span>
					<?php
					$meta_bits = array_filter( array( $duration_text, $placement_text ) );
					echo esc_html( implode( ' · ', $meta_bits ) );
					if ( '' !== $source_page_title || '' !== $source_page_url ) {
						echo empty( $meta_bits ) ? '' : ' · ';
						$source_link_text = '' !== $source_page_title
							/* translators: %s: title of the page the visitor started on. */
							? sprintf( __( 'started on the %s page', 'sitestaffr' ), $source_page_title )
							: __( 'started on this page', 'sitestaffr' );
						if ( '' !== $source_page_url ) {
							echo '<a href="' . esc_url( $source_page_url ) . '" target="_blank" rel="noopener">' . esc_html( $source_link_text ) . '</a>';
						} else {
							echo esc_html( $source_link_text );
						}
					}
					?>
				</span>
			</div>

			<?php if ( empty( $transcripts ) ) : ?>
				<p class="sitestaffr-empty-copy"><?php echo esc_html__( 'No transcript available for this conversation.', 'sitestaffr' ); ?></p>
			<?php else : ?>
				<div class="sitestaffr-transcript">
					<?php foreach ( $transcripts as $transcript ) : ?>
						<?php
						$is_visitor = ( $transcript->speaker === 'caller' );
						$speaker_label = $is_visitor ? __( 'Visitor', 'sitestaffr' ) : __( 'Your agent', 'sitestaffr' );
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
					);
					$call_ended_by = isset( $call->ended_by ) ? $call->ended_by : '';
					if ( isset( $ended_by_labels[ $call_ended_by ] ) ) :
						?>
						<p class="sitestaffr-transcript-ended-by">
							<?php
							echo esc_html( sprintf(
								/* translators: %s: how the conversation ended (e.g. "the visitor left"). */
								__( 'Conversation ended: %s', 'sitestaffr' ),
								$ended_by_labels[ $call_ended_by ]
							) );
							?>
						</p>
					<?php endif; ?>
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

			<div class="sitestaffr-conv-tools">
				<?php if ( ! empty( $transcripts ) ) : ?>
					<button type="button" class="sitestaffr-copy-transcript-btn"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e( 'Copy transcript', 'sitestaffr' ); ?></button>
				<?php endif; ?>
				<?php if ( '' !== $transcript_share_url ) : ?>
					<button type="button" class="sitestaffr-print-page" data-print-url="<?php echo esc_attr( $transcript_share_url ); ?>">
						<span class="dashicons dashicons-printer" aria-hidden="true"></span><?php esc_html_e( 'Print or save as PDF', 'sitestaffr' ); ?>
					</button>
					<button type="button" class="sitestaffr-action-share" data-share-url="<?php echo esc_attr( $transcript_share_url ); ?>">
						<span class="dashicons dashicons-admin-links" aria-hidden="true"></span><?php esc_html_e( 'Copy share link', 'sitestaffr' ); ?>
					</button>
				<?php endif; ?>
				<button type="button" class="sitestaffr-action-email-conversation" data-sitestaffr-email="conversation" data-id="<?php echo esc_attr( $call_id ); ?>"><span class="dashicons dashicons-email" aria-hidden="true"></span><?php esc_html_e( 'Email this conversation', 'sitestaffr' ); ?></button>
			</div>
		</section>

		<!-- Quiet actions, last -->
		<div class="sitestaffr-detail-foot">
			<div class="sitestaffr-conv-tools">
				<button type="button" class="sitestaffr-action-unread" data-call-id="<?php echo esc_attr( $call_id ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><?php esc_html_e( 'Mark as unread', 'sitestaffr' ); ?></button>
				<button type="button" class="sitestaffr-action-report" data-call-id="<?php echo esc_attr( $call_id ); ?>">
					<span class="dashicons dashicons-flag" aria-hidden="true"></span><?php esc_html_e( 'Report a problem', 'sitestaffr' ); ?>
				</button>
				<?php if ( $can_ban_ip ) : ?>
					<?php if ( $is_ip_banned ) : ?>
						<span class="sitestaffr-status-badge sitestaffr-status-banned"><?php echo esc_html__( 'Visitor banned', 'sitestaffr' ); ?></span>
					<?php else : ?>
						<button type="button" class="sitestaffr-ban-ip-btn" data-identifier="<?php echo esc_attr( $visitor_ip ); ?>" data-call-id="<?php echo esc_attr( $call_id ); ?>"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><?php esc_html_e( 'Ban this visitor', 'sitestaffr' ); ?></button>
					<?php endif; ?>
				<?php endif; ?>
				<button type="button" class="sitestaffr-action-delete" data-call-id="<?php echo esc_attr( $call_id ); ?>">
					<span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Move to Trash', 'sitestaffr' ); ?>
				</button>
			</div>
		</div>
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
