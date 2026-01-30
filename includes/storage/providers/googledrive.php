<?php
/**
 * Google Drive Storage Provider
 */

namespace LdWpBackup\Storage\Providers;

use LdWpBackup\Storage\StorageInterface;

class GoogleDrive implements StorageInterface {
    private $config;
    private $client;
    private $service;
    
    public function __construct($config) {
        $this->config = $config;
        $this->init_client();
    }
    
    private function init_client() {
        // Use OAuth with refresh token
        $client_id = $this->config['client_id'] ?? '';
        $client_secret = $this->config['client_secret'] ?? '';
        $refresh_token = $this->config['refresh_token'] ?? '';
        
        if (empty($client_id) || empty($client_secret) || empty($refresh_token)) {
            throw new \Exception('Google Drive OAuth credentials are required (Client ID, Client Secret, and Refresh Token)');
        }
        
        $this->client = new \stdClass();
        $this->client->client_id = $client_id;
        $this->client->client_secret = $client_secret;
        $this->client->refresh_token = $refresh_token;
        $this->client->access_token = null;
        $this->client->token_expires = 0;
        
        // Get or refresh access token
        $this->ensure_valid_access_token();
    }
    
    private function ensure_valid_access_token() {
        // Check if we have a valid token (with 5-minute buffer)
        if ($this->client->access_token && time() < ($this->client->token_expires - 300)) {
            return; // Token is still valid
        }
        
        // Refresh the access token
        $this->refresh_access_token();
    }
    
    private function refresh_access_token() {
        $url = 'https://oauth2.googleapis.com/token';
        
        $data = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $this->client->refresh_token,
            'client_id' => $this->client->client_id,
            'client_secret' => $this->client->client_secret
        ];
        
        error_log("LD WP Backup: Google Drive - Refreshing access token");
        error_log("LD WP Backup: Google Drive - Client ID: " . substr($this->client->client_id, 0, 10) . "...");
        error_log("LD WP Backup: Google Drive - Has refresh token: " . (empty($this->client->refresh_token) ? 'NO' : 'YES'));
        
        $response = $this->make_request($url, http_build_query($data), [
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        
        error_log("LD WP Backup: Google Drive - Token refresh response: " . json_encode($response));
        
        if (!isset($response['access_token'])) {
            $error_msg = 'Failed to refresh Google Drive access token';
            if (isset($response['error'])) {
                $error_msg .= ': ' . $response['error'];
                if (isset($response['error_description'])) {
                    $error_msg .= ' - ' . $response['error_description'];
                }
                
                // Provide specific guidance for common errors
                if ($response['error'] === 'invalid_grant') {
                    $error_msg .= "\n\nThis usually means:\n";
                    $error_msg .= "1. The refresh token has expired or been revoked\n";
                    $error_msg .= "2. The Client ID/Secret don't match the refresh token\n";
                    $error_msg .= "3. You need to generate a new refresh token from OAuth Playground";
                }
            }
            throw new \Exception($error_msg);
        }
        
        $this->client->access_token = $response['access_token'];
        $expires_in = $response['expires_in'] ?? 3600; // Default to 1 hour
        $this->client->token_expires = time() + $expires_in;
        
        error_log("LD WP Backup: Google Drive - Access token refreshed successfully, expires in {$expires_in} seconds");
        
        // If a new refresh token is provided, update it (Google sometimes issues new ones)
        if (isset($response['refresh_token'])) {
            $this->client->refresh_token = $response['refresh_token'];
            error_log("LD WP Backup: Google Drive - New refresh token received");
        }
    }
    
    
    public function upload($local_path, $remote_name) {
        try {
            $this->ensure_valid_access_token();
            
            $file_content = file_get_contents($local_path);
            $file_size = filesize($local_path);
            
            // Create file metadata
            $metadata = [
                'name' => $remote_name,
                'parents' => [$this->get_folder_id()]
            ];
            
            // Simple upload for files under 5MB
            if ($file_size <= 5 * 1024 * 1024) {
                return $this->simple_upload($metadata, $file_content);
            } else {
                return $this->resumable_upload($metadata, $local_path);
            }
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to upload to Google Drive: " . $e->getMessage());
        }
    }
    
    private function simple_upload($metadata, $file_content) {
        $boundary = uniqid();
        $delimiter = "\r\n--" . $boundary . "\r\n";
        $close_delimiter = "\r\n--" . $boundary . "--";
        
        $body = $delimiter .
            'Content-Type: application/json' . "\r\n\r\n" .
            json_encode($metadata) . $delimiter .
            'Content-Type: application/octet-stream' . "\r\n\r\n" .
            $file_content . $close_delimiter;
        
        $headers = [
            'Authorization: Bearer ' . $this->client->access_token,
            'Content-Type: multipart/related; boundary="' . $boundary . '"',
            'Content-Length: ' . strlen($body)
        ];
        
        $url = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart';
        
        $response = $this->make_request($url, $body, $headers);
        
        return $response['id'];
    }
    
    private function resumable_upload($metadata, $local_path) {
        // For now, fall back to simple upload for files over 5MB
        $file_content = file_get_contents($local_path);
        return $this->simple_upload($metadata, $file_content);
    }
    
    public function download($remote_path, $local_path) {
        try {
            $this->ensure_valid_access_token();
            
            $download_url = 'https://www.googleapis.com/drive/v3/files/' . $remote_path . '?alt=media';
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token
            ];
            
            $file_content = $this->make_request($download_url, null, $headers, 'GET', false);
            
            file_put_contents($local_path, $file_content);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to download from Google Drive: " . $e->getMessage());
        }
    }
    
    public function delete($remote_path) {
        try {
            $this->ensure_valid_access_token();
            
            $delete_url = 'https://www.googleapis.com/drive/v3/files/' . $remote_path;
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token
            ];
            
            $this->make_request($delete_url, null, $headers, 'DELETE');
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to delete from Google Drive: " . $e->getMessage());
        }
    }
    
    public function list_files($path = '') {
        try {
            $folder_id = $this->get_folder_id();
            
            $query = "'{$folder_id}' in parents and trashed = false";
            
            $list_url = 'https://www.googleapis.com/drive/v3/files?' . http_build_query([
                'q' => $query,
                'fields' => 'files(id,name,size,modifiedTime,mimeType)'
            ]);
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token
            ];
            
            $response = $this->make_request($list_url, null, $headers, 'GET');
            
            $files = [];
            if (isset($response['files'])) {
                foreach ($response['files'] as $file) {
                    $files[] = [
                        'name' => $file['name'],
                        'path' => $file['id'],
                        'size' => $file['size'] ?? 0,
                        'modified' => $file['modifiedTime'],
                        'mime_type' => $file['mimeType'] ?? 'application/octet-stream'
                    ];
                }
            }
            
            return $files;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to list Google Drive files: " . $e->getMessage());
        }
    }
    
    public function exists($remote_path) {
        try {
            $url = 'https://www.googleapis.com/drive/v3/files/' . $remote_path;
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token
            ];
            
            $this->make_request($url, null, $headers, 'GET');
            
            return true;
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function get_file_size($remote_path) {
        try {
            $url = 'https://www.googleapis.com/drive/v3/files/' . $remote_path . '?fields=size';
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token
            ];
            
            $response = $this->make_request($url, null, $headers, 'GET');
            
            return $response['size'] ?? 0;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get file size from Google Drive: " . $e->getMessage());
        }
    }
    
    public function test_connection() {
        try {
            $this->ensure_valid_access_token();
            
            // Test the connection by trying to get user info
            $url = 'https://www.googleapis.com/drive/v3/about?fields=user';
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token,
                'Content-Type: application/json'
            ];
            
            $response = $this->make_request($url, null, $headers, 'GET');
            
            if (isset($response['user'])) {
                return [
                    'success' => true,
                    'message' => 'Successfully connected to Google Drive',
                    'user' => $response['user']['displayName'] ?? 'Google Drive User',
                    'email' => $response['user']['emailAddress'] ?? 'Unknown'
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Failed to get user information from Google Drive'
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to connect to Google Drive: ' . $e->getMessage()
            ];
        }
    }
    
    public function get_storage_info() {
        try {
            $about_url = 'https://www.googleapis.com/drive/v3/about?fields=storageQuota';
            
            $headers = [
                'Authorization: Bearer ' . $this->client->access_token
            ];
            
            $response = $this->make_request($about_url, null, $headers, 'GET');
            
            $quota = $response['storageQuota'] ?? [];
            $total = $quota['limit'] ?? 0;
            $used = $quota['usage'] ?? 0;
            $available = $total - $used;
            
            return [
                'total_space' => $total,
                'used_space' => $used,
                'available_space' => $available,
                'total_space_formatted' => $this->format_bytes($total),
                'used_space_formatted' => $this->format_bytes($used),
                'available_space_formatted' => $this->format_bytes($available),
                'provider' => 'Google Drive'
            ];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get Google Drive storage info: " . $e->getMessage());
        }
    }
    
    private function get_folder_id() {
        if (!empty($this->config['folder_id'])) {
            return $this->config['folder_id'];
        }
        
        // Use root folder if no folder specified
        return 'root';
    }
    
    private function make_request($url, $data = null, $headers = [], $method = 'POST') {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        if ($data !== null && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        curl_close($ch);
        
        if ($error) {
            throw new \Exception("CURL Error: " . $error);
        }
        
        if ($http_code >= 400) {
            throw new \Exception("HTTP Error: " . $http_code . " - " . $response);
        }
        
        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception("JSON decode error: " . json_last_error_msg());
        }
        
        return $decoded;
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
}