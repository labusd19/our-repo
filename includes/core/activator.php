<?php
/**
 * Plugin activation handler
 */

namespace LdWpBackup\Core;

class Activator {
    public static function activate() {
        // Create database tables
        self::create_tables();
        
        // Create backup directory
        self::create_backup_directory();
        
        // Set default options
        self::set_default_options();
        
        // Schedule cron jobs
        self::schedule_cron_jobs();
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    private static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Backups table
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            backup_id varchar(255) NOT NULL,
            name varchar(255) NOT NULL,
            type varchar(50) NOT NULL DEFAULT 'full',
            status varchar(50) NOT NULL DEFAULT 'pending',
            size bigint(20) DEFAULT 0,
            file_path text,
            cloud_provider varchar(50) DEFAULT NULL,
            cloud_path text DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            completed_at datetime DEFAULT NULL,
            error_message text DEFAULT NULL,
            metadata longtext DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY backup_id (backup_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        // Backup logs table
        $logs_table = $wpdb->prefix . 'ld_wp_backup_logs';
        $logs_sql = "CREATE TABLE $logs_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            backup_id varchar(255) NOT NULL,
            level varchar(20) NOT NULL DEFAULT 'info',
            message text NOT NULL,
            context longtext DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY backup_id (backup_id),
            KEY level (level),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        dbDelta($logs_sql);
    }
    
    private static function create_backup_directory() {
        $backup_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup';
        
        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir);
        }
        
        // Create .htaccess to protect backup files
        $htaccess_file = $backup_dir . '/.htaccess';
        if (!file_exists($htaccess_file)) {
            $htaccess_content = "Order deny,allow\nDeny from all\n";
            file_put_contents($htaccess_file, $htaccess_content);
        }
        
        // Create index.php to prevent directory listing
        $index_file = $backup_dir . '/index.php';
        if (!file_exists($index_file)) {
            file_put_contents($index_file, '<?php // Silence is golden');
        }
    }
    
    private static function set_default_options() {
        $default_options = [
            'backup_retention_days' => 30,
            'backup_compression' => 'gzip',
            'backup_encryption' => false,
            'backup_include_uploads' => true,
            'backup_include_themes' => true,
            'backup_include_plugins' => true,
            'backup_include_database' => true,
            'backup_exclude_cache' => true,
            'backup_exclude_logs' => true,
            'backup_exclude_tmp' => true,
            'cloud_storage_enabled' => false,
            'cloud_storage_provider' => '',
            'cloud_storage_config' => [],
            'scheduled_backup_enabled' => false,
            'scheduled_backup_frequency' => 'daily',
            'scheduled_backup_time' => '02:00',
            'notifications_enabled' => true,
            'notification_email' => get_option('admin_email'),
            'max_execution_time' => 300,
            'memory_limit' => '256M',
            'chunk_size' => 1024 * 1024 * 10, // 10MB chunks
        ];
        
        foreach ($default_options as $key => $value) {
            $option_name = 'ld_wp_backup_' . $key;
            if (get_option($option_name) === false) {
                add_option($option_name, $value);
            }
        }
    }
    
    private static function schedule_cron_jobs() {
        // Schedule cleanup job
        if (!wp_next_scheduled('ld_wp_backup_cleanup')) {
            wp_schedule_event(time(), 'daily', 'ld_wp_backup_cleanup');
        }
        
        // Schedule backup job if enabled
        $scheduled_enabled = get_option('ld_wp_backup_scheduled_backup_enabled', false);
        if ($scheduled_enabled) {
            $frequency = get_option('ld_wp_backup_scheduled_backup_frequency', 'daily');
            if (!wp_next_scheduled('ld_wp_backup_scheduled')) {
                wp_schedule_event(time(), $frequency, 'ld_wp_backup_scheduled');
            }
        }
    }
}