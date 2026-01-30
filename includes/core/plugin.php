<?php
/**
 * Main plugin class
 */

namespace LdWpBackup\Core;

use LdWpBackup\Admin\AdminPage;
// use LdWpBackup\Admin\Settings;
use LdWpBackup\Api\RestApi;
use LdWpBackup\Backup\BackupManager;
use LdWpBackup\Scheduler\CronScheduler;
use LdWpBackup\Cli\WpCliCommands;

class Plugin {
    private static $instance = null;
    private $admin_page;
    private $settings;
    private $backup_manager;
    private $scheduler;
    private $rest_api;
    private $wp_cli;
    
    private function __construct() {
        error_log("LD WP Backup: Plugin class constructor called");
        $this->init();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function init() {
        // Initialize core components lazily - don't load settings immediately
        error_log("LD WP Backup: Plugin init called");
        
        // Hook into WordPress
        add_action('init', [$this, 'load_textdomain']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        
        // Initialize admin interface only when needed
        if (is_admin()) {
            add_action('admin_menu', [$this, 'init_admin_components'], 5);
            error_log("LD WP Backup: Admin components hook added");
        }
        
        // Initialize WP-CLI commands only when needed
        if (defined('WP_CLI') && WP_CLI) {
            add_action('cli_init', [$this, 'init_cli_components']);
        }
        
        // Initialize REST API only when needed
        add_action('rest_api_init', [$this, 'init_rest_api']);
        
        // Initialize scheduler only when needed
        add_action('wp_loaded', [$this, 'init_scheduler']);
        
        // Ajax handlers
        add_action('wp_ajax_ld_wp_backup_test', [$this, 'ajax_test']);
        add_action('wp_ajax_ld_wp_backup_start', [$this, 'ajax_start_backup']);
        add_action('wp_ajax_ld_wp_backup_status', [$this, 'ajax_backup_status']);
        add_action('wp_ajax_ld_wp_backup_cancel', [$this, 'ajax_cancel_backup']);
        add_action('wp_ajax_ld_wp_backup_restore', [$this, 'ajax_restore_backup']);
        add_action('wp_ajax_ld_wp_backup_delete', [$this, 'ajax_delete_backup']);
        add_action('wp_ajax_ld_wp_backup_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_nopriv_ld_wp_backup_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_ld_wp_backup_save_provider_config', [$this, 'ajax_save_provider_config']);
        add_action('wp_ajax_ld_wp_backup_download', [$this, 'ajax_download_backup']);
        add_action('wp_ajax_nopriv_ld_wp_backup_download', [$this, 'ajax_download_backup']);
        add_action('wp_ajax_ld_wp_backup_import', [$this, 'ajax_import_backup']);
        add_action('wp_ajax_nopriv_ld_wp_backup_import', [$this, 'ajax_import_backup']);
        add_action('wp_ajax_ld_wp_backup_process_background', [$this, 'ajax_process_background']);
        add_action('wp_ajax_nopriv_ld_wp_backup_process_background', [$this, 'ajax_process_background']);
        add_action('wp_ajax_ld_wp_backup_repair_database', [$this, 'ajax_repair_database']);
        add_action('wp_ajax_ld_wp_backup_test_restore', [$this, 'ajax_test_restore']);
        add_action('wp_ajax_ld_wp_backup_simple_test', [$this, 'ajax_simple_test']);
        
        // Cloud connection management
        add_action('wp_ajax_ld_wp_backup_create_connection', [$this, 'ajax_create_connection']);
        add_action('wp_ajax_ld_wp_backup_update_connection', [$this, 'ajax_update_connection']);
        add_action('wp_ajax_ld_wp_backup_delete_connection', [$this, 'ajax_delete_connection']);
        add_action('wp_ajax_ld_wp_backup_toggle_connection', [$this, 'ajax_toggle_connection']);
        add_action('wp_ajax_ld_wp_backup_test_cloud_connection', [$this, 'ajax_test_cloud_connection']);
        add_action('wp_ajax_ld_wp_backup_get_provider_fields', [$this, 'ajax_get_provider_fields']);
        add_action('wp_ajax_ld_wp_backup_get_connection', [$this, 'ajax_get_connection']);
        add_action('wp_ajax_ld_wp_backup_clear_legacy_config', [$this, 'ajax_clear_legacy_config']);
        
        // Debug: Log AJAX handler registration
        error_log("LD WP Backup: AJAX handlers registered successfully");
    }
    
    public function init_admin_components() {
        if (!$this->admin_page) {
            $this->admin_page = new AdminPage();
        }
    }
    
    
    public function init_cli_components() {
        if (!$this->wp_cli) {
            $this->wp_cli = new WpCliCommands();
        }
    }
    
    public function init_rest_api() {
        if (!$this->rest_api) {
            $this->rest_api = new RestApi();
        }
    }
    
    public function init_scheduler() {
        if (!$this->scheduler) {
            $this->scheduler = new CronScheduler();
        }
    }
    
    public function load_textdomain() {
        load_plugin_textdomain(
            'ld-wp-backup',
            false,
            dirname(LD_WP_BACKUP_PLUGIN_BASENAME) . '/languages'
        );
    }
    
    
    public function enqueue_scripts() {
        // Frontend scripts if needed
    }
    
    public function enqueue_admin_scripts($hook) {
        // Only load on our admin pages
        if (strpos($hook, 'ld-wp-backup') === false) {
            return;
        }
        
        wp_enqueue_style(
            'ld-wp-backup-admin',
            LD_WP_BACKUP_PLUGIN_URL . 'assets/css/admin.css',
            [],
            LD_WP_BACKUP_VERSION
        );
        
        wp_enqueue_script(
            'ld-wp-backup-admin',
            LD_WP_BACKUP_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            LD_WP_BACKUP_VERSION . '-' . time(),
            true
        );
        
        // Use the same protocol as the current page for AJAX URL
        $ajax_url = admin_url('admin-ajax.php');
        
        wp_localize_script('ld-wp-backup-admin', 'ldWpBackup', [
            'ajax_url' => $ajax_url,
            'nonce' => wp_create_nonce('ld_wp_backup_nonce'),
            'strings' => [
                'confirm_delete' => __('Are you sure you want to delete this backup?', 'ld-wp-backup'),
                'confirm_restore' => __('Are you sure you want to restore this backup? This will overwrite your current site.', 'ld-wp-backup'),
                'backup_in_progress' => __('Backup in progress...', 'ld-wp-backup'),
                'backup_completed' => __('Backup completed successfully!', 'ld-wp-backup'),
                'backup_failed' => __('Backup failed. Please check the logs.', 'ld-wp-backup'),
            ]
        ]);
    }
    
    public function ajax_test() {
        error_log("LD WP Backup: ajax_test called");
        wp_send_json_success(['message' => 'Test successful']);
    }
    
    public function ajax_start_backup() {
        error_log("LD WP Backup: ===== NEW VERSION OF AJAX START BACKUP METHOD CALLED =====");
        error_log("LD WP Backup: ===== AJAX START BACKUP CALLED =====");
        error_log("LD WP Backup: ajax_start_backup called");
        error_log("LD WP Backup: POST data: " . print_r($_POST, true));
        
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ld_wp_backup_nonce')) {
            error_log("LD WP Backup: Nonce verification failed");
            wp_send_json_error(['message' => __('Security check failed.', 'ld-wp-backup')]);
            return;
        }
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            error_log("LD WP Backup: Permission check failed");
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            // Get selected destinations from request
            $destinations = isset($_POST['destinations']) ? $_POST['destinations'] : [];
            error_log("LD WP Backup: Raw POST destinations: " . print_r($_POST['destinations'] ?? 'NOT SET', true));
            error_log("LD WP Backup: Selected destinations: " . print_r($destinations, true));
            
            // Prepare backup options
            $options = [];
            
            // Check if local storage is selected
            $local_storage = in_array('local', $destinations);
            error_log("LD WP Backup: Local storage selected: " . ($local_storage ? 'YES' : 'NO'));
            
            // Get cloud connection IDs (exclude 'local')
            $cloud_connection_ids = array_filter($destinations, function($dest) {
                return $dest !== 'local';
            });
            error_log("LD WP Backup: Cloud connection IDs: " . print_r($cloud_connection_ids, true));
            
            // Enable cloud upload if cloud connections are selected
            if (!empty($cloud_connection_ids)) {
                $options['cloud_upload'] = true;
                $options['cloud_connection_ids'] = $cloud_connection_ids;
                error_log("LD WP Backup: Using multiple destination system with IDs: " . implode(', ', $cloud_connection_ids));
            } else {
                error_log("LD WP Backup: No cloud connection IDs selected - explicitly disabling cloud upload");
                // Explicitly disable cloud upload if no specific connections are selected
                // This prevents fallback to potentially misconfigured legacy providers
                $options['cloud_upload'] = false;
            }
            
            error_log("LD WP Backup: Final backup options: " . print_r($options, true));
            
            $backup_id = $this->get_backup_manager()->start_backup($options);
            
            wp_send_json_success([
                'backup_id' => $backup_id,
                'message' => __('Backup started successfully', 'ld-wp-backup')
            ]);
        } catch (Exception $e) {
            error_log("LD WP Backup: Error starting backup: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_backup_status() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        
        $backup_id = sanitize_text_field($_POST['backup_id']);
        $status = $this->get_backup_manager()->get_backup_status($backup_id);
        
        wp_send_json_success($status);
    }
    
    public function ajax_cancel_backup() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        
        $backup_id = sanitize_text_field($_POST['backup_id']);
        $result = $this->get_backup_manager()->cancel_backup($backup_id);
        
        wp_send_json_success($result);
    }
    
    public function ajax_restore_backup() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        if (!isset($_POST['backup_id'])) {
            wp_send_json_error(['message' => __('Backup ID not provided.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            $backup_id = sanitize_text_field($_POST['backup_id']);
            error_log("LD WP Backup: AJAX restore called for backup: " . $backup_id);
            
            $result = $this->get_backup_manager()->restore_backup($backup_id);
            
            wp_send_json_success($result);
        } catch (Exception $e) {
            error_log("LD WP Backup: Error in restore AJAX: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_delete_backup() {
        error_log("LD WP Backup: ajax_delete_backup called");
        error_log("LD WP Backup: POST data: " . print_r($_POST, true));
        
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ld_wp_backup_nonce')) {
            error_log("LD WP Backup: Nonce verification failed");
            wp_send_json_error(['message' => __('Security check failed.', 'ld-wp-backup')]);
            return;
        }
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            error_log("LD WP Backup: Permission check failed");
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        if (!isset($_POST['backup_id'])) {
            error_log("LD WP Backup: backup_id not provided");
            wp_send_json_error(['message' => __('Backup ID not provided.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            $backup_id = sanitize_text_field($_POST['backup_id']);
            $result = $this->get_backup_manager()->delete_backup($backup_id);
            
            wp_send_json_success($result);
        } catch (Exception $e) {
            error_log("LD WP Backup: Error deleting backup: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_test_connection() {
        error_log("LD WP Backup: ajax_test_connection called");
        error_log("LD WP Backup: POST data: " . print_r($_POST, true));
        
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ld_wp_backup_nonce')) {
            error_log("LD WP Backup: Nonce verification failed for test connection");
            wp_send_json_error(['message' => __('Security check failed.', 'ld-wp-backup')]);
            return;
        }
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            error_log("LD WP Backup: Permission check failed for test connection");
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        if (!isset($_POST['provider'])) {
            wp_send_json_error(['message' => __('Provider not specified.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            $provider = sanitize_text_field($_POST['provider']);
            $config = $_POST['config'] ?? [];
            
            // Sanitize config data
            $sanitized_config = [];
            foreach ($config as $key => $value) {
                $sanitized_config[sanitize_key($key)] = sanitize_textarea_field($value);
            }
            
            error_log("LD WP Backup: Testing connection for provider: " . $provider);
            
            $result = $this->get_backup_manager()->test_cloud_connection($provider, $sanitized_config);
            
            wp_send_json_success($result);
        } catch (Exception $e) {
            error_log("LD WP Backup: Error testing connection: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_save_provider_config() {
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ld_wp_backup_nonce')) {
            wp_send_json_error(['message' => __('Security check failed.', 'ld-wp-backup')]);
            return;
        }
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        $provider = sanitize_text_field($_POST['provider'] ?? '');
        $config = $_POST['config'] ?? [];
        
        if (empty($provider)) {
            wp_send_json_error(['message' => __('Provider not specified.', 'ld-wp-backup')]);
            return;
        }
        
        // Sanitize config data
        $sanitized_config = [];
        foreach ($config as $key => $value) {
            $sanitized_config[sanitize_key($key)] = sanitize_textarea_field($value);
        }
        
        try {
            // Save provider and config
            update_option('ld_wp_backup_cloud_storage_provider', $provider);
            update_option('ld_wp_backup_cloud_storage_config', $sanitized_config);
            update_option('ld_wp_backup_cloud_storage_enabled', true);
            
            wp_send_json_success([
                'message' => __('Provider configuration saved successfully.', 'ld-wp-backup'),
                'provider' => $provider
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_download_backup() {
        // Handle both GET and POST requests
        $request_data = array_merge($_GET, $_POST);
        
        // Check nonce
        if (!isset($request_data['nonce']) || !wp_verify_nonce($request_data['nonce'], 'ld_wp_backup_nonce')) {
            wp_die(__('Security check failed.', 'ld-wp-backup'));
        }
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        
        if (!isset($request_data['backup_id'])) {
            wp_die(__('Backup ID not provided.', 'ld-wp-backup'));
        }
        
        $backup_id = sanitize_text_field($request_data['backup_id']);
        
        // Log the download attempt
        error_log("LD WP Backup: Download attempt for backup ID: $backup_id");
        
        $result = $this->get_backup_manager()->download_backup($backup_id);
        
        if ($result) {
            exit;
        } else {
            wp_die(__('Backup file not found.', 'ld-wp-backup'));
        }
    }
    
    public function ajax_import_backup() {
        // Handle both GET and POST requests
        $request_data = array_merge($_GET, $_POST);
        
        // Check nonce
        if (!isset($request_data['nonce']) || !wp_verify_nonce($request_data['nonce'], 'ld_wp_backup_nonce')) {
            wp_send_json_error(['message' => __('Security check failed.', 'ld-wp-backup')]);
            return;
        }
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            $backup_manager = $this->get_backup_manager();
            
            // Handle file upload or URL import based on method
            $method = sanitize_text_field($request_data['method'] ?? 'file');
            
            if ($method === 'file' && isset($_FILES['backup_file'])) {
                $uploaded_file = $_FILES['backup_file'];
                
                // Basic file validation
                if ($uploaded_file['error'] !== UPLOAD_ERR_OK) {
                    wp_send_json_error(['message' => __('File upload error.', 'ld-wp-backup')]);
                    return;
                }
                
                // Check file extension
                $file_extension = pathinfo($uploaded_file['name'], PATHINFO_EXTENSION);
                if (!in_array(strtolower($file_extension), ['ldbackup', 'zip'])) {
                    wp_send_json_error(['message' => __('Invalid backup file format.', 'ld-wp-backup')]);
                    return;
                }
                
                // Move uploaded file to backup directory
                $backup_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup';
                if (!file_exists($backup_dir)) {
                    wp_mkdir_p($backup_dir);
                }
                
                $target_file = $backup_dir . '/' . uniqid('import_') . '.' . $file_extension;
                
                if (move_uploaded_file($uploaded_file['tmp_name'], $target_file)) {
                    // Import the backup
                    $backup_id = $backup_manager->restore_backup_from_file($target_file);
                    
                    wp_send_json_success([
                        'backup_id' => $backup_id,
                        'message' => __('Backup imported successfully', 'ld-wp-backup')
                    ]);
                } else {
                    wp_send_json_error(['message' => __('Failed to save uploaded file.', 'ld-wp-backup')]);
                }
                
            } elseif ($method === 'url' && isset($request_data['backup_url'])) {
                $backup_url = esc_url_raw($request_data['backup_url']);
                
                // Download and import from URL
                $backup_id = $backup_manager->restore_backup_from_url($backup_url);
                
                wp_send_json_success([
                    'backup_id' => $backup_id,
                    'message' => __('Backup imported successfully from URL', 'ld-wp-backup')
                ]);
            } else {
                wp_send_json_error(['message' => __('Invalid import method or missing data.', 'ld-wp-backup')]);
            }
            
        } catch (Exception $e) {
            error_log("LD WP Backup: Error importing backup: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_process_background() {
        $this->get_backup_manager()->handle_background_process();
    }
    
    public function ajax_repair_database() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            $result = $this->get_backup_manager()->repair_database();
            
            if ($result['success']) {
                wp_send_json_success([
                    'message' => 'Database repair completed successfully',
                    'repaired_tables' => $result['repaired'] ?? []
                ]);
            } else {
                wp_send_json_error([
                    'message' => 'Database repair completed with errors',
                    'repaired_tables' => $result['repaired'] ?? [],
                    'failed_tables' => $result['failed'] ?? [],
                    'error' => $result['error'] ?? ''
                ]);
            }
        } catch (Exception $e) {
            error_log("LD WP Backup: Error repairing database: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_test_restore() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions to access this page.', 'ld-wp-backup')]);
            return;
        }
        
        if (!isset($_POST['backup_id'])) {
            wp_send_json_error(['message' => __('Backup ID not provided.', 'ld-wp-backup')]);
            return;
        }
        
        try {
            $backup_id = sanitize_text_field($_POST['backup_id']);
            error_log("LD WP Backup: Test restore called for backup: " . $backup_id);
            
            $backup_manager = $this->get_backup_manager();
            $backup = $backup_manager->get_backup($backup_id);
            
            if (!$backup) {
                wp_send_json_error(['message' => 'Backup not found: ' . $backup_id]);
                return;
            }
            
            error_log("LD WP Backup: Backup found: " . print_r($backup, true));
            
            // Test archive path - handle potential errors
            try {
                $archive_path = $backup_manager->get_backup_archive($backup);
                error_log("LD WP Backup: Archive path: " . $archive_path);
                
                if (!$archive_path) {
                    wp_send_json_error(['message' => 'Archive path not found']);
                    return;
                }
                
                if (!file_exists($archive_path)) {
                    wp_send_json_error(['message' => 'Archive file does not exist: ' . $archive_path]);
                    return;
                }
            } catch (\Exception $e) {
                error_log("LD WP Backup: Error getting archive path: " . $e->getMessage());
                wp_send_json_error(['message' => 'Error getting archive path: ' . $e->getMessage()]);
                return;
            }
            
            $file_size = filesize($archive_path);
            error_log("LD WP Backup: Archive size: " . $file_size . " bytes");
            
            // Test ZIP opening
            $zip = new \ZipArchive();
            $result = $zip->open($archive_path);
            
            if ($result !== TRUE) {
                wp_send_json_error(['message' => 'Cannot open ZIP archive. Error code: ' . $result]);
                return;
            }
            
            $num_files = $zip->numFiles;
            error_log("LD WP Backup: ZIP contains " . $num_files . " files");
            
            // List first 10 files
            $files = [];
            for ($i = 0; $i < min(10, $num_files); $i++) {
                $files[] = $zip->getNameIndex($i);
            }
            
            $zip->close();
            
            wp_send_json_success([
                'message' => 'Test passed',
                'backup_id' => $backup_id,
                'archive_path' => $archive_path,
                'file_size' => $file_size,
                'num_files' => $num_files,
                'sample_files' => $files
            ]);
            
        } catch (Exception $e) {
            error_log("LD WP Backup: Error in test restore: " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_simple_test() {
        error_log("LD WP Backup: Simple test called");
        wp_send_json_success(['message' => 'Simple test passed']);
    }
    
    public function get_backup_manager() {
        if (!$this->backup_manager) {
            $this->backup_manager = new BackupManager();
        }
        return $this->backup_manager;
    }
    
    public function get_settings() {
        // Only create settings when explicitly requested
        if (!$this->settings) {
            $this->settings = new \LdWpBackup\Admin\Settings();
        }
        return $this->settings;
    }
    
    public function get_scheduler() {
        if (!$this->scheduler) {
            $this->scheduler = new CronScheduler();
        }
        return $this->scheduler;
    }
    
    private function get_required_capability() {
        if (current_user_can('manage_options')) {
            return 'manage_options';
        } elseif (current_user_can('edit_plugins')) {
            return 'edit_plugins';
        } elseif (current_user_can('activate_plugins')) {
            return 'activate_plugins';
        } else {
            return 'edit_posts';
        }
    }
    
    // Cloud Connection Management AJAX Handlers
    
    public function ajax_create_connection() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $name = sanitize_text_field($_POST['name']);
            $provider = sanitize_text_field($_POST['provider']);
            $config = $_POST['config'] ?? [];
            
            // Sanitize config values
            array_walk_recursive($config, function(&$value) {
                $value = sanitize_text_field($value);
            });
            
            $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
            $connection_id = $connection_manager->create_connection($name, $provider, $config);
            
            wp_send_json_success([
                'connection_id' => $connection_id,
                'message' => __('Connection created successfully', 'ld-wp-backup')
            ]);
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_update_connection() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $connection_id = sanitize_text_field($_POST['connection_id']);
            $name = sanitize_text_field($_POST['name']);
            $provider = sanitize_text_field($_POST['provider']);
            $config = $_POST['config'] ?? [];
            
            // Sanitize config values
            array_walk_recursive($config, function(&$value) {
                $value = sanitize_text_field($value);
            });
            
            $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
            $connection_manager->update_connection($connection_id, $name, $provider, $config);
            
            wp_send_json_success([
                'message' => __('Connection updated successfully', 'ld-wp-backup')
            ]);
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_delete_connection() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $connection_id = sanitize_text_field($_POST['connection_id']);
            
            $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
            $connection_manager->delete_connection($connection_id);
            
            wp_send_json_success([
                'message' => __('Connection deleted successfully', 'ld-wp-backup')
            ]);
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_toggle_connection() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $connection_id = sanitize_text_field($_POST['connection_id']);
            $enabled = isset($_POST['enabled']) && $_POST['enabled'] === '1';
            
            error_log("LD WP Backup: === Toggle Connection Request ===");
            error_log("LD WP Backup: Raw POST data: " . print_r($_POST, true));
            error_log("LD WP Backup: Connection ID: $connection_id");
            error_log("LD WP Backup: Enabled parameter: " . $_POST['enabled']);
            error_log("LD WP Backup: Parsed enabled: " . ($enabled ? 'true' : 'false'));
            
            if (empty($connection_id)) {
                error_log("LD WP Backup: Error - Empty connection ID");
                wp_send_json_error(['message' => __('Connection ID is required', 'ld-wp-backup')]);
            }
            
            $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
            
            // Check if connection exists and get current state
            $connection = $connection_manager->get_connection($connection_id);
            if (!$connection) {
                error_log("LD WP Backup: Error - Connection not found: $connection_id");
                wp_send_json_error(['message' => __('Connection not found', 'ld-wp-backup')]);
            }
            
            $current_state = $connection['enabled'];
            error_log("LD WP Backup: Current connection state in DB: " . ($current_state ? 'enabled' : 'disabled'));
            error_log("LD WP Backup: Requested new state: " . ($enabled ? 'enabled' : 'disabled'));
            
            $result = $connection_manager->toggle_connection($connection_id, $enabled);
            
            if ($result) {
                // Verify the change was actually made
                $updated_connection = $connection_manager->get_connection($connection_id);
                $final_state = $updated_connection['enabled'];
                
                error_log("LD WP Backup: Final connection state in DB: " . ($final_state ? 'enabled' : 'disabled'));
                error_log("LD WP Backup: Toggle operation successful");
                
                wp_send_json_success([
                    'enabled' => $final_state ? true : false,
                    'connection_id' => $connection_id,
                    'previous_state' => $current_state ? true : false,
                    'requested_state' => $enabled,
                    'message' => $final_state ? __('Connection enabled successfully', 'ld-wp-backup') : __('Connection disabled successfully', 'ld-wp-backup')
                ]);
            } else {
                error_log("LD WP Backup: Connection toggle failed - ID: $connection_id");
                wp_send_json_error(['message' => __('Failed to update connection status', 'ld-wp-backup')]);
            }
        } catch (Exception $e) {
            error_log("LD WP Backup: Toggle connection error - " . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_test_cloud_connection() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $connection_id = sanitize_text_field($_POST['connection_id']);
            
            $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
            $result = $connection_manager->test_connection($connection_id);
            
            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result);
            }
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_get_provider_fields() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $provider = sanitize_text_field($_POST['provider']);
            
            $storage_factory = new \LdWpBackup\Storage\StorageFactory();
            $provider_info = $storage_factory->get_provider_info($provider);
            
            if ($provider_info) {
                wp_send_json_success(['fields' => $provider_info['fields']]);
            } else {
                wp_send_json_error(['message' => __('Provider not found', 'ld-wp-backup')]);
            }
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_get_connection() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            $connection_id = sanitize_text_field($_POST['connection_id']);
            
            $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
            $connection = $connection_manager->get_connection($connection_id);
            
            if ($connection) {
                wp_send_json_success($connection);
            } else {
                wp_send_json_error(['message' => __('Connection not found', 'ld-wp-backup')]);
            }
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public function ajax_clear_legacy_config() {
        check_ajax_referer('ld_wp_backup_nonce', 'nonce');
        
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_send_json_error(['message' => __('You do not have sufficient permissions.', 'ld-wp-backup')]);
        }
        
        try {
            // Clear legacy cloud storage options
            delete_option('ld_wp_backup_cloud_storage_provider');
            delete_option('ld_wp_backup_cloud_storage_config');
            delete_option('ld_wp_backup_cloud_storage_enabled');
            
            wp_send_json_success([
                'message' => __('Legacy cloud storage configuration cleared successfully', 'ld-wp-backup')
            ]);
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
}