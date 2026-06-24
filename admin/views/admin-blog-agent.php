<?php
/**
 * Blog Agent admin view.
 *
 * Three tabs: New Post (manual generate form), Drafts, Settings.
 * Included by admin-my-agent.php inside the Blog Agent panel.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 * @since      1.21.0
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// Refresh post + topic budget from the middleware on page load (best-effort) so
// grants, resets, renewals, and exempt "Unlimited" status show immediately rather
// than only after a generation.
if ( class_exists( 'SiteStaffr_AI_Client' ) ) {
	( new SiteStaffr_AI_Client() )->refresh_blog_budget();
}
$blog_settings         = SiteStaffr_Blog_Manager::get_settings();
$blog_jobs             = SiteStaffr_Blog_Manager::get_all_jobs();
$topic_unlimited       = ! empty( $blog_settings['topic_unlimited'] );
$topic_remaining       = max( 0, (int) $blog_settings['topic_budget'] - (int) $blog_settings['topic_budget_used'] );
$post_budget           = max( 0, (int) $blog_settings['post_budget'] );
$post_remaining        = max( 0, $post_budget - (int) $blog_settings['post_budget_used'] );
$has_post_credits      = $post_remaining > 0;
$has_topic_credits     = $topic_unlimited || $topic_remaining > 0;
$usage_state_class     = $has_post_credits ? '' : 'is-zero';
// Real billing-cycle reset date supplied by middleware (empty until the first
// blog response syncs it — then UI copy falls back to generic "this month").
$budget_reset_label    = '';
$budget_reset_raw      = isset( $blog_settings['budget_reset_date'] ) ? (string) $blog_settings['budget_reset_date'] : '';
if ( '' !== $budget_reset_raw ) {
    $budget_reset_ts = strtotime( $budget_reset_raw );
    if ( false !== $budget_reset_ts ) {
        $budget_reset_label = wp_date( (string) get_option( 'date_format', 'F j, Y' ), $budget_reset_ts );
    }
}
$next_due_label        = '';
$blog_tone_options     = array(
    'professional'  => __( 'Professional', 'sitestaffr' ),
    'friendly'      => __( 'Friendly', 'sitestaffr' ),
    'authoritative' => __( 'Authoritative', 'sitestaffr' ),
);
$blog_wc_options = array(
    800  => __( 'Short (~800 words)', 'sitestaffr' ),
    1200 => __( 'Medium (~1,200 words)', 'sitestaffr' ),
    1500 => __( 'Standard (~1,500 words)', 'sitestaffr' ),
    2000 => __( 'Long (~2,000 words)', 'sitestaffr' ),
    2500 => __( 'Comprehensive (~2,500 words)', 'sitestaffr' ),
);
$blog_language_options = array(
    'en' => __( 'English', 'sitestaffr' ),
    'es' => __( 'Spanish', 'sitestaffr' ),
    'fr' => __( 'French', 'sitestaffr' ),
    'pt' => __( 'Portuguese', 'sitestaffr' ),
);
$blog_language_default = substr( (string) $blog_settings['language'], 0, 2 );
if ( ! isset( $blog_language_options[ $blog_language_default ] ) ) {
    $blog_language_default = 'en';
}
if ( ! empty( $blog_settings['autopilot_enabled'] ) ) {
    // Prefer the live cron event over the stored value, and show it in Eastern
    // Time — the timezone the schedule is configured in.
    $next_due_timestamp = wp_next_scheduled( 'sitestaffr_blog_autopilot_tick' );
    if ( ! $next_due_timestamp && ! empty( $blog_settings['next_due_at'] ) ) {
        $next_due_timestamp = strtotime( (string) $blog_settings['next_due_at'] );
    }
    if ( $next_due_timestamp ) {
        // Literal "ET" instead of the PHP T token: rendering is always
        // America/New_York, and EDT/EST flip-flopping confuses owners.
        $next_due_label = wp_date( 'M j, Y g:i a', $next_due_timestamp, new DateTimeZone( 'America/New_York' ) ) . ' ET';
    }
}
?>

<div class="sitestaffr-blog-agent">

    <section class="sitestaffr-blog-usage sitestaffr-blog-usage-global <?php echo esc_attr( $usage_state_class ); ?>" aria-label="<?php esc_attr_e( 'Blog Agent monthly usage', 'sitestaffr' ); ?>">
        <div class="sitestaffr-blog-usage-primary">
            <span class="sitestaffr-blog-usage-label">
                <?php esc_html_e( 'Posts remaining', 'sitestaffr' ); ?>
                <?php
                $post_credit_tooltip = '' !== $budget_reset_label
                    ? sprintf(
                        /* translators: %s: localized reset date */
                        __( 'Post-generation credits for your plan. Every generated post (manual, from a topic, or Autopilot) uses 1 credit. Credits reset on your billing renewal, %s.', 'sitestaffr' ),
                        $budget_reset_label
                    )
                    : __( 'Post-generation credits for your plan. Every generated post (manual, from a topic, or Autopilot) uses 1 credit. Credits reset each billing cycle.', 'sitestaffr' );
                ?>
                <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php echo esc_attr( $post_credit_tooltip ); ?>">
                    <span class="dashicons dashicons-info" aria-hidden="true"></span>
                </span>
            </span>
            <strong class="sitestaffr-blog-usage-number"><?php echo esc_html( $post_remaining ); ?></strong>
            <span class="sitestaffr-blog-usage-total">
                <?php
                if ( '' !== $budget_reset_label ) {
                    printf(
                        /* translators: %1$d: total post credits, %2$s: localized reset date */
                        esc_html__( 'of %1$d &middot; resets %2$s', 'sitestaffr' ),
                        (int) $blog_settings['post_budget'],
                        esc_html( $budget_reset_label )
                    );
                } else {
                    printf(
                        /* translators: %d: total monthly post credits */
                        esc_html__( 'of %d this month', 'sitestaffr' ),
                        (int) $blog_settings['post_budget']
                    );
                }
                ?>
            </span>
        </div>
        <div class="sitestaffr-blog-usage-secondary">
            <span>
                <strong><?php esc_html_e( 'Topics:', 'sitestaffr' ); ?></strong>
                <?php
                if ( $topic_unlimited ) {
                    esc_html_e( 'Unlimited', 'sitestaffr' );
                } else {
                    printf(
                        /* translators: %1$d: remaining, %2$d: total */
                        esc_html__( '%1$d of %2$d remaining', 'sitestaffr' ),
                        $topic_remaining,
                        (int) $blog_settings['topic_budget']
                    );
                }
                ?>
            </span>
            <?php if ( $next_due_label ) : ?>
                <span>
                    <strong><?php esc_html_e( 'Next Autopilot run:', 'sitestaffr' ); ?></strong>
                    <?php echo esc_html( $next_due_label ); ?>
                </span>
            <?php endif; ?>
        </div>
        <?php if ( ! $has_post_credits ) : ?>
            <p class="sitestaffr-blog-usage-warning"><?php esc_html_e( 'You have used all monthly Blog Agent post credits. New manual posts are paused until credits reset.', 'sitestaffr' ); ?></p>
        <?php elseif ( ! $has_topic_credits ) : ?>
            <p class="sitestaffr-blog-usage-warning"><?php esc_html_e( 'You have used all monthly topic credits. Manual posts still work, but Autopilot topic generation may pause until credits reset.', 'sitestaffr' ); ?></p>
        <?php endif; ?>
    </section>

    <div class="sitestaffr-agent-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Blog Agent tabs', 'sitestaffr' ); ?>">
        <button type="button" role="tab" class="sitestaffr-agent-tab is-active" aria-selected="true" aria-controls="blog-tab-new-post" id="blog-tab-btn-new-post"><?php esc_html_e( 'New Post', 'sitestaffr' ); ?></button>
        <button type="button" role="tab" class="sitestaffr-agent-tab" aria-selected="false" aria-controls="blog-tab-drafts" id="blog-tab-btn-drafts" tabindex="-1">
            <?php esc_html_e( 'Drafts', 'sitestaffr' ); ?>
            <?php
            $draft_count = count( array_filter( $blog_jobs, function( $j ) {
                return in_array( $j->status, array( 'complete', 'generating' ), true );
            } ) );
            if ( $draft_count > 0 ) :
            ?>
                <span class="sitestaffr-blog-tab-count"><?php echo (int) $draft_count; ?></span>
            <?php endif; ?>
        </button>
        <button type="button" role="tab" class="sitestaffr-agent-tab" aria-selected="false" aria-controls="blog-tab-settings" id="blog-tab-btn-settings" tabindex="-1"><?php esc_html_e( 'Settings', 'sitestaffr' ); ?></button>
    </div>

    <!-- New Post Tab -->
    <div id="blog-tab-new-post" role="tabpanel" class="sitestaffr-agent-tabpanel sitestaffr-settings" aria-labelledby="blog-tab-btn-new-post">
        <section class="sitestaffr-settings-card">
            <header class="sitestaffr-settings-card-header">
                <h2>
                    <span class="dashicons dashicons-welcome-write-blog" aria-hidden="true"></span>
                    <?php esc_html_e( 'Generate Blog Post', 'sitestaffr' ); ?>
                    <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Enter a topic and optional keyword. The AI will research competitors, create an SEO-optimized post, and save manual posts as WordPress drafts for your review.', 'sitestaffr' ); ?>">
                        <span class="dashicons dashicons-info" aria-hidden="true"></span>
                    </span>
                </h2>
            </header>
            <div class="sitestaffr-settings-card-body">
                <div id="sitestaffr-blog-form-content">
                    <div class="sitestaffr-blog-form">
                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-topic">
                                <?php esc_html_e( 'Topic', 'sitestaffr' ); ?>
                                <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'No ideas? Click Suggest topic and the AI proposes a topic and keyword for you (uses 1 topic credit). Click again for a different suggestion.', 'sitestaffr' ); ?>">
                                    <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                </span>
                            </label>
                            <div class="sitestaffr-blog-topic-row">
                                <input type="text" id="sitestaffr-blog-topic" class="regular-text" placeholder="<?php esc_attr_e( 'e.g., How Much Do Dental Implants Cost in 2026?', 'sitestaffr' ); ?>" />
                                <button type="button" class="button" id="sitestaffr-blog-suggest-topic">
                                    <span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
                                    <?php esc_html_e( 'Suggest topic', 'sitestaffr' ); ?>
                                </button>
                            </div>
                            <p class="description" id="sitestaffr-blog-suggest-status" aria-live="polite"></p>
                        </div>

                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-keyword">
                                <?php esc_html_e( 'Target Keyword', 'sitestaffr' ); ?>
                                <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Optional, but recommended for stronger SEO focus.', 'sitestaffr' ); ?>">
                                    <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                </span>
                            </label>
                            <input type="text" id="sitestaffr-blog-keyword" class="regular-text" placeholder="<?php esc_attr_e( 'e.g., dental implant cost', 'sitestaffr' ); ?>" />
                        </div>

                        <div class="sitestaffr-blog-options-panel">
                            <h3>
                                <?php esc_html_e( 'Post Options', 'sitestaffr' ); ?>
                                <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'These settings apply to this post only and start with your saved defaults.', 'sitestaffr' ); ?>">
                                    <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                </span>
                            </h3>

                            <div class="sitestaffr-blog-form-grid">
                                <div class="sitestaffr-blog-form-field">
                                    <label for="sitestaffr-blog-run-tone"><?php esc_html_e( 'Tone', 'sitestaffr' ); ?></label>
                                    <select id="sitestaffr-blog-run-tone">
                                        <?php foreach ( $blog_tone_options as $tone_value => $tone_label ) : ?>
                                            <option value="<?php echo esc_attr( $tone_value ); ?>" <?php selected( $blog_settings['tone'], $tone_value ); ?>><?php echo esc_html( $tone_label ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="sitestaffr-blog-form-field">
                                    <label for="sitestaffr-blog-run-wc-target"><?php esc_html_e( 'Target Word Count', 'sitestaffr' ); ?></label>
                                    <select id="sitestaffr-blog-run-wc-target">
                                        <?php foreach ( $blog_wc_options as $wc_value => $wc_label ) : ?>
                                            <option value="<?php echo esc_attr( $wc_value ); ?>" <?php selected( (int) $blog_settings['word_count_target'], (int) $wc_value ); ?>><?php echo esc_html( $wc_label ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="sitestaffr-blog-form-field">
                                    <label for="sitestaffr-blog-run-language"><?php esc_html_e( 'Language', 'sitestaffr' ); ?></label>
                                    <select id="sitestaffr-blog-run-language">
                                        <?php foreach ( $blog_language_options as $language_value => $language_label ) : ?>
                                            <option value="<?php echo esc_attr( $language_value ); ?>" <?php selected( $blog_language_default, $language_value ); ?>><?php echo esc_html( $language_label ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="sitestaffr-blog-form-field sitestaffr-toggle-row sitestaffr-blog-run-image-row">
                                    <label class="sitestaffr-toggle-switch">
                                        <input type="checkbox" id="sitestaffr-blog-run-image-gen" value="1" <?php checked( $blog_settings['image_generation'] ); ?> />
                                        <span class="sitestaffr-toggle-slider"></span>
                                    </label>
                                    <div class="sitestaffr-toggle-label">
                                        <span><?php esc_html_e( 'Generate featured image', 'sitestaffr' ); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if ( ! $has_post_credits ) : ?>
                            <p class="sitestaffr-blog-zero-copy">
                                <?php
                                if ( '' !== $budget_reset_label ) {
                                    printf(
                                        /* translators: %s: localized reset date */
                                        esc_html__( 'No post credits remain, so manual generation is disabled. More credits arrive on %s.', 'sitestaffr' ),
                                        esc_html( $budget_reset_label )
                                    );
                                } else {
                                    esc_html_e( 'No post credits remain this month, so manual generation is disabled.', 'sitestaffr' );
                                }
                                ?>
                            </p>
                        <?php endif; ?>

                        <div class="sitestaffr-blog-form-actions">
                            <button type="button" id="sitestaffr-blog-generate" class="button button-primary button-hero" <?php disabled( ! $has_post_credits ); ?>>
                                <span class="dashicons dashicons-edit-large" aria-hidden="true"></span>
                                <?php esc_html_e( 'Generate Post', 'sitestaffr' ); ?>
                            </button>
                            <span id="sitestaffr-blog-generate-status" class="sitestaffr-inline-status"></span>
                        </div>
                    </div>
                </div>

                <div id="sitestaffr-blog-progress" class="sitestaffr-blog-progress" style="display: none;">
                    <div class="sitestaffr-blog-progress-circle-wrap">
                        <svg class="sitestaffr-blog-progress-circle" viewBox="0 0 136 136">
                            <circle class="sitestaffr-blog-progress-track" cx="68" cy="68" r="60" fill="none" stroke-width="8" />
                            <circle class="sitestaffr-blog-progress-arc" cx="68" cy="68" r="60" fill="none" stroke-width="8" stroke-linecap="round" />
                        </svg>
                        <span class="sitestaffr-blog-progress-icon dashicons dashicons-welcome-learn-more" aria-hidden="true"></span>
                    </div>
                    <p class="sitestaffr-blog-progress-step"></p>
                </div>
            </div>
        </section>
    </div>

    <!-- Drafts Tab -->
    <div id="blog-tab-drafts" role="tabpanel" class="sitestaffr-agent-tabpanel sitestaffr-settings" aria-labelledby="blog-tab-btn-drafts" hidden>
        <section class="sitestaffr-settings-card">
            <header class="sitestaffr-settings-card-header">
                <h2>
                    <span class="dashicons dashicons-media-text" aria-hidden="true"></span>
                    <?php esc_html_e( 'Content Pipeline', 'sitestaffr' ); ?>
                    <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Upcoming Topics are AI-suggested ideas waiting to be written — generate one now or skip it for a replacement. Generated Posts shows every post the Blog Agent has created and its status.', 'sitestaffr' ); ?>">
                        <span class="dashicons dashicons-info" aria-hidden="true"></span>
                    </span>
                </h2>
            </header>
            <div class="sitestaffr-settings-card-body">
                <div id="sitestaffr-blog-drafts-list">
                    <?php if ( empty( $blog_jobs ) ) : ?>
                        <p class="sitestaffr-blog-empty"><?php esc_html_e( 'No posts generated yet. Use the New Post tab to create your first blog post.', 'sitestaffr' ); ?></p>
                    <?php else : ?>
                        <table class="widefat sitestaffr-blog-drafts-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Status', 'sitestaffr' ); ?></th>
                                    <th><?php esc_html_e( 'Topic', 'sitestaffr' ); ?></th>
                                    <th><?php esc_html_e( 'Keyword', 'sitestaffr' ); ?></th>
                                    <th><?php esc_html_e( 'Created', 'sitestaffr' ); ?></th>
                                    <th><?php esc_html_e( 'Actions', 'sitestaffr' ); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $blog_jobs as $job ) : ?>
                                    <?php
                                    // Prefer the CURRENT WP post title (reflects any edit); fall back to
                                    // the original generation topic when there is no post yet.
                                    $row_title = ( ! empty( $job->wp_post_id ) && get_the_title( $job->wp_post_id ) )
                                        ? get_the_title( $job->wp_post_id )
                                        : $job->topic;
                                    ?>
                                    <tr data-job-id="<?php echo (int) $job->id; ?>">
                                        <td>
                                            <?php if ( 'generating' === $job->status ) : ?>
                                                <span class="sitestaffr-blog-status is-generating"><span class="spinner is-active" style="float:none;margin:0 4px 0 0;"></span><?php esc_html_e( 'Generating', 'sitestaffr' ); ?></span>
                                            <?php elseif ( 'complete' === $job->status ) : ?>
                                                <span class="sitestaffr-blog-status is-complete"><?php esc_html_e( 'Ready', 'sitestaffr' ); ?></span>
                                            <?php elseif ( 'failed' === $job->status ) : ?>
                                                <span class="sitestaffr-blog-status is-failed"><?php esc_html_e( 'Failed', 'sitestaffr' ); ?></span>
                                            <?php else : ?>
                                                <span class="sitestaffr-blog-status"><?php echo esc_html( ucfirst( $job->status ) ); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo esc_html( $row_title ); ?></td>
                                        <td><?php echo esc_html( $job->keyword ); ?></td>
                                        <td><?php echo esc_html( mysql2date( 'M j, g:i a', $job->created_at ) ); ?></td>
                                        <td class="sitestaffr-blog-draft-actions">
                                            <?php if ( ! empty( $job->wp_post_id ) ) : ?>
                                                <a href="<?php echo esc_url( get_edit_post_link( $job->wp_post_id ) ); ?>" class="button button-small"><?php esc_html_e( 'Edit Draft', 'sitestaffr' ); ?></a>
                                                <?php if ( 'draft' === get_post_status( $job->wp_post_id ) ) : ?>
                                                    <button type="button" class="button button-small sitestaffr-blog-email-review" data-sitestaffr-email="review_link" data-id="<?php echo (int) $job->wp_post_id; ?>" title="<?php esc_attr_e( 'Email Review Link', 'sitestaffr' ); ?>" aria-label="<?php esc_attr_e( 'Email Review Link', 'sitestaffr' ); ?>"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="button" class="button button-small button-link-delete sitestaffr-blog-delete" data-id="<?php echo (int) $job->id; ?>"><?php esc_html_e( 'Delete', 'sitestaffr' ); ?></button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

    <!-- Settings Tab -->
    <div id="blog-tab-settings" role="tabpanel" class="sitestaffr-agent-tabpanel sitestaffr-settings" aria-labelledby="blog-tab-btn-settings" hidden>
        <section class="sitestaffr-settings-card">
            <header class="sitestaffr-settings-card-header">
                <h2>
                    <span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
                    <?php esc_html_e( 'Blog Agent Settings', 'sitestaffr' ); ?>
                </h2>
            </header>
            <div class="sitestaffr-settings-card-body">
                <div class="sitestaffr-blog-settings-form">
                    <div class="sitestaffr-blog-settings-section">
                        <h3>
                            <?php esc_html_e( 'Post Defaults', 'sitestaffr' ); ?>
                            <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Used as defaults for manual posts and Autopilot unless you override them for a single manual run.', 'sitestaffr' ); ?>">
                                <span class="dashicons dashicons-info" aria-hidden="true"></span>
                            </span>
                        </h3>

                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-tone"><?php esc_html_e( 'Content Tone', 'sitestaffr' ); ?></label>
                            <select id="sitestaffr-blog-tone">
                                <?php foreach ( $blog_tone_options as $tone_value => $tone_label ) : ?>
                                    <option value="<?php echo esc_attr( $tone_value ); ?>" <?php selected( $blog_settings['tone'], $tone_value ); ?>><?php echo esc_html( $tone_label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-wc-target"><?php esc_html_e( 'Target Word Count', 'sitestaffr' ); ?></label>
                            <select id="sitestaffr-blog-wc-target">
                                <?php foreach ( $blog_wc_options as $wc_value => $wc_label ) : ?>
                                    <option value="<?php echo esc_attr( $wc_value ); ?>" <?php selected( (int) $blog_settings['word_count_target'], (int) $wc_value ); ?>><?php echo esc_html( $wc_label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-language"><?php esc_html_e( 'Language', 'sitestaffr' ); ?></label>
                            <select id="sitestaffr-blog-language">
                                <?php foreach ( $blog_language_options as $language_value => $language_label ) : ?>
                                    <option value="<?php echo esc_attr( $language_value ); ?>" <?php selected( $blog_language_default, $language_value ); ?>><?php echo esc_html( $language_label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="sitestaffr-blog-settings-section">
                        <h3><?php esc_html_e( 'Content Preferences', 'sitestaffr' ); ?></h3>
                        <div class="sitestaffr-blog-form-field sitestaffr-toggle-row">
                            <label class="sitestaffr-toggle-switch">
                                <input type="checkbox" id="sitestaffr-blog-image-gen" value="1" <?php checked( $blog_settings['image_generation'] ); ?> />
                                <span class="sitestaffr-toggle-slider"></span>
                            </label>
                            <div class="sitestaffr-toggle-label">
                                <span>
                                    <?php esc_html_e( 'Generate featured images by default', 'sitestaffr' ); ?>
                                    <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Manual posts can override this per run. Autopilot uses this saved default.', 'sitestaffr' ); ?>">
                                        <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <?php if ( SiteStaffr_Blog_Manager::is_autopilot_allowed() ) : ?>
                    <div class="sitestaffr-blog-settings-section">
                        <h3>
                            <?php esc_html_e( 'Autopilot', 'sitestaffr' ); ?>
                            <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Let SiteStaffr generate posts on your selected days.', 'sitestaffr' ); ?>">
                                <span class="dashicons dashicons-info" aria-hidden="true"></span>
                            </span>
                        </h3>

                        <div class="sitestaffr-blog-form-field sitestaffr-toggle-row">
                            <label class="sitestaffr-toggle-switch">
                                <input type="checkbox" id="sitestaffr-blog-autopilot" value="1" <?php checked( $blog_settings['autopilot_enabled'] ); ?> />
                                <span class="sitestaffr-toggle-slider"></span>
                            </label>
                            <div class="sitestaffr-toggle-label">
                                <span>
                                    <?php esc_html_e( 'Enable Autopilot', 'sitestaffr' ); ?>
                                    <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Automatically generate blog posts on a schedule, within your plan\'s monthly post allowance.', 'sitestaffr' ); ?>">
                                        <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                    </span>
                                </span>
                            </div>
                        </div>

                        <div id="sitestaffr-blog-autopilot-options" <?php echo $blog_settings['autopilot_enabled'] ? '' : 'style="display:none;"'; ?>>
                            <div class="sitestaffr-blog-form-field">
                                <label><?php esc_html_e( 'Publish Days', 'sitestaffr' ); ?></label>
                                <div class="sitestaffr-blog-day-checkboxes">
                                    <?php
                                    $days          = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
                                    $selected_days = isset( $blog_settings['schedule_days'] ) ? $blog_settings['schedule_days'] : array( 'tuesday', 'thursday' );
                                    foreach ( $days as $day ) :
                                    ?>
                                        <label>
                                            <input type="checkbox" name="schedule_days[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $selected_days, true ) ); ?> />
                                            <?php echo esc_html( ucfirst( $day ) ); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="sitestaffr-blog-form-field">
                                <label for="sitestaffr-blog-schedule-time"><?php esc_html_e( 'Publish Time (Eastern Time)', 'sitestaffr' ); ?></label>
                                <input type="time" id="sitestaffr-blog-schedule-time" value="<?php echo esc_attr( $blog_settings['schedule_time'] ); ?>" />
                            </div>

                            <?php /* Topic approval toggle removed 1.23.14 — Skip on the Upcoming Topics list is the rejection mechanism. */ ?>

                            <?php $autopilot_delivery = ! empty( $blog_settings['review_by_email'] ) ? 'review' : 'publish'; ?>
                            <div class="sitestaffr-blog-form-field sitestaffr-blog-radio-group">
                                <label class="sitestaffr-blog-radio-group-label">
                                    <?php esc_html_e( 'When Autopilot generates a post', 'sitestaffr' ); ?>
                                    <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Choose one: publish automatically (you get an email with a preview), or have us email you a no-login link to review, edit, and publish it yourself.', 'sitestaffr' ); ?>">
                                        <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                    </span>
                                </label>
                                <label class="sitestaffr-blog-radio-row">
                                    <input type="radio" name="autopilot_delivery" value="publish" <?php checked( $autopilot_delivery, 'publish' ); ?> />
                                    <span><?php esc_html_e( 'Publish it automatically and email me a preview', 'sitestaffr' ); ?></span>
                                </label>
                                <label class="sitestaffr-blog-radio-row">
                                    <input type="radio" name="autopilot_delivery" value="review" <?php checked( $autopilot_delivery, 'review' ); ?> />
                                    <span><?php esc_html_e( 'Email me to review and publish it myself (saved as a draft, no login needed)', 'sitestaffr' ); ?></span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="sitestaffr-blog-form-actions">
                        <button type="button" id="sitestaffr-blog-save-settings" class="button button-primary">
                            <span class="dashicons dashicons-saved" aria-hidden="true"></span>
                            <?php esc_html_e( 'Save Settings', 'sitestaffr' ); ?>
                        </button>
                        <span id="sitestaffr-blog-settings-status" class="sitestaffr-inline-status"></span>
                    </div>

                </div>
            </div>
        </section>

        <!-- Blog email recipients — its own list + enable, separate from conversation
             notifications. Mirrors the Voice & Text agent's notification card. -->
        <section class="sitestaffr-settings-card sitestaffr-settings-card-email sitestaffr-email-notifications">
            <header class="sitestaffr-settings-card-header">
                <h2>
                    <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                    <?php esc_html_e( 'Email Notification Settings', 'sitestaffr' ); ?>
                </h2>
            </header>
            <div class="sitestaffr-settings-card-body">
                <?php
                $sitestaffr_blog_notif = get_option( 'sitestaffr_blog_notifications', array() );
                $blog_notif_enabled    = ! isset( $sitestaffr_blog_notif['enabled'] ) || $sitestaffr_blog_notif['enabled'];
                $blog_notif_email      = ! empty( $sitestaffr_blog_notif['email'] ) ? $sitestaffr_blog_notif['email'] : '';
                $blog_notif_cc         = ! empty( $sitestaffr_blog_notif['cc'] ) ? $sitestaffr_blog_notif['cc'] : '';
                ?>
                <div class="sitestaffr-email-layout">
                    <div class="sitestaffr-email-primary">
                        <div class="sitestaffr-email-row">
                            <div class="sitestaffr-email-row-label">
                                <label for="sitestaffr-blog-notif-enabled"><?php esc_html_e( 'Enable Notifications', 'sitestaffr' ); ?></label>
                            </div>
                            <div class="sitestaffr-email-row-control">
                                <label class="sitestaffr-email-checkbox-label">
                                    <input type="checkbox" id="sitestaffr-blog-notif-enabled" value="1" <?php checked( $blog_notif_enabled ); ?> />
                                    <?php esc_html_e( 'Send email notifications for blog posts', 'sitestaffr' ); ?>
                                </label>
                            </div>
                        </div>

                        <div class="sitestaffr-email-row">
                            <div class="sitestaffr-email-row-label">
                                <label for="sitestaffr-blog-notif-email"><?php esc_html_e( 'Notification Email', 'sitestaffr' ); ?></label>
                            </div>
                            <div class="sitestaffr-email-row-control">
                                <input type="email" id="sitestaffr-blog-notif-email" value="<?php echo esc_attr( $blog_notif_email ); ?>" class="regular-text" placeholder="blog@email.com" />
                            </div>
                        </div>

                        <div class="sitestaffr-email-row">
                            <div class="sitestaffr-email-row-label">
                                <label for="sitestaffr-blog-notif-cc"><?php esc_html_e( 'Additional Emails (CC)', 'sitestaffr' ); ?></label>
                                <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Separate multiple emails with commas. Up to 5 additional addresses can be CC\'d.', 'sitestaffr' ); ?>">
                                    <span class="dashicons dashicons-info" aria-hidden="true"></span>
                                </span>
                            </div>
                            <div class="sitestaffr-email-row-control">
                                <input type="text" id="sitestaffr-blog-notif-cc" value="<?php echo esc_attr( $blog_notif_cc ); ?>" class="regular-text sitestaffr-notification-cc-input" placeholder="manager@example.com, team@example.com" />
                            </div>
                        </div>

                        <div class="sitestaffr-email-row sitestaffr-email-row-actions">
                            <button type="button" id="sitestaffr-blog-notif-save" class="button button-primary">
                                <span class="dashicons dashicons-saved"></span>
                                <span class="sitestaffr-save-notif-text"><?php esc_html_e( 'Save Notification Settings', 'sitestaffr' ); ?></span>
                            </button>
                            <span id="sitestaffr-blog-notif-save-status" class="sitestaffr-inline-status" style="margin-left: 10px;"></span>
                        </div>
                    </div>

                    <aside class="sitestaffr-email-test-panel">
                        <h3><?php esc_html_e( 'Test Email Notifications', 'sitestaffr' ); ?></h3>
                        <p><?php esc_html_e( 'Send a test email to verify your notification settings are working correctly.', 'sitestaffr' ); ?></p>
                        <button type="button" id="sitestaffr-blog-notif-test" class="button button-secondary">
                            <span class="dashicons dashicons-email"></span>
                            <?php esc_html_e( 'Send Test Email', 'sitestaffr' ); ?>
                        </button>
                        <span id="sitestaffr-blog-notif-test-status" class="sitestaffr-inline-status"></span>
                    </aside>
                </div>
            </div>
        </section>
    </div>

    <!-- Blog Preview Lightbox -->
    <div id="sitestaffr-blog-preview-lightbox" class="sitestaffr-blog-lightbox" style="display: none;">
        <div class="sitestaffr-blog-lightbox-backdrop"></div>
        <div class="sitestaffr-blog-lightbox-dialog">
            <header class="sitestaffr-blog-lightbox-header">
                <h3 id="sitestaffr-blog-preview-title"></h3>
                <span id="sitestaffr-blog-preview-wc" class="sitestaffr-blog-lightbox-wc"></span>
            </header>
            <div class="sitestaffr-blog-lightbox-body" id="sitestaffr-blog-preview-body"></div>
            <footer class="sitestaffr-blog-lightbox-footer">
                <p id="sitestaffr-blog-preview-img-notice" style="display:none;margin:0 0 8px;color:#92400e;font-size:13px;"></p>
                <button id="sitestaffr-blog-preview-publish" type="button" class="button button-primary"><?php esc_html_e( 'Publish', 'sitestaffr' ); ?></button>
                <a id="sitestaffr-blog-preview-edit" href="#" class="button"><?php esc_html_e( 'Open in Editor', 'sitestaffr' ); ?></a>
                <button type="button" class="button sitestaffr-blog-lightbox-close"><?php esc_html_e( 'Close', 'sitestaffr' ); ?></button>
            </footer>
        </div>
    </div>

</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
