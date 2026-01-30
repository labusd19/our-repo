<?php
/**
 * Cron Scheduler for automated backups
 */

namespace LdWpBackup\Scheduler;

use LdWpBackup\Backup\BackupManager;
use LdWpBackup\Utils\Logger;

class CronScheduler {
    private $backup_manager;
    private $logger;
    
    public function __construct() {
        // Initialize components lazily
        $this->init();
    }
    
    private function get_backup_manager() {
        if (!$this->backup_manager) {
            $this->backup_manager = new BackupManager();
        }
        return $this->backup_manager;
    }
    
    private function get_logger() {
        if (!$this->logger) {
            $this->logger = new Logger();
        }
        return $this->logger;
    }
    
    private function init() {
        // Hook into WordPress cron system
        add_action('ld_wp_backup_scheduled', [$this, 'run_scheduled_backup']);
        add_action('ld_wp_backup_cleanup', [$this, 'run_cleanup']);
        
        // Hook into settings changes to update schedules
        add_action('update_option_ld_wp_backup_scheduled_backup_enabled', [$this, 'update_backup_schedule'], 10, 2);
        add_action('update_option_ld_wp_backup_scheduled_backup_frequency', [$this, 'update_backup_schedule'], 10, 2);
        add_action('update_option_ld_wp_backup_scheduled_backup_time', [$this, 'update_backup_schedule'], 10, 2);
    }
    
    public function run_scheduled_backup() {
        $this->get_logger()->info('Starting scheduled backup');
        
        try {
            // Check if scheduled backups are enabled
            $enabled = get_option('ld_wp_backup_scheduled_backup_enabled', false);
            
            if (!$enabled) {
                $this->get_logger()->info('Scheduled backups are disabled, skipping');
                return;
            }
            
            // Start backup with default options
            $backup_id = $this->get_backup_manager()->start_backup([
                'type' => 'full',
                'scheduled' => true
            ]);
            
            $this->get_logger()->info('Scheduled backup started', ['backup_id' => $backup_id]);
            
            // Send notification if enabled
            $this->send_notification('started', $backup_id);
            
        } catch (\Exception $e) {
            $this->get_logger()->error('Scheduled backup failed to start', [
                'error' => $e->getMessage()
            ]);
            
            $this->send_notification('failed', null, $e->getMessage());
        }
    }
    
    public function run_cleanup() {
        $this->get_logger()->info('Starting scheduled cleanup');
        
        try {
            // Clean up old backups
            $this->cleanup_old_backups();
            
            // Clean up old logs
            $this->cleanup_old_logs();
            
            // Clean up temporary files
            $this->cleanup_temp_files();
            
            $this->get_logger()->info('Scheduled cleanup completed');
            
        } catch (\Exception $e) {
            $this->get_logger()->error('Scheduled cleanup failed', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    private function cleanup_old_backups() {
        $retention_days = get_option('ld_wp_backup_backup_retention_days', 30);
        $cutoff_date = wp_date('Y-m-d H:i:s', strtotime("-{$retention_days} days"));
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        
        // Get old backups
        $old_backups = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE created_at < %s AND status = 'completed'",
            $cutoff_date
        ), ARRAY_A);
        
        foreach ($old_backups as $backup) {
            try {
                $this->get_backup_manager()->delete_backup($backup['backup_id']);
                $this->get_logger()->info('Deleted old backup', ['backup_id' => $backup['backup_id']]);
            } catch (\Exception $e) {
                $this->get_logger()->error('Failed to delete old backup', [
                    'backup_id' => $backup['backup_id'],
                    'error' => $e->getMessage()
                ]);
            }
        }
    }
    
    private function cleanup_old_logs() {
        $log_retention_days = 30;
        $this->get_logger()->clear_logs('', $log_retention_days);
    }
    
    private function cleanup_temp_files() {
        $temp_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup/temp';
        
        if (!is_dir($temp_dir)) {
            return;
        }
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($temp_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        
        $cutoff_time = time() - (24 * 60 * 60); // 24 hours ago
        
        foreach ($iterator as $file) {
            if ($file->getMTime() < $cutoff_time) {
                if ($file->isDir()) {
                    rmdir($file->getRealPath());
                } else {
                    unlink($file->getRealPath());
                }
            }
        }
    }
    
    public function update_backup_schedule($old_value, $new_value) {
        // Clear existing schedule
        $this->clear_backup_schedule();
        
        // Set new schedule if enabled
        $enabled = get_option('ld_wp_backup_scheduled_backup_enabled', false);
        
        if ($enabled) {
            $this->schedule_backup();
        }
    }
    
    private function schedule_backup() {
        $frequency = get_option('ld_wp_backup_scheduled_backup_frequency', 'daily');
        $time = get_option('ld_wp_backup_scheduled_backup_time', '02:00');
        
        // Parse time
        list($hour, $minute) = explode(':', $time);
        
        // Calculate next run time
        $next_run = $this->calculate_next_run_time($frequency, $hour, $minute);
        
        // Schedule the event
        wp_schedule_event($next_run, $frequency, 'ld_wp_backup_scheduled');
        
        $this->logger->info('Backup scheduled', [
            'frequency' => $frequency,
            'time' => $time,
            'next_run' => wp_date('Y-m-d H:i:s', $next_run)
        ]);
    }
    
    private function calculate_next_run_time($frequency, $hour, $minute) {
        $now = current_time('timestamp');
        $today = wp_date('Y-m-d', $now);
        
        switch ($frequency) {
            case 'hourly':
                $next_run = strtotime(wp_date('Y-m-d H:00:00', $now) . ' +1 hour');
                break;
                
            case 'daily':
                $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00');
                if ($next_run <= $now) {
                    $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00 +1 day');
                }
                break;
                
            case 'weekly':
                // Run on the same day of the week
                $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00');
                if ($next_run <= $now) {
                    $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00 +1 week');
                }
                break;
                
            case 'monthly':
                // Run on the same day of the month
                $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00');
                if ($next_run <= $now) {
                    $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00 +1 month');
                }
                break;
                
            default:
                $next_run = strtotime($today . ' ' . $hour . ':' . $minute . ':00 +1 day');
        }
        
        return $next_run;
    }
    
    private function clear_backup_schedule() {
        $timestamp = wp_next_scheduled('ld_wp_backup_scheduled');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'ld_wp_backup_scheduled');
        }
    }
    
    private function send_notification($type, $backup_id = null, $error_message = null) {
        $notifications_enabled = get_option('ld_wp_backup_notifications_enabled', true);
        
        if (!$notifications_enabled) {
            return;
        }
        
        $email = get_option('ld_wp_backup_notification_email', get_option('admin_email'));
        $site_name = get_bloginfo('name');
        $site_url = home_url();
        
        switch ($type) {
            case 'started':
                $subject = sprintf(__('[%s] Backup Started', 'ld-wp-backup'), $site_name);
                $message = sprintf(
                    __("A scheduled backup has been started for %s.\n\nBackup ID: %s\nTime: %s\n\nYou will receive another notification when the backup is complete.", 'ld-wp-backup'),
                    $site_url,
                    $backup_id,
                    current_time('Y-m-d H:i:s')
                );
                break;
                
            case 'completed':
                $subject = sprintf(__('[%s] Backup Completed', 'ld-wp-backup'), $site_name);
                $message = sprintf(
                    __("The scheduled backup for %s has been completed successfully.\n\nBackup ID: %s\nTime: %s", 'ld-wp-backup'),
                    $site_url,
                    $backup_id,
                    current_time('Y-m-d H:i:s')
                );
                break;
                
            case 'failed':
                $subject = sprintf(__('[%s] Backup Failed', 'ld-wp-backup'), $site_name);
                $message = sprintf(
                    __("The scheduled backup for %s has failed.\n\nError: %s\nTime: %s\n\nPlease check your backup settings and try again.", 'ld-wp-backup'),
                    $site_url,
                    $error_message,
                    current_time('Y-m-d H:i:s')
                );
                break;
                
            default:
                return;
        }
        
        wp_mail($email, $subject, $message);
    }
    
    public function get_next_scheduled_backup() {
        $timestamp = wp_next_scheduled('ld_wp_backup_scheduled');
        
        if ($timestamp) {
            return [
                'timestamp' => $timestamp,
                'formatted' => wp_date('Y-m-d H:i:s', $timestamp),
                'human_readable' => human_time_diff($timestamp, current_time('timestamp'))
            ];
        }
        
        return null;
    }
    
    public function get_backup_schedule_info() {
        $enabled = get_option('ld_wp_backup_scheduled_backup_enabled', false);
        $frequency = get_option('ld_wp_backup_scheduled_backup_frequency', 'daily');
        $time = get_option('ld_wp_backup_scheduled_backup_time', '02:00');
        
        return [
            'enabled' => $enabled,
            'frequency' => $frequency,
            'time' => $time,
            'next_run' => $this->get_next_scheduled_backup()
        ];
    }
}