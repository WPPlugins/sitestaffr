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
$blog_settings         = SiteStaffr_Blog_Manager::get_settings();
$blog_jobs             = SiteStaffr_Blog_Manager::get_all_jobs();
$topic_remaining       = max( 0, (int) $blog_settings['topic_budget'] - (int) $blog_settings['topic_budget_used'] );
$post_budget           = max( 0, (int) $blog_settings['post_budget'] );
$post_remaining        = max( 0, $post_budget - (int) $blog_settings['post_budget_used'] );
$has_post_credits      = $post_remaining > 0;
$has_topic_credits     = $topic_remaining > 0;
$low_post_threshold    = max( 2, (int) ceil( $post_budget * 0.25 ) );
$has_low_post_credits  = $has_post_credits && $post_remaining <= $low_post_threshold;
$usage_state_class     = $has_post_credits ? ( $has_low_post_credits ? 'is-low' : '' ) : 'is-zero';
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
if ( ! empty( $blog_settings['autopilot_enabled'] ) && ! empty( $blog_settings['next_due_at'] ) ) {
    $next_due_timestamp = strtotime( (string) $blog_settings['next_due_at'] );
    $next_due_label     = $next_due_timestamp ? wp_date( 'M j, Y g:i a T', $next_due_timestamp ) : (string) $blog_settings['next_due_at'];
}
?>

<div class="sitestaffr-blog-agent">

    <section class="sitestaffr-blog-usage sitestaffr-blog-usage-global <?php echo esc_attr( $usage_state_class ); ?>" aria-label="<?php esc_attr_e( 'Blog Agent monthly usage', 'sitestaffr' ); ?>">
        <div class="sitestaffr-blog-usage-primary">
            <span class="sitestaffr-blog-usage-label"><?php esc_html_e( 'Posts remaining', 'sitestaffr' ); ?></span>
            <strong class="sitestaffr-blog-usage-number"><?php echo esc_html( $post_remaining ); ?></strong>
            <span class="sitestaffr-blog-usage-total">
                <?php
                printf(
                    /* translators: %d: total monthly post credits */
                    esc_html__( 'of %d this month', 'sitestaffr' ),
                    (int) $blog_settings['post_budget']
                );
                ?>
            </span>
        </div>
        <div class="sitestaffr-blog-usage-secondary">
            <span>
                <strong><?php esc_html_e( 'Topics:', 'sitestaffr' ); ?></strong>
                <?php
                printf(
                    /* translators: %1$d: remaining, %2$d: total */
                    esc_html__( '%1$d of %2$d remaining', 'sitestaffr' ),
                    $topic_remaining,
                    (int) $blog_settings['topic_budget']
                );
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
            <p class="sitestaffr-blog-usage-warning"><?php esc_html_e( 'You have used all monthly Blog Agent post credits. New manual posts are paused until credits reset or more posts are added.', 'sitestaffr' ); ?></p>
        <?php elseif ( $has_low_post_credits ) : ?>
            <p class="sitestaffr-blog-usage-warning"><?php esc_html_e( "You're running low on monthly Blog Agent post credits.", 'sitestaffr' ); ?></p>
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
                </h2>
            </header>
            <div class="sitestaffr-settings-card-body">
                <div id="sitestaffr-blog-form-content">
                    <p><?php esc_html_e( 'Enter a topic and optional keyword. The AI will research competitors, create an SEO-optimized post, and save manual posts as WordPress drafts for your review.', 'sitestaffr' ); ?></p>

                    <div class="sitestaffr-blog-form">
                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-topic"><?php esc_html_e( 'Topic', 'sitestaffr' ); ?></label>
                            <input type="text" id="sitestaffr-blog-topic" class="regular-text" placeholder="<?php esc_attr_e( 'e.g., How Much Do Dental Implants Cost in 2026?', 'sitestaffr' ); ?>" />
                        </div>

                        <div class="sitestaffr-blog-form-field">
                            <label for="sitestaffr-blog-keyword"><?php esc_html_e( 'Target Keyword', 'sitestaffr' ); ?></label>
                            <input type="text" id="sitestaffr-blog-keyword" class="regular-text" placeholder="<?php esc_attr_e( 'e.g., dental implant cost', 'sitestaffr' ); ?>" />
                            <p class="description"><?php esc_html_e( 'Optional, but recommended for stronger SEO focus.', 'sitestaffr' ); ?></p>
                        </div>

                        <div class="sitestaffr-blog-options-panel">
                            <h3><?php esc_html_e( 'Post Options', 'sitestaffr' ); ?></h3>
                            <p class="description"><?php esc_html_e( 'These settings apply to this post only and start with your saved defaults.', 'sitestaffr' ); ?></p>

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
                            <p class="sitestaffr-blog-zero-copy"><?php esc_html_e( 'No post credits remain this month, so manual generation is disabled.', 'sitestaffr' ); ?></p>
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
                    <?php esc_html_e( 'Generated Drafts', 'sitestaffr' ); ?>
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
                                        <td><?php echo esc_html( $job->topic ); ?></td>
                                        <td><?php echo esc_html( $job->keyword ); ?></td>
                                        <td><?php echo esc_html( mysql2date( 'M j, Y g:i a', $job->created_at ) ); ?></td>
                                        <td class="sitestaffr-blog-draft-actions">
                                            <?php if ( ! empty( $job->wp_post_id ) ) : ?>
                                                <a href="<?php echo esc_url( get_edit_post_link( $job->wp_post_id ) ); ?>" class="button button-small"><?php esc_html_e( 'Edit Draft', 'sitestaffr' ); ?></a>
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
                        <h3><?php esc_html_e( 'Post Defaults', 'sitestaffr' ); ?></h3>
                        <p class="description"><?php esc_html_e( 'Used as defaults for manual posts and Autopilot unless you override them for a single manual run.', 'sitestaffr' ); ?></p>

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
                                <span><?php esc_html_e( 'Generate featured images by default', 'sitestaffr' ); ?></span>
                                <span class="description"><?php esc_html_e( 'Manual posts can override this per run. Autopilot uses this saved default.', 'sitestaffr' ); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="sitestaffr-blog-settings-section">
                        <h3><?php esc_html_e( 'Autopilot', 'sitestaffr' ); ?></h3>
                        <p class="description"><?php esc_html_e( 'Let SiteStaffr generate posts on your selected days.', 'sitestaffr' ); ?></p>

                        <div class="sitestaffr-blog-form-field sitestaffr-toggle-row">
                            <label class="sitestaffr-toggle-switch">
                                <input type="checkbox" id="sitestaffr-blog-autopilot" value="1" <?php checked( $blog_settings['autopilot_enabled'] ); ?> />
                                <span class="sitestaffr-toggle-slider"></span>
                            </label>
                            <div class="sitestaffr-toggle-label">
                                <span><?php esc_html_e( 'Enable Autopilot', 'sitestaffr' ); ?></span>
                                <span class="description"><?php esc_html_e( 'Automatically generate blog posts on a schedule.', 'sitestaffr' ); ?></span>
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
                                <label for="sitestaffr-blog-schedule-time"><?php esc_html_e( 'Publish Time (EST)', 'sitestaffr' ); ?></label>
                                <input type="time" id="sitestaffr-blog-schedule-time" value="<?php echo esc_attr( $blog_settings['schedule_time'] ); ?>" />
                            </div>

                            <div class="sitestaffr-blog-form-field sitestaffr-toggle-row">
                                <label class="sitestaffr-toggle-switch">
                                    <input type="checkbox" id="sitestaffr-blog-topic-approval-manual" value="1" <?php checked( $blog_settings['topic_approval'], 'manual' ); ?> />
                                    <span class="sitestaffr-toggle-slider"></span>
                                </label>
                                <div class="sitestaffr-toggle-label">
                                    <span><?php esc_html_e( 'Require approval for Autopilot topics', 'sitestaffr' ); ?></span>
                                    <span class="description"><?php esc_html_e( 'When enabled, generated topics wait for your approval before posts are created.', 'sitestaffr' ); ?></span>
                                </div>
                            </div>

                            <div class="sitestaffr-blog-form-field sitestaffr-toggle-row">
                                <label class="sitestaffr-toggle-switch">
                                    <input type="checkbox" id="sitestaffr-blog-auto-publish" value="1" <?php checked( $blog_settings['auto_publish'] ); ?> />
                                    <span class="sitestaffr-toggle-slider"></span>
                                </label>
                                <div class="sitestaffr-toggle-label">
                                    <span><?php esc_html_e( 'Auto-publish Autopilot posts', 'sitestaffr' ); ?></span>
                                    <span class="description"><?php esc_html_e( 'When disabled, Autopilot posts are saved as drafts for your review.', 'sitestaffr' ); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="sitestaffr-blog-form-actions">
                        <button type="button" id="sitestaffr-blog-save-settings" class="button button-primary">
                            <span class="dashicons dashicons-saved" aria-hidden="true"></span>
                            <?php esc_html_e( 'Save Settings', 'sitestaffr' ); ?>
                        </button>
                        <span id="sitestaffr-blog-settings-status" class="sitestaffr-inline-status"></span>
                    </div>

                    <?php if ( defined( 'SITESTAFFR_BLOG_AGENT_ENABLED' ) && SITESTAFFR_BLOG_AGENT_ENABLED ) : ?>
                        <div class="sitestaffr-blog-card" style="margin-top:24px;border-top:3px solid #e0a000;">
                            <h3><?php esc_html_e( 'Image Upload Smoke Test', 'sitestaffr' ); ?></h3>
                            <p class="description">
                                <?php esc_html_e( 'Dev/staging diagnostic: creates a clearly labeled draft with a tiny test featured image using the same WordPress media-library attachment path as Blog Agent inline images. Use this before running a full generation.', 'sitestaffr' ); ?>
                            </p>
                            <button type="button" id="sitestaffr-blog-smoke-test-btn" class="button button-secondary">
                                <?php esc_html_e( 'Run Image Upload Smoke Test', 'sitestaffr' ); ?>
                            </button>
                            <div id="sitestaffr-blog-smoke-test-result" style="margin-top:10px;"></div>
                        </div>
                        <script>
                        jQuery(function($) {
                            $('#sitestaffr-blog-smoke-test-btn').on('click', function() {
                                var $btn = $(this);
                                var $result = $('#sitestaffr-blog-smoke-test-result');
                                $btn.prop('disabled', true);
                                $result.css('color', '#4b5563').text('Running smoke test...');
                                $.post(ajaxurl, {
                                    action: 'sitestaffr_blog_smoke_test',
                                    nonce: sitestaffrBlogData.nonces.blog
                                }).done(function(response) {
                                    if (response && response.success && response.data) {
                                        var html = '<strong>PASS</strong>: ' + $('<span>').text(response.data.message || 'Smoke test passed.').html();
                                        html += '<br>Post ID: ' + response.data.wp_post_id + ' · Attachment ID: ' + response.data.attachment_id;
                                        if (response.data.edit_url) {
                                            html += ' · <a href="' + response.data.edit_url + '">Open test draft</a>';
                                        }
                                        $result.css('color', '#047857').html(html);
                                    } else {
                                        var message = response && response.data && response.data.message ? response.data.message : 'Smoke test failed.';
                                        $result.css('color', '#b91c1c').text('FAIL: ' + message);
                                    }
                                }).fail(function(xhr) {
                                    $result.css('color', '#b91c1c').text('FAIL: request failed (' + xhr.status + ').');
                                }).always(function() {
                                    $btn.prop('disabled', false);
                                });
                            });
                        });
                        </script>
                    <?php endif; ?>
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
                <a id="sitestaffr-blog-preview-edit" href="#" class="button button-primary"><?php esc_html_e( 'Open in Editor', 'sitestaffr' ); ?></a>
                <button type="button" class="button sitestaffr-blog-lightbox-close"><?php esc_html_e( 'Close', 'sitestaffr' ); ?></button>
            </footer>
        </div>
    </div>

</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
