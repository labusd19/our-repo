<?php
/**
 * Cloud Connection Manager - Manages multiple cloud storage connections
 */

namespace LdWpBackup\Storage;

class CloudConnectionManager {
    private $storage_factory;
    
    public function __construct() {
        $this->storage_factory = new StorageFactory();
        $this->ensure_tables_exist();
    }
    
    /**
     * Ensure required database tables exist
     */
    private function ensure_tables_exist() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Check if cloud connections table exists
        $connections_table = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$connections_table'") === $connections_table;
        
        if (!$table_exists) {
            $this->create_cloud_tables();
        }
    }
    
    /**
     * Create cloud storage tables
     */
    private function create_cloud_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
          
        // Cloud storage connections table
        $connections_table = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        $connections_sql = "CREATE TABLE $connections_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            connection_id varchar(255) NOT NULL,
            name varchar(255) NOT NULL,
            provider varchar(50) NOT NULL,
            config longtext NOT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY connection_id (connection_id),
            KEY provider (provider),
            KEY enabled (enabled)
        ) $charset_collate;";

        // Backup cloud destinations table (many-to-many relationship)
        $destinations_table = $wpdb->prefix . 'ld_wp_backup_cloud_destinations';
        $destinations_sql = "CREATE TABLE $destinations_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            backup_id varchar(255) NOT NULL,
            connection_id varchar(255) NOT NULL,
            cloud_path text DEFAULT NULL,
            status varchar(50) NOT NULL DEFAULT 'pending',
            error_message text DEFAULT NULL,
            uploaded_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY backup_id (backup_id),
            KEY connection_id (connection_id),
            KEY status (status),
            UNIQUE KEY backup_connection (backup_id, connection_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($connections_sql);
        dbDelta($destinations_sql);
        
        error_log("LD WP Backup: Created cloud storage tables");
    }
    
    /**
     * Get all cloud connections
     */
    public function get_connections($enabled_only = false) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        $where = $enabled_only ? 'WHERE enabled = 1' : '';
        $query = "SELECT * FROM $table_name $where ORDER BY name ASC";
        
        $results = $wpdb->get_results($query, ARRAY_A);
        
        // Decode config JSON for each connection
        foreach ($results as &$connection) {
            $connection['config'] = json_decode($connection['config'], true);
        }
        
        return $results;
    }
    
    /**
     * Get a specific connection by ID
     */
    public function get_connection($connection_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        $connection = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE connection_id = %s",
            $connection_id
        ), ARRAY_A);
        
        if ($connection) {
            $connection['config'] = json_decode($connection['config'], true);
        }
        
        return $connection;
    }
    
    /**
     * Create a new cloud connection
     */
    public function create_connection($name, $provider, $config) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        $connection_id = 'conn_' . uniqid();
        
        $result = $wpdb->insert(
            $table_name,
            [
                'connection_id' => $connection_id,
                'name' => $name,
                'provider' => $provider,
                'config' => json_encode($config),
                'enabled' => 1,
                'created_at' => current_time('mysql', false),
                'updated_at' => current_time('mysql', false)
            ],
            ['%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );
        
        if ($result === false) {
            throw new \Exception('Failed to create cloud connection: ' . $wpdb->last_error);
        }
        
        return $connection_id;
    }
    
    /**
     * Update an existing cloud connection  
     */
    public function update_connection($connection_id, $name, $provider, $config, $enabled = true) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        $result = $wpdb->update(
            $table_name,
            [
                'name' => $name,
                'provider' => $provider, 
                'config' => json_encode($config),
                'enabled' => $enabled ? 1 : 0,
                'updated_at' => current_time('mysql', false)
            ],
            ['connection_id' => $connection_id],
            ['%s', '%s', '%s', '%d', '%s'],
            ['%s']
        );
        
        if ($result === false) {
            throw new \Exception('Failed to update cloud connection: ' . $wpdb->last_error);
        }
        
        return $result;
    }
    
    /**
     * Delete a cloud connection
     */
    public function delete_connection($connection_id) {
        global $wpdb;
        $connections_table = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        $destinations_table = $wpdb->prefix . 'ld_wp_backup_cloud_destinations';
        
        // Delete associated destinations first
        $wpdb->delete($destinations_table, ['connection_id' => $connection_id], ['%s']);
        
        // Delete the connection
        $result = $wpdb->delete($connections_table, ['connection_id' => $connection_id], ['%s']);
        
        if ($result === false) {
            throw new \Exception('Failed to delete cloud connection: ' . $wpdb->last_error);
        }
        
        return $result;
    }
    
    /**
     * Test a connection
     */
    public function test_connection($connection_id) {
        $connection = $this->get_connection($connection_id);
        
        if (!$connection) {
            return [
                'success' => false,
                'message' => 'Connection not found'
            ];
        }
        
        // Add status info to the test result
        $status_info = $connection['enabled'] ? 'enabled' : 'disabled';
        $status_message = $connection['enabled'] ? '' : ' (Note: Connection is currently disabled)';
        
        try {
            $storage = $this->storage_factory->create($connection['provider'], $connection['config']);
            $result = $storage->test_connection();
            
            // Enhance the success message with status info
            if ($result['success']) {
                $result['message'] = $result['message'] . $status_message;
            } else {
                $result['message'] = $result['message'] . $status_message;
            }
            
            return $result;
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Connection test failed: ' . $e->getMessage() . $status_message
            ];
        }
    }
    
    /**
     * Get storage instance for a connection
     */
    public function get_storage($connection_id) {
        $connection = $this->get_connection($connection_id);
        
        if (!$connection) {
            throw new \Exception('Connection not found: ' . $connection_id);
        }
        
        if (!$connection['enabled']) {
            throw new \Exception('Connection is disabled: ' . $connection['name']);
        }
        
        return $this->storage_factory->create($connection['provider'], $connection['config']);
    }
    
    /**
     * Enable/disable a connection
     */
    public function toggle_connection($connection_id, $enabled) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        // First verify the connection exists
        $connection = $this->get_connection($connection_id);
        if (!$connection) {
            throw new \Exception('Connection not found: ' . $connection_id);
        }
        
        $enabled_value = $enabled ? 1 : 0;
        error_log("LD WP Backup: CloudConnectionManager::toggle_connection - ID: $connection_id, Enabled: $enabled_value");
        
        $result = $wpdb->update(
            $table_name,
            [
                'enabled' => $enabled_value,
                'updated_at' => current_time('mysql', false)
            ],
            ['connection_id' => $connection_id],
            ['%d', '%s'],
            ['%s']
        );
        
        if ($result === false) {
            error_log("LD WP Backup: Database update failed - " . $wpdb->last_error);
            throw new \Exception('Failed to update connection status: ' . $wpdb->last_error);
        }
        
        if ($result === 0) {
            error_log("LD WP Backup: No rows affected - connection may already be in the requested state");
            // This is actually OK - it means the connection was already in the desired state
            return true;
        }
        
        error_log("LD WP Backup: Successfully updated $result row(s)");
        return true;
    }
}