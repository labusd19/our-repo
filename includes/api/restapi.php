<?php
/**
 * REST API endpoints
 */

namespace LdWpBackup\Api;

use LdWpBackup\Core\Plugin;

class RestApi {
    private $plugin;
    
    public function __construct() {
        $this->plugin = Plugin::getInstance();
        $this->init();
    }
    
    private function init() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    public function register_routes() {
        register_rest_route('ld-wp-backup/v1', '/backups', [
            'methods' => 'GET',
            'callback' => [$this, 'get_backups'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/backups/(?P<id>[a-zA-Z0-9_]+)', [
            'methods' => 'GET',
            'callback' => [$this, 'get_backup'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/backups', [
            'methods' => 'POST',
            'callback' => [$this, 'create_backup'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/backups/(?P<id>[a-zA-Z0-9_]+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'delete_backup'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/backups/(?P<id>[a-zA-Z0-9_]+)/restore', [
            'methods' => 'POST',
            'callback' => [$this, 'restore_backup'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/backups/(?P<id>[a-zA-Z0-9_]+)/status', [
            'methods' => 'GET',
            'callback' => [$this, 'get_backup_status'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/settings', [
            'methods' => 'GET',
            'callback' => [$this, 'get_settings'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/settings', [
            'methods' => 'POST',
            'callback' => [$this, 'update_settings'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
        
        register_rest_route('ld-wp-backup/v1', '/cloud/test', [
            'methods' => 'POST',
            'callback' => [$this, 'test_cloud_connection'],
            'permission_callback' => [$this, 'check_permissions']
        ]);
    }
    
    public function check_permissions() {
        return current_user_can('manage_options');
    }
    
    public function get_backups($request) {
        $limit = $request->get_param('limit') ?: 50;
        $offset = $request->get_param('offset') ?: 0;
        
        try {
            $backups = $this->plugin->get_backup_manager()->get_backups($limit, $offset);
            
            return rest_ensure_response([
                'success' => true,
                'data' => $backups
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('backup_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function get_backup($request) {
        $backup_id = $request->get_param('id');
        
        try {
            $backup = $this->plugin->get_backup_manager()->get_backup($backup_id);
            
            if (!$backup) {
                return new \WP_Error('backup_not_found', 'Backup not found', ['status' => 404]);
            }
            
            return rest_ensure_response([
                'success' => true,
                'data' => $backup
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('backup_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function create_backup($request) {
        $options = $request->get_json_params() ?: [];
        
        try {
            $backup_id = $this->plugin->get_backup_manager()->start_backup($options);
            
            return rest_ensure_response([
                'success' => true,
                'data' => [
                    'backup_id' => $backup_id,
                    'message' => 'Backup started successfully'
                ]
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('backup_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function delete_backup($request) {
        $backup_id = $request->get_param('id');
        
        try {
            $this->plugin->get_backup_manager()->delete_backup($backup_id);
            
            return rest_ensure_response([
                'success' => true,
                'message' => 'Backup deleted successfully'
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('backup_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function restore_backup($request) {
        $backup_id = $request->get_param('id');
        
        try {
            $this->plugin->get_backup_manager()->restore_backup($backup_id);
            
            return rest_ensure_response([
                'success' => true,
                'message' => 'Backup restored successfully'
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('backup_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function get_backup_status($request) {
        $backup_id = $request->get_param('id');
        
        try {
            $status = $this->plugin->get_backup_manager()->get_backup_status($backup_id);
            
            return rest_ensure_response([
                'success' => true,
                'data' => $status
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('backup_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function get_settings($request) {
        try {
            $settings = $this->plugin->get_settings()->get_all();
            
            return rest_ensure_response([
                'success' => true,
                'data' => $settings
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('settings_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function update_settings($request) {
        $settings = $request->get_json_params() ?: [];
        
        try {
            $errors = $this->plugin->get_settings()->validate_settings($settings);
            
            if (!empty($errors)) {
                return new \WP_Error('validation_error', implode(', ', $errors), ['status' => 400]);
            }
            
            foreach ($settings as $key => $value) {
                $this->plugin->get_settings()->set($key, $value);
            }
            
            return rest_ensure_response([
                'success' => true,
                'message' => 'Settings updated successfully'
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('settings_error', $e->getMessage(), ['status' => 500]);
        }
    }
    
    public function test_cloud_connection($request) {
        $data = $request->get_json_params() ?: [];
        $provider = $data['provider'] ?? '';
        $config = $data['config'] ?? [];
        
        if (empty($provider) || empty($config)) {
            return new \WP_Error('validation_error', 'Provider and config are required', ['status' => 400]);
        }
        
        try {
            $result = $this->plugin->get_backup_manager()->test_cloud_connection($provider, $config);
            
            return rest_ensure_response([
                'success' => true,
                'data' => $result
            ]);
            
        } catch (\Exception $e) {
            return new \WP_Error('cloud_error', $e->getMessage(), ['status' => 500]);
        }
    }
}