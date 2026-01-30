<?php
/**
 * Admin Page Handler
 */

namespace LdWpBackup\Admin;

use LdWpBackup\Core\Plugin;

class AdminPage {
    private $plugin;
    
    public function __construct() {
        $this->plugin = Plugin::getInstance();
        $this->init();
    }
    
    private function init() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'admin_init']);
        add_filter('plugin_action_links_' . LD_WP_BACKUP_PLUGIN_BASENAME, [$this, 'add_settings_link']);
    }
    
    public function add_admin_menu() {
        // Use a more flexible capability check
        $capability = $this->get_required_capability();
        
        add_menu_page(
            __('LD WP Backup', 'ld-wp-backup'),
            __('LD WP Backup', 'ld-wp-backup'),
            $capability,
            'ld-wp-backup',
            [$this, 'main_page'],
            'dashicons-backup',
            30
        );
        
        add_submenu_page(
            'ld-wp-backup',
            __('Backups', 'ld-wp-backup'),
            __('Backups', 'ld-wp-backup'),
            $capability,
            'ld-wp-backup',
            [$this, 'main_page']
        );
        
        add_submenu_page(
            'ld-wp-backup',
            __('Cloud Storage', 'ld-wp-backup'),
            __('Cloud Storage', 'ld-wp-backup'),
            $capability,
            'ld-wp-backup-cloud',
            [$this, 'cloud_page']
        );
        
        add_submenu_page(
            'ld-wp-backup',
            __('Schedule', 'ld-wp-backup'),
            __('Schedule', 'ld-wp-backup'),
            $capability,
            'ld-wp-backup-schedule',
            [$this, 'schedule_page']
        );
        
        add_submenu_page(
            'ld-wp-backup',
            __('Settings', 'ld-wp-backup'),
            __('Settings', 'ld-wp-backup'),
            $capability,
            'ld-wp-backup-settings',
            [$this, 'settings_page']
        );
    }
    
    private function get_required_capability() {
        // Check what capabilities are available and use the most appropriate one
        if (current_user_can('manage_options')) {
            return 'manage_options';
        } elseif (current_user_can('edit_plugins')) {
            return 'edit_plugins';
        } elseif (current_user_can('activate_plugins')) {
            return 'activate_plugins';
        } else {
            // Fallback to a lower capability for testing
            return 'edit_posts';
        }
    }
    
    public function admin_init() {
        // Register settings with proper capability checks
        $settings = [
            'ld_wp_backup_backup_retention_days',
            'ld_wp_backup_backup_compression',
            'ld_wp_backup_backup_encryption',
            'ld_wp_backup_backup_include_uploads',
            'ld_wp_backup_backup_include_themes',
            'ld_wp_backup_backup_include_plugins',
            'ld_wp_backup_backup_include_database',
            'ld_wp_backup_backup_exclude_cache',
            'ld_wp_backup_backup_exclude_logs',
            'ld_wp_backup_backup_exclude_tmp',
            'ld_wp_backup_cloud_storage_enabled',
            'ld_wp_backup_cloud_storage_provider',
            'ld_wp_backup_cloud_storage_config',
            'ld_wp_backup_scheduled_backup_enabled',
            'ld_wp_backup_scheduled_backup_frequency',
            'ld_wp_backup_scheduled_backup_time',
            'ld_wp_backup_notifications_enabled',
            'ld_wp_backup_notification_email'
        ];
        
        foreach ($settings as $setting) {
            register_setting('ld_wp_backup_settings', $setting, [
                'type' => 'string',
                'sanitize_callback' => [$this, 'sanitize_setting'],
                'show_in_rest' => false,
                'default' => ''
            ]);
        }
        
        // Register schedule settings separately
        register_setting('ld_wp_backup_schedule_settings', 'ld_wp_backup_scheduled_backup_enabled');
        register_setting('ld_wp_backup_schedule_settings', 'ld_wp_backup_scheduled_backup_frequency');
        register_setting('ld_wp_backup_schedule_settings', 'ld_wp_backup_scheduled_backup_time');
        register_setting('ld_wp_backup_schedule_settings', 'ld_wp_backup_backup_retention_days');
        register_setting('ld_wp_backup_schedule_settings', 'ld_wp_backup_notifications_enabled');
        register_setting('ld_wp_backup_schedule_settings', 'ld_wp_backup_notification_email');
    }
    
    public function sanitize_setting($value) {
        // Basic sanitization
        if (is_array($value)) {
            return array_map('sanitize_text_field', $value);
        }
        return sanitize_text_field($value);
    }
    
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=ld-wp-backup-settings') . '">' . __('Settings', 'ld-wp-backup') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
    
    public function main_page() {
        // Check permissions using flexible capability check
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        
        $backups = $this->plugin->get_backup_manager()->get_backups();
        ?>
        <div class="wrap ld-wp-backup-wrap">
            <h1><?php _e('LD WP Backup', 'ld-wp-backup'); ?></h1>
            
            <div class="ld-wp-backup-header">
                <div class="ld-wp-backup-actions">
                    <button id="ld-wp-backup-start" class="button button-primary button-large">
                        <span class="dashicons dashicons-backup"></span>
                        <?php _e('Create Backup', 'ld-wp-backup'); ?>
                    </button>
                    
                    <button id="ld-wp-backup-import" class="button button-secondary">
                        <span class="dashicons dashicons-upload"></span>
                        <?php _e('Import Backup', 'ld-wp-backup'); ?>
                    </button>
                </div>
                
                <div class="ld-wp-backup-status">
                    <div id="ld-wp-backup-progress" class="ld-wp-backup-progress hidden">
                        <div class="progress-bar">
                            <div class="progress-fill"></div>
                        </div>
                        <div class="progress-text">
                            <span id="progress-status"><?php _e('Preparing backup...', 'ld-wp-backup'); ?></span>
                            <span id="progress-percentage">0%</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="ld-wp-backup-stats">
                <div class="stat-card">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-backup"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo count($backups); ?></div>
                        <div class="stat-label"><?php _e('Total Backups', 'ld-wp-backup'); ?></div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-cloud"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo get_option('ld_wp_backup_cloud_storage_enabled', false) ? __('Connected', 'ld-wp-backup') : __('Disabled', 'ld-wp-backup'); ?></div>
                        <div class="stat-label"><?php _e('Cloud Storage', 'ld-wp-backup'); ?></div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-clock"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo get_option('ld_wp_backup_scheduled_backup_enabled', false) ? __('Enabled', 'ld-wp-backup') : __('Disabled', 'ld-wp-backup'); ?></div>
                        <div class="stat-label"><?php _e('Scheduled Backups', 'ld-wp-backup'); ?></div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-database"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo $this->get_database_size(); ?></div>
                        <div class="stat-label"><?php _e('Database Size', 'ld-wp-backup'); ?></div>
                    </div>
                </div>
            </div>
            
            <div class="ld-wp-backup-table-container">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php _e('Backup Name', 'ld-wp-backup'); ?></th>
                            <th><?php _e('Type', 'ld-wp-backup'); ?></th>
                            <th><?php _e('Size', 'ld-wp-backup'); ?></th>
                            <th><?php _e('Status', 'ld-wp-backup'); ?></th>
                            <th><?php _e('Created', 'ld-wp-backup'); ?></th>
                            <th><?php _e('Location', 'ld-wp-backup'); ?></th>
                            <th><?php _e('Actions', 'ld-wp-backup'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($backups)): ?>
                            <tr>
                                <td colspan="7" class="ld-wp-backup-empty">
                                    <div class="empty-state">
                                        <span class="dashicons dashicons-backup"></span>
                                        <h3><?php _e('No backups found', 'ld-wp-backup'); ?></h3>
                                        <p><?php _e('Create your first backup to get started.', 'ld-wp-backup'); ?></p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($backups as $backup): ?>
                                <tr data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>">
                                    <td>
                                        <strong><?php echo esc_html($backup['name']); ?></strong>
                                        <div class="backup-id">ID: <?php echo esc_html($backup['backup_id']); ?></div>
                                    </td>
                                    <td>
                                        <span class="backup-type backup-type-<?php echo esc_attr($backup['type']); ?>">
                                            <?php echo esc_html(ucfirst($backup['type'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo $backup['size'] ? $this->format_bytes($backup['size']) : '-'; ?>
                                    </td>
                                    <td>
                                        <span class="backup-status backup-status-<?php echo esc_attr($backup['status']); ?>">
                                            <?php echo esc_html($this->get_status_label($backup['status'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo esc_html($this->format_backup_date($backup['created_at'])); ?>
                                    </td>
                                    <td>
                                        <div class="backup-locations">
                                            <?php if (!empty($backup['destinations'])): ?>
                                                <?php 
                                                $location_names = [];
                                                foreach ($backup['destinations'] as $destination) {
                                                    // Avoid duplicate provider names
                                                    if (!in_array($destination['name'], $location_names)) {
                                                        $location_names[] = $destination['name'];
                                                    }
                                                }
                                                echo esc_html(implode(', ', $location_names));
                                                ?>
                                            <?php else: ?>
                                                <!-- Legacy fallback -->
                                                <?php if ($backup['cloud_provider']): ?>
                                                    <?php echo esc_html($this->get_provider_display_name($backup['cloud_provider'])); ?>
                                                <?php else: ?>
                                                    <?php _e('Local Storage', 'ld-wp-backup'); ?>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="backup-actions">
                                            <?php if ($backup['status'] === 'completed'): ?>
                                                <button class="button button-small backup-action-restore" data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>">
                                                    <span class="dashicons dashicons-update"></span>
                                                    <?php _e('Restore', 'ld-wp-backup'); ?>
                                                </button>
                                                
                                                <button class="button button-small backup-action-download" data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>">
                                                    <span class="dashicons dashicons-download"></span>
                                                    <?php _e('Download', 'ld-wp-backup'); ?>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($backup['status'] === 'in_progress'): ?>
                                                <button class="button button-small backup-action-cancel" data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>">
                                                    <span class="dashicons dashicons-no"></span>
                                                    <?php _e('Cancel', 'ld-wp-backup'); ?>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <button class="button button-small button-link-delete backup-action-delete" data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>">
                                                <span class="dashicons dashicons-trash"></span>
                                                <?php _e('Delete', 'ld-wp-backup'); ?>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Backup Destination Selection Modal -->
        <div id="ld-wp-backup-destination-modal" class="ld-wp-backup-modal hidden">
            <div class="modal-content">
                <div class="modal-header">
                    <h2><?php _e('Select Backup Destinations', 'ld-wp-backup'); ?></h2>
                    <button class="modal-close">&times;</button>
                </div>
                <div class="modal-body">
                    <p class="modal-description"><?php _e('Choose where to store your backup. You can select multiple destinations.', 'ld-wp-backup'); ?></p>
                    
                    <div class="destination-options">
                        <!-- Local Storage Option -->
                        <div class="destination-option">
                            <div class="destination-info">
                                <div class="destination-icon">
                                    <span class="dashicons dashicons-admin-home"></span>
                                </div>
                                <div class="destination-details">
                                    <h4><?php _e('Local Storage', 'ld-wp-backup'); ?></h4>
                                    <p><?php _e('Store backup on your server', 'ld-wp-backup'); ?></p>
                                </div>
                            </div>
                            <div class="destination-toggle">
                                <label class="toggle-switch">
                                    <input type="checkbox" id="local-storage" name="backup-destinations[]" value="local" checked>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>

                        <?php
                        // Get configured cloud connections
                        $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
                        $connections = $connection_manager->get_connections(true); // Only enabled connections
                        $storage_factory = new \LdWpBackup\Storage\StorageFactory();
                        
                        if (!empty($connections)):
                            foreach ($connections as $connection):
                                $provider_info = $storage_factory->get_provider_info($connection['provider']);
                                $provider_name = $provider_info ? $provider_info['name'] : ucfirst($connection['provider']);
                        ?>
                        <div class="destination-option">
                            <div class="destination-info">
                                <div class="destination-icon">
                                    <span class="dashicons dashicons-cloud"></span>
                                </div>
                                <div class="destination-details">
                                    <h4><?php echo esc_html($connection['name']); ?></h4>
                                    <p><?php echo esc_html($provider_name); ?></p>
                                </div>
                            </div>
                            <div class="destination-toggle">
                                <label class="toggle-switch">
                                    <input type="checkbox" name="backup-destinations[]" value="<?php echo esc_attr($connection['connection_id']); ?>">
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <?php 
                            endforeach;
                        else:
                        ?>
                        <div class="destination-option disabled">
                            <div class="destination-info">
                                <div class="destination-icon">
                                    <span class="dashicons dashicons-cloud"></span>
                                </div>
                                <div class="destination-details">
                                    <h4><?php _e('No Cloud Connections', 'ld-wp-backup'); ?></h4>
                                    <p><?php _e('Configure cloud storage connections to see more options', 'ld-wp-backup'); ?></p>
                                    <a href="<?php echo admin_url('admin.php?page=ld-wp-backup-cloud'); ?>" class="button button-small">
                                        <?php _e('Configure Cloud Storage', 'ld-wp-backup'); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="button button-secondary modal-cancel"><?php _e('Cancel', 'ld-wp-backup'); ?></button>
                    <button class="button button-primary" id="create-backup-btn" disabled><?php _e('Create Backup', 'ld-wp-backup'); ?></button>
                </div>
            </div>
        </div>

        <!-- Import Backup Modal -->
        <div id="ld-wp-backup-import-modal" class="ld-wp-backup-modal hidden">
            <div class="modal-content">
                <div class="modal-header">
                    <h2><?php _e('Import Backup', 'ld-wp-backup'); ?></h2>
                    <button class="modal-close">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="import-options">
                        <div class="import-option">
                            <input type="radio" id="import-file" name="import-method" value="file" checked>
                            <label for="import-file">
                                <span class="dashicons dashicons-upload"></span>
                                <?php _e('Upload Backup File', 'ld-wp-backup'); ?>
                            </label>
                        </div>
                        <div class="import-option">
                            <input type="radio" id="import-url" name="import-method" value="url">
                            <label for="import-url">
                                <span class="dashicons dashicons-admin-links"></span>
                                <?php _e('Import from URL', 'ld-wp-backup'); ?>
                            </label>
                        </div>
                    </div>
                    
                    <div id="import-file-section" class="import-section">
                        <div class="file-upload-area">
                            <input type="file" id="backup-file" accept=".ldbackup,.zip,.tar,.tar.gz,application/zip,application/x-tar,application/gzip,application/octet-stream">
                            <div class="file-upload-text">
                                <span class="dashicons dashicons-cloud-upload"></span>
                                <p><?php _e('Click to select a backup file or drag and drop', 'ld-wp-backup'); ?></p>
                                <small style="color: #666; margin-top: 10px; display: block;">
                                    <?php _e('Supported formats: .ldbackup, .zip, .tar, .tar.gz', 'ld-wp-backup'); ?><br>
                                    <?php _e('Tip: If you can\'t see .ldbackup files, try changing file type to "All Files" in the browser', 'ld-wp-backup'); ?>
                                </small>
                            </div>
                        </div>
                        <div style="margin-top: 10px; text-align: center;">
                            <button type="button" id="backup-file-all" class="button button-secondary" style="font-size: 12px;">
                                <?php _e('Browse All Files (if .ldbackup files not visible)', 'ld-wp-backup'); ?>
                            </button>
                        </div>
                    </div>
                    
                    <div id="import-url-section" class="import-section hidden">
                        <input type="url" id="backup-url" placeholder="<?php _e('Enter backup file URL', 'ld-wp-backup'); ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="button button-secondary modal-cancel"><?php _e('Cancel', 'ld-wp-backup'); ?></button>
                    <button class="button button-primary" id="import-backup-btn"><?php _e('Import Backup', 'ld-wp-backup'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function cloud_page() {
        // Check permissions using flexible capability check
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        
        $connection_manager = new \LdWpBackup\Storage\CloudConnectionManager();
        $storage_factory = new \LdWpBackup\Storage\StorageFactory();
        $connections = $connection_manager->get_connections();
        $providers = $storage_factory->get_available_providers();
        
        // Group connections by provider for display
        $connections_by_provider = [];
        foreach ($connections as $connection) {
            $connections_by_provider[$connection['provider']][] = $connection;
        }
        ?>
        <div class="wrap ld-wp-backup-wrap">
            <h1><?php _e('Cloud Storage', 'ld-wp-backup'); ?></h1>
            
            <div class="ld-wp-backup-cloud-settings">
                <div class="form-field">
                    <label for="cloud_storage_enabled">
                        <input type="checkbox" id="cloud_storage_enabled" name="cloud_storage_enabled" value="1" 
                               <?php checked(!empty($connections)); ?>>
                        <?php _e('Enable Cloud Storage', 'ld-wp-backup'); ?>
                    </label>
                    <p class="description"><?php _e('Enable this option to automatically upload backups to your chosen cloud storage providers.', 'ld-wp-backup'); ?></p>
                </div>
            </div>
            
            <div class="ld-wp-backup-cloud-providers" id="cloud-providers-section">
                <h2><?php _e('Choose Your Cloud Storage Providers', 'ld-wp-backup'); ?></h2>
                
                <div class="providers-grid">
                    <?php foreach ($providers as $provider): ?>
                        <?php 
                        $provider_info = $storage_factory->get_provider_info($provider);
                        $provider_connections = $connections_by_provider[$provider] ?? [];
                        $has_connections = !empty($provider_connections);
                        $enabled_connections = array_filter($provider_connections, function($conn) { return $conn['enabled']; });
                        $has_enabled_connections = !empty($enabled_connections);
                        ?>
                        <div class="provider-card <?php echo $has_enabled_connections ? 'active' : ''; ?>" data-provider="<?php echo esc_attr($provider); ?>">
                            <div class="provider-icon">
                                <img src="<?php echo LD_WP_BACKUP_PLUGIN_URL . 'assets/images/providers/' . $provider_info['icon']; ?>" alt="<?php echo esc_attr($provider_info['name']); ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <span class="dashicons dashicons-cloud" style="display:none; font-size: 40px; color: #666;"></span>
                            </div>
                            <div class="provider-name"><?php echo esc_html($provider_info['name']); ?></div>
                            
                            <?php if ($has_enabled_connections): ?>
                                <div class="provider-status">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php 
                                    $connection_count = count($enabled_connections);
                                    printf(
                                        _n('%d Connection', '%d Connections', $connection_count, 'ld-wp-backup'), 
                                        $connection_count
                                    ); 
                                    ?>
                                </div>
                            <?php elseif ($has_connections): ?>
                                <div class="provider-status disabled">
                                    <span class="dashicons dashicons-minus"></span>
                                    <?php _e('Disabled', 'ld-wp-backup'); ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="provider-overlay">
                                <button class="configure-provider-btn" data-provider="<?php echo esc_attr($provider); ?>">
                                    <span class="dashicons dashicons-admin-settings"></span>
                                    <?php _e('Configure', 'ld-wp-backup'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Provider Configuration Sections -->
                <div class="provider-config">
                    <?php foreach ($providers as $provider): ?>
                        <?php 
                        $provider_info = $storage_factory->get_provider_info($provider);
                        $provider_connections = $connections_by_provider[$provider] ?? [];
                        ?>
                        <div class="provider-config-section" data-provider="<?php echo esc_attr($provider); ?>">
                            <h3><?php echo esc_html($provider_info['name']); ?> <?php _e('Connections', 'ld-wp-backup'); ?></h3>
                            
                            <div class="provider-connections">
                                <?php if (empty($provider_connections)): ?>
                                    <div class="no-connections">
                                        <p><?php _e('No connections configured for this provider.', 'ld-wp-backup'); ?></p>
                                    </div>
                                <?php else: ?>
                                    <div class="connections-list">
                                        <?php foreach ($provider_connections as $connection): ?>
                                            <div class="connection-item <?php echo $connection['enabled'] ? 'enabled' : 'disabled'; ?>" data-connection-id="<?php echo esc_attr($connection['connection_id']); ?>">
                                                <div class="connection-details">
                                                    <h4><?php echo esc_html($connection['name']); ?></h4>
                                                    <span class="connection-status-label">
                                                        <?php echo $connection['enabled'] ? __('Enabled', 'ld-wp-backup') : __('Disabled', 'ld-wp-backup'); ?>
                                                    </span>
                                                </div>
                                                <div class="connection-actions">
                                                    <button class="button button-small test-connection-btn" data-connection-id="<?php echo esc_attr($connection['connection_id']); ?>" title="<?php echo $connection['enabled'] ? __('Test this connection', 'ld-wp-backup') : __('Test this connection (currently disabled)', 'ld-wp-backup'); ?>">
                                                        <?php _e('Test', 'ld-wp-backup'); ?>
                                                    </button>
                                                    <button class="button button-small edit-connection-btn" data-connection-id="<?php echo esc_attr($connection['connection_id']); ?>">
                                                        <?php _e('Edit', 'ld-wp-backup'); ?>
                                                    </button>
                                                    <button class="button button-small toggle-connection-btn" data-connection-id="<?php echo esc_attr($connection['connection_id']); ?>" data-enabled="<?php echo $connection['enabled'] ? '1' : '0'; ?>">
                                                        <?php echo $connection['enabled'] ? __('Disable', 'ld-wp-backup') : __('Enable', 'ld-wp-backup'); ?>
                                                    </button>
                                                    <button class="button button-small button-link-delete delete-connection-btn" data-connection-id="<?php echo esc_attr($connection['connection_id']); ?>">
                                                        <?php _e('Delete', 'ld-wp-backup'); ?>
                                                    </button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="provider-add-connection">
                                <button class="button button-primary add-connection-btn" data-provider="<?php echo esc_attr($provider); ?>">
                                    <span class="dashicons dashicons-plus-alt"></span>
                                    <?php _e('Add New Connection', 'ld-wp-backup'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <!-- Add/Edit Connection Modal -->
        <div id="cloud-connection-modal" class="ld-wp-backup-modal hidden">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="modal-title"><?php _e('Add Cloud Connection', 'ld-wp-backup'); ?></h2>
                    <button class="modal-close">&times;</button>
                </div>
                <div class="modal-body">
                    <form id="cloud-connection-form">
                        <input type="hidden" id="connection-id" name="connection_id" value="">
                        <input type="hidden" id="connection-provider" name="provider" value="">
                        
                        <div class="form-field">
                            <label for="connection-name">
                                <?php _e('Connection Name', 'ld-wp-backup'); ?>
                                <span class="required">*</span>
                            </label>
                            <input type="text" id="connection-name" name="connection_name" required placeholder="<?php _e('e.g., My Google Drive', 'ld-wp-backup'); ?>">
                            <p class="description"><?php _e('Give this connection a memorable name', 'ld-wp-backup'); ?></p>
                        </div>
                        
                        <div id="provider-config-fields">
                            <!-- Provider-specific fields will be loaded here via JavaScript -->
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button class="button button-secondary modal-cancel"><?php _e('Cancel', 'ld-wp-backup'); ?></button>
                    <button type="button" class="button button-secondary" id="test-connection-modal-btn" disabled>
                        <?php _e('Test Connection', 'ld-wp-backup'); ?>
                    </button>
                    <button type="button" class="button button-primary" id="save-connection-btn" disabled>
                        <?php _e('Save Connection', 'ld-wp-backup'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function schedule_page() {
        // Check permissions using flexible capability check
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        
        $enabled = get_option('ld_wp_backup_scheduled_backup_enabled', false);
        $frequency = get_option('ld_wp_backup_scheduled_backup_frequency', 'daily');
        $time = get_option('ld_wp_backup_scheduled_backup_time', '02:00');
        ?>
        <div class="wrap ld-wp-backup-wrap">
            <h1><?php _e('Backup Schedule', 'ld-wp-backup'); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('ld_wp_backup_schedule_settings'); ?>
                
                <div class="schedule-settings">
                    <div class="settings-section">
                        <h2><?php _e('Automated Backups', 'ld-wp-backup'); ?></h2>
                        
                        <div class="form-field">
                            <label class="checkbox-label">
                                <input type="checkbox" name="ld_wp_backup_scheduled_backup_enabled" value="1" <?php checked($enabled, 1); ?>>
                                <?php _e('Enable scheduled backups', 'ld-wp-backup'); ?>
                            </label>
                        </div>
                        
                        <div class="form-field">
                            <label for="backup-frequency"><?php _e('Backup Frequency', 'ld-wp-backup'); ?></label>
                            <select id="backup-frequency" name="ld_wp_backup_scheduled_backup_frequency">
                                <option value="hourly" <?php selected($frequency, 'hourly'); ?>><?php _e('Hourly', 'ld-wp-backup'); ?></option>
                                <option value="daily" <?php selected($frequency, 'daily'); ?>><?php _e('Daily', 'ld-wp-backup'); ?></option>
                                <option value="weekly" <?php selected($frequency, 'weekly'); ?>><?php _e('Weekly', 'ld-wp-backup'); ?></option>
                                <option value="monthly" <?php selected($frequency, 'monthly'); ?>><?php _e('Monthly', 'ld-wp-backup'); ?></option>
                            </select>
                        </div>
                        
                        <div class="form-field">
                            <label for="backup-time"><?php _e('Backup Time', 'ld-wp-backup'); ?></label>
                            <input type="time" id="backup-time" name="ld_wp_backup_scheduled_backup_time" value="<?php echo esc_attr($time); ?>">
                            <p class="description"><?php _e('Time is in 24-hour format (server time)', 'ld-wp-backup'); ?></p>
                        </div>
                    </div>
                    
                    <div class="settings-section">
                        <h2><?php _e('Retention Policy', 'ld-wp-backup'); ?></h2>
                        
                        <div class="form-field">
                            <label for="retention-days"><?php _e('Keep backups for', 'ld-wp-backup'); ?></label>
                            <input type="number" id="retention-days" name="ld_wp_backup_backup_retention_days" value="<?php echo esc_attr(get_option('ld_wp_backup_backup_retention_days', 30)); ?>" min="1" max="365">
                            <span><?php _e('days', 'ld-wp-backup'); ?></span>
                        </div>
                    </div>
                    
                    <div class="settings-section">
                        <h2><?php _e('Notifications', 'ld-wp-backup'); ?></h2>
                        
                        <div class="form-field">
                            <label class="checkbox-label">
                                <input type="checkbox" name="ld_wp_backup_notifications_enabled" value="1" <?php checked(get_option('ld_wp_backup_notifications_enabled', true), 1); ?>>
                                <?php _e('Send email notifications', 'ld-wp-backup'); ?>
                            </label>
                        </div>
                        
                        <div class="form-field">
                            <label for="notification-email"><?php _e('Notification Email', 'ld-wp-backup'); ?></label>
                            <input type="email" id="notification-email" name="ld_wp_backup_notification_email" value="<?php echo esc_attr(get_option('ld_wp_backup_notification_email', get_option('admin_email'))); ?>">
                        </div>
                    </div>
                </div>
                
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
    
    public function settings_page() {
        // Check permissions using flexible capability check
        $required_capability = $this->get_required_capability();
        if (!current_user_can($required_capability)) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'ld-wp-backup'));
        }
        ?>
        <div class="wrap ld-wp-backup-wrap">
            <h1><?php _e('Backup Settings', 'ld-wp-backup'); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('ld_wp_backup_settings'); ?>
                
                <div class="settings-tabs">
                    <div class="nav-tab-wrapper">
                        <a href="#general" class="nav-tab nav-tab-active"><?php _e('General', 'ld-wp-backup'); ?></a>
                        <a href="#advanced" class="nav-tab"><?php _e('Advanced', 'ld-wp-backup'); ?></a>
                        <a href="#exclusions" class="nav-tab"><?php _e('Exclusions', 'ld-wp-backup'); ?></a>
                    </div>
                    
                    <div id="general" class="tab-content active">
                        <div class="settings-section">
                            <h2><?php _e('Backup Content', 'ld-wp-backup'); ?></h2>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_include_database" value="1" <?php checked(get_option('ld_wp_backup_backup_include_database', true), 1); ?>>
                                    <?php _e('Include database', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_include_uploads" value="1" <?php checked(get_option('ld_wp_backup_backup_include_uploads', true), 1); ?>>
                                    <?php _e('Include uploads folder', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_include_themes" value="1" <?php checked(get_option('ld_wp_backup_backup_include_themes', true), 1); ?>>
                                    <?php _e('Include themes', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_include_plugins" value="1" <?php checked(get_option('ld_wp_backup_backup_include_plugins', true), 1); ?>>
                                    <?php _e('Include plugins', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                        </div>
                        
                        <div class="settings-section">
                            <h2><?php _e('Compression & Security', 'ld-wp-backup'); ?></h2>
                            
                            <div class="form-field">
                                <label for="compression"><?php _e('Compression', 'ld-wp-backup'); ?></label>
                                <select id="compression" name="ld_wp_backup_backup_compression">
                                    <option value="none" <?php selected(get_option('ld_wp_backup_backup_compression', 'gzip'), 'none'); ?>><?php _e('None', 'ld-wp-backup'); ?></option>
                                    <option value="gzip" <?php selected(get_option('ld_wp_backup_backup_compression', 'gzip'), 'gzip'); ?>><?php _e('GZip', 'ld-wp-backup'); ?></option>
                                    <option value="bzip2" <?php selected(get_option('ld_wp_backup_backup_compression', 'gzip'), 'bzip2'); ?>><?php _e('BZip2', 'ld-wp-backup'); ?></option>
                                </select>
                            </div>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_encryption" value="1" <?php checked(get_option('ld_wp_backup_backup_encryption', false), 1); ?>>
                                    <?php _e('Encrypt backups', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                    
                    <div id="advanced" class="tab-content">
                        <div class="settings-section">
                            <h2><?php _e('Performance', 'ld-wp-backup'); ?></h2>
                            
                            <div class="form-field">
                                <label for="max-execution-time"><?php _e('Max Execution Time', 'ld-wp-backup'); ?></label>
                                <input type="number" id="max-execution-time" name="ld_wp_backup_max_execution_time" value="<?php echo esc_attr(get_option('ld_wp_backup_max_execution_time', 300)); ?>" min="60" max="3600">
                                <span><?php _e('seconds', 'ld-wp-backup'); ?></span>
                            </div>
                            
                            <div class="form-field">
                                <label for="memory-limit"><?php _e('Memory Limit', 'ld-wp-backup'); ?></label>
                                <input type="text" id="memory-limit" name="ld_wp_backup_memory_limit" value="<?php echo esc_attr(get_option('ld_wp_backup_memory_limit', '256M')); ?>">
                                <p class="description"><?php _e('Example: 256M, 512M, 1G', 'ld-wp-backup'); ?></p>
                            </div>
                            
                            <div class="form-field">
                                <label for="chunk-size"><?php _e('Chunk Size', 'ld-wp-backup'); ?></label>
                                <input type="number" id="chunk-size" name="ld_wp_backup_chunk_size" value="<?php echo esc_attr(get_option('ld_wp_backup_chunk_size', 1024 * 1024 * 10)); ?>" min="1048576">
                                <span><?php _e('bytes', 'ld-wp-backup'); ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div id="exclusions" class="tab-content">
                        <div class="settings-section">
                            <h2><?php _e('Exclude from Backup', 'ld-wp-backup'); ?></h2>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_exclude_cache" value="1" <?php checked(get_option('ld_wp_backup_backup_exclude_cache', true), 1); ?>>
                                    <?php _e('Exclude cache files', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_exclude_logs" value="1" <?php checked(get_option('ld_wp_backup_backup_exclude_logs', true), 1); ?>>
                                    <?php _e('Exclude log files', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                            
                            <div class="form-field">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="ld_wp_backup_backup_exclude_tmp" value="1" <?php checked(get_option('ld_wp_backup_backup_exclude_tmp', true), 1); ?>>
                                    <?php _e('Exclude temporary files', 'ld-wp-backup'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
    
    private function get_database_size() {
        global $wpdb;
        
        $query = "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS 'DB Size in MB' FROM information_schema.tables WHERE table_schema = %s";
        $result = $wpdb->get_var($wpdb->prepare($query, DB_NAME));
        
        return $result ? $result . ' MB' : 'N/A';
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
    
    private function get_status_label($status) {
        $labels = [
            'pending' => __('Pending', 'ld-wp-backup'),
            'in_progress' => __('In Progress', 'ld-wp-backup'),
            'completed' => __('Completed', 'ld-wp-backup'),
            'failed' => __('Failed', 'ld-wp-backup'),
            'cancelled' => __('Cancelled', 'ld-wp-backup'),
        ];
        
        return $labels[$status] ?? $status;
    }
    
    /**
     * Format backup date with proper timezone handling
     */
    private function format_backup_date($date_string) {
        if (empty($date_string)) {
            return '';
        }
        
        // Convert the stored local time string to timestamp, treating it as WordPress local time
        // Since the date was stored with current_time('mysql', false), it's already in local time
        
        // Parse as if it's in WordPress timezone
        $timestamp = strtotime($date_string);
        
        if ($timestamp === false) {
            return $date_string;
        }
        
        // The issue is that strtotime interprets the date as server time, but we want WordPress time
        // So we need to adjust for the difference between server timezone and WordPress timezone
        $server_offset = date('Z'); // Server timezone offset in seconds
        $wp_offset = get_option('gmt_offset') * 3600; // WordPress offset in seconds
        $adjustment = $wp_offset - $server_offset;
        
        // Apply the adjustment
        $adjusted_timestamp = $timestamp + $adjustment;
        
        // Format using WordPress date/time format
        $date_format = get_option('date_format', 'F j, Y');
        $time_format = get_option('time_format', 'g:i a');
        
        return date($date_format . ' ' . $time_format, $adjusted_timestamp);
    }
    
    /**
     * Get simplified display name for cloud provider
     */
    private function get_provider_display_name($provider) {
        $provider_names = [
            'amazons3' => 'S3',
            'amazon_s3' => 'S3',
            's3' => 'S3',
            'googledrive' => 'Google Drive',
            'google_drive' => 'Google Drive',
            'dropbox' => 'Dropbox',
            'backblaze' => 'Backblaze',
            'backblaze_b2' => 'Backblaze',
            'onedrive' => 'OneDrive',
            'ftp' => 'FTP',
            'sftp' => 'SFTP'
        ];
        
        $provider_key = strtolower($provider);
        return isset($provider_names[$provider_key]) ? $provider_names[$provider_key] : ucfirst($provider);
    }
}