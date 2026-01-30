# Troubleshooting Guide

## Memory Issues

### Fatal Error: Memory Exhausted

If you encounter a memory exhausted error during plugin activation, try these solutions:

#### 1. Use the Minimal Version
For testing purposes, use the minimal version of the plugin:

```php
// Activate ld-wp-backup-minimal.php instead of ld-wp-backup.php
```

#### 2. Increase PHP Memory Limit

**In wp-config.php:**
```php
ini_set('memory_limit', '512M');
define('WP_MEMORY_LIMIT', '512M');
```

**In .htaccess:**
```apache
php_value memory_limit 512M
```

**In php.ini:**
```ini
memory_limit = 512M
```

#### 3. Install Dependencies Separately

The plugin requires external libraries for cloud storage providers. Install them using Composer:

```bash
cd /path/to/plugin
composer install --no-dev --optimize-autoloader
```

#### 4. Disable Cloud Storage Temporarily

If you don't need cloud storage immediately, you can disable it by commenting out the cloud storage initialization in the plugin files.

#### 5. Enable Lazy Loading

The plugin uses lazy loading to reduce memory usage. Make sure you're using the latest version with optimizations.

## Installation Issues

### 1. Plugin Won't Activate

**Check PHP Version:**
```bash
php -v
```
Minimum required: PHP 7.4

**Check Required Extensions:**
```bash
php -m | grep -E "(curl|json|zip|openssl)"
```

### 2. Database Tables Not Created

If the plugin activates but doesn't create database tables:

1. Check database permissions
2. Manually run the activation hook:
```php
do_action('activate_' . plugin_basename(__FILE__));
```

### 3. Admin Pages Not Loading

Clear WordPress cache and check for conflicting plugins:

```bash
wp cache flush
wp plugin deactivate --all
wp plugin activate ld-wp-backup
```

## Performance Issues

### 1. Slow Backup Creation

**Increase Execution Time:**
```php
ini_set('max_execution_time', 600); // 10 minutes
```

**Optimize Database:**
```sql
OPTIMIZE TABLE wp_posts, wp_postmeta, wp_options;
```

**Exclude Large Directories:**
- Add cache directories to exclusions
- Skip unnecessary uploads
- Exclude log files

### 2. Memory Usage During Backup

**Use Chunked Processing:**
```php
// Configured in plugin settings
$chunk_size = 1024 * 1024 * 10; // 10MB chunks
```

**Monitor Memory Usage:**
```php
echo "Memory usage: " . memory_get_usage(true) . " bytes\n";
echo "Peak memory: " . memory_get_peak_usage(true) . " bytes\n";
```

## Cloud Storage Issues

### 1. Connection Failures

**Test Connection:**
```bash
wp backup test-cloud --provider=s3
```

**Check Credentials:**
- Verify API keys are correct
- Check permissions and bucket access
- Ensure regions match

### 2. Upload Failures

**For Large Files:**
- Enable chunked uploads
- Increase timeout values
- Check network connectivity

**For S3:**
```php
// Increase timeout in AWS config
'http' => [
    'timeout' => 300,
    'connect_timeout' => 60,
]
```

## Debug Mode

### Enable Debug Logging

**In wp-config.php:**
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

**View Plugin Logs:**
```bash
wp backup logs --level=error
```

### Check System Resources

**Memory Usage:**
```bash
free -h
```

**Disk Space:**
```bash
df -h
```

**PHP Configuration:**
```bash
php -i | grep -E "(memory_limit|max_execution_time|upload_max_filesize)"
```

## Common Solutions

### 1. Reset Plugin Settings

```php
// Reset to default settings
$plugin = \LdWpBackup\Core\Plugin::getInstance();
$plugin->get_settings()->reset_to_defaults();
```

### 2. Clear Plugin Cache

```bash
wp cache flush
rm -rf wp-content/uploads/ld-wp-backup/temp/*
```

### 3. Repair Database Tables

```sql
REPAIR TABLE wp_ld_wp_backups;
REPAIR TABLE wp_ld_wp_backup_logs;
```

### 4. Manual Cleanup

```bash
# Remove old backups
wp backup cleanup --days=7 --yes

# Clear logs
wp backup logs --backup-id=all --clear
```

## Getting Help

### System Information

When reporting issues, include:

1. **PHP Version:** `php -v`
2. **WordPress Version:** `wp core version`
3. **Plugin Version:** Check plugin header
4. **Memory Limit:** `php -i | grep memory_limit`
5. **Error Logs:** Check wp-content/debug.log

### Log Files

Important log locations:
- WordPress: `wp-content/debug.log`
- Plugin: `wp-content/uploads/ld-wp-backup/logs/`
- System: `/var/log/php_errors.log`

### Performance Monitoring

```bash
# Monitor during backup
wp backup create --name="test" &
top -p $!
```

## Optimization Tips

### 1. Server Configuration

**Recommended PHP Settings:**
```ini
memory_limit = 512M
max_execution_time = 300
upload_max_filesize = 100M
post_max_size = 100M
max_input_time = 300
```

### 2. Database Optimization

```sql
-- Optimize tables
OPTIMIZE TABLE wp_posts, wp_postmeta, wp_options;

-- Check table sizes
SELECT 
    table_name,
    round(((data_length + index_length) / 1024 / 1024), 2) as "Size (MB)"
FROM information_schema.tables 
WHERE table_schema = DATABASE()
ORDER BY (data_length + index_length) DESC;
```

### 3. File System

```bash
# Check for large files
find wp-content/uploads -type f -size +100M -ls

# Clean up temporary files
find wp-content/uploads/ld-wp-backup/temp -mtime +1 -delete
```

This troubleshooting guide should help resolve the memory issues and other common problems with the plugin.