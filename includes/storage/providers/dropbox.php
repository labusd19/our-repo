<?php
/**
 * Dropbox Storage Provider
 */

namespace LdWpBackup\Storage\Providers;

use LdWpBackup\Storage\StorageInterface;

class Dropbox implements StorageInterface {
    private $config;
    private $api_url = 'https://api.dropboxapi.com/2/';
    private $content_api_url = 'https://content.dropboxapi.com/2/';
    
    public function __construct($config) {
        $this->config = $config;
    }
    
    public function upload($local_path, $remote_name) {
        $file_size = filesize($local_path);
        $remote_path = $this->get_full_path($remote_name);
        
        try {
            if ($file_size <= 150 * 1024 * 1024) { // 150MB
                return $this->upload_simple($local_path, $remote_path);
            } else {
                return $this->upload_session($local_path, $remote_path);
            }
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to upload to Dropbox: " . $e->getMessage());
        }
    }
    
    private function upload_simple($local_path, $remote_path) {
        $file_content = file_get_contents($local_path);
        
        $headers = [
            'Authorization: Bearer ' . $this->config['access_token'],
            'Content-Type: application/octet-stream',
            'Dropbox-API-Arg: ' . json_encode([
                'path' => $remote_path,
                'mode' => 'overwrite',
                'autorename' => false
            ])
        ];
        
        $response = $this->make_request($this->content_api_url . 'files/upload', $file_content, $headers);
        
        return $response['path_display'];
    }
    
    private function upload_session($local_path, $remote_path) {
        $file_handle = fopen($local_path, 'rb');
        $file_size = filesize($local_path);
        $chunk_size = 8 * 1024 * 1024; // 8MB chunks
        
        // Start upload session
        $headers = [
            'Authorization: Bearer ' . $this->config['access_token'],
            'Content-Type: application/octet-stream',
            'Dropbox-API-Arg: ' . json_encode(['close' => false])
        ];
        
        $first_chunk = fread($file_handle, $chunk_size);
        $response = $this->make_request($this->content_api_url . 'files/upload_session/start', $first_chunk, $headers);
        
        $session_id = $response['session_id'];
        $offset = strlen($first_chunk);
        
        // Upload remaining chunks
        while (!feof($file_handle)) {
            $chunk = fread($file_handle, $chunk_size);
            if (empty($chunk)) break;
            
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/octet-stream',
                'Dropbox-API-Arg: ' . json_encode([
                    'cursor' => [
                        'session_id' => $session_id,
                        'offset' => $offset
                    ],
                    'close' => false
                ])
            ];
            
            $this->make_request($this->content_api_url . 'files/upload_session/append_v2', $chunk, $headers);
            $offset += strlen($chunk);
        }
        
        // Finish upload session
        $headers = [
            'Authorization: Bearer ' . $this->config['access_token'],
            'Content-Type: application/octet-stream',
            'Dropbox-API-Arg: ' . json_encode([
                'cursor' => [
                    'session_id' => $session_id,
                    'offset' => $offset
                ],
                'commit' => [
                    'path' => $remote_path,
                    'mode' => 'overwrite',
                    'autorename' => false
                ]
            ])
        ];
        
        $response = $this->make_request($this->content_api_url . 'files/upload_session/finish', '', $headers);
        
        fclose($file_handle);
        
        return $response['path_display'];
    }
    
    public function download($remote_path, $local_path) {
        try {
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Dropbox-API-Arg: ' . json_encode(['path' => $remote_path])
            ];
            
            $file_content = $this->make_request($this->content_api_url . 'files/download', null, $headers, false);
            
            file_put_contents($local_path, $file_content);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to download from Dropbox: " . $e->getMessage());
        }
    }
    
    public function delete($remote_path) {
        try {
            $data = ['path' => $remote_path];
            
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/json'
            ];
            
            $this->make_request($this->api_url . 'files/delete_v2', json_encode($data), $headers);
            
            return true;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to delete from Dropbox: " . $e->getMessage());
        }
    }
    
    public function list_files($path = '') {
        try {
            $folder_path = $this->get_full_path($path);
            if ($folder_path === '/') {
                $folder_path = '';
            }
            
            $data = [
                'path' => $folder_path,
                'recursive' => false,
                'include_media_info' => false,
                'include_deleted' => false,
                'include_has_explicit_shared_members' => false
            ];
            
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/json'
            ];
            
            $response = $this->make_request($this->api_url . 'files/list_folder', json_encode($data), $headers);
            
            $files = [];
            foreach ($response['entries'] as $entry) {
                if ($entry['.tag'] === 'file') {
                    $files[] = [
                        'name' => $entry['name'],
                        'path' => $entry['path_display'],
                        'size' => $entry['size'],
                        'modified' => $entry['client_modified']
                    ];
                }
            }
            
            return $files;
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to list Dropbox files: " . $e->getMessage());
        }
    }
    
    public function exists($remote_path) {
        try {
            $data = ['path' => $remote_path];
            
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/json'
            ];
            
            $this->make_request($this->api_url . 'files/get_metadata', json_encode($data), $headers);
            
            return true;
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function get_file_size($remote_path) {
        try {
            $data = ['path' => $remote_path];
            
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/json'
            ];
            
            $response = $this->make_request($this->api_url . 'files/get_metadata', json_encode($data), $headers);
            
            return $response['size'];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get file size from Dropbox: " . $e->getMessage());
        }
    }
    
    public function test_connection() {
        try {
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/json'
            ];
            
            $response = $this->make_request($this->api_url . 'users/get_current_account', json_encode(null), $headers);
            
            return [
                'success' => true,
                'message' => 'Successfully connected to Dropbox',
                'user' => $response['name']['display_name'],
                'email' => $response['email']
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to connect to Dropbox: ' . $e->getMessage()
            ];
        }
    }
    
    public function get_storage_info() {
        try {
            $headers = [
                'Authorization: Bearer ' . $this->config['access_token'],
                'Content-Type: application/json'
            ];
            
            $response = $this->make_request($this->api_url . 'users/get_space_usage', json_encode(null), $headers);
            
            $used = $response['used'];
            $allocated = $response['allocation']['allocated'];
            
            return [
                'total_space' => $allocated,
                'used_space' => $used,
                'available_space' => $allocated - $used,
                'total_space_formatted' => $this->format_bytes($allocated),
                'used_space_formatted' => $this->format_bytes($used),
                'available_space_formatted' => $this->format_bytes($allocated - $used),
                'provider' => 'Dropbox'
            ];
            
        } catch (\Exception $e) {
            throw new \Exception("Failed to get Dropbox storage info: " . $e->getMessage());
        }
    }
    
    private function get_full_path($file_name) {
        $path = '';
        
        if (!empty($this->config['path'])) {
            $path = '/' . trim($this->config['path'], '/');
        }
        
        return $path . '/' . $file_name;
    }
    
    private function make_request($url, $data = null, $headers = [], $decode_json = true) {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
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