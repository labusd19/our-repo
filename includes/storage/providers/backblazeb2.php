<?php
/**
 * Backblaze B2 Storage Provider
 */

namespace LdWpBackup\Storage\Providers;

use LdWpBackup\Storage\StorageInterface;

class BackblazeB2 implements StorageInterface {
    private $config;
    private $api_url = 'https://api.backblazeb2.com';
    private $auth_token = null;
    private $upload_url = null;
    private $download_url = null;
    
    public function __construct($config) {
        $this->config = $config;
        $this->authenticate();
    }
    
    private function authenticate() {
        $auth_url = $this->api_url . '/b2api/v2/b2_authorize_account';
        $credentials = base64_encode($this->config['account_id'] . ':' . $this->config['application_key']);
        
        $headers = [
            'Authorization: Basic ' . $credentials
        ];
        
        $response = $this->make_request($auth_url, null, $headers, 'GET');
        
        $this->auth_token = $response['authorizationToken'];
        $this->api_url = $response['apiUrl'];
        $this->download_url = $response['downloadUrl'];
        
        // Get upload URL
        $this->get_upload_url();
    }
    
    private function get_upload_url() {
        $url = $this->api_url . '/b2api/v2/b2_get_upload_url';
        
        $headers = [
            'Authorization: Bearer ' . $this->auth_token,
            'Content-Type: application/json'
        ];
        
        $data = json_encode([
            'bucketId' => $this->get_bucket_id()
        ]);
        
        $response = $this->make_request($url, $data, $headers);
        
        $this->upload_url = $response['uploadUrl'];
        $this->upload_auth_token = $response['authorizationToken'];
    }
    
    private function get_bucket_id() {
        $url = $this->api_url . '/b2api/v2/b2_list_buckets';
        
        $headers = [
            'Authorization: Bearer ' . $this->auth_token,
            'Content-Type: application/json'
        ];
        
        $data = json_encode([
            'accountId' => $this->config['account_id']
        ]);
        
        $response = $this->make_request($url, $data, $headers);
        
        foreach ($response['buckets'] as $bucket) {
            if ($bucket['bucketName'] === $this->config['bucket_name']) {
                return $bucket['bucketId'];
            }
        }
        
        throw new \Exception('Bucket not found: ' . $this->config['bucket_name']);
    }
    
    public function upload($local_path, $remote_name) {
        try {
            $file_path = $this->get_full_path($remote_name);
            $file_content = file_get_contents($local_path);
            $file_size = filesize($local_path);
            $file_hash = sha1($file_content);
            
            $headers = [
                'Authorization: Bearer ' . $this->upload_auth_token,
                'X-Bz-File-Name: ' . $file_path,
                'Content-Type: application/octet-stream',
                'Content-Length: ' . $file_size,
                'X-Bz-Content-Sha1: ' . $file_hash
            ];
            
            $response = $this->make_request($this->upload_url, $file_content, $headers);
            
            return $response['fileId'];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to upload to Backblaze B2: " . $e->getMessage());
        }
    }
    
    public function download($remote_path, $local_path) {
        try {
            $download_url = $this->download_url . '/file/' . $this->config['bucket_name'] . '/' . $remote_path;
            
            $headers = [
                'Authorization: Bearer ' . $this->auth_token
            ];
            
            $file_content = $this->make_request($download_url, null, $headers, 'GET', false);
            
            file_put_contents($local_path, $file_content);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to download from Backblaze B2: " . $e->getMessage());
        }
    }
    
    public function delete($remote_path) {
        try {
            // First, get file info
            $file_info = $this->get_file_info($remote_path);
            
            $url = $this->api_url . '/b2api/v2/b2_delete_file_version';
            
            $headers = [
                'Authorization: Bearer ' . $this->auth_token,
                'Content-Type: application/json'
            ];
            
            $data = json_encode([
                'fileId' => $file_info['fileId'],
                'fileName' => $remote_path
            ]);
            
            $this->make_request($url, $data, $headers);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to delete from Backblaze B2: " . $e->getMessage());
        }
    }
    
    public function list_files($path = '') {
        try {
            $url = $this->api_url . '/b2api/v2/b2_list_file_names';
            
            $headers = [
                'Authorization: Bearer ' . $this->auth_token,
                'Content-Type: application/json'
            ];
            
            $data = json_encode([
                'bucketId' => $this->get_bucket_id(),
                'startFileName' => $this->get_full_path($path),
                'maxFileCount' => 10000
            ]);
            
            $response = $this->make_request($url, $data, $headers);
            
            $files = [];
            foreach ($response['files'] as $file) {
                $files[] = [
                    'name' => basename($file['fileName']),
                    'path' => $file['fileName'],
                    'size' => $file['contentLength'],
                    'modified' => date('Y-m-d H:i:s', $file['uploadTimestamp'] / 1000)
                ];
            }
            
            return $files;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to list Backblaze B2 files: " . $e->getMessage());
        }
    }
    
    public function exists($remote_path) {
        try {
            $this->get_file_info($remote_path);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function get_file_size($remote_path) {
        try {
            $file_info = $this->get_file_info($remote_path);
            return $file_info['contentLength'];
        } catch (\Exception $e) {
            throw new \Exception("Failed to get file size from Backblaze B2: " . $e->getMessage());
        }
    }
    
    private function get_file_info($remote_path) {
        $url = $this->api_url . '/b2api/v2/b2_list_file_names';
        
        $headers = [
            'Authorization: Bearer ' . $this->auth_token,
            'Content-Type: application/json'
        ];
        
        $data = json_encode([
            'bucketId' => $this->get_bucket_id(),
            'startFileName' => $remote_path,
            'maxFileCount' => 1
        ]);
        
        $response = $this->make_request($url, $data, $headers);
        
        if (empty($response['files']) || $response['files'][0]['fileName'] !== $remote_path) {
            throw new \Exception('File not found: ' . $remote_path);
        }
        
        return $response['files'][0];
    }
    
    public function test_connection() {
        try {
            $this->authenticate();
            
            return [
                'success' => true,
                'message' => 'Successfully connected to Backblaze B2',
                'bucket' => $this->config['bucket_name']
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to connect to Backblaze B2: ' . $e->getMessage()
            ];
        }
    }
    
    public function get_storage_info() {
        try {
            $files = $this->list_files();
            
            $total_size = 0;
            $file_count = count($files);
            
            foreach ($files as $file) {
                $total_size += $file['size'];
            }
            
            return [
                'total_files' => $file_count,
                'total_size' => $total_size,
                'total_size_formatted' => $this->format_bytes($total_size),
                'provider' => 'Backblaze B2',
                'bucket' => $this->config['bucket_name']
            ];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get Backblaze B2 storage info: " . $e->getMessage());
        }
    }
    
    private function get_full_path($file_name) {
        $path = '';
        
        if (!empty($this->config['path'])) {
            $path = trim($this->config['path'], '/') . '/';
        }
        
        return $path . $file_name;
    }
    
    private function make_request($url, $data = null, $headers = [], $method = 'POST', $decode_json = true) {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        
        if ($data !== null && in_array($method, ['POST', 'PUT'])) {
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