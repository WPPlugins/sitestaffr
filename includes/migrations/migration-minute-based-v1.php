<?php
/**
 * Database Migration: Minute-Based Billing System
 *
 * Dual-quota model: included minutes reset monthly, purchased minutes roll over
 * indefinitely. Calls under 30 seconds do not deduct minutes; included minutes
 * are consumed before purchased ones.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes/migrations
 */

/** Database migration for minute-based billing: tables, call columns, quota options. */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter
class SiteStaffr_Migration_Minute_Based_V1 {

    private static $version = '1.0.0';

    /** Run the migration. Idempotent: safe to run multiple times. */
    public static function up() {
        global $wpdb;

        SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Starting minute-based billing migration v' . self::$version );

        $migration_success = true;

        if ( ! self::create_billing_transactions_table() ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to create billing_transactions table' );
            $migration_success = false;
        }

        if ( ! self::create_ai_metrics_table() ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to create ai_metrics table' );
            $migration_success = false;
        }

        if ( ! self::add_calls_table_columns() ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to add columns to calls table' );
            $migration_success = false;
        }

        if ( ! self::init_subscription_settings() ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to initialize subscription settings' );
            $migration_success = false;
        }

        if ( ! self::init_minute_balance() ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to initialize minute balance' );
            $migration_success = false;
        }

        if ( $migration_success ) {
            update_option( 'sitestaffr_db_version', self::$version );
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Successfully completed migration v' . self::$version );
            return true;
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Migration completed with errors' );
            return false;
        }
    }

    /** Roll back the migration. CAUTION: drops tables and columns, deleting billing and metrics data. */
    public static function down() {
        global $wpdb;

        SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Rolling back minute-based billing migration v' . self::$version );

        $billing_table = $wpdb->prefix . 'phoneease_billing_transactions';
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $billing_table ) );
        SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Dropped table ' . $billing_table );

        $metrics_table = $wpdb->prefix . 'phoneease_ai_metrics';
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $metrics_table ) );
        SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Dropped table ' . $metrics_table );

        $calls_table  = $wpdb->prefix . 'phoneease_calls';
        $drop_columns = array( 'billable_minutes', 'minute_quota_exceeded', 'deducted_from' );

        foreach ( $drop_columns as $col_name ) {
            $column_exists = $wpdb->get_results(
                $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $calls_table, $col_name )
            );

            if ( ! empty( $column_exists ) ) {
                $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN %i', $calls_table, $col_name ) );
                SiteStaffr_Logger::legacy( "SiteStaffr Migration: Dropped column {$col_name} from calls table" );
            }
        }

        delete_option( 'sitestaffr_subscription' );
        delete_option( 'sitestaffr_minute_balance' );
        SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Removed subscription and minute balance options' );

        update_option( 'sitestaffr_db_version', '0.9.0' );
        SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Rollback complete' );

        return true;
    }

    /** Create billing_transactions table (subscriptions, purchases, refunds). */
    private static function create_billing_transactions_table() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_billing_transactions';

        $table_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
        );

        if ( $table_exists === $table_name ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Table {$table_name} already exists, skipping" );
            return true;
        }

        $charset_collate = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id),
            user_id BIGINT UNSIGNED NOT NULL,
            transaction_type VARCHAR(20) NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            minutes_added INT NOT NULL DEFAULT 0,
            description TEXT NULL,
            stripe_transaction_id VARCHAR(100) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_transaction_type (transaction_type),
            INDEX idx_created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        $table_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
        );

        if ( $table_exists === $table_name ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Successfully created table {$table_name}" );
            return true;
        } else {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Failed to create table {$table_name} - " . $wpdb->last_error );
            return false;
        }
    }

    /** Create ai_metrics table (token usage and cost for AI operations). */
    private static function create_ai_metrics_table() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_ai_metrics';

        $table_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
        );

        if ( $table_exists === $table_name ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Table {$table_name} already exists, skipping" );
            return true;
        }

        $charset_collate = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $calls_table = $wpdb->prefix . 'phoneease_calls';

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id),
            call_id BIGINT UNSIGNED NOT NULL,
            metric_type VARCHAR(20) NOT NULL,
            tokens_input INT UNSIGNED NOT NULL DEFAULT 0,
            tokens_output INT UNSIGNED NOT NULL DEFAULT 0,
            tokens_cached INT UNSIGNED NOT NULL DEFAULT 0,
            cost DECIMAL(10,6) NOT NULL DEFAULT 0.000000,
            model_used VARCHAR(100) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_call_id (call_id),
            INDEX idx_metric_type (metric_type),
            INDEX idx_created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        $table_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
        );

        if ( $table_exists === $table_name ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Successfully created table {$table_name}" );
            return true;
        } else {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Failed to create table {$table_name} - " . $wpdb->last_error );
            return false;
        }
    }

    /**
     * Add billing columns to calls table:
     * - billable_minutes: minutes charged (excludes calls under 30s)
     * - minute_quota_exceeded: call blocked because no minutes were left
     * - deducted_from: which quota was used ('included' or 'purchased')
     */
    private static function add_calls_table_columns() {
        global $wpdb;

        $calls_table = $wpdb->prefix . 'phoneease_calls';
        $success = true;

        /*
         * Dynamic table identifiers in this migration path are trusted values
         * based on $wpdb->prefix and fixed column names.
         */
        $table_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $calls_table ) )
        );

        if ( $table_exists !== $calls_table ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Migration: Calls table does not exist, cannot add columns" );
            return false;
        }

        $column_exists = $wpdb->get_results(
            $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $calls_table, 'billable_minutes' )
        );

        if ( empty( $column_exists ) ) {
            $result = $wpdb->query(
                $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN billable_minutes DECIMAL(10,2) DEFAULT 0.00 AFTER call_duration', $calls_table )
            );

            if ( $result === false ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to add billable_minutes column - ' . $wpdb->last_error );
                $success = false;
            } else {
                SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Successfully added billable_minutes column' );
            }
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: billable_minutes column already exists, skipping' );
        }

        $column_exists = $wpdb->get_results(
            $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $calls_table, 'minute_quota_exceeded' )
        );

        if ( empty( $column_exists ) ) {
            $result = $wpdb->query(
                $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN minute_quota_exceeded TINYINT(1) DEFAULT 0 AFTER billable_minutes', $calls_table )
            );

            if ( $result === false ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to add minute_quota_exceeded column - ' . $wpdb->last_error );
                $success = false;
            } else {
                SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Successfully added minute_quota_exceeded column' );
            }
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: minute_quota_exceeded column already exists, skipping' );
        }

        $column_exists = $wpdb->get_results(
            $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $calls_table, 'deducted_from' )
        );

        if ( empty( $column_exists ) ) {
            $result = $wpdb->query(
                $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN deducted_from VARCHAR(20) NULL AFTER minute_quota_exceeded', $calls_table )
            );

            if ( $result === false ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to add deducted_from column - ' . $wpdb->last_error );
                $success = false;
            } else {
                SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Successfully added deducted_from column' );
            }
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: deducted_from column already exists, skipping' );
        }

        return $success;
    }

    /**
     * Included minutes for the Starter plan, from the plan table (the only copy).
     *
     * This migration once seeded a hardcoded 300 for every plan, which on a fresh
     * Starter site read as "300 of 100 voice minutes left".
     */
    private static function starter_included_minutes() {
        if ( ! class_exists( 'SiteStaffr_Usage_Manager' ) ) {
            require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-manager.php';
        }
        return SiteStaffr_Usage_Manager::plan_quota_minutes( 'starter' );
    }

    /** Seed subscription settings for new installs; existing settings are preserved. */
    private static function init_subscription_settings() {
        $existing_subscription = get_option( 'sitestaffr_subscription' );

        if ( $existing_subscription !== false ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Subscription settings already exist, skipping initialization' );
            return true;
        }

        $default_subscription = array(
            'plan'                   => 'starter',
            'status'                 => 'active',
            'monthly_price'          => 29.00,
            'included_minutes'       => self::starter_included_minutes(),
            'billing_cycle_start'    => current_time( 'Y-m-d' ),
            'next_billing_date'      => current_datetime()->modify( '+1 month' )->format( 'Y-m-d' ),
            'stripe_subscription_id' => null,
        );

        $result = add_option( 'sitestaffr_subscription', $default_subscription, '', 'no' );

        if ( $result ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Successfully initialized subscription settings' );
            return true;
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to initialize subscription settings' );
            return false;
        }
    }

    /** Seed the minute balance for new installs; an existing balance is preserved. */
    private static function init_minute_balance() {
        $existing_balance = get_option( 'sitestaffr_minute_balance' );

        if ( $existing_balance !== false ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Minute balance already exists, skipping initialization' );
            return true;
        }

        $default_balance = array(
            'included_minutes_remaining'       => self::starter_included_minutes(),
            'purchased_minutes_remaining'      => 0,
            'last_reset_date'                  => current_time( 'Y-m-d' ),
            'total_included_used_this_period'  => 0,
            'total_purchased_used_lifetime'    => 0,
        );

        $result = add_option( 'sitestaffr_minute_balance', $default_balance, '', 'no' );

        if ( $result ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Successfully initialized minute balance with ' . $default_balance['included_minutes_remaining'] . ' included minutes' );
            return true;
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Migration: Failed to initialize minute balance' );
            return false;
        }
    }

    public static function get_version() {
        return self::$version;
    }
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter
