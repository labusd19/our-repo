<?php
/**
 * Plugin deactivation handler
 */

namespace LdWpBackup\Core;

class Deactivator {
    public static function deactivate() {
        // Clear scheduled cron jobs
        self::clear_cron_jobs();
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    private static function clear_cron_jobs() {
        $scheduled_hooks = [
            'ld_wp_backup_cleanup',
            'ld_wp_backup_scheduled'
        ];
        
        foreach ($scheduled_hooks as $hook) {
            $timestamp = wp_next_scheduled($hook);
            if ($timestamp) {
                wp_unschedule_event($timestamp, $hook);
            }
        }
    }
}