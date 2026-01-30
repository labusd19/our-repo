<?php
/**
 * Logger utility class
 */

namespace LdWpBackup\Utils;

class Logger {
    private $log_levels = [
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3,
        'critical' => 4
    ];
    
    public function __construct() {
        // Initialize logger
    }
    
    public function debug($message, $context = []) {
        $this->log('debug', $message, $context);
    }
    
    public function info($message, $context = []) {
        $this->log('info', $message, $context);
    }
    
    public function warning($message, $context = []) {
        $this->log('warning', $message, $context);
    }
    
    public function error($message, $context = []) {
        $this->log('error', $message, $context);
    }
    
    public function critical($message, $context = []) {
        $this->log('critical', $message, $context);
    }
    
    private function log($level, $message, $context = []) {
        $backup_id = $context['backup_id'] ?? '';
        
        // Store in database
        $this->store_log($backup_id, $level, $message, $context);
        
        // Also log to WordPress debug log if enabled
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            $formatted_message = sprintf(
                '[LD WP Backup] [%s] %s %s',
                strtoupper($level),
                $message,
                !empty($context) ? json_encode($context) : ''
            );
            
            error_log($formatted_message);
        }
    }
    
    private function store_log($backup_id, $level, $message, $context) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backup_logs';
        
        $wpdb->insert(
            $table_name,
            [
                'backup_id' => $backup_id,
                'level' => $level,
                'message' => $message,
                'context' => json_encode($context),
                'created_at' => current_time('mysql', false) // false = local time
            ],
            ['%s', '%s', '%s', '%s', '%s']
        );
    }
    
    public function get_logs($backup_id = '', $level = '', $limit = 100) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backup_logs';
        $where_conditions = [];
        $where_values = [];
        
        if (!empty($backup_id)) {
            $where_conditions[] = 'backup_id = %s';
            $where_values[] = $backup_id;
        }
        
        if (!empty($level)) {
            $where_conditions[] = 'level = %s';
            $where_values[] = $level;
        }
        
        $where_clause = '';
        if (!empty($where_conditions)) {
            $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
        }
        
        $query = "SELECT * FROM $table_name $where_clause ORDER BY created_at DESC LIMIT %d";
        $where_values[] = $limit;
        
        return $wpdb->get_results($wpdb->prepare($query, ...$where_values), ARRAY_A);
    }
    
    public function clear_logs($backup_id = '', $older_than_days = 30) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backup_logs';
        $where_conditions = [];
        $where_values = [];
        
        if (!empty($backup_id)) {
            $where_conditions[] = 'backup_id = %s';
            $where_values[] = $backup_id;
        }
        
        $where_conditions[] = 'created_at < %s';
        $where_values[] = wp_date('Y-m-d H:i:s', strtotime("-{$older_than_days} days"));
        
        $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
        
        $query = "DELETE FROM $table_name $where_clause";
        
        return $wpdb->query($wpdb->prepare($query, ...$where_values));
    }
    
    public function export_logs($backup_id = '', $format = 'txt') {
        $logs = $this->get_logs($backup_id, '', 1000);
        
        if ($format === 'json') {
            return json_encode($logs, JSON_PRETTY_PRINT);
        }
        
        $output = '';
        foreach ($logs as $log) {
            $output .= sprintf(
                "[%s] [%s] %s %s\n",
                $log['created_at'],
                strtoupper($log['level']),
                $log['message'],
                $log['context'] ? json_decode($log['context'], true) : ''
            );
        }
        
        return $output;
    }
}