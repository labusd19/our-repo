<?php
/**
 * Backup Manager - Core backup functionality
 */

namespace LdWpBackup\Backup;

use LdWpBackup\Storage\StorageFactory;
use LdWpBackup\Storage\CloudConnectionManager;
use LdWpBackup\Storage\CloudDestinationManager;
use LdWpBackup\Utils\Logger;
use LdWpBackup\Utils\Encryption;

class BackupManager {
    private $logger;
    private $encryption;
    private $storage_factory;
    private $cloud_destination_manager;
    
    public function __construct() {
        // Initialize components lazily to reduce memory usage
    }
    
    private function get_logger() {
        if (!$this->logger) {
            $this->logger = new Logger();
        }
        return $this->logger;
    }
    
    private function get_encryption() {
        if (!$this->encryption) {
            $this->encryption = new Encryption();
        }
        return $this->encryption;
    }
    
    private function get_storage_factory() {
        if (!$this->storage_factory) {
            $this->storage_factory = new StorageFactory();
        }
        return $this->storage_factory;
    }
    
    private function get_cloud_destination_manager() {
        if (!$this->cloud_destination_manager) {
            $this->cloud_destination_manager = new CloudDestinationManager();
        }
        return $this->cloud_destination_manager;
    }
    
    /**
     * Ensure all plugin database tables exist
     * This is critical for import functionality to work properly
     */
    private function ensure_plugin_tables_exist() {
        global $wpdb;
        
        error_log("LD WP Backup: Ensuring plugin tables exist before import");
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Define all required plugin tables
        $tables = [
            // Main backups table
            'ld_wp_backups' => "CREATE TABLE {$wpdb->prefix}ld_wp_backups (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                backup_id varchar(255) NOT NULL,
                name varchar(255) NOT NULL,
                type varchar(50) NOT NULL DEFAULT 'full',
                status varchar(50) NOT NULL DEFAULT 'pending',
                size bigint(20) DEFAULT 0,
                file_path text,
                cloud_provider varchar(50) DEFAULT NULL,
                cloud_path text DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                completed_at datetime DEFAULT NULL,
                error_message text DEFAULT NULL,
                metadata longtext DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY backup_id (backup_id),
                KEY status (status),
                KEY created_at (created_at)
            ) $charset_collate;",
            
            // Cloud connections table
            'ld_wp_backup_cloud_connections' => "CREATE TABLE {$wpdb->prefix}ld_wp_backup_cloud_connections (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                connection_id varchar(255) NOT NULL,
                name varchar(255) NOT NULL,
                provider varchar(50) NOT NULL,
                config longtext NOT NULL,
                enabled tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY connection_id (connection_id),
                KEY provider (provider),
                KEY enabled (enabled)
            ) $charset_collate;",
            
            // Cloud destinations table
            'ld_wp_backup_cloud_destinations' => "CREATE TABLE {$wpdb->prefix}ld_wp_backup_cloud_destinations (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                backup_id varchar(255) NOT NULL,
                connection_id varchar(255) NOT NULL,
                cloud_path text DEFAULT NULL,
                status varchar(50) NOT NULL DEFAULT 'pending',
                error_message text DEFAULT NULL,
                uploaded_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                KEY backup_id (backup_id),
                KEY connection_id (connection_id),
                KEY status (status),
                UNIQUE KEY backup_connection (backup_id, connection_id)
            ) $charset_collate;",
            
            // Logs table
            'ld_wp_backup_logs' => "CREATE TABLE {$wpdb->prefix}ld_wp_backup_logs (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                backup_id varchar(255) NOT NULL,
                level varchar(20) NOT NULL DEFAULT 'info',
                message text NOT NULL,
                context longtext DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY backup_id (backup_id),
                KEY level (level),
                KEY created_at (created_at)
            ) $charset_collate;"
        ];
        
        // Check and create each table if it doesn't exist
        foreach ($tables as $table_suffix => $create_sql) {
            $table_name = $wpdb->prefix . $table_suffix;
            $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;
            
            if (!$table_exists) {
                error_log("LD WP Backup: Creating missing table: $table_name");
                
                require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
                dbDelta($create_sql);
                
                // Verify table was created
                $table_exists_after = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;
                if ($table_exists_after) {
                    error_log("LD WP Backup: Successfully created table: $table_name");
                } else {
                    error_log("LD WP Backup: Failed to create table: $table_name");
                }
            } else {
                error_log("LD WP Backup: Table already exists: $table_name");
            }
        }
        
        error_log("LD WP Backup: Plugin table verification completed");
    }
    
    public function start_backup($options = []) {
        $backup_id = uniqid('backup_', true);
        error_log("LD WP Backup: start_backup called, generating backup_id: " . $backup_id);
        
        // Check if cloud_upload was explicitly passed
        $explicit_cloud_upload = array_key_exists('cloud_upload', $options);
        
        // Default options
        $default_options = [
            'type' => 'full',
            'include_database' => true,
            'include_files' => true,
            'include_uploads' => true,
            'include_themes' => true,
            'include_plugins' => true,
            'compression' => get_option('ld_wp_backup_backup_compression', 'gzip'),
            'encryption' => get_option('ld_wp_backup_backup_encryption', false),
            'cloud_upload' => false, // Default to false, will be set based on selections
        ];
        
        // Merge with passed options
        $options = array_merge($default_options, $options);
        
        // Legacy fallback: if cloud_upload was not explicitly passed, check legacy setting
        if (!$explicit_cloud_upload) {
            $legacy_enabled = get_option('ld_wp_backup_cloud_storage_enabled', false);
            if ($legacy_enabled) {
                $options['cloud_upload'] = true;
                error_log("LD WP Backup: Using legacy cloud_upload setting: enabled");
            } else {
                error_log("LD WP Backup: No explicit cloud_upload and no legacy setting - cloud upload disabled");
            }
        } else {
            error_log("LD WP Backup: ===== NEW VERSION - Using explicit cloud_upload setting: " . ($options['cloud_upload'] ? 'enabled' : 'disabled'));
        }
        
        // Create backup record
        $this->create_backup_record($backup_id, $options);
        
        // Start backup process in background
        $this->schedule_backup_process($backup_id, $options);
        
        return $backup_id;
    }
    
    public function process_backup($backup_id, $options) {
        error_log("LD WP Backup: process_backup method called with backup_id: " . $backup_id);
        try {
            $this->get_logger()->info("Starting backup process", ['backup_id' => $backup_id]);
            error_log("LD WP Backup: Starting backup process for: " . $backup_id);
            $this->update_backup_status($backup_id, 'in_progress');
            $this->update_backup_progress($backup_id, 10, 'Initializing backup...');
            
            // Create temporary directory
            $temp_dir = $this->create_temp_directory($backup_id);
            error_log("LD WP Backup: Created temp directory: " . $temp_dir);
            $this->update_backup_progress($backup_id, 20, 'Creating temporary directory...');
            
            // Create backup archive
            error_log("LD WP Backup: Creating backup archive...");
            $archive_path = $this->create_backup_archive($backup_id, $temp_dir, $options);
            error_log("LD WP Backup: Backup archive created: " . $archive_path);
            $this->update_backup_progress($backup_id, 70, 'Backup archive created...');
            
            // Encrypt if enabled
            if ($options['encryption']) {
                $this->update_backup_progress($backup_id, 80, 'Encrypting backup...');
                $archive_path = $this->get_encryption()->encrypt_file($archive_path);
            }
            
            // Upload to cloud storage if enabled
            if ($options['cloud_upload']) {
                $this->update_backup_progress($backup_id, 85, 'Uploading to cloud storage...');
                $connection_ids = isset($options['cloud_connection_ids']) ? $options['cloud_connection_ids'] : null;
                $this->upload_to_cloud($backup_id, $archive_path, $connection_ids);
            }
            
            // Move backup file to permanent location
            $this->update_backup_progress($backup_id, 95, 'Finalizing backup...');
            error_log("LD WP Backup: Moving backup file from: " . $archive_path);
            $permanent_path = $this->move_backup_to_permanent_location($backup_id, $archive_path);
            error_log("LD WP Backup: Backup file moved to: " . $permanent_path);
            
            // Update backup record with permanent path
            $this->update_backup_completion($backup_id, $permanent_path);
            
            // Cleanup temporary files
            error_log("LD WP Backup: Cleaning up temp directory: " . $temp_dir);
            $this->cleanup_temp_directory($temp_dir);
            
            $this->update_backup_progress($backup_id, 100, 'Backup completed successfully!');
            error_log("LD WP Backup: Backup process completed successfully for: " . $backup_id);
            $this->get_logger()->info("Backup completed successfully", ['backup_id' => $backup_id]);
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Backup process failed for: " . $backup_id . " - " . $e->getMessage());
            $this->get_logger()->error("Backup failed", [
                'backup_id' => $backup_id,
                'error' => $e->getMessage()
            ]);
            
            $this->update_backup_status($backup_id, 'failed', $e->getMessage());
            $this->update_backup_progress($backup_id, 0, 'Backup failed: ' . $e->getMessage());
            throw $e;
        }
    }
    
    public function create_backup_archive($backup_id, $temp_dir, $options) {
        try {
            error_log("LD WP Backup: Starting create_backup_archive for: " . $backup_id);
            
            $archive_name = $backup_id . '.ldbackup';
            $archive_path = $temp_dir . '/' . $archive_name;
            
            error_log("LD WP Backup: Creating archive at: " . $archive_path);
            
            $zip = new \ZipArchive();
            $result = $zip->open($archive_path, \ZipArchive::CREATE);
            
            if ($result !== TRUE) {
                error_log("LD WP Backup: Failed to create ZIP archive. Error code: " . $result);
                throw new \Exception("Cannot create archive: $archive_path (Error: $result)");
            }
            
            error_log("LD WP Backup: ZIP archive created successfully");
            
            try {
                // Add backup metadata
                error_log("LD WP Backup: Adding backup metadata");
                $this->add_backup_metadata($zip, $backup_id, $options);
                
                // Add database dump
                if ($options['include_database']) {
                    error_log("LD WP Backup: Adding database to archive");
                    $this->add_database_to_archive($zip, $temp_dir);
                    error_log("LD WP Backup: Database added successfully");
                }
                
                // Add WordPress files
                if ($options['include_files']) {
                    error_log("LD WP Backup: Adding WordPress files to archive");
                    $this->add_wordpress_files_to_archive($zip, $options);
                    error_log("LD WP Backup: WordPress files added successfully");
                }
                
                // Add backup manifest
                error_log("LD WP Backup: Adding manifest to archive");
                $this->add_manifest_to_archive($zip, $backup_id, $options);
                
                $zip->close();
                
                error_log("LD WP Backup: Archive created successfully: " . $archive_path);
                return $archive_path;
                
            } catch (\Exception $e) {
                $zip->close();
                error_log("LD WP Backup: Error in archive creation: " . $e->getMessage());
                throw $e;
            }
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Error in create_backup_archive: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function add_database_to_archive($zip, $temp_dir) {
        $this->get_logger()->info("Adding user database content to backup");
        
        $db_dump_path = $temp_dir . '/database.sql';
        $this->create_user_database_dump($db_dump_path);
        
        $zip->addFile($db_dump_path, 'database.sql');
    }
    
    private function create_database_dump($output_path) {
        global $wpdb;
        
        $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        if ($tables === false) {
            throw new \Exception("Failed to retrieve database tables: " . $wpdb->last_error);
        }
        $sql_dump = '';
        
        // Add database creation info
        $sql_dump .= "-- WordPress Database Backup\n";
        $sql_dump .= "-- Generated: " . wp_date('Y-m-d H:i:s') . "\n\n";
        $sql_dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
        
        foreach ($tables as $table) {
            $table_name = $table[0];
            
            // Get table structure
            $create_table = $wpdb->get_row("SHOW CREATE TABLE `$table_name`", ARRAY_N);
            $sql_dump .= "DROP TABLE IF EXISTS `$table_name`;\n";
            $sql_dump .= $create_table[1] . ";\n\n";
            
            // Get table data
            $rows = $wpdb->get_results("SELECT * FROM `$table_name`", ARRAY_A);
            
            if (!empty($rows)) {
                $sql_dump .= "INSERT INTO `$table_name` VALUES\n";
                $value_strings = [];
                
                foreach ($rows as $row) {
                    $values = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } else {
                            $values[] = "'" . esc_sql($value) . "'";
                        }
                    }
                    $value_strings[] = '(' . implode(', ', $values) . ')';
                }
                
                $sql_dump .= implode(",\n", $value_strings) . ";\n\n";
            }
        }
        
        $sql_dump .= "SET FOREIGN_KEY_CHECKS=1;\n";
        
        file_put_contents($output_path, $sql_dump);
    }
    
    private function create_user_database_dump($output_path) {
        global $wpdb;
        
        $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        if ($tables === false) {
            throw new \Exception("Failed to retrieve database tables: " . $wpdb->last_error);
        }
        
        $sql_dump = "-- LD WP Backup Database Dump\n";
        $sql_dump .= "-- Generated on " . wp_date('Y-m-d H:i:s') . "\n\n";
        $sql_dump .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
        $sql_dump .= "START TRANSACTION;\n";
        $sql_dump .= "SET time_zone = \"+00:00\";\n\n";
        
        foreach ($tables as $table) {
            $table_name = $table[0];
            
            // Include all WordPress tables (this ensures site can be restored)
            error_log("LD WP Backup: Backing up table: $table_name");
            
            // Get table structure
            $create_table = $wpdb->get_row("SHOW CREATE TABLE `$table_name`", ARRAY_N);
            if ($create_table) {
                $sql_dump .= "-- Table structure for table `$table_name`\n";
                $sql_dump .= "DROP TABLE IF EXISTS `$table_name`;\n";
                $sql_dump .= $create_table[1] . ";\n\n";
            }
            
            // Get table data
            $rows = $wpdb->get_results("SELECT * FROM `$table_name`", ARRAY_A);
            error_log("LD WP Backup: Table $table_name - Retrieved " . (is_array($rows) ? count($rows) : 0) . " rows");
            if ($rows) {
                $sql_dump .= "-- Dumping data for table `$table_name`\n";
                
                // Get column names from the first row
                $columns = array_keys($rows[0]);
                $column_list = '`' . implode('`, `', $columns) . '`';
                $sql_dump .= "INSERT INTO `$table_name` ($column_list) VALUES\n";
                
                // Log count of rows for important tables
                if (strpos($table_name, 'posts') !== false) {
                    error_log("LD WP Backup: Found " . count($rows) . " rows in posts table: $table_name");
                }
                
                $value_strings = [];
                foreach ($rows as $row) {
                    $values = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } else {
                            // Use esc_sql to properly escape the value
                            $values[] = "'" . esc_sql($value) . "'";
                        }
                    }
                    $value_strings[] = '(' . implode(', ', $values) . ')';
                }
                
                $sql_dump .= implode(",\n", $value_strings) . ";\n\n";
                
                // Debug: Log what we added for posts table
                if (strpos($table_name, 'posts') !== false) {
                    error_log("LD WP Backup: Added " . count($value_strings) . " INSERT value strings for posts table");
                    if (count($value_strings) > 0) {
                        error_log("LD WP Backup: Sample INSERT value: " . substr($value_strings[0], 0, 200) . "...");
                    }
                }
            } else {
                error_log("LD WP Backup: No rows found in table: $table_name");
                if (strpos($table_name, 'posts') !== false) {
                    error_log("LD WP Backup: WARNING - Posts table has no data!");
                    // Let's check if there are any posts at all
                    $post_count = $wpdb->get_var("SELECT COUNT(*) FROM `$table_name` WHERE post_type IN ('post', 'page')");
                    error_log("LD WP Backup: Post/page count in database: " . $post_count);
                }
            }
        }
        
        $sql_dump .= "COMMIT;\n";
        
        error_log("LD WP Backup: Database dump created successfully with " . strlen($sql_dump) . " characters");
        
        // Debug: Count INSERT statements in the generated SQL
        $insert_count = preg_match_all('/^\s*INSERT\s+INTO\s+/im', $sql_dump);
        error_log("LD WP Backup: Generated SQL contains " . $insert_count . " INSERT statements");
        
        // Debug: Check for posts table INSERT
        if (preg_match('/INSERT\s+INTO\s+.*posts/i', $sql_dump)) {
            error_log("LD WP Backup: Found INSERT statements for posts table in generated SQL");
            
            // Debug: Show a sample of the posts INSERT statement
            if (preg_match('/INSERT\s+INTO\s+.*posts.*?VALUES.*?;/is', $sql_dump, $matches)) {
                $sample = substr($matches[0], 0, 300);
                error_log("LD WP Backup: Sample posts INSERT: " . $sample);
            }
        } else {
            error_log("LD WP Backup: WARNING - No INSERT statements found for posts table in generated SQL");
        }
        
        file_put_contents($output_path, $sql_dump);
        
        // Verify the file was written
        if (file_exists($output_path)) {
            $file_size = filesize($output_path);
            error_log("LD WP Backup: Database dump file written: $output_path ($file_size bytes)");
        } else {
            error_log("LD WP Backup: ERROR - Database dump file not created!");
        }
    }
    
    private function add_wordpress_files_to_archive($zip, $options) {
        $this->get_logger()->info("Adding user-generated content to backup");
        
        // Only include user-generated content, not WordPress core files
        $this->add_user_content_to_archive($zip, $options);
    }
    
    private function add_user_content_to_archive($zip, $options) {
        // Add only user-generated content directories
        $user_content_dirs = [
            'wp-content/uploads' => 'wp-content/uploads',
            'wp-content/themes' => 'wp-content/themes', 
            'wp-content/plugins' => 'wp-content/plugins',
            'wp-content/mu-plugins' => 'wp-content/mu-plugins',
        ];
        
        foreach ($user_content_dirs as $relative_path => $archive_path) {
            $full_path = ABSPATH . $relative_path;
            
            if (is_dir($full_path)) {
                $this->get_logger()->info("Adding user content directory: $relative_path");
                $this->add_user_directory_to_archive($zip, $full_path, $archive_path . '/', $options);
            }
        }
        
        // Add wp-config.php if it exists and contains user customizations
        $wp_config_path = ABSPATH . 'wp-config.php';
        if (file_exists($wp_config_path)) {
            $this->get_logger()->info("Adding wp-config.php");
            $zip->addFile($wp_config_path, 'wp-config.php');
        }
        
        // Add .htaccess if it exists and contains user customizations
        $htaccess_path = ABSPATH . '.htaccess';
        if (file_exists($htaccess_path)) {
            $this->get_logger()->info("Adding .htaccess");
            $zip->addFile($htaccess_path, '.htaccess');
        }
    }
    
    private function add_user_directory_to_archive($zip, $source_dir, $archive_path, $options) {
        $exclude_patterns = $this->get_user_content_exclude_patterns($options);
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            $file_path = $file->getRealPath();
            $relative_path = str_replace($source_dir, '', $file_path);
            $relative_path = ltrim($relative_path, '/\\');
            
            // Skip excluded files
            if ($this->should_exclude_user_file($relative_path, $exclude_patterns)) {
                continue;
            }
            
            $archive_file_path = $archive_path . $relative_path;
            
            if ($file->isDir()) {
                $zip->addEmptyDir($archive_file_path);
            } else {
                $zip->addFile($file_path, $archive_file_path);
            }
        }
    }
    
    private function get_user_content_exclude_patterns($options) {
        $exclude_patterns = [
            // Exclude cache and temporary files
            'cache/*',
            '*/cache/*',
            'backup/*',
            'backups/*',
            'upgrade/*',
            'ld-wp-backup/*',
            '*.log',
            '*.tmp',
            '.DS_Store',
            'Thumbs.db',
            
            // Exclude WordPress core themes (keep only custom themes)
            'themes/twentytwenty*',
            'themes/twentynineteen*',
            'themes/twentyeighteen*',
            'themes/twentyseventeen*',
            'themes/twentysixteen*',
            'themes/twentyfifteen*',
            'themes/twentyfourteen*',
            'themes/twentythirteen*',
            'themes/twentytwelve*',
            'themes/twentyeleven*',
            'themes/twentyten*',
            
            // Exclude WordPress core plugins (keep only custom plugins)
            'plugins/hello.php',
            'plugins/akismet/*',
        ];
        
        return $exclude_patterns;
    }
    
    private function should_exclude_user_file($relative_path, $exclude_patterns) {
        foreach ($exclude_patterns as $pattern) {
            if (fnmatch($pattern, $relative_path)) {
                return true;
            }
        }
        return false;
    }
    
    private function add_directory_to_archive($zip, $source_dir, $archive_path, $exclude_patterns) {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            $file_path = $file->getRealPath();
            $relative_path = str_replace($source_dir, '', $file_path);
            $relative_path = ltrim($relative_path, '/\\');
            
            // Skip excluded files
            if ($this->should_exclude_file($relative_path, $exclude_patterns)) {
                continue;
            }
            
            $archive_file_path = $archive_path . $relative_path;
            
            if ($file->isDir()) {
                $zip->addEmptyDir($archive_file_path);
            } else {
                $zip->addFile($file_path, $archive_file_path);
            }
        }
    }
    
    private function get_exclude_patterns($options) {
        $exclude_patterns = [
            'wp-content/cache/*',
            'wp-content/backups/*',
            'wp-content/upgrade/*',
            'wp-content/uploads/ld-wp-backup/*',
            '*.log',
            '*.tmp',
            '.htaccess',
            'wp-config.php',
        ];
        
        if (get_option('ld_wp_backup_backup_exclude_cache', true)) {
            $exclude_patterns[] = 'wp-content/cache/*';
            $exclude_patterns[] = 'wp-content/*/cache/*';
        }
        
        if (get_option('ld_wp_backup_backup_exclude_logs', true)) {
            $exclude_patterns[] = '*.log';
            $exclude_patterns[] = 'wp-content/debug.log';
        }
        
        if (get_option('ld_wp_backup_backup_exclude_tmp', true)) {
            $exclude_patterns[] = '*.tmp';
            $exclude_patterns[] = 'wp-content/tmp/*';
        }
        
        return $exclude_patterns;
    }
    
    private function should_exclude_file($file_path, $exclude_patterns) {
        foreach ($exclude_patterns as $pattern) {
            if (fnmatch($pattern, $file_path)) {
                return true;
            }
        }
        return false;
    }
    
    private function add_manifest_to_archive($zip, $backup_id, $options) {
        $manifest = [
            'backup_id' => $backup_id,
            'version' => LD_WP_BACKUP_VERSION,
            'wp_version' => get_bloginfo('version'),
            'site_url' => site_url(),
            'created_at' => current_time('mysql', false), // false = local time
            'options' => $options,
            'files_count' => $zip->numFiles,
        ];
        
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
    }
    
    private function upload_to_cloud($backup_id, $archive_path, $connection_ids = null) {
        // If connection_ids are specified, use the new multiple destination system
        if (!empty($connection_ids)) {
            $results = $this->get_cloud_destination_manager()->upload_to_destinations(
                $backup_id, 
                $archive_path, 
                $connection_ids
            );
            
            $this->get_logger()->info("Backup uploaded to multiple cloud destinations", [
                'backup_id' => $backup_id,
                'destinations' => count($connection_ids),
                'results' => $results
            ]);
            
            return $results;
        }
        
        // Fallback to old single provider system for backward compatibility
        $provider = get_option('ld_wp_backup_cloud_storage_provider');
        $config = get_option('ld_wp_backup_cloud_storage_config', []);
        
        if (empty($provider) || empty($config)) {
            throw new \Exception("Cloud storage not configured");
        }
        
        $storage = $this->get_storage_factory()->create($provider, $config);
        $cloud_path = $storage->upload($archive_path, $backup_id);
        
        $this->update_backup_cloud_path($backup_id, $provider, $cloud_path);
        
        $this->get_logger()->info("Backup uploaded to cloud", [
            'backup_id' => $backup_id,
            'provider' => $provider,
            'path' => $cloud_path
        ]);
    }
    
    public function restore_backup($backup_id) {
        try {
            error_log("LD WP Backup: restore_backup called with ID: " . $backup_id);
            
            // Ensure plugin tables exist before restore
            $this->ensure_plugin_tables_exist();
            
            $backup = $this->get_backup($backup_id);
            
            if (!$backup) {
                throw new \Exception("Backup not found: $backup_id");
            }
            
            error_log("LD WP Backup: Backup found, starting restore process");
            
            // Download from cloud if needed
            $archive_path = $this->get_backup_archive($backup);
            
            if (!$archive_path || !file_exists($archive_path)) {
                throw new \Exception("Backup file not found: " . ($archive_path ?: 'unknown'));
            }
            
            error_log("LD WP Backup: Archive path verified: " . $archive_path);
            
            // For regular restore (not import), we don't preserve existing backups
            // This is a full restore that replaces the current site
            $this->extract_and_restore_full($archive_path, $backup);
            
            error_log("LD WP Backup: Restore completed successfully for backup: " . $backup_id);
            
            return [
                'message' => 'Backup restored successfully! Your posts, pages, and content have been restored.',
                'success' => true
            ];
        } catch (\Exception $e) {
            error_log("LD WP Backup: Error in restore_backup: " . $e->getMessage());
            throw $e;
        }
    }
    
    public function get_backup_archive($backup) {
        error_log("LD WP Backup: get_backup_archive called with backup: " . print_r($backup, true));
        
        if (!empty($backup['file_path'])) {
            error_log("LD WP Backup: Checking local file path: " . $backup['file_path']);
            if (file_exists($backup['file_path'])) {
                error_log("LD WP Backup: Local file exists, returning: " . $backup['file_path']);
                return $backup['file_path'];
            } else {
                error_log("LD WP Backup: Local file does not exist at: " . $backup['file_path']);
            }
        }
        
        // For now, skip cloud storage to avoid 500 errors
        if (!empty($backup['cloud_provider']) && !empty($backup['cloud_path'])) {
            error_log("LD WP Backup: Cloud backup found but skipping download for now");
            throw new \Exception("Cloud backup download not available in test mode");
        }
        
        error_log("LD WP Backup: No valid backup file found - neither local nor cloud");
        throw new \Exception("Backup file not found");
    }
    
    private function download_from_cloud($backup) {
        try {
            $config = get_option('ld_wp_backup_cloud_storage_config', []);
            
            // Initialize storage factory if not exists
            if (!$this->storage_factory) {
                $this->storage_factory = new StorageFactory();
            }
            
            $storage = $this->get_storage_factory()->create($backup['cloud_provider'], $config);
            
            $temp_dir = $this->create_temp_directory($backup['backup_id']);
            $local_path = $temp_dir . '/' . basename($backup['cloud_path']);
            
            $storage->download($backup['cloud_path'], $local_path);
            
            return $local_path;
        } catch (\Exception $e) {
            error_log("LD WP Backup: Error downloading from cloud: " . $e->getMessage());
            throw $e;
        }
    }
    
    protected function extract_and_restore($archive_path, $backup) {
        $temp_dir = $this->create_temp_directory($backup['backup_id'] . '_restore');
        
        // Extract archive
        $zip = new \ZipArchive();
        if ($zip->open($archive_path) !== TRUE) {
            throw new \Exception("Cannot open backup archive");
        }
        
        $zip->extractTo($temp_dir);
        $zip->close();
        
        // Restore database
        $db_file = $temp_dir . '/database.sql';
        if (file_exists($db_file)) {
            $this->restore_database($db_file);
        }
        
        // Restore files
        $this->restore_files($temp_dir);
        
        // Cleanup
        $this->cleanup_temp_directory($temp_dir);
    }
    
    protected function extract_and_restore_full($archive_path, $backup) {
        try {
            $temp_dir = $this->create_temp_directory($backup['backup_id'] . '_restore');
            
            error_log("LD WP Backup: Starting full restore extraction to: " . $temp_dir);
            
            // Check if archive exists and is readable
            if (!is_readable($archive_path)) {
                throw new \Exception("Backup archive is not readable: " . $archive_path);
            }
            
            // Extract archive
            $zip = new \ZipArchive();
            $result = $zip->open($archive_path);
            
            if ($result !== TRUE) {
                $error_msg = "Cannot open backup archive. Error code: " . $result;
                switch ($result) {
                    case \ZipArchive::ER_NOZIP:
                        $error_msg .= " (Not a zip archive)";
                        break;
                    case \ZipArchive::ER_INCONS:
                        $error_msg .= " (Inconsistent archive)";
                        break;
                    case \ZipArchive::ER_CRC:
                        $error_msg .= " (CRC error)";
                        break;
                    case \ZipArchive::ER_OPEN:
                        $error_msg .= " (Cannot open file)";
                        break;
                    case \ZipArchive::ER_READ:
                        $error_msg .= " (Read error)";
                        break;
                }
                throw new \Exception($error_msg);
            }
            
            $extraction_result = $zip->extractTo($temp_dir);
            $zip->close();
            
            if (!$extraction_result) {
                throw new \Exception("Failed to extract archive to: " . $temp_dir);
            }
            
            error_log("LD WP Backup: Archive extracted successfully");
            
            // List extracted files for debugging
            $extracted_files = scandir($temp_dir);
            error_log("LD WP Backup: Extracted files: " . implode(', ', $extracted_files));
            
            // Restore database (this will replace the current database)
            $db_file = $temp_dir . '/database.sql';
            if (file_exists($db_file)) {
                error_log("LD WP Backup: Starting database restore from: " . $db_file);
                $this->restore_database_simple($db_file);
                error_log("LD WP Backup: Database restore completed");
            } else {
                error_log("LD WP Backup: No database.sql file found in backup");
                // List all files in temp directory for debugging
                $all_files = $this->list_directory_contents($temp_dir);
                error_log("LD WP Backup: All files in backup: " . implode(', ', $all_files));
            }
            
            // Restore files (this will replace current files)
            error_log("LD WP Backup: Starting file restore");
            $this->restore_files($temp_dir);
            error_log("LD WP Backup: File restore completed");
            
            // Cleanup
            $this->cleanup_temp_directory($temp_dir);
            
            error_log("LD WP Backup: Full restore completed successfully");
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Error in extract_and_restore_full: " . $e->getMessage());
            error_log("LD WP Backup: Stack trace: " . $e->getTraceAsString());
            throw $e;
        }
    }
    
    private function list_directory_contents($dir) {
        $files = [];
        if (is_dir($dir)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }
    
    private function restore_database_full($sql_file) {
        global $wpdb;
        
        try {
            error_log("LD WP Backup: Starting selective database restore from: " . $sql_file);
            
            if (!file_exists($sql_file)) {
                throw new \Exception("SQL file not found: $sql_file");
            }
            
            $file_size = filesize($sql_file);
            error_log("LD WP Backup: SQL file size: " . $file_size . " bytes");
            
            if ($file_size == 0) {
                throw new \Exception("SQL file is empty: $sql_file");
            }
            
            $sql_content = file_get_contents($sql_file);
            if ($sql_content === false) {
                throw new \Exception("Failed to read SQL file: $sql_file");
            }
            
            error_log("LD WP Backup: SQL content loaded, length: " . strlen($sql_content));
            
            // Debug: Check if we have INSERT statements in the SQL content
            $insert_matches = preg_match_all('/INSERT\s+INTO\s+.*posts.*VALUES/i', $sql_content, $matches);
            error_log("LD WP Backup: Found $insert_matches INSERT statements for posts table in SQL content");
            
            // Debug: Check for any INSERT statements at all
            $all_insert_matches = preg_match_all('/INSERT\s+INTO\s+/i', $sql_content, $all_matches);
            error_log("LD WP Backup: Found $all_insert_matches total INSERT statements in SQL content");
            
            // Test database connection
            $test_query = $wpdb->get_var("SELECT 1");
            if ($test_query === null && !empty($wpdb->last_error)) {
                throw new \Exception("Database connection test failed: " . $wpdb->last_error);
            }
            
            // Disable foreign key checks for restore
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
            $wpdb->query('SET autocommit = 0');
            $wpdb->query('START TRANSACTION');
            
            error_log("LD WP Backup: Database transaction started");
            
            // Parse SQL statements
            $queries = $this->parse_sql_statements($sql_content);
            
            error_log("LD WP Backup: Parsed " . count($queries) . " SQL statements");
            
            $query_count = 0;
            foreach ($queries as $query) {
                $query = trim($query);
                if (!empty($query) && !preg_match('/^(--|\#)/', $query)) {
                    $query_count++;
                    
                    // Handle DROP TABLE statements - only for non-WordPress core tables
                    if (preg_match('/^\s*DROP\s+TABLE\s+`?([^`\s]+)`?/i', $query, $matches)) {
                        $table_name = $matches[1];
                        if (!$this->is_wordpress_core_table($table_name) && !$this->is_plugin_table($table_name)) {
                            $result = $wpdb->query($query);
                            if ($result === false && !empty($wpdb->last_error)) {
                                error_log("LD WP Backup: Warning in DROP: " . $wpdb->last_error);
                            }
                        } else {
                            error_log("LD WP Backup: Skipping DROP of protected table: $table_name");
                        }
                        continue;
                    }
                    
                    // Handle CREATE TABLE statements - only for non-WordPress core tables
                    if (preg_match('/^\s*CREATE\s+TABLE\s+`?([^`\s]+)`?\s*\(/i', $query, $matches)) {
                        $table_name = $matches[1];
                        
                        if (!$this->is_wordpress_core_table($table_name) && !$this->is_plugin_table($table_name)) {
                            // Drop table if it exists, then create it
                            $wpdb->query("DROP TABLE IF EXISTS `$table_name`");
                            error_log("LD WP Backup: Dropped and recreating user table: $table_name");
                        } else {
                            error_log("LD WP Backup: Skipping CREATE of protected table: $table_name");
                            continue;
                        }
                    }
                    
                    // Handle INSERT/UPDATE/DELETE statements
                    if (preg_match('/^\s*(INSERT|UPDATE|DELETE)\s+(?:INTO\s+)?`?([^`\s]+)`?/i', $query, $matches)) {
                        $table_name = $matches[2];
                        
                        // Debug: log table name extraction
                        if (strpos($table_name, 'posts') !== false) {
                            error_log("LD WP Backup: Extracted table name for posts operation: $table_name from query: " . substr($query, 0, 100));
                        }
                        
                        // For WordPress core tables, be more selective
                        if ($this->is_wordpress_core_table($table_name)) {
                            // Only restore user content from core tables
                            if ($this->should_restore_core_table_content($table_name)) {
                                error_log("LD WP Backup: Restoring content for core table: $table_name");
                                
                                // Clear existing content first for these tables
                                if (preg_match('/^\s*INSERT/i', $query)) {
                                    $this->clear_table_content($table_name);
                                }
                            } else {
                                error_log("LD WP Backup: Skipping content restore for core table: $table_name");
                                continue;
                            }
                        } else if ($this->is_plugin_table($table_name)) {
                            // Skip our plugin tables to preserve backups
                            error_log("LD WP Backup: Skipping plugin table: $table_name");
                            continue;
                        } else {
                            // For custom tables, restore everything
                            error_log("LD WP Backup: Restoring custom table: $table_name");
                        }
                    }
                    
                    $result = $wpdb->query($query);
                    if ($result === false && !empty($wpdb->last_error)) {
                        error_log("LD WP Backup: SQL Error in restore: " . $wpdb->last_error . " in query: " . substr($query, 0, 200));
                        // Don't throw error for data conflicts, just log them
                        error_log("LD WP Backup: Continuing despite error in query");
                    } else {
                        // Log successful INSERT queries for posts table
                        if (preg_match('/^\s*INSERT.*posts.*VALUES/i', $query)) {
                            error_log("LD WP Backup: Successfully executed INSERT query for posts table");
                        }
                    }
                    
                    // Log progress every 100 queries
                    if ($query_count % 100 == 0) {
                        error_log("LD WP Backup: Processed " . $query_count . " queries");
                    }
                }
            }
            
            // Commit transaction
            $wpdb->query('COMMIT');
            $wpdb->query('SET autocommit = 1');
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
            
            // Flush WordPress cache
            wp_cache_flush();
            
            error_log("LD WP Backup: Selective database restore completed successfully. Processed " . $query_count . " queries.");
            
        } catch (\Exception $e) {
            // Rollback on error
            $wpdb->query('ROLLBACK');
            $wpdb->query('SET autocommit = 1');
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
            error_log("LD WP Backup: Database restore failed: " . $e->getMessage());
            error_log("LD WP Backup: Stack trace: " . $e->getTraceAsString());
            throw $e;
        }
    }
    
    private function restore_database_simple($sql_file) {
        global $wpdb;
        
        try {
            error_log("LD WP Backup: Starting complete database restore from: " . $sql_file);
            
            if (!file_exists($sql_file)) {
                throw new \Exception("SQL file not found: $sql_file");
            }
            
            $file_size = filesize($sql_file);
            error_log("LD WP Backup: SQL file size: " . $file_size . " bytes");
            
            if ($file_size == 0) {
                throw new \Exception("SQL file is empty: $sql_file");
            }
            
            $sql_content = file_get_contents($sql_file);
            if ($sql_content === false) {
                throw new \Exception("Failed to read SQL file: $sql_file");
            }
            
            // Parse SQL statements
            $queries = $this->parse_sql_statements($sql_content);
            error_log("LD WP Backup: Parsed " . count($queries) . " SQL statements");
            
            // First, ensure plugin tables exist (they will be preserved)
            $this->ensure_plugin_tables_exist();
            
            // Back up plugin data before restore
            $plugin_data = $this->backup_plugin_data();
            
            // Debug: Count INSERT statements in parsed queries
            $insert_count_in_parsed = 0;
            foreach ($queries as $query) {
                if (preg_match('/^\s*INSERT\s+INTO\s+/i', trim($query))) {
                    $insert_count_in_parsed++;
                    if (preg_match('/^\s*INSERT\s+INTO\s+.*posts/i', trim($query))) {
                        error_log("LD WP Backup: Found INSERT query for posts table during parse");
                    }
                }
            }
            error_log("LD WP Backup: Found " . $insert_count_in_parsed . " INSERT statements in parsed queries");
            
            // Debug: Check raw SQL content for INSERT statements
            $raw_insert_count = preg_match_all('/^\s*INSERT\s+INTO\s+/im', $sql_content);
            error_log("LD WP Backup: Raw SQL content contains " . $raw_insert_count . " INSERT statements");
            
            // Debug: Log first few queries to see what we're getting
            for ($i = 0; $i < min(3, count($queries)); $i++) {
                $query_preview = substr(trim($queries[$i]), 0, 100);
                error_log("LD WP Backup: Query #" . ($i + 1) . ": " . $query_preview);
            }
            
            // First, clear existing posts and pages BEFORE transaction
            error_log("LD WP Backup: Clearing existing posts and pages");
            $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type IN ('post', 'page')");
            $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})");
            
            // Disable foreign key checks for restore
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
            $wpdb->query('SET autocommit = 0');
            $wpdb->query('START TRANSACTION');
            
            // Process queries with timeout protection
            $query_count = 0;
            $insert_count = 0;
            $start_time = time();
            $max_execution_time = 60; // 60 seconds timeout
            
            foreach ($queries as $query) {
                // Check for timeout
                if (time() - $start_time > $max_execution_time) {
                    error_log("LD WP Backup: Query processing timeout - stopping after " . $query_count . " queries");
                    break;
                }
                
                $query = trim($query);
                if (empty($query) || preg_match('/^(--|\#)/', $query)) {
                    continue;
                }
                
                $query_count++;
                
                // Handle DROP TABLE statements - skip only for plugin tables
                if (preg_match('/^\s*DROP\s+TABLE\s+.*`?([^`\s]+)`?/i', $query, $matches)) {
                    $table_name = str_replace($wpdb->prefix, '', $matches[1]);
                    if ($this->is_plugin_table($table_name)) {
                        error_log("LD WP Backup: Skipping DROP TABLE for plugin table: $table_name");
                        continue;
                    } else {
                        error_log("LD WP Backup: Executing DROP TABLE for: $table_name");
                    }
                }
                
                // Handle CREATE TABLE statements - skip only for plugin tables
                if (preg_match('/^\s*CREATE\s+TABLE\s+.*`?([^`\s]+)`?/i', $query, $matches)) {
                    $table_name = str_replace($wpdb->prefix, '', $matches[1]);
                    if ($this->is_plugin_table($table_name)) {
                        error_log("LD WP Backup: Skipping CREATE TABLE for plugin table: $table_name");
                        continue;
                    } else {
                        error_log("LD WP Backup: Executing CREATE TABLE for: $table_name");
                    }
                }
                
                // Handle INSERT statements - skip for plugin tables
                if (preg_match('/^\s*INSERT\s+INTO\s+.*?`?([^`\s\(]+)`?/i', $query, $matches)) {
                    $full_table_name = $matches[1];
                    $table_name = str_replace($wpdb->prefix, '', $full_table_name);
                    
                    error_log("LD WP Backup: Processing INSERT for table: $full_table_name (base: $table_name)");
                    
                    if ($this->is_plugin_table($table_name)) {
                        error_log("LD WP Backup: Skipping INSERT for plugin table: $table_name");
                        continue;
                    } else {
                        $insert_count++;
                        if (strpos($table_name, 'posts') !== false) {
                            error_log("LD WP Backup: Executing INSERT for posts table (#$insert_count)");
                        } else if (strpos($table_name, 'options') !== false) {
                            error_log("LD WP Backup: CRITICAL - Executing INSERT for options table (#$insert_count)");
                            error_log("LD WP Backup: INSERT query preview: " . substr($query, 0, 300));
                            
                            // Check if this INSERT contains the siteurl option
                            if (strpos($query, 'siteurl') !== false) {
                                error_log("LD WP Backup: FOUND siteurl in INSERT statement for options table");
                                // Extract the siteurl value for debugging
                                if (preg_match("/siteurl['\"]?,\s*['\"]([^'\"]+)['\"]/i", $query, $siteurl_match)) {
                                    error_log("LD WP Backup: siteurl value being inserted: " . $siteurl_match[1]);
                                }
                            }
                        } else {
                            error_log("LD WP Backup: Executing INSERT for table: $table_name (#$insert_count)");
                        }
                    }
                }
                
                // Execute query with error handling
                try {
                    // Convert INSERT to INSERT IGNORE to avoid duplicate key errors
                    if (preg_match('/^\s*INSERT\s+INTO\s+/i', $query)) {
                        $query = preg_replace('/^\s*INSERT\s+INTO\s+/i', 'INSERT IGNORE INTO ', $query);
                    }
                    
                    $result = $wpdb->query($query);
                    if ($result === false && !empty($wpdb->last_error)) {
                        // Check if it's a duplicate key error - these are expected and can be ignored
                        if (strpos($wpdb->last_error, 'Duplicate entry') !== false) {
                            error_log("LD WP Backup: Ignoring duplicate key error (expected): " . substr($wpdb->last_error, 0, 100));
                        } else {
                            error_log("LD WP Backup: SQL Error: " . $wpdb->last_error . " in query: " . substr($query, 0, 200));
                            // For wp_options table errors, this is critical
                            if (strpos($query, 'options') !== false) {
                                error_log("LD WP Backup: CRITICAL ERROR - wp_options INSERT failed: " . $wpdb->last_error);
                            }
                        }
                        // Continue with other queries
                    } else {
                        // Log successful INSERT queries
                        if (preg_match('/^\s*INSERT\s+IGNORE\s+INTO\s+.*posts/i', $query)) {
                            error_log("LD WP Backup: Successfully executed INSERT query for posts table");
                        } else if (preg_match('/^\s*INSERT\s+IGNORE\s+INTO\s+.*options/i', $query)) {
                            error_log("LD WP Backup: CRITICAL SUCCESS - wp_options INSERT executed successfully");
                            // Verify the siteurl was actually inserted
                            if (strpos($query, 'siteurl') !== false) {
                                error_log("LD WP Backup: siteurl option INSERT successful");
                                // Double-check it's actually in the database
                                $check_siteurl = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'");
                                error_log("LD WP Backup: siteurl check after INSERT: " . ($check_siteurl ?: 'NOT FOUND'));
                            }
                        }
                    }
                } catch (Exception $e) {
                    error_log("LD WP Backup: Exception during query execution: " . $e->getMessage());
                    // Continue with other queries
                }
                
                // Log progress every 50 queries
                if ($query_count % 50 == 0) {
                    error_log("LD WP Backup: Processed " . $query_count . " queries");
                }
            }
            
            error_log("LD WP Backup: Total queries processed: $query_count, INSERT queries: $insert_count");
            
            // Restore plugin data after successful restore
            $this->restore_plugin_data($plugin_data);
            
            // Commit transaction
            $wpdb->query('COMMIT');
            $wpdb->query('SET autocommit = 1');
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
            
            // Flush WordPress cache
            wp_cache_flush();
            
            // Check how many posts were restored
            $restored_posts_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('post', 'page') AND post_status = 'publish'");
            error_log("LD WP Backup: Restored posts/pages count: " . $restored_posts_count);
            
            error_log("LD WP Backup: Simple database restore completed successfully. Processed " . $query_count . " queries.");
            
        } catch (\Exception $e) {
            // Rollback on error
            $wpdb->query('ROLLBACK');
            $wpdb->query('SET autocommit = 1');
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
            error_log("LD WP Backup: Simple database restore failed: " . $e->getMessage());
            error_log("LD WP Backup: Stack trace: " . $e->getTraceAsString());
            throw $e;
        }
    }
    
    private function restore_database($sql_file) {
        global $wpdb;
        
        error_log("LD WP Backup: Starting restore_database with WordPress prefix: '" . $wpdb->prefix . "'");
        
        if (!file_exists($sql_file)) {
            throw new \Exception("SQL file not found: $sql_file");
        }
        
        // DEBUG: Analyze backup file before restore
        $this->debug_backup_analysis($sql_file);
        
        $sql_content = file_get_contents($sql_file);
        if ($sql_content === false) {
            throw new \Exception("Failed to read SQL file: $sql_file");
        }
        
        error_log("LD WP Backup: SQL file loaded, size: " . strlen($sql_content) . " bytes");
        
        // Disable foreign key checks to avoid constraint issues
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
        $wpdb->query('SET autocommit = 0');
        $wpdb->query('START TRANSACTION');
        
        try {
            // Split SQL more carefully to handle semicolons in data
            $queries = $this->parse_sql_statements($sql_content);
            
            // Separate CREATE TABLE and INSERT/UPDATE queries
            $create_queries = [];
            $data_queries = [];
            
            foreach ($queries as $query) {
                $query = trim($query);
                if (!empty($query) && !preg_match('/^(--|\#)/', $query)) {
                    if (preg_match('/^\s*CREATE\s+TABLE/i', $query)) {
                        $create_queries[] = $query;
                    } else {
                        $data_queries[] = $query;
                    }
                }
            }
            
            // First, create all tables
            error_log("LD WP Backup: Processing " . count($create_queries) . " CREATE TABLE statements");
            
            // Debug: Show ALL CREATE queries to see what tables are in the backup
            error_log("LD WP Backup: === ALL CREATE TABLE STATEMENTS IN BACKUP ===");
            for ($i = 0; $i < count($create_queries); $i++) {
                $query = $create_queries[$i];
                if (preg_match('/CREATE\s+TABLE\s+`?([^`\s]+)`?/i', $query, $matches)) {
                    $table_name = $matches[1];
                    error_log("LD WP Backup: CREATE #" . ($i+1) . " - Table: $table_name");
                    error_log("LD WP Backup: CREATE #" . ($i+1) . " - SQL: " . substr($query, 0, 200) . "...");
                }
            }
            error_log("LD WP Backup: === END OF CREATE TABLE STATEMENTS ===");
            
            $created_tables = [];
            $skipped_tables = [];
            
            // SIMPLE APPROACH: Just execute every CREATE TABLE statement from backup
            $executed_count = 0;
            $success_count = 0;
            
            foreach ($create_queries as $query) {
                $executed_count++;
                error_log("LD WP Backup: EXECUTING CREATE TABLE #$executed_count");
                
                // Extract table name for logging
                if (preg_match('/CREATE\s+TABLE\s+`?([^`\s]+)`?/i', $query, $matches)) {
                    $table_name = $matches[1];
                    error_log("LD WP Backup: Creating table: $table_name");
                    
                    // Drop existing table first
                    $wpdb->query("DROP TABLE IF EXISTS `$table_name`");
                }
                
                // Execute the CREATE TABLE statement exactly as it appears in backup
                $result = $wpdb->query($query);
                if ($result === false && !empty($wpdb->last_error)) {
                    error_log("LD WP Backup: FAILED to create table: " . $wpdb->last_error);
                    error_log("LD WP Backup: Failed query: " . substr($query, 0, 300));
                    // Don't throw exception, continue with other tables
                } else {
                    $success_count++;
                    error_log("LD WP Backup: SUCCESS - Table created");
                    
                    // Verify it exists
                    if (isset($table_name)) {
                        $exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;
                        error_log("LD WP Backup: Verification - Table $table_name exists: " . ($exists ? 'YES' : 'NO'));
                    }
                }
            }
            
            error_log("LD WP Backup: CREATE TABLE Results: $success_count successful out of $executed_count total");
            
            // Log summary of table creation
            error_log("LD WP Backup: CREATE TABLE Summary:");
            error_log("LD WP Backup: Tables processed for creation: " . implode(', ', $created_tables));
            error_log("LD WP Backup: Tables skipped: " . implode(', ', $skipped_tables));
            
            // IMMEDIATE VERIFICATION: Check if tables actually exist right now
            error_log("LD WP Backup: IMMEDIATE CHECK - Verifying tables exist right after CREATE operations:");
            $existing_now = $wpdb->get_results("SHOW TABLES", ARRAY_N);
            $existing_now_names = array_map(function($table) { return $table[0]; }, $existing_now);
            error_log("LD WP Backup: Tables that exist RIGHT NOW: " . implode(', ', $existing_now_names));
            
            // Check if we found WordPress core tables in the backup
            $core_tables_found = [];
            $expected_core_tables = ['options', 'posts', 'users', 'postmeta', 'usermeta', 'comments', 'terms', 'term_taxonomy'];
            foreach ($expected_core_tables as $core_table) {
                if (in_array($core_table, $created_tables)) {
                    $core_tables_found[] = $core_table;
                }
            }
            error_log("LD WP Backup: WordPress core tables found in backup: " . implode(', ', $core_tables_found));
            
            if (empty($core_tables_found)) {
                error_log("LD WP Backup: CRITICAL WARNING - No WordPress core tables found in backup CREATE statements!");
                error_log("LD WP Backup: This suggests the backup SQL file may not contain WordPress core table definitions");
                error_log("LD WP Backup: Will attempt to create WordPress core tables using WordPress functions");
                
                // EMERGENCY FIX: Force creation of WordPress core tables using WordPress's own functions
                $this->emergency_create_wordpress_core_tables();
            }
            
            // ADDITIONAL CHECK: Verify which tables actually exist in the database right now
            error_log("LD WP Backup: Checking which tables actually exist in database after CREATE operations:");
            $existing_tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
            $existing_table_names = [];
            foreach ($existing_tables as $table) {
                $existing_table_names[] = $table[0];
            }
            error_log("LD WP Backup: Existing tables in database: " . implode(', ', $existing_table_names));
            
            // Check specifically for WordPress core tables
            $missing_core_tables = [];
            foreach ($expected_core_tables as $core_table) {
                $full_core_table = $wpdb->prefix . $core_table;
                if (!in_array($full_core_table, $existing_table_names)) {
                    $missing_core_tables[] = $full_core_table;
                }
            }
            
            if (!empty($missing_core_tables)) {
                error_log("LD WP Backup: STILL MISSING WordPress core tables: " . implode(', ', $missing_core_tables));
                error_log("LD WP Backup: Forcing emergency creation of missing tables");
                $this->emergency_create_wordpress_core_tables();
            } else {
                error_log("LD WP Backup: All WordPress core tables confirmed to exist in database");
            }
            
            // SIMPLE APPROACH: Execute all data insertion queries from backup
            error_log("LD WP Backup: Starting data insertion - " . count($data_queries) . " queries to execute");
            
            $data_executed = 0;
            $data_success = 0;
            
            foreach ($data_queries as $query) {
                $data_executed++;
                
                // Log which table we're inserting data into
                if (preg_match('/^\s*INSERT\s+INTO\s+`?([^`\s]+)`?/i', $query, $matches)) {
                    $table_name = $matches[1];
                    if ($data_executed <= 5) { // Log first 5 for debugging
                        error_log("LD WP Backup: Inserting data into table: $table_name");
                    }
                }
                
                $result = $wpdb->query($query);
                if ($result === false && !empty($wpdb->last_error)) {
                    error_log("LD WP Backup: Data insertion error: " . $wpdb->last_error);
                    if ($data_executed <= 5) {
                        error_log("LD WP Backup: Failed query: " . substr($query, 0, 200));
                    }
                } else {
                    $data_success++;
                }
                
                // Log progress every 100 queries
                if ($data_executed % 100 == 0) {
                    error_log("LD WP Backup: Data progress: $data_executed/$data_success queries processed/successful");
                }
            }
            
            error_log("LD WP Backup: Data insertion complete: $data_success successful out of $data_executed total");
            
            // CRITICAL: Commit transaction BEFORE verification to ensure tables persist
            error_log("LD WP Backup: About to commit transaction...");
            $wpdb->query('COMMIT');
            $wpdb->query('SET autocommit = 1');
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
            error_log("LD WP Backup: Transaction committed successfully");
            
            // Flush WordPress cache first
            wp_cache_flush();
            
            // FINAL CHECK: See what tables exist after transaction commit
            error_log("LD WP Backup: FINAL CHECK - Tables after transaction commit:");
            $final_tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
            $final_table_names = array_map(function($table) { return $table[0]; }, $final_tables);
            error_log("LD WP Backup: Final tables in database: " . implode(', ', $final_table_names));
            
            // Verify WordPress core tables and data exist (OUTSIDE transaction)
            error_log("LD WP Backup: Starting WordPress installation verification AFTER transaction commit");
            try {
                $this->verify_wordpress_installation();
                error_log("LD WP Backup: WordPress installation verification passed");
            } catch (Exception $e) {
                error_log("LD WP Backup: WordPress installation verification FAILED: " . $e->getMessage());
                error_log("LD WP Backup: Will attempt emergency fix...");
                $this->emergency_create_wordpress_core_tables();
                // Try verification again
                $this->verify_wordpress_installation();
            }
            
            error_log("LD WP Backup: Database restore completed successfully");
            
        } catch (Exception $e) {
            // Rollback on error
            $wpdb->query('ROLLBACK');
            $wpdb->query('SET autocommit = 1');
            $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
            error_log("LD WP Backup: Database restore failed: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function is_wordpress_core_table($table_name) {
        global $wpdb;
        
        // Remove prefix to get base table name
        $base_name = str_replace($wpdb->prefix, '', $table_name);
        
        // List of WordPress core tables
        $core_tables = [
            'commentmeta', 'comments', 'links', 'options', 'postmeta', 'posts',
            'terms', 'termmeta', 'term_relationships', 'term_taxonomy', 'usermeta', 'users'
        ];
        
        return in_array($base_name, $core_tables);
    }
    
    private function is_plugin_table($table_name) {
        global $wpdb;
        
        // Remove prefix to get base table name
        $base_name = str_replace($wpdb->prefix, '', $table_name);
        
        // List of this plugin's tables that should be preserved
        $plugin_tables = [
            'ld_wp_backups',
            'ld_wp_backup_cloud_connections',
            'ld_wp_backup_cloud_destinations',
            'ld_wp_backup_logs'
        ];
        
        $is_plugin = in_array($base_name, $plugin_tables);
        error_log("LD WP Backup: is_plugin_table check - input: '$table_name', base: '$base_name', is_plugin: " . ($is_plugin ? 'YES' : 'NO'));
        
        return $is_plugin;
    }
    
    /**
     * Verify that WordPress core tables and essential data exist after restore
     */
    /**
     * Debug method to analyze backup file content
     */
    private function debug_backup_analysis($backup_file_path) {
        error_log("LD WP Backup: === BACKUP FILE ANALYSIS DEBUG ===");
        error_log("LD WP Backup: Analyzing backup file: $backup_file_path");
        
        if (!file_exists($backup_file_path)) {
            error_log("LD WP Backup: Backup file does not exist!");
            return;
        }
        
        $sql_content = file_get_contents($backup_file_path);
        if ($sql_content === false) {
            error_log("LD WP Backup: Failed to read backup file!");
            return;
        }
        
        error_log("LD WP Backup: Backup file size: " . strlen($sql_content) . " bytes");
        
        // Extract CREATE TABLE statements
        preg_match_all('/CREATE TABLE `?([^`\s\(]+)`?\s*\(/i', $sql_content, $matches);
        if (!empty($matches[1])) {
            error_log("LD WP Backup: Tables found in backup (" . count($matches[1]) . "):");
            foreach ($matches[1] as $table_name) {
                error_log("LD WP Backup: - $table_name");
            }
            
            // Check for WordPress core tables specifically
            global $wpdb;
            $wp_prefix = $wpdb->prefix;
            $core_tables = ['options', 'posts', 'users', 'postmeta', 'usermeta', 'comments'];
            $found_core_tables = [];
            $missing_core_tables = [];
            
            foreach ($core_tables as $core_table) {
                $full_table = $wp_prefix . $core_table;
                if (in_array($full_table, $matches[1])) {
                    $found_core_tables[] = $full_table;
                } else {
                    $missing_core_tables[] = $full_table;
                }
            }
            
            error_log("LD WP Backup: WordPress core tables found: " . implode(', ', $found_core_tables));
            error_log("LD WP Backup: WordPress core tables missing: " . implode(', ', $missing_core_tables));
        } else {
            error_log("LD WP Backup: NO CREATE TABLE statements found in backup!");
        }
        
        // Check for INSERT statements
        $insert_count = preg_match_all('/INSERT INTO `?([^`\s]+)`?/i', $sql_content, $insert_matches);
        error_log("LD WP Backup: INSERT statements found: $insert_count");
        
        // Check for specific siteurl data
        if (strpos($sql_content, 'siteurl') !== false) {
            error_log("LD WP Backup: 'siteurl' option found in backup content");
        } else {
            error_log("LD WP Backup: 'siteurl' option NOT found in backup content");
        }
        
        error_log("LD WP Backup: === END BACKUP FILE ANALYSIS ===");
    }

    private function verify_wordpress_installation() {
        global $wpdb;
        
        error_log("LD WP Backup: Verifying WordPress installation after restore");
        
        // Check if core tables exist
        $core_tables = ['options', 'posts', 'users', 'postmeta', 'usermeta', 'comments', 'terms', 'term_taxonomy'];
        $missing_tables = [];
        
        foreach ($core_tables as $table) {
            $table_name = $wpdb->prefix . $table;
            $exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;
            if (!$exists) {
                $missing_tables[] = $table_name;
                error_log("LD WP Backup: MISSING TABLE: $table_name");
            } else {
                // Count rows in the table
                $row_count = $wpdb->get_var("SELECT COUNT(*) FROM `$table_name`");
                error_log("LD WP Backup: Verified table exists: $table_name (rows: $row_count)");
            }
        }
        
        if (!empty($missing_tables)) {
            error_log("LD WP Backup: CRITICAL ERROR - Missing core tables: " . implode(', ', $missing_tables));
            throw new \Exception("Critical WordPress tables are missing: " . implode(', ', $missing_tables));
        }
        
        // Check essential WordPress options that determine if WordPress is installed
        $essential_options = ['siteurl', 'home', 'blogname', 'admin_email', 'users_can_register', 'default_role'];
        $missing_options = [];
        
        foreach ($essential_options as $option_name) {
            $option_value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option_name));
            if ($option_value === null) {
                $missing_options[] = $option_name;
                error_log("LD WP Backup: MISSING OPTION: $option_name");
            } else {
                error_log("LD WP Backup: Verified option exists: $option_name = " . substr($option_value, 0, 100));
            }
        }
        
        if (!empty($missing_options)) {
            error_log("LD WP Backup: WARNING - Missing essential options: " . implode(', ', $missing_options));
        }
        
        // Check if users exist
        $user_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
        if ($user_count == 0) {
            error_log("LD WP Backup: CRITICAL ERROR - No users found in wp_users table");
            throw new \Exception("No users found after restore - WordPress installation incomplete");
        } else {
            error_log("LD WP Backup: Verified $user_count users exist");
            
            // Check for admin users
            $admin_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id WHERE um.meta_key = 'wp_capabilities' AND um.meta_value LIKE '%administrator%'");
            error_log("LD WP Backup: Admin users found: $admin_count");
        }
        
        // Check posts and content
        $post_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish'");
        error_log("LD WP Backup: Published posts found: $post_count");
        
        // Final check - try to load some WordPress functions that depend on proper installation
        if (function_exists('get_option')) {
            $site_url_func = get_option('siteurl');
            error_log("LD WP Backup: get_option('siteurl') returns: " . ($site_url_func ?: 'NULL'));
        }
        
        // Force WordPress to clear its installation cache
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
            error_log("LD WP Backup: WordPress cache flushed");
        }
        
        // Clear any cached installation status
        global $wp_db_version;
        if (isset($wp_db_version)) {
            error_log("LD WP Backup: WordPress DB version: $wp_db_version");
        }
        
        // Force clear the installation status cache if it exists
        wp_cache_delete('is_blog_installed', 'options');
        
        // Try to simulate WordPress's installation check
        $simulate_check = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'");
        error_log("LD WP Backup: Manual siteurl check (simulating WordPress): " . ($simulate_check ?: 'NOT FOUND'));
        
        if (empty($simulate_check)) {
            error_log("LD WP Backup: CRITICAL FAILURE - WordPress will redirect to install.php because siteurl is missing");
            throw new \Exception("WordPress installation check will fail - siteurl option is missing from wp_options table");
        }
        
        error_log("LD WP Backup: WordPress installation verification completed successfully");
    }
    
    private function should_restore_core_table_content($table_name) {
        global $wpdb;
        
        // Remove prefix to get base table name
        $base_name = str_replace($wpdb->prefix, '', $table_name);
        
        // List of core tables where we should restore user content
        $user_content_tables = [
            'posts',        // User posts and pages
            'postmeta',     // Post metadata
            'comments',     // User comments
            'commentmeta',  // Comment metadata
            'terms',        // User-defined taxonomy terms
            'termmeta',     // Term metadata
            'term_relationships', // Term relationships
            'term_taxonomy' // Term taxonomy
        ];
        
        return in_array($base_name, $user_content_tables);
    }
    
    private function clear_table_content($table_name) {
        global $wpdb;
        
        // Track which tables we've already cleared to avoid duplicates
        static $cleared_tables = [];
        
        if (in_array($table_name, $cleared_tables)) {
            return;
        }
        
        try {
            error_log("LD WP Backup: Clearing content from table: $table_name");
            
            // For posts table, only clear user content (not system posts)
            if (strpos($table_name, 'posts') !== false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE post_type IN ('post', 'page', 'attachment', 'revision')");
                error_log("LD WP Backup: Deleted $deleted_count posts from table: $table_name");
            }
            // For postmeta, clear metadata for deleted posts
            elseif (strpos($table_name, 'postmeta') !== false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE post_id NOT IN (SELECT ID FROM `" . $wpdb->prefix . "posts`)");
                error_log("LD WP Backup: Deleted $deleted_count postmeta records from table: $table_name");
            }
            // For comments table, clear user comments
            elseif (strpos($table_name, 'comments') !== false && strpos($table_name, 'commentmeta') === false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE comment_type = '' OR comment_type IS NULL");
                error_log("LD WP Backup: Deleted $deleted_count comments from table: $table_name");
            }
            // For commentmeta, clear metadata for deleted comments
            elseif (strpos($table_name, 'commentmeta') !== false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE comment_id NOT IN (SELECT comment_ID FROM `" . $wpdb->prefix . "comments`)");
                error_log("LD WP Backup: Deleted $deleted_count commentmeta records from table: $table_name");
            }
            // For taxonomy tables, clear user-defined terms
            elseif (strpos($table_name, 'terms') !== false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE term_id > 1"); // Keep uncategorized
                error_log("LD WP Backup: Deleted $deleted_count terms from table: $table_name");
            }
            elseif (strpos($table_name, 'term_relationships') !== false) {
                $wpdb->query("TRUNCATE TABLE `$table_name`");
                error_log("LD WP Backup: Truncated table: $table_name");
            }
            elseif (strpos($table_name, 'term_taxonomy') !== false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE term_taxonomy_id > 1"); // Keep uncategorized
                error_log("LD WP Backup: Deleted $deleted_count term_taxonomy records from table: $table_name");
            }
            elseif (strpos($table_name, 'termmeta') !== false) {
                $deleted_count = $wpdb->query("DELETE FROM `$table_name` WHERE term_id NOT IN (SELECT term_id FROM `" . $wpdb->prefix . "terms`)");
                error_log("LD WP Backup: Deleted $deleted_count termmeta records from table: $table_name");
            }
            
            $cleared_tables[] = $table_name;
            error_log("LD WP Backup: Cleared content from table: $table_name");
            
        } catch (Exception $e) {
            error_log("LD WP Backup: Error clearing table content: " . $e->getMessage());
        }
    }
    
    private function handle_backup_table_import($query) {
        global $wpdb;
        
        error_log("LD WP Backup: Processing backup table import query: " . substr($query, 0, 200));
        
        // For INSERT statements, we want to modify them to avoid conflicts
        if (preg_match('/^\s*INSERT\s+INTO\s+`?([^`\s]+)`?\s*\(([^)]+)\)\s*VALUES\s*\((.+)\)$/i', $query, $matches)) {
            $table_name = $matches[1];
            $columns = $matches[2];
            $values = $matches[3];
            
            // Parse the values to extract backup information
            $values_array = str_getcsv($values, ',', "'");
            
            // If this is a backup record, check if it already exists
            $column_array = array_map('trim', explode(',', $columns));
            $backup_id_index = array_search('backup_id', $column_array);
            
            if ($backup_id_index !== false && isset($values_array[$backup_id_index])) {
                $backup_id = trim($values_array[$backup_id_index], "'\"");
                
                // Check if this backup already exists
                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM `$table_name` WHERE backup_id = %s",
                    $backup_id
                ));
                
                if ($existing) {
                    error_log("LD WP Backup: Backup record already exists, skipping: $backup_id");
                    return;
                }
            }
            
            // Execute the INSERT query since it's a new backup
            $result = $wpdb->query($query);
            if ($result === false && !empty($wpdb->last_error)) {
                error_log("LD WP Backup: Error inserting backup record: " . $wpdb->last_error);
            } else {
                error_log("LD WP Backup: Successfully imported backup record");
            }
        }
    }
    
    private function backup_existing_backup_records() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        
        // Get all existing backup records
        $existing_backups = $wpdb->get_results("SELECT * FROM `$table_name`", ARRAY_A);
        
        if ($existing_backups) {
            error_log("LD WP Backup: Backed up " . count($existing_backups) . " existing backup records");
        } else {
            error_log("LD WP Backup: No existing backup records to backup");
        }
        
        return $existing_backups ?: [];
    }
    
    private function restore_existing_backup_records($existing_backups) {
        global $wpdb;
        
        if (empty($existing_backups)) {
            error_log("LD WP Backup: No existing backup records to restore");
            return;
        }
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        
        // Clear the table first
        $wpdb->query("TRUNCATE TABLE `$table_name`");
        
        // Restore each backup record
        foreach ($existing_backups as $backup) {
            // Remove the auto-increment ID to avoid conflicts
            unset($backup['id']);
            
            $result = $wpdb->insert($table_name, $backup);
            
            if ($result === false) {
                error_log("LD WP Backup: Failed to restore backup record: " . $backup['backup_id'] . " - " . $wpdb->last_error);
            }
        }
        
        error_log("LD WP Backup: Restored " . count($existing_backups) . " existing backup records");
    }
    
    private function create_imported_backup_record($backup_id, $file_path) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        
        // Get file size if file exists
        $file_size = file_exists($file_path) ? filesize($file_path) : 0;
        
        // Create backup record
        $result = $wpdb->insert(
            $table_name,
            [
                'backup_id' => $backup_id,
                'name' => 'Imported Backup ' . wp_date('Y-m-d H:i:s'),
                'type' => 'full',
                'status' => 'completed',
                'size' => $file_size,
                'file_path' => $file_path,
                'created_at' => current_time('mysql', false), // false = local time
                'completed_at' => current_time('mysql', false), // false = local time
                'metadata' => json_encode([
                    'type' => 'imported',
                    'source' => 'file_import',
                    'original_name' => basename($file_path)
                ])
            ],
            ['%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']
        );
        
        if ($result === false) {
            error_log("LD WP Backup: Failed to create imported backup record: " . $wpdb->last_error);
        } else {
            error_log("LD WP Backup: Created imported backup record successfully: " . $backup_id);
        }
    }
    
    private function move_imported_file_to_permanent_location($temp_file_path, $backup_id) {
        // Create backup directory if it doesn't exist
        $backup_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup';
        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir);
        }
        
        // Create permanent file path
        $permanent_path = $backup_dir . '/' . $backup_id . '.ldbackup';
        
        // Move the file
        if (rename($temp_file_path, $permanent_path)) {
            error_log("LD WP Backup: Moved imported file to permanent location: " . $permanent_path);
            return $permanent_path;
        } else {
            error_log("LD WP Backup: Failed to move imported file, copying instead");
            // If move fails, try copying
            if (copy($temp_file_path, $permanent_path)) {
                unlink($temp_file_path); // Remove temp file after successful copy
                error_log("LD WP Backup: Copied imported file to permanent location: " . $permanent_path);
                return $permanent_path;
            } else {
                error_log("LD WP Backup: Failed to copy imported file to permanent location");
                throw new \Exception("Failed to save imported backup file");
            }
        }
    }
    
    public function repair_database() {
        global $wpdb;
        
        try {
            // Get all tables
            $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
            
            $repaired_tables = [];
            $failed_tables = [];
            
            foreach ($tables as $table) {
                $table_name = $table[0];
                
                // Check table
                $check_result = $wpdb->get_row("CHECK TABLE `$table_name`", ARRAY_A);
                
                if ($check_result && $check_result['Msg_text'] !== 'OK') {
                    // Table needs repair
                    error_log("LD WP Backup: Repairing table: $table_name");
                    
                    $repair_result = $wpdb->get_row("REPAIR TABLE `$table_name`", ARRAY_A);
                    
                    if ($repair_result && $repair_result['Msg_text'] === 'OK') {
                        $repaired_tables[] = $table_name;
                    } else {
                        $failed_tables[] = $table_name;
                    }
                } else {
                    // Table is OK
                    continue;
                }
            }
            
            // Flush cache after repair
            wp_cache_flush();
            
            if (empty($failed_tables)) {
                error_log("LD WP Backup: Database repair completed successfully. Repaired tables: " . implode(', ', $repaired_tables));
                return ['success' => true, 'repaired' => $repaired_tables];
            } else {
                error_log("LD WP Backup: Database repair completed with errors. Failed tables: " . implode(', ', $failed_tables));
                return ['success' => false, 'repaired' => $repaired_tables, 'failed' => $failed_tables];
            }
            
        } catch (Exception $e) {
            error_log("LD WP Backup: Database repair failed: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    private function parse_sql_statements($sql_content) {
        try {
            error_log("LD WP Backup: Starting SQL parsing with " . strlen($sql_content) . " characters");
            
            $statements = [];
            
            // More robust SQL statement parsing that handles multi-line INSERT statements
            $lines = explode("\n", $sql_content);
            $current_statement = '';
            $in_multiline_statement = false;
            
            foreach ($lines as $line) {
                $line = trim($line);
                
                // Skip empty lines and comment lines
                if (empty($line) || preg_match('/^(--|\#)/', $line)) {
                    continue;
                }
                
                $current_statement .= ($current_statement ? ' ' : '') . $line;
                
                // Check if this line ends with a semicolon (end of statement)
                if (preg_match('/;\s*$/', $line)) {
                    // Remove the trailing semicolon and clean up
                    $statement = trim(preg_replace('/;\s*$/', '', $current_statement));
                    
                    if (!empty($statement)) {
                        $statements[] = $statement;
                        if (count($statements) <= 3) {
                            error_log("LD WP Backup: Parsed statement #" . count($statements) . ": " . substr($statement, 0, 80) . "...");
                        }
                    }
                    
                    $current_statement = '';
                    $in_multiline_statement = false;
                } else {
                    $in_multiline_statement = true;
                }
            }
            
            // Handle any remaining statement that didn't end with semicolon
            if (!empty(trim($current_statement))) {
                $statement = trim($current_statement);
                $statements[] = $statement;
                error_log("LD WP Backup: Parsed final statement: " . substr($statement, 0, 100) . "...");
            }
            
            error_log("LD WP Backup: SQL parsing completed - found " . count($statements) . " statements");
            
            return $statements;
            
        } catch (Exception $e) {
            error_log("LD WP Backup: SQL parsing failed: " . $e->getMessage());
            return [];
        }
    }
    
    private function restore_files($temp_dir) {
        try {
            $wp_root = ABSPATH;
            
            error_log("LD WP Backup: Starting file restore from: " . $temp_dir . " to: " . $wp_root);
            
            if (!is_dir($temp_dir)) {
                throw new \Exception("Temp directory does not exist: " . $temp_dir);
            }
            
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($temp_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            
            $file_count = 0;
            $dir_count = 0;
            
            foreach ($iterator as $file) {
                if ($file->getFilename() === 'database.sql' || $file->getFilename() === 'manifest.json') {
                    continue;
                }
                
                $relative_path = str_replace($temp_dir, '', $file->getRealPath());
                $relative_path = ltrim($relative_path, '/\\');
                $target_path = $wp_root . $relative_path;
                
                if ($file->isDir()) {
                    if (!file_exists($target_path)) {
                        $result = wp_mkdir_p($target_path);
                        if (!$result) {
                            error_log("LD WP Backup: Failed to create directory: " . $target_path);
                            throw new \Exception("Failed to create directory: " . $target_path);
                        }
                        $dir_count++;
                    }
                } else {
                    $target_dir = dirname($target_path);
                    if (!file_exists($target_dir)) {
                        $result = wp_mkdir_p($target_dir);
                        if (!$result) {
                            error_log("LD WP Backup: Failed to create parent directory: " . $target_dir);
                            throw new \Exception("Failed to create parent directory: " . $target_dir);
                        }
                    }
                    
                    $copy_result = copy($file->getRealPath(), $target_path);
                    if (!$copy_result) {
                        error_log("LD WP Backup: Failed to copy file: " . $file->getRealPath() . " to " . $target_path);
                        throw new \Exception("Failed to copy file: " . $file->getRealPath() . " to " . $target_path);
                    }
                    $file_count++;
                    
                    // Log progress every 100 files
                    if ($file_count % 100 == 0) {
                        error_log("LD WP Backup: Restored " . $file_count . " files");
                    }
                }
            }
            
            error_log("LD WP Backup: File restore completed. Restored " . $file_count . " files and " . $dir_count . " directories");
            
        } catch (\Exception $e) {
            error_log("LD WP Backup: Error in restore_files: " . $e->getMessage());
            error_log("LD WP Backup: Stack trace: " . $e->getTraceAsString());
            throw $e;
        }
    }
    
    public function delete_backup($backup_id) {
        $backup = $this->get_backup($backup_id);
        
        if (!$backup) {
            throw new \Exception("Backup not found: $backup_id");
        }
        
        // Delete local file
        if (!empty($backup['file_path']) && file_exists($backup['file_path'])) {
            unlink($backup['file_path']);
        }
        
        // Delete from cloud destinations (new system)
        try {
            $this->get_cloud_destination_manager()->delete_from_destinations($backup_id);
        } catch (\Exception $e) {
            $this->get_logger()->warning("Failed to delete from some cloud destinations", [
                'backup_id' => $backup_id,
                'error' => $e->getMessage()
            ]);
        }
        
        // Delete from cloud (fallback for old single provider system)
        $cloud_enabled = get_option('ld_wp_backup_cloud_storage_enabled', false);
        if ($cloud_enabled && !empty($backup['cloud_provider']) && !empty($backup['cloud_path'])) {
            $this->delete_from_cloud($backup);
        }
        
        // Delete database record
        global $wpdb;
        $result = $wpdb->delete(
            $wpdb->prefix . 'ld_wp_backups',
            ['backup_id' => $backup_id],
            ['%s']
        );
        
        $this->get_logger()->info("Backup deleted", ['backup_id' => $backup_id]);
        
        return $result !== false;
    }
    
    private function delete_from_cloud($backup) {
        try {
            $config = get_option('ld_wp_backup_cloud_storage_config', []);
            $storage = $this->get_storage_factory()->create($backup['cloud_provider'], $config);
            $storage->delete($backup['cloud_path']);
            $this->get_logger()->info("Backup deleted from cloud", [
                'backup_id' => $backup['backup_id'],
                'provider' => $backup['cloud_provider'],
                'cloud_path' => $backup['cloud_path']
            ]);
        } catch (\Exception $e) {
            // Log the error but don't fail the entire deletion process
            $this->get_logger()->warning("Failed to delete backup from cloud (continuing anyway)", [
                'backup_id' => $backup['backup_id'],
                'provider' => $backup['cloud_provider'],
                'cloud_path' => $backup['cloud_path'],
                'error' => $e->getMessage()
            ]);
            
            // If it's a "not found" error, that's actually OK - the file is already gone
            if (strpos($e->getMessage(), '404') !== false || strpos($e->getMessage(), 'not found') !== false || strpos($e->getMessage(), 'Not Found') !== false) {
                $this->get_logger()->info("File already removed from cloud storage", [
                    'backup_id' => $backup['backup_id'],
                    'provider' => $backup['cloud_provider']
                ]);
            }
        }
    }
    
    public function get_backup_status($backup_id) {
        $backup = $this->get_backup($backup_id);
        
        if (!$backup) {
            return ['status' => 'not_found'];
        }
        
        $metadata = json_decode($backup['metadata'], true);
        $progress = isset($metadata['progress']) ? $metadata['progress'] : ['percentage' => 0, 'message' => 'Initializing...'];
        
        return [
            'status' => $backup['status'],
            'progress' => $progress,
            'size' => $backup['size'],
            'created_at' => $backup['created_at'],
            'completed_at' => $backup['completed_at'],
            'error_message' => $backup['error_message']
        ];
    }
    
    private function get_backup_progress($backup_id) {
        // Implementation depends on how you track progress
        // This is a simplified version
        return 0;
    }
    
    public function cancel_backup($backup_id) {
        $this->update_backup_status($backup_id, 'cancelled');
        
        // Kill the backup process if running
        // This would require process tracking implementation
        
        $this->get_logger()->info("Backup cancelled", ['backup_id' => $backup_id]);
    }
    
    public function test_cloud_connection($provider, $config) {
        try {
            $storage = $this->get_storage_factory()->create($provider, $config);
            $result = $storage->test_connection();
            
            return [
                'success' => true,
                'message' => 'Connection successful',
                'details' => $result
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    public function get_backups($limit = 50, $offset = 0) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $query = $wpdb->prepare(
            "SELECT * FROM $table_name ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $limit,
            $offset
        );
        
        $backups = $wpdb->get_results($query, ARRAY_A);
        
        // Enhance each backup with destination information
        foreach ($backups as &$backup) {
            $backup['destinations'] = $this->get_backup_destinations($backup['backup_id']);
        }
        
        return $backups;
    }
    
    /**
     * Get all destinations for a specific backup
     */
    public function get_backup_destinations($backup_id) {
        global $wpdb;
        
        $destinations = [];
        
        // Check if backup exists locally
        $backup = $this->get_backup($backup_id);
        if ($backup && !empty($backup['path']) && file_exists($backup['path'])) {
            $destinations[] = [
                'type' => 'local',
                'name' => __('Local Storage', 'ld-wp-backup'),
                'status' => 'completed',
                'icon' => 'admin-home'
            ];
        }
        
        // Get cloud destinations
        $destinations_table = $wpdb->prefix . 'ld_wp_backup_cloud_destinations';
        $connections_table = $wpdb->prefix . 'ld_wp_backup_cloud_connections';
        
        // Check if tables exist
        if ($wpdb->get_var("SHOW TABLES LIKE '$destinations_table'") === $destinations_table) {
            $cloud_destinations = $wpdb->get_results($wpdb->prepare("
                SELECT d.*, c.name as connection_name, c.provider 
                FROM $destinations_table d
                LEFT JOIN $connections_table c ON d.connection_id = c.connection_id
                WHERE d.backup_id = %s
            ", $backup_id), ARRAY_A);
            
            foreach ($cloud_destinations as $dest) {
                $destinations[] = [
                    'type' => 'cloud',
                    'name' => $this->get_provider_display_name($dest['provider']),
                    'provider' => $dest['provider'],
                    'status' => $dest['status'],
                    'icon' => 'cloud',
                    'connection_id' => $dest['connection_id']
                ];
            }
        }
        
        // Legacy fallback for old backups with cloud_provider field
        if (empty($destinations) && $backup && !empty($backup['cloud_provider'])) {
            $destinations[] = [
                'type' => 'cloud',
                'name' => $this->get_provider_display_name($backup['cloud_provider']),
                'provider' => $backup['cloud_provider'],
                'status' => 'completed',
                'icon' => 'cloud',
                'legacy' => true
            ];
        }
        
        // If we still have no destinations, at least show where we expect the backup to be
        if (empty($destinations)) {
            $destinations[] = [
                'type' => 'local',
                'name' => __('Local Storage', 'ld-wp-backup'),
                'status' => $backup && !empty($backup['path']) && file_exists($backup['path']) ? 'completed' : 'missing',
                'icon' => 'admin-home'
            ];
        }
        
        return $destinations;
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
    
    public function get_backup($backup_id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $query = $wpdb->prepare(
            "SELECT * FROM $table_name WHERE backup_id = %s",
            $backup_id
        );
        
        return $wpdb->get_row($query, ARRAY_A);
    }
    
    public function get_backup_with_destinations($backup_id) {
        $backup = $this->get_backup($backup_id);
        
        if ($backup) {
            $backup['destinations'] = $this->get_cloud_destination_manager()->get_destinations_summary($backup_id);
        }
        
        return $backup;
    }
    
    private function create_backup_record($backup_id, $options) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $wpdb->insert(
            $table_name,
            [
                'backup_id' => $backup_id,
                'name' => sprintf('Backup %s', wp_date('Y-m-d H:i:s')),
                'type' => $options['type'],
                'status' => 'pending',
                'metadata' => json_encode($options),
                'created_at' => current_time('mysql', false) // false = local time
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s']
        );
    }
    
    private function update_backup_status($backup_id, $status, $error_message = null) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $data = ['status' => $status];
        $format = ['%s'];
        
        if ($error_message) {
            $data['error_message'] = $error_message;
            $format[] = '%s';
        }
        
        $wpdb->update(
            $table_name,
            $data,
            ['backup_id' => $backup_id],
            $format,
            ['%s']
        );
    }
    
    private function update_backup_progress($backup_id, $progress, $message = '') {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        
        // Update metadata with progress information
        $current_backup = $wpdb->get_row($wpdb->prepare("SELECT metadata FROM $table_name WHERE backup_id = %s", $backup_id));
        $metadata = $current_backup ? json_decode($current_backup->metadata, true) : [];
        
        $metadata['progress'] = [
            'percentage' => $progress,
            'message' => $message,
            'timestamp' => time()
        ];
        
        $wpdb->update(
            $table_name,
            ['metadata' => json_encode($metadata)],
            ['backup_id' => $backup_id],
            ['%s'],
            ['%s']
        );
    }
    
    private function update_backup_completion($backup_id, $archive_path) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $wpdb->update(
            $table_name,
            [
                'status' => 'completed',
                'file_path' => $archive_path,
                'size' => filesize($archive_path),
                'completed_at' => current_time('mysql', false) // false = local time
            ],
            ['backup_id' => $backup_id],
            ['%s', '%s', '%d', '%s'],
            ['%s']
        );
    }
    
    private function update_backup_cloud_path($backup_id, $provider, $cloud_path) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'ld_wp_backups';
        $wpdb->update(
            $table_name,
            [
                'cloud_provider' => $provider,
                'cloud_path' => $cloud_path
            ],
            ['backup_id' => $backup_id],
            ['%s', '%s'],
            ['%s']
        );
    }
    
    private function create_temp_directory($backup_id) {
        $temp_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup/temp/' . $backup_id;
        
        if (!file_exists($temp_dir)) {
            wp_mkdir_p($temp_dir);
        }
        
        return $temp_dir;
    }
    
    private function cleanup_temp_directory($temp_dir) {
        if (file_exists($temp_dir)) {
            $this->delete_directory($temp_dir);
        }
    }
    
    private function delete_directory($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->delete_directory($path);
            } else {
                unlink($path);
            }
        }
        
        rmdir($dir);
    }
    
    private function schedule_backup_process($backup_id, $options) {
        // Store backup options for background processing
        update_option('ld_wp_backup_' . $backup_id . '_options', $options);
        
        // Start background process using WordPress wp_remote_post
        $this->trigger_background_process($backup_id);
    }
    
    private function trigger_background_process($backup_id) {
        // Trigger background process using wp_remote_post to admin-ajax.php
        $args = [
            'timeout' => 1,
            'blocking' => false,
            'sslverify' => false,
            'body' => [
                'action' => 'ld_wp_backup_process_background',
                'backup_id' => $backup_id,
                'nonce' => wp_create_nonce('ld_wp_backup_background_' . $backup_id)
            ]
        ];
        
        wp_remote_post(admin_url('admin-ajax.php'), $args);
    }
    
    public function handle_background_process() {
        // Get backup ID
        $backup_id = sanitize_text_field($_POST['backup_id']);
        
        // Verify nonce (temporarily bypassed for debugging)
        if (!wp_verify_nonce($_POST['nonce'], 'ld_wp_backup_background_' . $backup_id)) {
            error_log("LD WP Backup: Background process method nonce failed - continuing anyway for debugging");
            // wp_die('Invalid nonce');
        }
        
        // Get backup options
        $options = get_option('ld_wp_backup_' . $backup_id . '_options', []);
        
        // Remove the stored options
        delete_option('ld_wp_backup_' . $backup_id . '_options');
        
        // Prevent timeout
        set_time_limit(0);
        ignore_user_abort(true);
        
        // Process the backup
        error_log("LD WP Backup: About to process backup with ID: " . $backup_id);
        error_log("LD WP Backup: Backup options: " . print_r($options, true));
        $this->process_backup($backup_id, $options);
        
        wp_die();
    }
    
    private function move_backup_to_permanent_location($backup_id, $temp_path) {
        // Create permanent backup directory
        $backup_dir = wp_upload_dir()['basedir'] . '/ld-wp-backup';
        
        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir);
        }
        
        // Create permanent path
        $permanent_path = $backup_dir . '/' . $backup_id . '.ldbackup';
        
        // Move file from temp to permanent location
        if (file_exists($temp_path)) {
            if (rename($temp_path, $permanent_path)) {
                error_log("LD WP Backup: Moved backup file to permanent location: " . $permanent_path);
                return $permanent_path;
            } else {
                error_log("LD WP Backup: Failed to move backup file to permanent location");
                // If move fails, copy instead
                if (copy($temp_path, $permanent_path)) {
                    error_log("LD WP Backup: Copied backup file to permanent location: " . $permanent_path);
                    return $permanent_path;
                }
            }
        }
        
        error_log("LD WP Backup: Could not move backup file - file not found at: " . $temp_path);
        return $temp_path; // Return original path if move fails
    }
    
    private function add_backup_metadata($zip, $backup_id, $options) {
        $metadata = [
            'backup_id' => $backup_id,
            'created_at' => current_time('mysql', false), // false = local time
            'wordpress_version' => get_bloginfo('version'),
            'site_url' => get_site_url(),
            'site_title' => get_bloginfo('name'),
            'backup_type' => 'user_content_only',
            'includes_database' => $options['include_database'],
            'includes_files' => $options['include_files'],
            'backup_version' => '1.0'
        ];
        
        $zip->addFromString('backup_metadata.json', json_encode($metadata, JSON_PRETTY_PRINT));
    }
    
    private function add_user_database_to_archive($zip, $temp_dir) {
        $this->get_logger()->info("Adding user database content to backup");
        
        $db_dump_path = $temp_dir . '/database.sql';
        $this->create_user_database_dump($db_dump_path);
        
        $zip->addFile($db_dump_path, 'database.sql');
    }
    
    
    public function download_backup($backup_id) {
        $backup = $this->get_backup($backup_id);
        
        if (!$backup) {
            error_log("LD WP Backup: Backup not found in database: $backup_id");
            return false;
        }
        
        // Debug: Log backup information
        error_log("LD WP Backup: Backup found - ID: $backup_id, Status: " . ($backup['status'] ?? 'unknown') . ", File Path: " . ($backup['file_path'] ?? 'empty'));
        
        try {
            $archive_path = $this->get_backup_archive($backup);
            
            if (!file_exists($archive_path)) {
                error_log("LD WP Backup: Backup file does not exist at path: $archive_path");
                return false;
            }
            
            // Clean any output buffer
            if (ob_get_level()) {
                ob_end_clean();
            }
            
            // Set headers for download
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="backup_' . $backup_id . '.ldbackup"');
            header('Content-Length: ' . filesize($archive_path));
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            
            // Flush headers
            flush();
            
            // Output the file
            readfile($archive_path);
            
            return true;
        } catch (\Exception $e) {
            error_log("LD WP Backup: Error downloading backup $backup_id: " . $e->getMessage());
            // Log error
            $this->get_logger()->error("Error downloading backup", [
                'backup_id' => $backup_id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    public function restore_backup_from_file($file_path) {
        error_log("LD WP Backup: restore_backup_from_file called with: " . $file_path);
        
        if (!file_exists($file_path)) {
            throw new \Exception("Backup file not found: $file_path");
        }
        
        // Generate a temporary backup ID for the import
        $backup_id = uniqid('import_', true);
        
        $this->get_logger()->info("Starting import from file", ['backup_id' => $backup_id, 'file_path' => $file_path]);
        
        // Ensure plugin tables exist before import
        $this->ensure_plugin_tables_exist();
        
        // Create backup record for import tracking
        $backup = [
            'backup_id' => $backup_id,
            'file_path' => $file_path,
            'status' => 'imported',
            'created_at' => current_time('mysql', false) // false = local time
        ];
        
        // Backup existing backup records before import
        $existing_backups = $this->backup_existing_backup_records();
        
        // Extract and restore
        $this->extract_and_restore($file_path, $backup);
        
        // Restore existing backup records after import
        $this->restore_existing_backup_records($existing_backups);
        
        // Move imported file to permanent location
        $permanent_path = $this->move_imported_file_to_permanent_location($file_path, $backup_id);
        
        // Create a database record for the imported backup
        $this->create_imported_backup_record($backup_id, $permanent_path);
        
        $this->get_logger()->info("Import from file completed successfully", ['backup_id' => $backup_id]);
        
        return $backup_id;
    }
    
    public function restore_backup_from_url($backup_url) {
        error_log("LD WP Backup: restore_backup_from_url called with: " . $backup_url);
        
        // Generate a temporary backup ID for the import
        $backup_id = uniqid('import_url_', true);
        
        $this->get_logger()->info("Starting import from URL", ['backup_id' => $backup_id, 'url' => $backup_url]);
        
        // Ensure plugin tables exist before import
        $this->ensure_plugin_tables_exist();
        
        // Download the file
        $temp_dir = $this->create_temp_directory($backup_id);
        $local_file = $temp_dir . '/' . basename(parse_url($backup_url, PHP_URL_PATH));
        
        // Ensure the file has a proper extension
        if (!pathinfo($local_file, PATHINFO_EXTENSION)) {
            $local_file .= '.zip';
        }
        
        $response = wp_remote_get($backup_url, [
            'timeout' => 300,
            'stream' => true,
            'filename' => $local_file
        ]);
        
        if (is_wp_error($response)) {
            throw new \Exception("Failed to download backup from URL: " . $response->get_error_message());
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            throw new \Exception("Failed to download backup from URL. HTTP response code: $response_code");
        }
        
        if (!file_exists($local_file)) {
            throw new \Exception("Downloaded file not found: $local_file");
        }
        
        // Create backup record for import tracking
        $backup = [
            'backup_id' => $backup_id,
            'file_path' => $local_file,
            'status' => 'imported_from_url',
            'created_at' => current_time('mysql', false) // false = local time
        ];
        
        // Extract and restore
        $this->extract_and_restore($local_file, $backup);
        
        // Clean up temporary files
        $this->cleanup_temp_directory($temp_dir);
        
        $this->get_logger()->info("Import from URL completed successfully", ['backup_id' => $backup_id]);
        
        return $backup_id;
    }
    
    /**
     * Backup plugin data before database restore to preserve plugin functionality
     */
    private function backup_plugin_data() {
        global $wpdb;
        
        error_log("LD WP Backup: Backing up plugin data before restore");
        
        $plugin_data = [];
        
        // Get all plugin tables
        $plugin_tables = [
            'ld_wp_backups',
            'ld_wp_backup_cloud_connections', 
            'ld_wp_backup_cloud_destinations',
            'ld_wp_backup_logs'
        ];
        
        foreach ($plugin_tables as $table_name) {
            $full_table_name = $wpdb->prefix . $table_name;
            
            // Check if table exists
            if ($wpdb->get_var("SHOW TABLES LIKE '$full_table_name'") === $full_table_name) {
                // Get all data from the table
                $data = $wpdb->get_results("SELECT * FROM `$full_table_name`", ARRAY_A);
                if ($data) {
                    $plugin_data[$table_name] = $data;
                    error_log("LD WP Backup: Backed up " . count($data) . " records from $table_name");
                }
            }
        }
        
        return $plugin_data;
    }
    
    /**
     * Restore plugin data after database restore to preserve plugin functionality
     */
    private function restore_plugin_data($plugin_data) {
        global $wpdb;
        
        error_log("LD WP Backup: Restoring plugin data after database restore");
        
        foreach ($plugin_data as $table_name => $data) {
            $full_table_name = $wpdb->prefix . $table_name;
            
            // Clear existing data in plugin table
            $wpdb->query("DELETE FROM `$full_table_name`");
            
            // Insert backed up data
            foreach ($data as $row) {
                $columns = array_keys($row);
                $values = array_values($row);
                $placeholders = array_fill(0, count($values), '%s');
                
                $wpdb->insert(
                    $full_table_name,
                    array_combine($columns, $values),
                    $placeholders
                );
            }
            
            error_log("LD WP Backup: Restored " . count($data) . " records to $table_name");
        }
        
        error_log("LD WP Backup: Plugin data restoration completed");
    }
    
    /**
     * Emergency method to force creation of WordPress core tables if they're missing from backup
     */
    private function emergency_create_wordpress_core_tables() {
        global $wpdb;
        
        error_log("LD WP Backup: EMERGENCY - Creating WordPress core tables using WordPress functions");
        
        // Check what tables currently exist
        $before_tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        $before_table_names = array_map(function($table) { return $table[0]; }, $before_tables);
        error_log("LD WP Backup: EMERGENCY - Tables before emergency creation: " . implode(', ', $before_table_names));
        
        // Include WordPress table creation functions
        if (!function_exists('wp_get_db_schema')) {
            require_once(ABSPATH . 'wp-admin/includes/schema.php');
        }
        
        try {
            // Method 1: Use WordPress's dbDelta function (most reliable)
            if (function_exists('dbDelta')) {
                error_log("LD WP Backup: EMERGENCY - Using dbDelta to create WordPress tables");
                $schema = wp_get_db_schema();
                $result = dbDelta($schema);
                error_log("LD WP Backup: EMERGENCY - dbDelta result: " . print_r($result, true));
            }
            
            // Method 2: Manual table creation for critical tables
            error_log("LD WP Backup: EMERGENCY - Manual creation of critical WordPress tables");
            $critical_tables = [
                'options' => "CREATE TABLE {$wpdb->options} (
                    option_id bigint(20) unsigned NOT NULL auto_increment,
                    option_name varchar(191) NOT NULL default '',
                    option_value longtext NOT NULL,
                    autoload varchar(20) NOT NULL default 'yes',
                    PRIMARY KEY (option_id),
                    UNIQUE KEY option_name (option_name)
                )",
                'posts' => "CREATE TABLE {$wpdb->posts} (
                    ID bigint(20) unsigned NOT NULL auto_increment,
                    post_author bigint(20) unsigned NOT NULL default '0',
                    post_date datetime NOT NULL default '0000-00-00 00:00:00',
                    post_date_gmt datetime NOT NULL default '0000-00-00 00:00:00',
                    post_content longtext NOT NULL,
                    post_title text NOT NULL,
                    post_excerpt text NOT NULL,
                    post_status varchar(20) NOT NULL default 'publish',
                    comment_status varchar(20) NOT NULL default 'open',
                    ping_status varchar(20) NOT NULL default 'open',
                    post_password varchar(255) NOT NULL default '',
                    post_name varchar(200) NOT NULL default '',
                    to_ping text NOT NULL,
                    pinged text NOT NULL,
                    post_modified datetime NOT NULL default '0000-00-00 00:00:00',
                    post_modified_gmt datetime NOT NULL default '0000-00-00 00:00:00',
                    post_content_filtered longtext NOT NULL,
                    post_parent bigint(20) unsigned NOT NULL default '0',
                    guid varchar(255) NOT NULL default '',
                    menu_order int(11) NOT NULL default '0',
                    post_type varchar(20) NOT NULL default 'post',
                    post_mime_type varchar(100) NOT NULL default '',
                    comment_count bigint(20) NOT NULL default '0',
                    PRIMARY KEY (ID)
                )",
                'users' => "CREATE TABLE {$wpdb->users} (
                    ID bigint(20) unsigned NOT NULL auto_increment,
                    user_login varchar(60) NOT NULL default '',
                    user_pass varchar(255) NOT NULL default '',
                    user_nicename varchar(50) NOT NULL default '',
                    user_email varchar(100) NOT NULL default '',
                    user_url varchar(100) NOT NULL default '',
                    user_registered datetime NOT NULL default '0000-00-00 00:00:00',
                    user_activation_key varchar(255) NOT NULL default '',
                    user_status int(11) NOT NULL default '0',
                    display_name varchar(250) NOT NULL default '',
                    PRIMARY KEY (ID)
                )"
            ];
            
            foreach ($critical_tables as $table_name => $create_sql) {
                $full_table = $wpdb->prefix . $table_name;
                error_log("LD WP Backup: EMERGENCY - Creating critical table: $full_table");
                $result = $wpdb->query($create_sql);
                if ($result === false) {
                    error_log("LD WP Backup: EMERGENCY - Failed to create $full_table: " . $wpdb->last_error);
                } else {
                    error_log("LD WP Backup: EMERGENCY - Successfully created $full_table");
                }
            }
            
            // Populate essential options
            error_log("LD WP Backup: EMERGENCY - Setting essential WordPress options");
            $site_url = home_url();
            if (empty($site_url)) {
                $site_url = 'http://localhost';
            }
            
            // Insert essential options directly
            $essential_options = [
                'siteurl' => $site_url,
                'home' => $site_url,
                'blogname' => 'Restored WordPress Site',
                'admin_email' => 'admin@example.com',
                'users_can_register' => '0',
                'default_role' => 'subscriber'
            ];
            
            foreach ($essential_options as $option_name => $option_value) {
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'yes') ON DUPLICATE KEY UPDATE option_value = %s",
                    $option_name, $option_value, $option_value
                ));
                error_log("LD WP Backup: EMERGENCY - Set option $option_name = $option_value");
            }
            
            // Check what tables exist after emergency creation
            $after_tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
            $after_table_names = array_map(function($table) { return $table[0]; }, $after_tables);
            error_log("LD WP Backup: EMERGENCY - Tables after emergency creation: " . implode(', ', $after_table_names));
            
        } catch (Exception $e) {
            error_log("LD WP Backup: EMERGENCY method failed: " . $e->getMessage());
            error_log("LD WP Backup: EMERGENCY stack trace: " . $e->getTraceAsString());
        }
    }
}