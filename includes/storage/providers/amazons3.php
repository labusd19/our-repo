<?php
/**
 * Amazon S3 Storage Provider
 */

namespace LdWpBackup\Storage\Providers;

use LdWpBackup\Storage\StorageInterface;

class AmazonS3 implements StorageInterface {
    private $config;
    private $client;
    
    public function __construct($config) {
        $this->config = $config;
        $this->init_client();
    }
    
    private function init_client() {
        // Use simple HTTP client instead of AWS SDK for now
        $this->client = new \stdClass();
        $this->client->region = $this->config['region'] ?? 'us-east-1';
        $this->client->bucket = $this->config['bucket'] ?? '';
        $this->client->access_key = $this->config['access_key'] ?? '';
        $this->client->secret_key = $this->config['secret_key'] ?? '';
        
        if (empty($this->client->access_key) || empty($this->client->secret_key) || empty($this->client->bucket)) {
            throw new \Exception('AWS S3 credentials are incomplete');
        }
    }
    
    public function upload($local_path, $remote_name) {
        $key = $this->get_full_path($remote_name);
        
        try {
            // Simple S3 upload using REST API instead of SDK
            $url = $this->get_s3_url($key);
            $file_content = file_get_contents($local_path);
            
            $headers = $this->get_auth_headers('PUT', $key, $file_content);
            
            $response = $this->make_s3_request($url, $file_content, $headers, 'PUT');
            
            return $url;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to upload to S3: " . $e->getMessage());
        }
    }
    
    public function download($remote_path, $local_path) {
        try {
            $url = $this->get_s3_url($remote_path);
            $headers = $this->get_auth_headers('GET', $remote_path);
            
            $response = $this->make_s3_request($url, null, $headers, 'GET');
            
            file_put_contents($local_path, $response);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to download from S3: " . $e->getMessage());
        }
    }
    
    public function delete($remote_path) {
        try {
            $url = $this->get_s3_url($remote_path);
            $headers = $this->get_auth_headers('DELETE', $remote_path);
            
            $this->make_s3_request($url, null, $headers, 'DELETE');
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to delete from S3: " . $e->getMessage());
        }
    }
    
    public function list_files($path = '') {
        $prefix = $this->get_full_path($path);
        
        try {
            $result = $this->client->listObjects([
                'Bucket' => $this->config['bucket'],
                'Prefix' => $prefix
            ]);
            
            $files = [];
            if (isset($result['Contents'])) {
                foreach ($result['Contents'] as $object) {
                    $files[] = [
                        'name' => basename($object['Key']),
                        'path' => $object['Key'],
                        'size' => $object['Size'],
                        'modified' => $object['LastModified']->format('Y-m-d H:i:s')
                    ];
                }
            }
            
            return $files;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to list S3 files: " . $e->getMessage());
        }
    }
    
    public function exists($remote_path) {
        try {
            $this->client->headObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $remote_path
            ]);
            
            return true;
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function get_file_size($remote_path) {
        try {
            $result = $this->client->headObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $remote_path
            ]);
            
            return $result['ContentLength'];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get file size from S3: " . $e->getMessage());
        }
    }
    
    public function test_connection() {
        try {
            $result = $this->client->headBucket([
                'Bucket' => $this->config['bucket']
            ]);
            
            return [
                'success' => true,
                'message' => 'Successfully connected to S3 bucket',
                'region' => $this->config['region'],
                'bucket' => $this->config['bucket']
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to connect to S3: ' . $e->getMessage()
            ];
        }
    }
    
    public function get_storage_info() {
        try {
            // Get bucket size and object count
            $result = $this->client->listObjects([
                'Bucket' => $this->config['bucket']
            ]);
            
            $total_size = 0;
            $object_count = 0;
            
            if (isset($result['Contents'])) {
                foreach ($result['Contents'] as $object) {
                    $total_size += $object['Size'];
                    $object_count++;
                }
            }
            
            return [
                'total_files' => $object_count,
                'total_size' => $total_size,
                'total_size_formatted' => $this->format_bytes($total_size),
                'provider' => 'Amazon S3',
                'bucket' => $this->config['bucket'],
                'region' => $this->config['region']
            ];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get S3 storage info: " . $e->getMessage());
        }
    }
    
    private function get_full_path($file_name) {
        $path = '';
        
        if (!empty($this->config['path'])) {
            $path = trim($this->config['path'], '/') . '/';
        }
        
        return $path . $file_name;
    }
    
    private function get_s3_url($key) {
        $bucket = $this->client->bucket;
        $region = $this->client->region;
        
        if ($region === 'us-east-1') {
            return "https://{$bucket}.s3.amazonaws.com/{$key}";
        } else {
            return "https://{$bucket}.s3.{$region}.amazonaws.com/{$key}";
        }
    }
    
    private function get_auth_headers($method, $key, $content = '') {
        $date = gmdate('D, d M Y H:i:s T');
        $content_type = 'application/octet-stream';
        $content_md5 = base64_encode(md5($content, true));
        
        $string_to_sign = "{$method}\n{$content_md5}\n{$content_type}\n{$date}\n/{$this->client->bucket}/{$key}";
        
        $signature = base64_encode(hash_hmac('sha1', $string_to_sign, $this->client->secret_key, true));
        
        return [
            'Date: ' . $date,
            'Content-Type: ' . $content_type,
            'Content-MD5: ' . $content_md5,
            'Authorization: AWS ' . $this->client->access_key . ':' . $signature
        ];
    }
    
    private function make_s3_request($url, $data = null, $headers = [], $method = 'GET') {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        if ($data !== null && in_array($method, ['PUT', 'POST'])) {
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