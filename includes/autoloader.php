<?php
/**
 * Autoloader for LD WP Backup plugin
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Only register if not already registered
if (!class_exists('LdWpBackup\Core\Plugin')) {
    spl_autoload_register(function($class) {
        $prefix = 'LdWpBackup\\';
        $base_dir = LD_WP_BACKUP_PLUGIN_DIR . 'includes/';
        
        // Check if class uses our namespace
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }
        
        // Get the relative class name
        $relative_class = substr($class, $len);
        
        // Replace namespace separators with directory separators
        $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
        
        // Convert to lowercase for file names
        $file = strtolower($file);
        
        // If the file exists, require it
        if (file_exists($file)) {
            require_once $file;
        }
    });
}