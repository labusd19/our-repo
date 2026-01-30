<?php
/**
 * Encryption utility class
 */

namespace LdWpBackup\Utils;

class Encryption {
    private $cipher = 'aes-256-cbc';
    private $key_length = 32;
    private $iv_length = 16;
    
    public function __construct() {
        // Ensure OpenSSL is available
        if (!extension_loaded('openssl')) {
            throw new \Exception('OpenSSL extension is required for encryption');
        }
    }
    
    public function encrypt_file($file_path, $password = null) {
        if (!file_exists($file_path)) {
            throw new \Exception("File not found: $file_path");
        }
        
        $password = $password ?: $this->get_encryption_key();
        $key = $this->derive_key($password);
        $iv = random_bytes($this->iv_length);
        
        $input_file = fopen($file_path, 'rb');
        $encrypted_file = $file_path . '.encrypted';
        $output_file = fopen($encrypted_file, 'wb');
        
        if (!$input_file || !$output_file) {
            throw new \Exception('Cannot open files for encryption');
        }
        
        // Write IV to the beginning of the encrypted file
        fwrite($output_file, $iv);
        
        // Encrypt file in chunks
        $chunk_size = 8192;
        $cipher_context = openssl_encrypt_init($this->cipher, $key, $iv);
        
        while (!feof($input_file)) {
            $chunk = fread($input_file, $chunk_size);
            if ($chunk === false) {
                break;
            }
            
            $encrypted_chunk = openssl_encrypt_update($cipher_context, $chunk);
            fwrite($output_file, $encrypted_chunk);
        }
        
        // Finalize encryption
        $final_chunk = openssl_encrypt_final($cipher_context);
        fwrite($output_file, $final_chunk);
        
        fclose($input_file);
        fclose($output_file);
        
        // Remove original file
        unlink($file_path);
        
        // Rename encrypted file
        rename($encrypted_file, $file_path);
        
        return $file_path;
    }
    
    public function decrypt_file($file_path, $password = null) {
        if (!file_exists($file_path)) {
            throw new \Exception("File not found: $file_path");
        }
        
        $password = $password ?: $this->get_encryption_key();
        $key = $this->derive_key($password);
        
        $input_file = fopen($file_path, 'rb');
        $decrypted_file = $file_path . '.decrypted';
        $output_file = fopen($decrypted_file, 'wb');
        
        if (!$input_file || !$output_file) {
            throw new \Exception('Cannot open files for decryption');
        }
        
        // Read IV from the beginning of the encrypted file
        $iv = fread($input_file, $this->iv_length);
        
        // Decrypt file in chunks
        $chunk_size = 8192;
        $cipher_context = openssl_decrypt_init($this->cipher, $key, $iv);
        
        while (!feof($input_file)) {
            $chunk = fread($input_file, $chunk_size);
            if ($chunk === false) {
                break;
            }
            
            $decrypted_chunk = openssl_decrypt_update($cipher_context, $chunk);
            fwrite($output_file, $decrypted_chunk);
        }
        
        // Finalize decryption
        $final_chunk = openssl_decrypt_final($cipher_context);
        fwrite($output_file, $final_chunk);
        
        fclose($input_file);
        fclose($output_file);
        
        // Remove encrypted file
        unlink($file_path);
        
        // Rename decrypted file
        rename($decrypted_file, $file_path);
        
        return $file_path;
    }
    
    public function encrypt_string($data, $password = null) {
        $password = $password ?: $this->get_encryption_key();
        $key = $this->derive_key($password);
        $iv = random_bytes($this->iv_length);
        
        $encrypted = openssl_encrypt($data, $this->cipher, $key, 0, $iv);
        
        if ($encrypted === false) {
            throw new \Exception('Encryption failed');
        }
        
        return base64_encode($iv . $encrypted);
    }
    
    public function decrypt_string($encrypted_data, $password = null) {
        $password = $password ?: $this->get_encryption_key();
        $key = $this->derive_key($password);
        
        $data = base64_decode($encrypted_data);
        $iv = substr($data, 0, $this->iv_length);
        $encrypted = substr($data, $this->iv_length);
        
        $decrypted = openssl_decrypt($encrypted, $this->cipher, $key, 0, $iv);
        
        if ($decrypted === false) {
            throw new \Exception('Decryption failed');
        }
        
        return $decrypted;
    }
    
    private function derive_key($password) {
        $salt = $this->get_salt();
        return hash_pbkdf2('sha256', $password, $salt, 10000, $this->key_length, true);
    }
    
    private function get_encryption_key() {
        $key = get_option('ld_wp_backup_encryption_key');
        
        if (!$key) {
            $key = $this->generate_encryption_key();
            update_option('ld_wp_backup_encryption_key', $key);
        }
        
        return $key;
    }
    
    private function generate_encryption_key() {
        return bin2hex(random_bytes($this->key_length));
    }
    
    private function get_salt() {
        $salt = get_option('ld_wp_backup_encryption_salt');
        
        if (!$salt) {
            $salt = bin2hex(random_bytes(16));
            update_option('ld_wp_backup_encryption_salt', $salt);
        }
        
        return $salt;
    }
    
    public function is_encrypted_file($file_path) {
        if (!file_exists($file_path)) {
            return false;
        }
        
        // Check if file starts with what looks like an IV
        $handle = fopen($file_path, 'rb');
        $header = fread($handle, $this->iv_length);
        fclose($handle);
        
        // Simple heuristic: encrypted files should have random-looking headers
        // This is not foolproof but works for our use case
        return strlen($header) === $this->iv_length && !ctype_print($header);
    }
    
    public function get_file_hash($file_path) {
        if (!file_exists($file_path)) {
            throw new \Exception("File not found: $file_path");
        }
        
        return hash_file('sha256', $file_path);
    }
    
    public function verify_file_integrity($file_path, $expected_hash) {
        $actual_hash = $this->get_file_hash($file_path);
        return hash_equals($expected_hash, $actual_hash);
    }
}