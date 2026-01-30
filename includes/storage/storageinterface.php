<?php
/**
 * Storage Interface - Contract for all storage providers
 */

namespace LdWpBackup\Storage;

interface StorageInterface {
    /**
     * Upload a file to storage
     *
     * @param string $local_path Path to local file
     * @param string $remote_name Remote file name
     * @return string Remote file path/URL
     */
    public function upload($local_path, $remote_name);
    
    /**
     * Download a file from storage
     *
     * @param string $remote_path Remote file path
     * @param string $local_path Local destination path
     * @return bool Success status
     */
    public function download($remote_path, $local_path);
    
    /**
     * Delete a file from storage
     *
     * @param string $remote_path Remote file path
     * @return bool Success status
     */
    public function delete($remote_path);
    
    /**
     * List files in storage
     *
     * @param string $path Remote path
     * @return array List of files
     */
    public function list_files($path = '');
    
    /**
     * Check if file exists in storage
     *
     * @param string $remote_path Remote file path
     * @return bool File exists
     */
    public function exists($remote_path);
    
    /**
     * Get file size
     *
     * @param string $remote_path Remote file path
     * @return int File size in bytes
     */
    public function get_file_size($remote_path);
    
    /**
     * Test connection to storage
     *
     * @return array Connection test result
     */
    public function test_connection();
    
    /**
     * Get storage info (space used, available, etc.)
     *
     * @return array Storage information
     */
    public function get_storage_info();
}