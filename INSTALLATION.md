# Installation Guide for LD WP Backup

## Quick Installation

### Method 1: Direct Upload (Recommended)

1. **Copy the plugin folder** to your WordPress plugins directory:
   ```bash
   cp -r /Users/pavlealeksic/Gits/ld-wp-backup /path/to/your/wordpress/wp-content/plugins/
   ```

2. **Activate the plugin** through WordPress admin:
   - Go to **Plugins > Installed Plugins**
   - Find "LD WP Backup" and click **Activate**

3. **Access the plugin**:
   - Go to **LD WP Backup** in your WordPress admin menu

### Method 2: WP-CLI Installation

```bash
# Copy plugin to WordPress
cp -r /Users/pavlealeksic/Gits/ld-wp-backup /path/to/wordpress/wp-content/plugins/

# Activate via WP-CLI
wp plugin activate ld-wp-backup
```

## System Requirements

- **WordPress**: 5.0 or higher
- **PHP**: 7.4 or higher
- **MySQL**: 5.6 or higher
- **Extensions**: cURL, JSON, ZIP, OpenSSL
- **Memory**: 256MB recommended (128MB minimum)

## Quick Setup

### 1. Basic Configuration

After activation, go to **LD WP Backup > Settings**:

- ✅ **Include Database**: Check to backup database
- ✅ **Include Files**: Check to backup WordPress files
- ✅ **Include Uploads**: Check to backup media files
- ✅ **Include Themes**: Check to backup themes
- ✅ **Include Plugins**: Check to backup plugins

### 2. Cloud Storage Setup (Optional)

Go to **LD WP Backup > Cloud Storage**:

#### For Amazon S3:
```
Access Key: YOUR_ACCESS_KEY
Secret Key: YOUR_SECRET_KEY
Bucket Name: your-backup-bucket
Region: us-east-1
```

#### For Google Drive:
```
Client ID: YOUR_CLIENT_ID
Client Secret: YOUR_CLIENT_SECRET
Refresh Token: YOUR_REFRESH_TOKEN
```

#### For Dropbox:
```
Access Token: YOUR_ACCESS_TOKEN
Path: /backups (optional)
```

### 3. Automated Backups

Go to **LD WP Backup > Schedule**:

- ✅ **Enable scheduled backups**
- **Frequency**: Daily (recommended)
- **Time**: 02:00 (off-peak hours)
- **Retention**: 30 days

## First Backup

### Via Admin Interface

1. Go to **LD WP Backup > Backups**
2. Click **"Create Backup"**
3. Monitor the progress bar
4. Download or restore when complete

### Via WP-CLI

```bash
# Create a full backup
wp backup create

# Create with cloud upload
wp backup create --cloud

# Create with encryption
wp backup create --encrypt

# List all backups
wp backup list

# View backup details
wp backup show backup_12345
```

## Troubleshooting

### Common Issues

#### 1. Plugin Won't Activate
**Error**: Serialization of 'Closure' is not allowed

**Solution**: This has been fixed in the latest version. Make sure you're using the updated files.

#### 2. Memory Issues
**Error**: Fatal error: Allowed memory size exhausted

**Solutions**:
```php
// In wp-config.php
ini_set('memory_limit', '512M');
define('WP_MEMORY_LIMIT', '512M');
```

#### 3. Database Tables Not Created
**Check**: Are the tables created?
```sql
SHOW TABLES LIKE 'wp_ld_wp_backups';
SHOW TABLES LIKE 'wp_ld_wp_backup_logs';
```

**Fix**: Deactivate and reactivate the plugin.

#### 4. Admin Page Not Loading
**Check**: Are you getting a white screen?

**Solutions**:
- Check error logs in `/wp-content/debug.log`
- Increase memory limit
- Check file permissions

### System Checks

Run these checks to ensure your system is ready:

```bash
# Check PHP version
php -v

# Check required extensions
php -m | grep -E "(curl|json|zip|openssl)"

# Check WordPress version
wp core version

# Check memory limit
php -i | grep memory_limit
```

## Advanced Configuration

### Performance Settings

Go to **LD WP Backup > Settings > Advanced**:

- **Max Execution Time**: 300 seconds
- **Memory Limit**: 512M
- **Chunk Size**: 10MB (for large files)

### Security Settings

- ✅ **Encrypt backups**: Enable for sensitive data
- ✅ **Exclude logs**: Reduce backup size
- ✅ **Exclude cache**: Reduce backup size

### Notifications

- ✅ **Email notifications**: Get backup status updates
- **Email**: admin@yoursite.com

## File Structure

After installation, your plugin structure should look like:

```
wp-content/plugins/ld-wp-backup/
├── ld-wp-backup.php          # Main plugin file
├── includes/                 # Core functionality
│   ├── core/                 # Plugin core
│   ├── backup/               # Backup engine
│   ├── storage/              # Cloud storage
│   ├── admin/                # Admin interface
│   ├── scheduler/            # Automated backups
│   ├── cli/                  # WP-CLI commands
│   └── utils/                # Utilities
├── assets/                   # CSS/JS files
├── README.md                 # Documentation
└── TROUBLESHOOTING.md        # Help guide
```

## Security Considerations

### File Permissions
```bash
# Set proper permissions
chmod 755 wp-content/plugins/ld-wp-backup/
chmod 644 wp-content/plugins/ld-wp-backup/ld-wp-backup.php
```

### Backup Directory
The plugin creates a secure backup directory:
```
wp-content/uploads/ld-wp-backup/
├── .htaccess                 # Blocks direct access
├── index.php                 # Prevents directory listing
└── temp/                     # Temporary files
```

### Database Security
- All SQL queries use prepared statements
- Database credentials are never logged
- Backup files are encrypted (optional)

## Update Instructions

When a new version is available:

1. **Backup your current installation**
2. **Deactivate the plugin**
3. **Replace the plugin files**
4. **Reactivate the plugin**

## Uninstallation

### Clean Removal

1. **Export your backups** (if needed)
2. **Deactivate the plugin**
3. **Delete the plugin** from WordPress admin

This will:
- Remove all database tables
- Delete all backup files
- Clean up all settings
- Remove scheduled tasks

### Manual Cleanup

If needed, you can manually remove:

```sql
-- Database tables
DROP TABLE IF EXISTS wp_ld_wp_backups;
DROP TABLE IF EXISTS wp_ld_wp_backup_logs;

-- Options
DELETE FROM wp_options WHERE option_name LIKE 'ld_wp_backup_%';
```

```bash
# Files
rm -rf wp-content/plugins/ld-wp-backup/
rm -rf wp-content/uploads/ld-wp-backup/
```

## Getting Help

### Documentation
- Main documentation: `README.md`
- Troubleshooting: `TROUBLESHOOTING.md`
- Installation: `INSTALLATION.md` (this file)

### Support Resources
- Check the plugin logs: **LD WP Backup > Logs**
- Enable WordPress debug: `WP_DEBUG = true`
- Use WP-CLI for testing: `wp backup test-cloud`

### System Information
When reporting issues, include:
- WordPress version
- PHP version
- Plugin version
- Error messages
- System specs

## Success Checklist

After installation, verify:

- ✅ Plugin activates without errors
- ✅ Admin pages load correctly
- ✅ Database tables are created
- ✅ Test backup completes successfully
- ✅ Cloud storage connects (if configured)
- ✅ Scheduled backups work (if enabled)
- ✅ WP-CLI commands work (if using CLI)

**You're all set!** Your WordPress site is now protected with professional-grade backup functionality.