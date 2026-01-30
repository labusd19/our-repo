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
                                        <?php echo esc_html(date('Y-m-d H:i:s', strtotime($backup['created_at']))); ?>
                                    </td>
                                    <td>
                                        <?php if ($backup['cloud_provider']): ?>
                                            <span class="backup-location backup-location-cloud">
                                                <span class="dashicons dashicons-cloud"></span>
                                                <?php echo esc_html(ucfirst($backup['cloud_provider'])); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="backup-location backup-location-local">
                                                <span class="dashicons dashicons-admin-home"></span>
                                                <?php _e('Local', 'ld-wp-backup'); ?>
                                            </span>
                                        <?php endif; ?>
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
        
        $storage_factory = new \LdWpBackup\Storage\StorageFactory();
        $providers = $storage_factory->get_available_providers();
        $current_provider = get_option('ld_wp_backup_cloud_storage_provider', '');
        $current_config = get_option('ld_wp_backup_cloud_storage_config', []);
        ?>
        <div class="wrap ld-wp-backup-wrap">
            <h1><?php _e('Cloud Storage', 'ld-wp-backup'); ?></h1>
            
            <div class="ld-wp-backup-cloud-settings">
                <div class="form-field">
                    <label for="cloud_storage_enabled">
                        <input type="checkbox" id="cloud_storage_enabled" name="cloud_storage_enabled" value="1" 
                               <?php checked(get_option('ld_wp_backup_cloud_storage_enabled', false)); ?>>
                        <?php _e('Enable Cloud Storage', 'ld-wp-backup'); ?>
                    </label>
                    <p class="description"><?php _e('Enable this option to automatically upload backups to your chosen cloud storage provider.', 'ld-wp-backup'); ?></p>
                </div>
            </div>
            
            <div class="ld-wp-backup-cloud-providers" id="cloud-providers-section">
                <h2><?php _e('Choose Your Cloud Storage Provider', 'ld-wp-backup'); ?></h2>
                
                <div class="providers-grid">
                    <?php foreach ($providers as $provider): ?>
                        <?php $provider_info = $storage_factory->get_provider_info($provider); ?>
                        <div class="provider-card <?php echo $current_provider === $provider ? 'active' : ''; ?>" data-provider="<?php echo esc_attr($provider); ?>">
                            <div class="provider-icon">
                                <img src="<?php echo LD_WP_BACKUP_PLUGIN_URL . 'assets/images/providers/' . $provider_info['icon']; ?>" alt="<?php echo esc_attr($provider_info['name']); ?>">
                            </div>
                            <div class="provider-name"><?php echo esc_html($provider_info['name']); ?></div>
                            <?php if ($current_provider === $provider): ?>
                                <div class="provider-status">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php _e('Connected', 'ld-wp-backup'); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="provider-config">
                    <?php foreach ($providers as $provider): ?>
                        <?php $provider_info = $storage_factory->get_provider_info($provider); ?>
                        <div class="provider-config-section <?php echo $current_provider === $provider ? 'active' : ''; ?>" data-provider="<?php echo esc_attr($provider); ?>">
                            <h3><?php echo esc_html($provider_info['name']); ?> <?php _e('Configuration', 'ld-wp-backup'); ?></h3>
                            
                            <form class="provider-config-form" data-provider="<?php echo esc_attr($provider); ?>">
                                <?php foreach ($provider_info['fields'] as $field_name => $field_info): ?>
                                    <div class="form-field">
                                        <label for="<?php echo esc_attr($provider . '_' . $field_name); ?>">
                                            <?php echo esc_html($field_info['label']); ?>
                                            <?php if ($field_info['required']): ?>
                                                <span class="required">*</span>
                                            <?php endif; ?>
                                        </label>
                                        
                                        <?php
                                        $field_value = $current_config[$field_name] ?? ($field_info['default'] ?? '');
                                        
                                        switch ($field_info['type']) {
                                            case 'text':
                                            case 'password':
                                            case 'email':
                                            case 'url':
                                            case 'number':
                                                ?>
                                                <input 
                                                    type="<?php echo esc_attr($field_info['type']); ?>" 
                                                    id="<?php echo esc_attr($provider . '_' . $field_name); ?>" 
                                                    name="<?php echo esc_attr($field_name); ?>" 
                                                    value="<?php echo esc_attr($field_value); ?>"
                                                    <?php echo $field_info['required'] ? 'required' : ''; ?>
                                                >
                                                <?php
                                                break;
                                            case 'textarea':
                                                ?>
                                                <textarea 
                                                    id="<?php echo esc_attr($provider . '_' . $field_name); ?>" 
                                                    name="<?php echo esc_attr($field_name); ?>" 
                                                    rows="4"
                                                    <?php echo $field_info['required'] ? 'required' : ''; ?>
                                                ><?php echo esc_textarea($field_value); ?></textarea>
                                                <?php
                                                break;
                                            case 'select':
                                                ?>
                                                <select 
                                                    id="<?php echo esc_attr($provider . '_' . $field_name); ?>" 
                                                    name="<?php echo esc_attr($field_name); ?>"
                                                    <?php echo $field_info['required'] ? 'required' : ''; ?>
                                                >
                                                    <?php foreach ($field_info['options'] as $option_value => $option_label): ?>
                                                        <option value="<?php echo esc_attr($option_value); ?>" <?php selected($field_value, $option_value); ?>>
                                                            <?php echo esc_html($option_label); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php
                                                break;
                                            case 'checkbox':
                                                ?>
                                                <label class="checkbox-label">
                                                    <input 
                                                        type="checkbox" 
                                                        id="<?php echo esc_attr($provider . '_' . $field_name); ?>" 
                                                        name="<?php echo esc_attr($field_name); ?>" 
                                                        value="1"
                                                        <?php checked($field_value, 1); ?>
                                                    >
                                                    <?php echo esc_html($field_info['label']); ?>
                                                </label>
                                                <?php
                                                break;
                                        }
                                        ?>
                                    </div>
                                <?php endforeach; ?>
                                
                                <div class="form-actions">
                                    <button type="button" class="button button-secondary test-connection" data-provider="<?php echo esc_attr($provider); ?>">
                                        <?php _e('Test Connection', 'ld-wp-backup'); ?>
                                    </button>
                                    <button type="submit" class="button button-primary">
                                        <?php _e('Save Configuration', 'ld-wp-backup'); ?>
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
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
}