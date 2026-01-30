<?php
/**
 * Microsoft OneDrive Storage Provider
 */

namespace LdWpBackup\Storage\Providers;

use LdWpBackup\Storage\StorageInterface;

class OneDrive implements StorageInterface {
    private $config;
    private $api_url = 'https://graph.microsoft.com/v1.0/';
    
    public function __construct($config) {
        $this->config = $config;
    }
    
    public function upload($local_path, $remote_name) {
        try {
            $access_token = $this->get_access_token();
            $upload_url = $this->get_upload_url($remote_name, $access_token);
            
            $file_size = filesize($local_path);
            
            if ($file_size <= 4 * 1024 * 1024) { // 4MB
                return $this->upload_small_file($local_path, $upload_url, $access_token);
            } else {
                return $this->upload_large_file($local_path, $upload_url, $access_token);
            }
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to upload to OneDrive: " . $e->getMessage());
        }
    }
    
    private function upload_small_file($local_path, $upload_url, $access_token) {
        $file_content = file_get_contents($local_path);
        
        $headers = [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/octet-stream'
        ];
        
        $response = $this->make_request($upload_url, $file_content, $headers, 'PUT');
        
        return $response['id'];
    }
    
    private function upload_large_file($local_path, $upload_url, $access_token) {
        // Create upload session
        $headers = [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ];
        
        $session_data = [
            'item' => [
                '@microsoft.graph.conflictBehavior' => 'replace'
            ]
        ];
        
        $response = $this->make_request($upload_url . ':/createUploadSession', json_encode($session_data), $headers);
        $upload_url = $response['uploadUrl'];
        
        // Upload file in chunks
        $file_handle = fopen($local_path, 'rb');
        $file_size = filesize($local_path);
        $chunk_size = 320 * 1024; // 320KB chunks
        $offset = 0;
        
        while (!feof($file_handle)) {
            $chunk = fread($file_handle, $chunk_size);
            $chunk_size_actual = strlen($chunk);
            
            if ($chunk_size_actual === 0) break;
            
            $headers = [
                'Content-Range: bytes ' . $offset . '-' . ($offset + $chunk_size_actual - 1) . '/' . $file_size,
                'Content-Length: ' . $chunk_size_actual
            ];
            
            $response = $this->make_request($upload_url, $chunk, $headers, 'PUT');
            $offset += $chunk_size_actual;
        }
        
        fclose($file_handle);
        
        return $response['id'];
    }
    
    public function download($remote_path, $local_path) {
        try {
            $access_token = $this->get_access_token();
            $download_url = $this->api_url . 'me/drive/items/' . $remote_path . '/content';
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $file_content = $this->make_request($download_url, null, $headers, 'GET', false);
            
            file_put_contents($local_path, $file_content);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to download from OneDrive: " . $e->getMessage());
        }
    }
    
    public function delete($remote_path) {
        try {
            $access_token = $this->get_access_token();
            $delete_url = $this->api_url . 'me/drive/items/' . $remote_path;
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $this->make_request($delete_url, null, $headers, 'DELETE');
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to delete from OneDrive: " . $e->getMessage());
        }
    }
    
    public function list_files($path = '') {
        try {
            $access_token = $this->get_access_token();
            $folder_id = $this->get_folder_id($path);
            
            $list_url = $this->api_url . 'me/drive/items/' . $folder_id . '/children';
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $response = $this->make_request($list_url, null, $headers, 'GET');
            
            $files = [];
            foreach ($response['value'] as $item) {
                if ($item['file']) {
                    $files[] = [
                        'name' => $item['name'],
                        'path' => $item['id'],
                        'size' => $item['size'],
                        'modified' => $item['lastModifiedDateTime']
                    ];
                }
            }
            
            return $files;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to list OneDrive files: " . $e->getMessage());
        }
    }
    
    public function exists($remote_path) {
        try {
            $access_token = $this->get_access_token();
            $url = $this->api_url . 'me/drive/items/' . $remote_path;
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $this->make_request($url, null, $headers, 'GET');
            
            return true;
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function get_file_size($remote_path) {
        try {
            $access_token = $this->get_access_token();
            $url = $this->api_url . 'me/drive/items/' . $remote_path;
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $response = $this->make_request($url, null, $headers, 'GET');
            
            return $response['size'];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get file size from OneDrive: " . $e->getMessage());
        }
    }
    
    public function test_connection() {
        try {
            $access_token = $this->get_access_token();
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $response = $this->make_request($this->api_url . 'me', null, $headers, 'GET');
            
            return [
                'success' => true,
                'message' => 'Successfully connected to OneDrive',
                'user' => $response['displayName'],
                'email' => $response['mail'] ?? $response['userPrincipalName']
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to connect to OneDrive: ' . $e->getMessage()
            ];
        }
    }
    
    public function get_storage_info() {
        try {
            $access_token = $this->get_access_token();
            
            $headers = [
                'Authorization: Bearer ' . $access_token
            ];
            
            $response = $this->make_request($this->api_url . 'me/drive', null, $headers, 'GET');
            
            $quota = $response['quota'];
            
            return [
                'total_space' => $quota['total'],
                'used_space' => $quota['used'],
                'available_space' => $quota['remaining'],
                'total_space_formatted' => $this->format_bytes($quota['total']),
                'used_space_formatted' => $this->format_bytes($quota['used']),
                'available_space_formatted' => $this->format_bytes($quota['remaining']),
                'provider' => 'Microsoft OneDrive'
            ];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get OneDrive storage info: " . $e->getMessage());
        }
    }
    
    private function get_access_token() {
        // Use the access token directly from config
        $access_token = $this->config['access_token'] ?? '';
        
        if (empty($access_token)) {
            throw new \Exception('OneDrive access token is required');
        }
        
        return $access_token;
    }
    
    private function get_folder_id($path) {
        if (empty($path)) {
            return !empty($this->config['folder_id']) ? $this->config['folder_id'] : 'root';
        }
        
        // Implementation for nested folders would go here
        return 'root';
    }
    
    private function get_upload_url($remote_name, $access_token) {
        $folder_id = $this->get_folder_id('');
        return $this->api_url . 'me/drive/items/' . $folder_id . ':/' . $remote_name . ':/content';
    }
    
    private function make_request($url, $data = null, $headers = [], $method = 'POST', $decode_json = true) {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        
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
        
        if ($decode_json) {
            $decoded = json_decode($response, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception("JSON decode error: " . json_last_error_msg());
            }
            return $decoded;
        }
        
        return $response;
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