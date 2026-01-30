<?php
/**
 * Settings management class
 */

namespace LdWpBackup\Admin;

class Settings {
    private $settings = [];
    
    public function __construct() {
        // No initialization at all to prevent memory issues
    }
    
    private function get_default($key) {
        $defaults = [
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
            'notification_email' => '',
            'max_execution_time' => 300,
            'memory_limit' => '256M',
            'chunk_size' => 10485760, // 10MB
        ];
        
        return isset($defaults[$key]) ? $defaults[$key] : null;
    }
    
    public function get($key, $default = null) {
        // Lazy load individual settings
        if (!isset($this->settings[$key])) {
            $option_name = 'ld_wp_backup_' . $key;
            $setting_default = $this->get_default($key);
            
            if ($setting_default === null) {
                $setting_default = $default;
            }
            
            // Special handling for notification_email
            if ($key === 'notification_email' && empty($setting_default)) {
                $setting_default = get_option('admin_email');
            }
            
            $this->settings[$key] = get_option($option_name, $setting_default);
        }
        
        return $this->settings[$key];
    }
    
    public function set($key, $value) {
        $this->settings[$key] = $value;
        update_option('ld_wp_backup_' . $key, $value);
    }
    
    public function get_all() {
        // Only load settings that are actually needed
        $keys = [
            'backup_retention_days', 'backup_compression', 'backup_encryption',
            'backup_include_uploads', 'backup_include_themes', 'backup_include_plugins',
            'backup_include_database', 'backup_exclude_cache', 'backup_exclude_logs',
            'backup_exclude_tmp', 'cloud_storage_enabled', 'cloud_storage_provider',
            'cloud_storage_config', 'scheduled_backup_enabled', 'scheduled_backup_frequency',
            'scheduled_backup_time', 'notifications_enabled', 'notification_email',
            'max_execution_time', 'memory_limit', 'chunk_size'
        ];
        
        $all_settings = [];
        foreach ($keys as $key) {
            $all_settings[$key] = $this->get($key);
        }
        
        return $all_settings;
    }
    
    public function validate_settings($settings) {
        $errors = [];
        
        // Validate retention days
        if (isset($settings['backup_retention_days'])) {
            $retention_days = intval($settings['backup_retention_days']);
            if ($retention_days < 1 || $retention_days > 365) {
                $errors[] = __('Backup retention days must be between 1 and 365', 'ld-wp-backup');
            }
        }
        
        // Validate compression
        if (isset($settings['backup_compression'])) {
            $allowed_compression = ['none', 'gzip', 'bzip2'];
            if (!in_array($settings['backup_compression'], $allowed_compression)) {
                $errors[] = __('Invalid compression method', 'ld-wp-backup');
            }
        }
        
        // Validate email
        if (isset($settings['notification_email'])) {
            if (!is_email($settings['notification_email'])) {
                $errors[] = __('Invalid notification email address', 'ld-wp-backup');
            }
        }
        
        // Validate time format
        if (isset($settings['scheduled_backup_time'])) {
            if (!preg_match('/^\d{2}:\d{2}$/', $settings['scheduled_backup_time'])) {
                $errors[] = __('Invalid time format. Use HH:MM', 'ld-wp-backup');
            }
        }
        
        // Validate memory limit
        if (isset($settings['memory_limit'])) {
            if (!preg_match('/^\d+[MG]$/', $settings['memory_limit'])) {
                $errors[] = __('Invalid memory limit format. Use format like 256M or 1G', 'ld-wp-backup');
            }
        }
        
        return $errors;
    }
    
    public function export_settings() {
        return json_encode($this->get_all(), JSON_PRETTY_PRINT);
    }
    
    public function import_settings($json_data) {
        $imported_settings = json_decode($json_data, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('Invalid JSON data');
        }
        
        $errors = $this->validate_settings($imported_settings);
        
        if (!empty($errors)) {
            throw new \Exception('Invalid settings: ' . implode(', ', $errors));
        }
        
        foreach ($imported_settings as $key => $value) {
            $this->set($key, $value);
        }
        
        return true;
    }
    
    public function reset_to_defaults() {
        $keys = [
            'backup_retention_days', 'backup_compression', 'backup_encryption',
            'backup_include_uploads', 'backup_include_themes', 'backup_include_plugins',
            'backup_include_database', 'backup_exclude_cache', 'backup_exclude_logs',
            'backup_exclude_tmp', 'cloud_storage_enabled', 'cloud_storage_provider',
            'cloud_storage_config', 'scheduled_backup_enabled', 'scheduled_backup_frequency',
            'scheduled_backup_time', 'notifications_enabled', 'notification_email',
            'max_execution_time', 'memory_limit', 'chunk_size'
        ];
        
        foreach ($keys as $key) {
            $default = $this->get_default($key);
            if ($key === 'notification_email' && empty($default)) {
                $default = get_option('admin_email');
            }
            $this->set($key, $default);
        }
    }
}