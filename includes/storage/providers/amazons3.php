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
            // For now, return empty array - implementing S3 list requires XML parsing
            // This is a complex operation that would need full S3 API implementation
            return [];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to list S3 files: " . $e->getMessage());
        }
    }
    
    public function exists($remote_path) {
        try {
            $url = $this->get_s3_url($remote_path);
            $headers = $this->get_auth_headers('HEAD', $remote_path, '');
            
            $this->make_s3_request($url, '', $headers, 'HEAD');
            
            return true;
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function get_file_size($remote_path) {
        try {
            $url = $this->get_s3_url($remote_path);
            $headers = $this->get_auth_headers('HEAD', $remote_path, '');
            
            $response = $this->make_s3_request($url, '', $headers, 'HEAD');
            
            // Extract content length from response headers if available
            return 0; // For now, return 0 - would need to parse HTTP headers properly
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get file size from S3: " . $e->getMessage());
        }
    }
    
    public function test_connection() {
        try {
            // Test connection by doing a HEAD request on the bucket
            $url = $this->get_s3_url('');
            $headers = $this->get_auth_headers('HEAD', '', '');
            
            $response = $this->make_s3_request($url, '', $headers, 'HEAD');
            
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
            // For now, return basic info - getting bucket statistics requires complex S3 API calls
            return [
                'total_files' => 0,
                'total_size' => 0,
                'total_size_formatted' => '0 B',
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
        $timestamp = gmdate('Ymd\THis\Z');
        $date = gmdate('Ymd');
        $service = 's3';
        $region = $this->client->region;
        $algorithm = 'AWS4-HMAC-SHA256';
        
        // Create canonical request
        $canonical_uri = '/' . ltrim($key, '/');
        if ($canonical_uri === '/') {
            $canonical_uri = '/';
        }
        $canonical_querystring = '';
        $content_hash = hash('sha256', $content);
        
        $canonical_headers = "host:{$this->client->bucket}.s3.{$region}.amazonaws.com\n";
        $canonical_headers .= "x-amz-content-sha256:{$content_hash}\n";
        $canonical_headers .= "x-amz-date:{$timestamp}\n";
        
        $signed_headers = 'host;x-amz-content-sha256;x-amz-date';
        
        $canonical_request = $method . "\n" . $canonical_uri . "\n" . $canonical_querystring . "\n" . $canonical_headers . "\n" . $signed_headers . "\n" . $content_hash;
        
        // Create string to sign
        $credential_scope = $date . '/' . $region . '/' . $service . '/aws4_request';
        $string_to_sign = $algorithm . "\n" . $timestamp . "\n" . $credential_scope . "\n" . hash('sha256', $canonical_request);
        
        // Calculate signature
        $signing_key = $this->get_signature_key($this->client->secret_key, $date, $region, $service);
        $signature = hash_hmac('sha256', $string_to_sign, $signing_key);
        
        // Create authorization header
        $authorization = $algorithm . ' Credential=' . $this->client->access_key . '/' . $credential_scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature;
        
        return [
            'Host: ' . $this->client->bucket . '.s3.' . $region . '.amazonaws.com',
            'X-Amz-Content-Sha256: ' . $content_hash,
            'X-Amz-Date: ' . $timestamp,
            'Authorization: ' . $authorization
        ];
    }
    
    private function get_signature_key($key, $date, $region, $service) {
        $kDate = hash_hmac('sha256', $date, 'AWS4' . $key, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', $service, $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        
        return $kSigning;
    }
    
    private function make_s3_request($url, $data = null, $headers = [], $method = 'GET') {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        
        if ($data !== null && in_array($method, ['PUT', 'POST'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        
        // For HEAD requests, we don't want the body
        if ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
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