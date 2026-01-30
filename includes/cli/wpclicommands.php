<?php
/**
 * WP-CLI Commands for LD WP Backup
 */

namespace LdWpBackup\Cli;

use LdWpBackup\Backup\BackupManager;
use LdWpBackup\Storage\StorageFactory;
use LdWpBackup\Utils\Logger;

class WpCliCommands {
    private $backup_manager;
    private $storage_factory;
    private $logger;
    
    public function __construct() {
        // Initialize components lazily
        $this->register_commands();
    }
    
    private function get_backup_manager() {
        if (!$this->backup_manager) {
            $this->backup_manager = new BackupManager();
        }
        return $this->backup_manager;
    }
    
    private function get_storage_factory() {
        if (!$this->storage_factory) {
            $this->storage_factory = new StorageFactory();
        }
        return $this->storage_factory;
    }
    
    private function get_logger() {
        if (!$this->logger) {
            $this->logger = new Logger();
        }
        return $this->logger;
    }
    
    private function register_commands() {
        if (!defined('WP_CLI') || !WP_CLI) {
            return;
        }
        
        \WP_CLI::add_command('backup', $this);
    }
    
    /**
     * Create a new backup
     * 
     * ## OPTIONS
     * 
     * [--type=<type>]
     * : Type of backup (full, files, database)
     * ---
     * default: full
     * options:
     *   - full
     *   - files
     *   - database
     * ---
     * 
     * [--cloud]
     * : Upload to cloud storage
     * 
     * [--encrypt]
     * : Encrypt the backup
     * 
     * [--name=<name>]
     * : Custom name for the backup
     * 
     * ## EXAMPLES
     * 
     *     wp backup create
     *     wp backup create --type=database --cloud
     *     wp backup create --name="Before update" --encrypt
     * 
     * @when after_wp_load
     */
    public function create($args, $assoc_args) {
        $type = $assoc_args['type'] ?? 'full';
        $cloud = isset($assoc_args['cloud']);
        $encrypt = isset($assoc_args['encrypt']);
        $name = $assoc_args['name'] ?? null;
        
        // Validate type
        if (!in_array($type, ['full', 'files', 'database'])) {
            \WP_CLI::error('Invalid backup type. Use: full, files, or database');
        }
        
        $options = [
            'type' => $type,
            'cloud_upload' => $cloud,
            'encryption' => $encrypt,
            'include_database' => in_array($type, ['full', 'database']),
            'include_files' => in_array($type, ['full', 'files']),
        ];
        
        if ($name) {
            $options['name'] = $name;
        }
        
        \WP_CLI::line('Starting backup...');
        
        try {
            $backup_id = $this->get_backup_manager()->start_backup($options);
            
            \WP_CLI::success("Backup started with ID: $backup_id");
            
            // Monitor progress
            $this->monitor_backup_progress($backup_id);
            
        } catch (\Exception $e) {
            \WP_CLI::error('Failed to start backup: ' . $e->getMessage());
        }
    }
    
    /**
     * List all backups
     * 
     * ## OPTIONS
     * 
     * [--format=<format>]
     * : Output format
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     * ---
     * 
     * [--limit=<limit>]
     * : Number of backups to show
     * ---
     * default: 50
     * ---
     * 
     * ## EXAMPLES
     * 
     *     wp backup list
     *     wp backup list --format=json
     *     wp backup list --limit=10
     * 
     * @when after_wp_load
     */
    public function list($args, $assoc_args) {
        $format = $assoc_args['format'] ?? 'table';
        $limit = intval($assoc_args['limit'] ?? 50);
        
        $backups = $this->get_backup_manager()->get_backups($limit);
        
        if (empty($backups)) {
            \WP_CLI::line('No backups found.');
            return;
        }
        
        // Format the data
        $formatted_backups = array_map(function($backup) {
            return [
                'ID' => $backup['backup_id'],
                'Name' => $backup['name'],
                'Type' => $backup['type'],
                'Status' => $backup['status'],
                'Size' => $backup['size'] ? $this->format_bytes($backup['size']) : '-',
                'Created' => $this->format_backup_date($backup['created_at']),
                'Location' => $backup['cloud_provider'] ? $backup['cloud_provider'] : 'local'
            ];
        }, $backups);
        
        \WP_CLI\Utils\format_items($format, $formatted_backups, ['ID', 'Name', 'Type', 'Status', 'Size', 'Created', 'Location']);
    }
    
    /**
     * Show backup details
     * 
     * ## OPTIONS
     * 
     * <backup_id>
     * : Backup ID to show details for
     * 
     * ## EXAMPLES
     * 
     *     wp backup show backup_12345
     * 
     * @when after_wp_load
     */
    public function show($args, $assoc_args) {
        $backup_id = $args[0] ?? null;
        
        if (!$backup_id) {
            \WP_CLI::error('Please provide a backup ID');
        }
        
        $backup = $this->get_backup_manager()->get_backup($backup_id);
        
        if (!$backup) {
            \WP_CLI::error('Backup not found');
        }
        
        \WP_CLI::line('Backup Details:');
        \WP_CLI::line('');
        \WP_CLI::line('ID: ' . $backup['backup_id']);
        \WP_CLI::line('Name: ' . $backup['name']);
        \WP_CLI::line('Type: ' . $backup['type']);
        \WP_CLI::line('Status: ' . $backup['status']);
        \WP_CLI::line('Size: ' . ($backup['size'] ? $this->format_bytes($backup['size']) : 'N/A'));
        \WP_CLI::line('Created: ' . $this->format_backup_date($backup['created_at']));
        \WP_CLI::line('Completed: ' . ($backup['completed_at'] ? $this->format_backup_date($backup['completed_at']) : 'N/A'));
        \WP_CLI::line('Location: ' . ($backup['cloud_provider'] ? $backup['cloud_provider'] : 'local'));
        
        if ($backup['error_message']) {
            \WP_CLI::line('Error: ' . $backup['error_message']);
        }
    }
    
    /**
     * Restore a backup
     * 
     * ## OPTIONS
     * 
     * <backup_id>
     * : Backup ID to restore
     * 
     * [--yes]
     * : Skip confirmation prompt
     * 
     * ## EXAMPLES
     * 
     *     wp backup restore backup_12345
     *     wp backup restore backup_12345 --yes
     * 
     * @when after_wp_load
     */
    public function restore($args, $assoc_args) {
        $backup_id = $args[0] ?? null;
        $skip_confirmation = isset($assoc_args['yes']);
        
        if (!$backup_id) {
            \WP_CLI::error('Please provide a backup ID');
        }
        
        $backup = $this->get_backup_manager()->get_backup($backup_id);
        
        if (!$backup) {
            \WP_CLI::error('Backup not found');
        }
        
        if ($backup['status'] !== 'completed') {
            \WP_CLI::error('Backup is not completed. Status: ' . $backup['status']);
        }
        
        if (!$skip_confirmation) {
            \WP_CLI::confirm('This will overwrite your current site. Are you sure?');
        }
        
        \WP_CLI::line('Starting restore...');
        
        try {
            $this->get_backup_manager()->restore_backup($backup_id);
            \WP_CLI::success('Backup restored successfully');
            
        } catch (\Exception $e) {
            \WP_CLI::error('Failed to restore backup: ' . $e->getMessage());
        }
    }
    
    /**
     * Delete a backup
     * 
     * ## OPTIONS
     * 
     * <backup_id>
     * : Backup ID to delete
     * 
     * [--yes]
     * : Skip confirmation prompt
     * 
     * ## EXAMPLES
     * 
     *     wp backup delete backup_12345
     *     wp backup delete backup_12345 --yes
     * 
     * @when after_wp_load
     */
    public function delete($args, $assoc_args) {
        $backup_id = $args[0] ?? null;
        $skip_confirmation = isset($assoc_args['yes']);
        
        if (!$backup_id) {
            \WP_CLI::error('Please provide a backup ID');
        }
        
        $backup = $this->get_backup_manager()->get_backup($backup_id);
        
        if (!$backup) {
            \WP_CLI::error('Backup not found');
        }
        
        if (!$skip_confirmation) {
            \WP_CLI::confirm("Delete backup '{$backup['name']}'?");
        }
        
        try {
            $this->get_backup_manager()->delete_backup($backup_id);
            \WP_CLI::success('Backup deleted successfully');
            
        } catch (\Exception $e) {
            \WP_CLI::error('Failed to delete backup: ' . $e->getMessage());
        }
    }
    
    /**
     * Test cloud storage connection
     * 
     * ## OPTIONS
     * 
     * [--provider=<provider>]
     * : Cloud storage provider to test
     * 
     * ## EXAMPLES
     * 
     *     wp backup test-cloud
     *     wp backup test-cloud --provider=s3
     * 
     * @when after_wp_load
     */
    public function test_cloud($args, $assoc_args) {
        $provider = $assoc_args['provider'] ?? get_option('ld_wp_backup_cloud_storage_provider');
        
        if (!$provider) {
            \WP_CLI::error('No cloud storage provider configured');
        }
        
        $config = get_option('ld_wp_backup_cloud_storage_config', []);
        
        if (empty($config)) {
            \WP_CLI::error('No cloud storage configuration found');
        }
        
        \WP_CLI::line("Testing connection to $provider...");
        
        try {
            $result = $this->get_backup_manager()->test_cloud_connection($provider, $config);
            
            if ($result['success']) {
                \WP_CLI::success($result['message']);
            } else {
                \WP_CLI::error($result['message']);
            }
            
        } catch (\Exception $e) {
            \WP_CLI::error('Connection test failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Show backup logs
     * 
     * ## OPTIONS
     * 
     * [--backup-id=<backup_id>]
     * : Show logs for specific backup
     * 
     * [--level=<level>]
     * : Filter by log level
     * ---
     * options:
     *   - debug
     *   - info
     *   - warning
     *   - error
     *   - critical
     * ---
     * 
     * [--limit=<limit>]
     * : Number of log entries to show
     * ---
     * default: 50
     * ---
     * 
     * ## EXAMPLES
     * 
     *     wp backup logs
     *     wp backup logs --backup-id=backup_12345
     *     wp backup logs --level=error
     * 
     * @when after_wp_load
     */
    public function logs($args, $assoc_args) {
        $backup_id = $assoc_args['backup-id'] ?? '';
        $level = $assoc_args['level'] ?? '';
        $limit = intval($assoc_args['limit'] ?? 50);
        
        $logs = $this->get_logger()->get_logs($backup_id, $level, $limit);
        
        if (empty($logs)) {
            \WP_CLI::line('No logs found.');
            return;
        }
        
        foreach ($logs as $log) {
            $level_color = $this->get_log_level_color($log['level']);
            \WP_CLI::line(sprintf(
                '[%s] %s%s%s %s',
                $this->format_backup_date($log['created_at']),
                $level_color,
                strtoupper($log['level']),
                '%n',
                $log['message']
            ));
        }
    }
    
    /**
     * Clean up old backups and logs
     * 
     * ## OPTIONS
     * 
     * [--days=<days>]
     * : Keep backups newer than this many days
     * ---
     * default: 30
     * ---
     * 
     * [--yes]
     * : Skip confirmation prompt
     * 
     * ## EXAMPLES
     * 
     *     wp backup cleanup
     *     wp backup cleanup --days=7 --yes
     * 
     * @when after_wp_load
     */
    public function cleanup($args, $assoc_args) {
        $days = intval($assoc_args['days'] ?? 30);
        $skip_confirmation = isset($assoc_args['yes']);
        
        if (!$skip_confirmation) {
            \WP_CLI::confirm("This will delete backups older than $days days. Continue?");
        }
        
        \WP_CLI::line('Starting cleanup...');
        
        try {
            // This would typically be handled by the scheduler
            // but we'll call it directly for the CLI command
            $scheduler = new \LdWpBackup\Scheduler\CronScheduler();
            $scheduler->run_cleanup();
            
            \WP_CLI::success('Cleanup completed successfully');
            
        } catch (\Exception $e) {
            \WP_CLI::error('Cleanup failed: ' . $e->getMessage());
        }
    }
    
    private function monitor_backup_progress($backup_id) {
        $max_attempts = 300; // 5 minutes max
        $attempt = 0;
        
        while ($attempt < $max_attempts) {
            $status = $this->get_backup_manager()->get_backup_status($backup_id);
            
            if ($status['status'] === 'completed') {
                \WP_CLI::success('Backup completed successfully');
                return;
            } elseif ($status['status'] === 'failed') {
                \WP_CLI::error('Backup failed: ' . ($status['error_message'] ?? 'Unknown error'));
                return;
            } elseif ($status['status'] === 'cancelled') {
                \WP_CLI::error('Backup was cancelled');
                return;
            }
            
            // Show progress
            if ($attempt % 10 === 0) { // Every 10 seconds
                \WP_CLI::line("Status: {$status['status']}");
            }
            
            sleep(1);
            $attempt++;
        }
        
        \WP_CLI::warning('Backup is taking longer than expected. Check status manually.');
    }
    
    /**
     * Format backup date with proper timezone handling
     */
    private function format_backup_date($date_string) {
        if (empty($date_string)) {
            return '';
        }
        
        // Convert the stored local time string to timestamp, treating it as WordPress local time
        // Since the date was stored with current_time('mysql', false), it's already in local time
        
        // Parse as if it's in WordPress timezone
        $timestamp = strtotime($date_string);
        
        if ($timestamp === false) {
            return $date_string;
        }
        
        // The issue is that strtotime interprets the date as server time, but we want WordPress time
        // So we need to adjust for the difference between server timezone and WordPress timezone
        $server_offset = date('Z'); // Server timezone offset in seconds
        $wp_offset = get_option('gmt_offset') * 3600; // WordPress offset in seconds
        $adjustment = $wp_offset - $server_offset;
        
        // Apply the adjustment
        $adjusted_timestamp = $timestamp + $adjustment;
        
        // Format using WordPress date/time format
        $date_format = get_option('date_format', 'F j, Y');
        $time_format = get_option('time_format', 'g:i a');
        
        return date($date_format . ' ' . $time_format, $adjusted_timestamp);
    }
    
    private function format_bytes($bytes) {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' B';
        }
    }
    
    private function get_log_level_color($level) {
        switch ($level) {
            case 'debug':
                return '%c';
            case 'info':
                return '%g';
            case 'warning':
                return '%y';
            case 'error':
                return '%r';
            case 'critical':
                return '%R';
            default:
                return '%n';
        }
    }
}