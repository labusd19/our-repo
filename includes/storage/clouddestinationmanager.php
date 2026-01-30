<?php
/**
 * Cloud Destination Manager - Manages backup destinations to multiple cloud providers
 */

namespace LdWpBackup\Storage;

class CloudDestinationManager {
    private $connection_manager;
    
    public function __construct() {
        $this->connection_manager = new CloudConnectionManager();
    }
    
    /**
     * Upload backup to selected cloud destinations
     */
    public function upload_to_destinations($backup_id, $archive_path, $connection_ids) {
        $results = [];
        
        foreach ($connection_ids as $connection_id) {
            $results[$connection_id] = $this->upload_to_destination($backup_id, $archive_path, $connection_id);
        }
        
        return $results;
    }
    
    /**
     * Upload backup to a single cloud destination
     */
    public function upload_to_destination($backup_id, $archive_path, $connection_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_destinations';
        
        try {
            // Record the upload attempt
            $wpdb->insert(
                $table_name,
                [
                    'backup_id' => $backup_id,
                    'connection_id' => $connection_id,
                    'status' => 'uploading'
                ],
                ['%s', '%s', '%s']
            );
            
            // Get storage instance and upload
            $storage = $this->connection_manager->get_storage($connection_id);
            $cloud_path = $storage->upload($archive_path, $backup_id . '.ldbackup');
            
            // Update with success
            $wpdb->update(
                $table_name,
                [
                    'cloud_path' => $cloud_path,
                    'status' => 'completed',
                    'uploaded_at' => current_time('mysql', false)
                ],
                [
                    'backup_id' => $backup_id,
                    'connection_id' => $connection_id
                ],
                ['%s', '%s', '%s'],
                ['%s', '%s']
            );
            
            return [
                'success' => true,
                'cloud_path' => $cloud_path
            ];
            
        } catch (\Exception $e) {
            // Update with error
            $wpdb->update(
                $table_name,
                [
                    'status' => 'failed',
                    'error_message' => $e->getMessage()
                ],
                [
                    'backup_id' => $backup_id,
                    'connection_id' => $connection_id
                ],
                ['%s', '%s'],
                ['%s', '%s']
            );
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get destinations for a backup
     */
    public function get_backup_destinations($backup_id) {
        global $wpdb;
        $destinations_table = $wpdb->prefix . 'ld_wp_backup_cloud_destinations';
        $connections_table = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        $query = "
            SELECT d.*, c.name as connection_name, c.provider 
            FROM $destinations_table d
            LEFT JOIN $connections_table c ON d.connection_id = c.connection_id
            WHERE d.backup_id = %s
            ORDER BY d.id ASC
        ";
        
        return $wpdb->get_results($wpdb->prepare($query, $backup_id), ARRAY_A);
    }
    
    /**
     * Delete backup from cloud destinations
     */
    public function delete_from_destinations($backup_id) {
        $destinations = $this->get_backup_destinations($backup_id);
        $results = [];
        
        foreach ($destinations as $destination) {
            if ($destination['status'] === 'completed' && !empty($destination['cloud_path'])) {
                $results[$destination['connection_id']] = $this->delete_from_destination(
                    $backup_id, 
                    $destination['connection_id'],
                    $destination['cloud_path']
                );
            }
        }
        
        // Remove destination records
        global $wpdb;
        $table_name = $wpdb->prefix . 'ld_wp_backup_cloud_destinations';
        $wpdb->delete($table_name, ['backup_id' => $backup_id], ['%s']);
        
        return $results;
    }
    
    /**
     * Delete backup from a single cloud destination
     */
    private function delete_from_destination($backup_id, $connection_id, $cloud_path) {
        try {
            $storage = $this->connection_manager->get_storage($connection_id);
            $storage->delete($cloud_path);
            
            return ['success' => true];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get backup destinations summary
     */
    public function get_destinations_summary($backup_id) {
        $destinations = $this->get_backup_destinations($backup_id);
        
        $summary = [
            'total' => count($destinations),
            'completed' => 0,
            'failed' => 0,
            'uploading' => 0,
            'destinations' => []
        ];
        
        foreach ($destinations as $dest) {
            $summary['destinations'][] = [
                'name' => $dest['connection_name'],
                'provider' => $dest['provider'],
                'status' => $dest['status'],
                'error' => $dest['error_message']
            ];
            
            if ($dest['status'] === 'completed') {
                $summary['completed']++;
            } elseif ($dest['status'] === 'failed') {
                $summary['failed']++;
            } elseif ($dest['status'] === 'uploading') {
                $summary['uploading']++;
            }
        }
        
        return $summary;
    }
}