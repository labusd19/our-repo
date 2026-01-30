<?php
/**
 * Plugin Name: LD WP Backup (Minimal)
 * Plugin URI: https://github.com/pavlealeksic/ld-wp-backup
 * Description: Professional WordPress backup plugin with cloud storage integrations (Minimal version for testing)
 * Version: 1.0.0
 * Author: Pavle Aleksic
 * License: GPL v2 or later
 * Text Domain: ld-wp-backup
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 7.4
 * Network: false
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('LD_WP_BACKUP_VERSION', '1.0.0');
define('LD_WP_BACKUP_PLUGIN_FILE', __FILE__);
define('LD_WP_BACKUP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LD_WP_BACKUP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('LD_WP_BACKUP_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Check PHP version
if (version_compare(PHP_VERSION, '7.4', '<')) {
    add_action('admin_notices', function() {
        echo '<div class="notice notice-error"><p>LD WP Backup requires PHP 7.4 or higher. You are running ' . PHP_VERSION . '.</p></div>';
    });
    return;
}

// Simple minimal plugin class
class LdWpBackupMinimal {
    private static $instance = null;
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
    }
    
    public function add_admin_menu() {
        add_menu_page(
            'LD WP Backup',
            'LD WP Backup',
            'manage_options',
            'ld-wp-backup',
            [$this, 'admin_page'],
            'dashicons-backup',
            30
        );
    }
    
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'ld-wp-backup') === false) {
            return;
        }
        
        wp_enqueue_style(
            'ld-wp-backup-admin',
            LD_WP_BACKUP_PLUGIN_URL . 'assets/css/admin.css',
            [],
            LD_WP_BACKUP_VERSION
        );
        
        wp_enqueue_script(
            'ld-wp-backup-admin',
            LD_WP_BACKUP_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            LD_WP_BACKUP_VERSION,
            true
        );
    }
    
    public function admin_page() {
        ?>
        <div class="wrap">
            <h1>LD WP Backup</h1>
            <div class="notice notice-info">
                <p><strong>Minimal Version:</strong> This is a simplified version for testing. Full features are available in the complete version.</p>
            </div>
            
            <div class="ld-wp-backup-header" style="background: white; padding: 20px; border-radius: 8px; margin: 20px 0;">
                <h2>Backup Status</h2>
                <p>Plugin loaded successfully! Memory usage: <?php echo $this->get_memory_usage(); ?></p>
                
                <h3>System Information</h3>
                <ul>
                    <li><strong>PHP Version:</strong> <?php echo PHP_VERSION; ?></li>
                    <li><strong>WordPress Version:</strong> <?php echo get_bloginfo('version'); ?></li>
                    <li><strong>Memory Limit:</strong> <?php echo ini_get('memory_limit'); ?></li>
                    <li><strong>Max Execution Time:</strong> <?php echo ini_get('max_execution_time'); ?></li>
                </ul>
                
                <h3>Required Extensions</h3>
                <ul>
                    <li><strong>cURL:</strong> <?php echo extension_loaded('curl') ? '✓ Available' : '✗ Missing'; ?></li>
                    <li><strong>JSON:</strong> <?php echo extension_loaded('json') ? '✓ Available' : '✗ Missing'; ?></li>
                    <li><strong>ZIP:</strong> <?php echo extension_loaded('zip') ? '✓ Available' : '✗ Missing'; ?></li>
                    <li><strong>OpenSSL:</strong> <?php echo extension_loaded('openssl') ? '✓ Available' : '✗ Missing'; ?></li>
                </ul>
                
                <button class="button button-primary" onclick="alert('Backup functionality will be implemented in the full version')">
                    Test Backup Function
                </button>
            </div>
        </div>
        <?php
    }
    
    private function get_memory_usage() {
        $memory = memory_get_usage(true);
        $peak = memory_get_peak_usage(true);
        
        return sprintf(
            'Current: %s, Peak: %s',
            $this->format_bytes($memory),
            $this->format_bytes($peak)
        );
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

// Initialize plugin
function ld_wp_backup_minimal_init() {
    LdWpBackupMinimal::get_instance();
}

add_action('plugins_loaded', 'ld_wp_backup_minimal_init');

// Activation hook
register_activation_hook(__FILE__, function() {
    add_option('ld_wp_backup_version', LD_WP_BACKUP_VERSION);
});

// Deactivation hook  
register_deactivation_hook(__FILE__, function() {
    delete_option('ld_wp_backup_version');
});