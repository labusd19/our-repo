<?php
/**
 * Plugin uninstaller
 */

namespace LdWpBackup\Core;

class Uninstaller {
    public static function uninstall() {
        // Remove database tables
        self::remove_tables();
        
        // Remove options
        self::remove_options();
        
        // Remove backup files
        self::remove_backup_files();
        
        // Clear cron jobs
        self::clear_cron_jobs();
    }
    
    private static function remove_tables() {
        global $wpdb;
        
        $tables = [
            $wpdb->prefix . 'ld_wp_backups',
            $wpdb->prefix . 'ld_wp_backup_logs'
        ];
        
        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS $table");
        }
    }
    
    private static function remove_options() {
        global $wpdb;
        
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ld_wp_backup_%'");
    }
    
    private static function remove_backup_files() {
        $backup_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup';
        
        if (file_exists($backup_dir)) {
            self::delete_directory($backup_dir);
        }
    }
    
    private static function delete_directory($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                self::delete_directory($path);
            } else {
                unlink($path);
            }
        }
        
        rmdir($dir);
    }
    
    private static function clear_cron_jobs() {
        $scheduled_hooks = [
            'ld_wp_backup_cleanup',
            'ld_wp_backup_scheduled'
        ];
        
        foreach ($scheduled_hooks as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }
}