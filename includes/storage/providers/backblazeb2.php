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
    private $account_id = null;
    private $allowed_bucket_id = null;
    
    public function __construct($config) {
        $this->config = $config;
        
        // Validate required configuration
        if (empty($this->config['account_id'])) {
            throw new \Exception('Backblaze B2 Account ID is required');
        }
        if (empty($this->config['application_key'])) {
            throw new \Exception('Backblaze B2 Application Key is required');
        }
        if (empty($this->config['bucket_name'])) {
            throw new \Exception('Backblaze B2 Bucket Name is required');
        }
        
        // Don't authenticate during construction - do it lazily when needed
    }
    
    private function authenticate() {
        // Skip if already authenticated
        if ($this->auth_token) {
            return;
        }
        
        error_log("LD WP Backup: Backblaze B2 - Starting authentication");
        error_log("LD WP Backup: Backblaze B2 - Account ID: " . substr($this->config['account_id'], 0, 8) . "...");
        error_log("LD WP Backup: Backblaze B2 - Has Application Key: " . (empty($this->config['application_key']) ? 'NO' : 'YES'));
        
        $auth_url = $this->api_url . '/b2api/v2/b2_authorize_account';
        $credentials = base64_encode($this->config['account_id'] . ':' . $this->config['application_key']);
        
        $headers = [
            'Authorization: Basic ' . $credentials
        ];
        
        try {
            $response = $this->make_request($auth_url, null, $headers, 'GET');
            
            if (!isset($response['authorizationToken'])) {
                throw new \Exception('Invalid response from Backblaze B2 authentication');
            }
            
            $this->auth_token = $response['authorizationToken'];
            $this->api_url = $response['apiUrl'];
            $this->download_url = $response['downloadUrl'];
            $this->account_id = $response['accountId']; // Use the account ID from auth response
            
            error_log("LD WP Backup: Backblaze B2 - Authentication successful");
            error_log("LD WP Backup: Backblaze B2 - API URL: " . $this->api_url);
            error_log("LD WP Backup: Backblaze B2 - Authenticated Account ID: " . $this->account_id);
            
            // Log allowed capabilities if available and check for bucket restrictions
            if (isset($response['allowed'])) {
                error_log("LD WP Backup: Backblaze B2 - Allowed capabilities: " . json_encode($response['allowed']));
                
                // Check if this key is restricted to a specific bucket
                if (isset($response['allowed']['bucketId']) && !empty($response['allowed']['bucketId'])) {
                    $this->allowed_bucket_id = $response['allowed']['bucketId'];
                    error_log("LD WP Backup: Backblaze B2 - Key is restricted to bucket ID: " . $this->allowed_bucket_id);
                }
                
                // Also check if bucketName is specified in allowed capabilities
                if (isset($response['allowed']['bucketName']) && !empty($response['allowed']['bucketName'])) {
                    error_log("LD WP Backup: Backblaze B2 - Key is restricted to bucket name: " . $response['allowed']['bucketName']);
                    // Verify the configured bucket matches the allowed bucket
                    if ($response['allowed']['bucketName'] !== $this->config['bucket_name']) {
                        error_log("LD WP Backup: Backblaze B2 - Bucket name mismatch! Allowed: " . $response['allowed']['bucketName'] . ", Configured: " . $this->config['bucket_name']);
                    }
                }
            }
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Backblaze B2 - Authentication failed: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function get_upload_url() {
        // Skip if already have upload URL
        if ($this->upload_url) {
            return;
        }
        
        // Ensure we're authenticated first
        $this->authenticate();
        
        error_log("LD WP Backup: Backblaze B2 - Getting upload URL");
        
        $url = $this->api_url . '/b2api/v2/b2_get_upload_url';
        
        $headers = [
            'Authorization: Bearer ' . $this->auth_token,
            'Content-Type: application/json'
        ];
        
        $data = json_encode([
            'bucketId' => $this->get_bucket_id()
        ]);
        
        try {
            $response = $this->make_request($url, $data, $headers);
            
            if (!isset($response['uploadUrl'])) {
                throw new \Exception('Invalid response from Backblaze B2 get upload URL');
            }
            
            $this->upload_url = $response['uploadUrl'];
            $this->upload_auth_token = $response['authorizationToken'];
            
            error_log("LD WP Backup: Backblaze B2 - Upload URL obtained successfully");
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Backblaze B2 - Failed to get upload URL: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function get_bucket_id() {
        // Cache bucket ID to avoid repeated API calls
        static $bucket_id = null;
        if ($bucket_id) {
            return $bucket_id;
        }
        
        // Ensure we're authenticated first
        $this->authenticate();
        
        error_log("LD WP Backup: Backblaze B2 - Getting bucket ID for: " . $this->config['bucket_name']);
        
        // Check if we have bucket restrictions from auth response
        if (isset($this->allowed_bucket_id)) {
            error_log("LD WP Backup: Backblaze B2 - Using restricted bucket ID: " . $this->allowed_bucket_id);
            $bucket_id = $this->allowed_bucket_id;
            return $bucket_id;
        }
        
        $url = $this->api_url . '/b2api/v2/b2_list_buckets';
        
        $headers = [
            'Authorization: Bearer ' . $this->auth_token,
            'Content-Type: application/json'
        ];
        
        // Use the account ID from auth response for list_buckets call
        $account_id_to_use = $this->account_id;
        
        $data = json_encode([
            'accountId' => $account_id_to_use
        ]);
        
        error_log("LD WP Backup: Backblaze B2 - Auth token length: " . strlen($this->auth_token));
        error_log("LD WP Backup: Backblaze B2 - Config account ID: " . $this->config['account_id']);
        error_log("LD WP Backup: Backblaze B2 - Auth response account ID: " . $this->account_id);
        error_log("LD WP Backup: Backblaze B2 - Using account ID: " . $account_id_to_use);
        error_log("LD WP Backup: Backblaze B2 - Request payload: " . $data);
        
        // Add a small delay to ensure auth token is fully valid
        usleep(100000); // 100ms delay
        
        try {
            $response = $this->make_request($url, $data, $headers);
            
            if (!isset($response['buckets']) || !is_array($response['buckets'])) {
                throw new \Exception('Invalid response from Backblaze B2 list buckets');
            }
            
            foreach ($response['buckets'] as $bucket) {
                if ($bucket['bucketName'] === $this->config['bucket_name']) {
                    $bucket_id = $bucket['bucketId'];
                    error_log("LD WP Backup: Backblaze B2 - Found bucket ID: " . $bucket_id);
                    return $bucket_id;
                }
            }
            
            throw new \Exception('Bucket not found: ' . $this->config['bucket_name']);
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Backblaze B2 - Failed to get bucket ID: " . $e->getMessage());
            
            // If we get a 401 error, the auth token is being rejected
            if (strpos($e->getMessage(), '401') !== false || strpos($e->getMessage(), 'bad_auth_token') !== false) {
                error_log("LD WP Backup: Backblaze B2 - Bucket listing failed with 401, trying direct bucket access");
                
                // Instead of trying to list all buckets, try to get upload URL directly
                // This approach works if the key is restricted to the specific bucket we want
                try {
                    // Try to get upload URL by bucket name directly (if it fails, we'll get a proper error)
                    $upload_url_endpoint = $this->api_url . '/b2api/v2/b2_get_upload_url';
                    
                    // We need to make an educated guess about the bucket ID or try the bucket name
                    // For now, throw a helpful error message since we can't proceed without bucket ID
                    throw new \Exception('Cannot access bucket "' . $this->config['bucket_name'] . '" with this Application Key. ' . 
                        'The authentication succeeds but bucket listing fails. This indicates:' . "\n" .
                        '1. The bucket may not exist' . "\n" .
                        '2. The Application Key may be restricted but not properly configured' . "\n" .
                        '3. There may be a timing issue with the auth token' . "\n\n" .
                        'Please verify the bucket exists and create a new unrestricted Application Key with "Read and Write" permissions for all buckets.');
                        
                } catch (\Exception $inner_e) {
                    error_log("LD WP Backup: Backblaze B2 - Direct bucket access also failed: " . $inner_e->getMessage());
                    throw $inner_e;
                }
            }
            
            throw $e;
        }
    }
    
    public function upload($local_path, $remote_name) {
        try {
            // Ensure we have upload URL
            $this->get_upload_url();
            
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
            // Ensure we're authenticated
            $this->authenticate();
            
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
            // Ensure we're authenticated
            $this->authenticate();
            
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
            // Ensure we're authenticated
            $this->authenticate();
            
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
        // Ensure we're authenticated
        $this->authenticate();
        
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
            error_log("LD WP Backup: Backblaze B2 - Starting connection test");
            
            // Test basic authentication
            $this->authenticate();
            
            // Test bucket access by getting bucket ID
            $bucket_id = $this->get_bucket_id();
            
            error_log("LD WP Backup: Backblaze B2 - Connection test successful");
            
            return [
                'success' => true,
                'message' => 'Successfully connected to Backblaze B2',
                'bucket' => $this->config['bucket_name'],
                'bucket_id' => $bucket_id
            ];
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Backblaze B2 - Connection test failed: " . $e->getMessage());
            
            return [
                'success' => false,
                'message' => 'Failed to connect to Backblaze B2: ' . $e->getMessage()
            ];
        }
    }
    
    public function get_storage_info() {
        try {
            // Ensure we're authenticated
            $this->authenticate();
            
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
        error_log("LD WP Backup: Backblaze B2 - Making {$method} request to: " . parse_url($url, PHP_URL_PATH));
        
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60); // Reduced timeout to 60 seconds
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30); // 30 second connection timeout
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        
        if ($data !== null && in_array($method, ['POST', 'PUT'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        
        $start_time = microtime(true);
        $response = curl_exec($ch);
        $end_time = microtime(true);
        
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $request_time = round(($end_time - $start_time) * 1000, 2);
        
        curl_close($ch);
        
        error_log("LD WP Backup: Backblaze B2 - Request completed in {$request_time}ms, HTTP code: {$http_code}");
        
        if ($error) {
            error_log("LD WP Backup: Backblaze B2 - CURL Error: " . $error);
            throw new \Exception("CURL Error: " . $error);
        }
        
        if ($http_code >= 400) {
            error_log("LD WP Backup: Backblaze B2 - HTTP Error {$http_code}: " . substr($response, 0, 200));
            throw new \Exception("HTTP Error: " . $http_code . " - " . $response);
        }
        
        if ($decode_json) {
            $decoded = json_decode($response, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log("LD WP Backup: Backblaze B2 - JSON decode error: " . json_last_error_msg());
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