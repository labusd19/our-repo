# LD WP Backup - Professional WordPress Backup Plugin

A modern, feature-rich WordPress backup plugin with cloud storage integrations, automated scheduling, and unlimited backup sizes.

## Features

### 🚀 Core Features
- **Full & Incremental Backups** - Complete site backups or files/database only
- **Unlimited Size** - No upload limits, handles large sites efficiently
- **Modern Interface** - Clean, responsive admin dashboard
- **Real-time Progress** - Live backup progress monitoring
- **Automated Scheduling** - Hourly, daily, weekly, or monthly backups
- **Military-grade Encryption** - AES-256 encryption for all backups

### ☁️ Cloud Storage Integrations
- **Amazon S3** - Industry-standard cloud storage
- **Google Drive** - Popular cloud storage service
- **Dropbox** - Easy file synchronization
- **Microsoft OneDrive** - Microsoft's cloud solution
- **Backblaze B2** - Cost-effective cloud storage
- **DigitalOcean Spaces** - Developer-friendly object storage
- **Google Cloud Storage** - Enterprise-grade storage
- **FTP/SFTP** - Traditional file transfer protocols
- **Box** - Enterprise cloud storage
- **MEGA** - Secure cloud storage
- **pCloud** - Lifetime cloud storage
- **WebDAV** - Open standard for web-based storage

### 🛠️ Advanced Features
- **WP-CLI Support** - Command-line interface for automation
- **Backup Restoration** - One-click restore functionality
- **Backup Import/Export** - Import backups from URLs or files
- **Retention Policies** - Automatic cleanup of old backups
- **Email Notifications** - Get notified of backup status
- **Detailed Logging** - Comprehensive backup logs
- **Multi-site Support** - Works with WordPress multisite
- **Exclusion Rules** - Exclude cache, logs, and temporary files

## Installation

1. Download the plugin files
2. Upload to your WordPress `/wp-content/plugins/` directory
3. Activate the plugin through the WordPress admin panel
4. Go to **LD WP Backup** in your admin menu to configure

## Requirements

- WordPress 5.0 or higher
- PHP 7.4 or higher
- MySQL 5.6 or higher
- OpenSSL extension (for encryption)
- cURL extension (for cloud storage)

## Configuration

### Basic Setup

1. **Navigate to Settings**
   - Go to `LD WP Backup > Settings`
   - Configure backup content (database, files, uploads, etc.)
   - Set compression and encryption preferences

2. **Cloud Storage Setup**
   - Go to `LD WP Backup > Cloud Storage`
   - Choose your preferred cloud provider
   - Enter your API credentials
   - Test the connection

3. **Schedule Backups**
   - Go to `LD WP Backup > Schedule`
   - Enable automated backups
   - Set frequency and time
   - Configure retention policy

### Cloud Storage Configuration

#### Amazon S3
```
Access Key: YOUR_ACCESS_KEY
Secret Key: YOUR_SECRET_KEY
Bucket Name: your-backup-bucket
Region: us-east-1
Path: backups/ (optional)
```

#### Google Drive
```
Client ID: YOUR_CLIENT_ID
Client Secret: YOUR_CLIENT_SECRET
Refresh Token: YOUR_REFRESH_TOKEN
Folder ID: YOUR_FOLDER_ID (optional)
```

#### Dropbox
```
Access Token: YOUR_ACCESS_TOKEN
Path: /backups (optional)
```

## Usage

### Creating Backups

#### Via Admin Interface
1. Go to `LD WP Backup > Backups`
2. Click **Create Backup**
3. Monitor progress in real-time
4. View completed backups in the table

#### Via WP-CLI
```bash
# Create a full backup
wp backup create

# Create database-only backup
wp backup create --type=database

# Create backup with cloud upload
wp backup create --cloud

# Create encrypted backup
wp backup create --encrypt

# Create backup with custom name
wp backup create --name="Before plugin update"
```

### Managing Backups

#### List Backups
```bash
wp backup list
wp backup list --format=json
wp backup list --limit=10
```

#### Backup Details
```bash
wp backup show backup_12345
```

#### Restore Backup
```bash
wp backup restore backup_12345
wp backup restore backup_12345 --yes
```

#### Delete Backup
```bash
wp backup delete backup_12345
wp backup delete backup_12345 --yes
```

### Monitoring and Maintenance

#### View Logs
```bash
wp backup logs
wp backup logs --backup-id=backup_12345
wp backup logs --level=error
```

#### Test Cloud Connection
```bash
wp backup test-cloud
wp backup test-cloud --provider=s3
```

#### Cleanup Old Backups
```bash
wp backup cleanup
wp backup cleanup --days=7 --yes
```

## File Structure

```
ld-wp-backup/
├── ld-wp-backup.php          # Main plugin file
├── includes/
│   ├── autoloader.php        # Class autoloader
│   ├── core/                 # Core plugin classes
│   │   ├── plugin.php        # Main plugin class
│   │   ├── activator.php     # Activation handler
│   │   ├── deactivator.php   # Deactivation handler
│   │   └── uninstaller.php   # Uninstall handler
│   ├── backup/               # Backup functionality
│   │   └── backupmanager.php # Backup manager class
│   ├── storage/              # Cloud storage providers
│   │   ├── storagefactory.php
│   │   ├── storageinterface.php
│   │   └── providers/        # Individual storage providers
│   ├── admin/                # Admin interface
│   │   ├── adminpage.php     # Admin page handler
│   │   └── settings.php      # Settings management
│   ├── scheduler/            # Backup scheduling
│   │   └── cronscheduler.php # Cron-based scheduler
│   ├── cli/                  # WP-CLI commands
│   │   └── wpclicommands.php # CLI command definitions
│   ├── utils/                # Utility classes
│   │   ├── logger.php        # Logging utility
│   │   └── encryption.php    # Encryption utility
│   └── api/                  # REST API endpoints
│       └── restapi.php       # REST API handler
├── assets/                   # Frontend assets
│   ├── css/
│   │   └── admin.css         # Admin styles
│   ├── js/
│   │   └── admin.js          # Admin JavaScript
│   └── images/               # Plugin images
└── languages/                # Translation files
```

## Hooks and Filters

### Action Hooks
```php
// Before backup starts
do_action('ld_wp_backup_before_backup', $backup_id, $options);

// After backup completes
do_action('ld_wp_backup_after_backup', $backup_id, $result);

// Before restore starts
do_action('ld_wp_backup_before_restore', $backup_id);

// After restore completes
do_action('ld_wp_backup_after_restore', $backup_id, $result);
```

### Filter Hooks
```php
// Modify backup options
$options = apply_filters('ld_wp_backup_options', $options);

// Modify exclude patterns
$patterns = apply_filters('ld_wp_backup_exclude_patterns', $patterns);

// Modify cloud storage config
$config = apply_filters('ld_wp_backup_cloud_config', $config, $provider);
```

## Database Schema

### Backups Table
```sql
CREATE TABLE wp_ld_wp_backups (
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
    UNIQUE KEY backup_id (backup_id)
);
```

### Logs Table
```sql
CREATE TABLE wp_ld_wp_backup_logs (
    id bigint(20) NOT NULL AUTO_INCREMENT,
    backup_id varchar(255) NOT NULL,
    level varchar(20) NOT NULL DEFAULT 'info',
    message text NOT NULL,
    context longtext DEFAULT NULL,
    created_at datetime DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY backup_id (backup_id)
);
```

## Security

### Encryption
- All backups can be encrypted using AES-256-CBC
- Unique encryption keys generated per site
- PBKDF2 key derivation for enhanced security

### Access Control
- Admin-only access to backup functionality
- Nonce verification for all AJAX requests
- Capability checks for all operations

### File Protection
- Backup directory protected with .htaccess
- Direct file access prevention
- Secure file naming conventions

## Performance Optimization

### Memory Management
- Configurable memory limits
- Chunked file processing
- Efficient database operations

### Large File Handling
- Streaming file uploads
- Resumable transfers for large files
- Chunked backup creation

### Background Processing
- Non-blocking backup creation
- Progress tracking system
- Timeout handling

## Troubleshooting

### Common Issues

#### 1. Backup Fails with Memory Error
```php
// Increase memory limit in settings
ini_set('memory_limit', '512M');

// Or configure in plugin settings
```

#### 2. Cloud Upload Fails
- Check API credentials
- Verify network connectivity
- Test connection using WP-CLI

#### 3. Restore Process Hangs
- Check file permissions
- Verify database connectivity
- Monitor error logs

#### 4. Scheduled Backups Not Running
- Check WordPress cron status
- Verify plugin settings
- Test manual backup first

### Debug Mode
Enable debug logging:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests if applicable
5. Submit a pull request

## License

This plugin is licensed under the GPL v2 or later.

## Support

For support and documentation, please visit:
- Plugin documentation: [Coming Soon]
- Support forum: [Coming Soon]
- GitHub issues: [Repository URL]

## Changelog

### Version 1.0.0
- Initial release
- Core backup functionality
- Cloud storage integrations
- Automated scheduling
- WP-CLI support
- Modern admin interface
- Encryption support