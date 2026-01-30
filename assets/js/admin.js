/**
 * LD WP Backup Admin JavaScript
 */

(function($) {
    'use strict';

    const LdWpBackup = {
        currentBackupId: null,
        progressInterval: null,
        
        init: function() {
            this.bindEvents();
            this.initTabs();
            this.initProviders();
            this.initFileUpload();
            this.initCloudStorage();
        },
        
        bindEvents: function() {
            // Backup actions
            $('#ld-wp-backup-start').on('click', this.startBackup.bind(this));
            $('#ld-wp-backup-import').on('click', this.showImportModal.bind(this));
            
            // Backup table actions
            $(document).on('click', '.backup-action-restore', this.restoreBackup.bind(this));
            $(document).on('click', '.backup-action-download', this.downloadBackup.bind(this));
            $(document).on('click', '.backup-action-delete', this.deleteBackup.bind(this));
            $(document).on('click', '.backup-action-cancel', this.cancelBackup.bind(this));
            
            // Cloud storage
            $(document).on('change', '#cloud_storage_enabled', this.toggleCloudStorage.bind(this));
            $(document).on('click', '.provider-card', this.selectProvider.bind(this));
            $(document).on('click', '.test-connection', this.testConnection.bind(this));
            $(document).on('submit', '.provider-config-form', this.saveProviderConfig.bind(this));
            
            // Import modal
            $('.modal-close, .modal-cancel').on('click', this.hideImportModal.bind(this));
            $('input[name="import-method"]').on('change', this.toggleImportMethod.bind(this));
            $('#import-backup-btn').on('click', this.importBackup.bind(this));
            
            // Settings tabs
            $('.nav-tab').on('click', this.switchTab.bind(this));
            
            // Form validation
            $('form').on('submit', this.validateForm.bind(this));
        },
        
        initTabs: function() {
            // Initialize the first tab as active
            $('.nav-tab:first').addClass('nav-tab-active');
            $('.tab-content:first').addClass('active');
        },
        
        initProviders: function() {
            // Show config for active provider
            const activeProvider = $('.provider-card.active').data('provider');
            if (activeProvider) {
                $(`.provider-config-section[data-provider="${activeProvider}"]`).addClass('active');
            }
        },
        
        initCloudStorage: function() {
            // Initialize cloud storage visibility based on checkbox state
            const checkbox = $('#cloud_storage_enabled');
            const providersSection = $('#cloud-providers-section');
            
            if (checkbox.length && providersSection.length) {
                if (checkbox.is(':checked')) {
                    providersSection.show();
                } else {
                    providersSection.hide();
                }
            }
        },
        
        initFileUpload: function() {
            // Handle file upload drag and drop
            const uploadArea = $('.file-upload-area');
            
            uploadArea.on('dragover dragenter', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).addClass('dragover');
            });
            
            uploadArea.on('dragleave dragend drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('dragover');
            });
            
            uploadArea.on('drop', function(e) {
                const files = e.originalEvent.dataTransfer.files;
                if (files.length > 0) {
                    $('#backup-file')[0].files = files;
                    $(this).find('p').text(files[0].name);
                }
            });
            
            $('#backup-file').on('change', function() {
                const fileName = $(this)[0].files[0]?.name || 'Click to select a backup file or drag and drop';
                $('.file-upload-text p').text(fileName);
            });
            
            // Handle "Browse All Files" button for cases where .ldbackup files aren't visible
            $(document).on('click', '#backup-file-all', function() {
                // Create a new file input without accept restrictions
                const input = document.createElement('input');
                input.type = 'file';
                input.style.display = 'none';
                
                input.onchange = function(e) {
                    const file = e.target.files[0];
                    if (file) {
                        // Transfer the selected file to the main input
                        const mainInput = document.getElementById('backup-file');
                        const dataTransfer = new DataTransfer();
                        dataTransfer.items.add(file);
                        mainInput.files = dataTransfer.files;
                        
                        // Update the display
                        $('.file-upload-text p').text(file.name);
                        
                        // Trigger change event on main input
                        $(mainInput).trigger('change');
                    }
                    // Clean up
                    document.body.removeChild(input);
                };
                
                document.body.appendChild(input);
                input.click();
            });
        },
        
        startBackup: function(e) {
            e.preventDefault();
            
            const button = $(e.currentTarget);
            const originalText = button.html();
            
            // Debug logging
            console.log('LD WP Backup: Starting backup...');
            console.log('LD WP Backup: AJAX URL:', ldWpBackup.ajax_url);
            console.log('LD WP Backup: Nonce:', ldWpBackup.nonce);
            
            // Disable button and show loading
            button.prop('disabled', true).html('<span class="dashicons dashicons-update-alt"></span> Creating Backup...');
            
            // Show progress bar
            $('#ld-wp-backup-progress').removeClass('hidden');
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_start',
                    nonce: ldWpBackup.nonce
                },
                success: (response) => {
                    console.log('LD WP Backup: Start backup response:', response);
                    if (response.success) {
                        this.currentBackupId = response.data.backup_id;
                        console.log('LD WP Backup: Backup ID assigned:', this.currentBackupId);
                        this.showNotification(response.data.message, 'success');
                        this.startProgressMonitoring();
                    } else {
                        console.log('LD WP Backup: Backup failed to start:', response.data);
                        this.showNotification(response.data || 'Backup failed to start', 'error');
                        this.resetBackupButton(button, originalText);
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error starting backup: ' + error, 'error');
                    this.resetBackupButton(button, originalText);
                }
            });
        },
        
        startProgressMonitoring: function() {
            this.progressInterval = setInterval(() => {
                this.checkBackupProgress();
            }, 2000); // Check every 2 seconds
        },
        
        checkBackupProgress: function() {
            if (!this.currentBackupId) {
                return;
            }
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_status',
                    nonce: ldWpBackup.nonce,
                    backup_id: this.currentBackupId
                },
                success: (response) => {
                    console.log('LD WP Backup: Status check response:', response);
                    if (response.success) {
                        const status = response.data;
                        console.log('LD WP Backup: Current status:', status);
                        this.updateProgress(status);
                        
                        if (status.status === 'completed' || status.status === 'failed' || status.status === 'cancelled') {
                            this.stopProgressMonitoring();
                            this.resetBackupButton();
                            
                            if (status.status === 'completed') {
                                this.showNotification(ldWpBackup.strings.backup_completed, 'success');
                                setTimeout(() => {
                                    location.reload();
                                }, 2000);
                            } else if (status.status === 'failed') {
                                this.showNotification(ldWpBackup.strings.backup_failed, 'error');
                            }
                        }
                    } else {
                        console.log('LD WP Backup: Status check failed:', response.data);
                    }
                },
                error: (xhr, status, error) => {
                    console.log('LD WP Backup: Status check error:', error);
                }
            });
        },
        
        updateProgress: function(status) {
            const progressFill = $('.progress-fill');
            const progressStatus = $('#progress-status');
            const progressPercentage = $('#progress-percentage');
            
            let progress = 0;
            let statusText = '';
            
            switch (status.status) {
                case 'pending':
                    progress = 10;
                    statusText = 'Preparing backup...';
                    break;
                case 'in_progress':
                    progress = Math.min(50 + (status.progress || 0), 90);
                    statusText = 'Creating backup...';
                    break;
                case 'completed':
                    progress = 100;
                    statusText = 'Backup completed!';
                    break;
                case 'failed':
                    progress = 0;
                    statusText = 'Backup failed';
                    break;
                default:
                    progress = 0;
                    statusText = 'Unknown status';
            }
            
            progressFill.css('width', progress + '%');
            progressStatus.text(statusText);
            progressPercentage.text(progress + '%');
        },
        
        stopProgressMonitoring: function() {
            if (this.progressInterval) {
                clearInterval(this.progressInterval);
                this.progressInterval = null;
            }
            this.currentBackupId = null;
        },
        
        resetBackupButton: function(button = null, originalText = null) {
            if (!button) {
                button = $('#ld-wp-backup-start');
            }
            
            if (!originalText) {
                originalText = '<span class="dashicons dashicons-backup"></span> Create Backup';
            }
            
            button.prop('disabled', false).html(originalText);
            $('#ld-wp-backup-progress').addClass('hidden');
        },
        
        restoreBackup: function(e) {
            e.preventDefault();
            
            if (!confirm(ldWpBackup.strings.confirm_restore)) {
                return;
            }
            
            const button = $(e.currentTarget);
            const backupId = button.data('backup-id');
            const originalText = button.html();
            
            button.prop('disabled', true).html('<span class="dashicons dashicons-update-alt"></span> Restoring...');
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_restore',
                    nonce: ldWpBackup.nonce,
                    backup_id: backupId
                },
                timeout: 120000, // 2 minute timeout
                success: (response) => {
                    if (response.success) {
                        this.showNotification(response.data.message || 'Backup restored successfully!', 'success');
                        // Auto-reload to show restored content
                        setTimeout(() => {
                            this.showNotification('Reloading page to show restored content...', 'info');
                            setTimeout(() => {
                                window.location.reload();
                            }, 1000);
                        }, 2000);
                    } else {
                        this.showNotification(response.data.message || 'Failed to restore backup', 'error');
                    }
                    button.prop('disabled', false).html(originalText);
                },
                error: (xhr, status, error) => {
                    if (status === 'timeout') {
                        this.showNotification('Restore process timed out. Please check the logs and try again.', 'error');
                    } else {
                        this.showNotification('Error restoring backup: ' + error, 'error');
                    }
                    button.prop('disabled', false).html(originalText);
                }
            });
        },
        
        downloadBackup: function(e) {
            e.preventDefault();
            
            const backupId = $(e.currentTarget).data('backup-id');
            
            // Create a temporary link to trigger download
            const link = document.createElement('a');
            
            // Simply use the current page's protocol to build the download URL
            const currentProtocol = window.location.protocol;
            const currentHost = window.location.host;
            
            console.log('LD WP Backup: Current protocol:', currentProtocol);
            console.log('LD WP Backup: Current host:', currentHost);
            console.log('LD WP Backup: Original AJAX URL:', ldWpBackup.ajax_url);
            
            // Build download URL using current page's protocol and host
            const downloadUrl = `${currentProtocol}//${currentHost}/wp-admin/admin-ajax.php`;
            
            console.log('LD WP Backup: Final download URL:', downloadUrl);
            
            link.href = `${downloadUrl}?action=ld_wp_backup_download&backup_id=${backupId}&nonce=${ldWpBackup.nonce}`;
            link.download = `backup_${backupId}.zip`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        },
        
        
        deleteBackup: function(e) {
            e.preventDefault();
            
            if (!confirm(ldWpBackup.strings.confirm_delete)) {
                return;
            }
            
            const button = $(e.currentTarget);
            const backupId = button.data('backup-id');
            const row = button.closest('tr');
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_delete',
                    nonce: ldWpBackup.nonce,
                    backup_id: backupId
                },
                success: (response) => {
                    if (response.success) {
                        row.fadeOut(300, function() {
                            $(this).remove();
                        });
                        this.showNotification('Backup deleted successfully!', 'success');
                    } else {
                        this.showNotification(response.data || 'Failed to delete backup', 'error');
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error deleting backup: ' + error, 'error');
                }
            });
        },
        
        cancelBackup: function(e) {
            e.preventDefault();
            
            const button = $(e.currentTarget);
            const backupId = button.data('backup-id');
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_cancel',
                    nonce: ldWpBackup.nonce,
                    backup_id: backupId
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Backup cancelled successfully!', 'info');
                        setTimeout(() => {
                            location.reload();
                        }, 1000);
                    } else {
                        this.showNotification(response.data || 'Failed to cancel backup', 'error');
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error cancelling backup: ' + error, 'error');
                }
            });
        },
        
        toggleCloudStorage: function(e) {
            const enabled = $(e.currentTarget).is(':checked');
            const providersSection = $('#cloud-providers-section');
            
            // Show/hide the providers section based on the checkbox
            if (enabled) {
                providersSection.show();
            } else {
                providersSection.hide();
            }
            
            // Save the setting via AJAX
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_toggle_cloud_storage',
                    nonce: ldWpBackup.nonce,
                    enabled: enabled ? 1 : 0
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification(
                            enabled ? 'Cloud storage enabled' : 'Cloud storage disabled', 
                            'success'
                        );
                    } else {
                        this.showNotification('Failed to update cloud storage setting', 'error');
                        // Revert the checkbox
                        $(e.currentTarget).prop('checked', !enabled);
                    }
                },
                error: () => {
                    this.showNotification('Error updating cloud storage setting', 'error');
                    // Revert the checkbox
                    $(e.currentTarget).prop('checked', !enabled);
                }
            });
        },
        
        selectProvider: function(e) {
            const card = $(e.currentTarget);
            const provider = card.data('provider');
            
            // Update active provider
            $('.provider-card').removeClass('active');
            card.addClass('active');
            
            // Show corresponding config section
            $('.provider-config-section').removeClass('active');
            $(`.provider-config-section[data-provider="${provider}"]`).addClass('active');
        },
        
        testConnection: function(e) {
            e.preventDefault();
            
            const button = $(e.currentTarget);
            const provider = button.data('provider');
            const form = button.closest('form');
            const formData = new FormData(form[0]);
            
            const originalText = button.html();
            button.prop('disabled', true).html('<span class="dashicons dashicons-update-alt"></span> Testing...');
            
            const config = {};
            for (let [key, value] of formData.entries()) {
                config[key] = value;
            }
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_test_connection',
                    nonce: ldWpBackup.nonce,
                    provider: provider,
                    config: config
                },
                success: (response) => {
                    if (response.success) {
                        if (response.data.success) {
                            this.showNotification(response.data.message, 'success');
                        } else {
                            this.showNotification(response.data.message, 'error');
                        }
                    } else {
                        this.showNotification('Connection test failed', 'error');
                    }
                    button.prop('disabled', false).html(originalText);
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error testing connection: ' + error, 'error');
                    button.prop('disabled', false).html(originalText);
                }
            });
        },
        
        saveProviderConfig: function(e) {
            e.preventDefault();
            
            const form = $(e.currentTarget);
            const provider = form.data('provider');
            const formData = new FormData(form[0]);
            
            const config = {};
            for (let [key, value] of formData.entries()) {
                config[key] = value;
            }
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_save_provider_config',
                    nonce: ldWpBackup.nonce,
                    provider: provider,
                    config: config
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Configuration saved successfully!', 'success');
                    } else {
                        this.showNotification(response.data || 'Failed to save configuration', 'error');
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error saving configuration: ' + error, 'error');
                }
            });
        },
        
        showImportModal: function(e) {
            e.preventDefault();
            $('#ld-wp-backup-import-modal').removeClass('hidden');
        },
        
        hideImportModal: function(e) {
            if (e) {
                e.preventDefault();
            }
            $('#ld-wp-backup-import-modal').addClass('hidden');
        },
        
        toggleImportMethod: function(e) {
            const method = $(e.currentTarget).val();
            
            $('.import-section').addClass('hidden');
            $(`#import-${method}-section`).removeClass('hidden');
        },
        
        importBackup: function(e) {
            e.preventDefault();
            
            const method = $('input[name="import-method"]:checked').val();
            const button = $(e.currentTarget);
            const originalText = button.html();
            
            button.prop('disabled', true).html('<span class="dashicons dashicons-update-alt"></span> Importing...');
            
            if (method === 'file') {
                const file = $('#backup-file')[0].files[0];
                if (!file) {
                    this.showNotification('Please select a backup file', 'error');
                    button.prop('disabled', false).html(originalText);
                    return;
                }
                
                const formData = new FormData();
                formData.append('action', 'ld_wp_backup_import');
                formData.append('nonce', ldWpBackup.nonce);
                formData.append('method', 'file');
                formData.append('backup_file', file);
                
                $.ajax({
                    url: ldWpBackup.ajax_url,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: (response) => {
                        this.handleImportResponse(response, button, originalText);
                    },
                    error: (xhr, status, error) => {
                        this.showNotification('Error importing backup: ' + error, 'error');
                        button.prop('disabled', false).html(originalText);
                    }
                });
            } else if (method === 'url') {
                const url = $('#backup-url').val();
                if (!url) {
                    this.showNotification('Please enter a backup URL', 'error');
                    button.prop('disabled', false).html(originalText);
                    return;
                }
                
                $.ajax({
                    url: ldWpBackup.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'ld_wp_backup_import',
                        nonce: ldWpBackup.nonce,
                        method: 'url',
                        backup_url: url
                    },
                    success: (response) => {
                        this.handleImportResponse(response, button, originalText);
                    },
                    error: (xhr, status, error) => {
                        this.showNotification('Error importing backup: ' + error, 'error');
                        button.prop('disabled', false).html(originalText);
                    }
                });
            }
        },
        
        handleImportResponse: function(response, button, originalText) {
            if (response.success) {
                this.showNotification('Backup imported successfully!', 'success');
                // Close the modal without event parameter
                $('#ld-wp-backup-import-modal').addClass('hidden');
                setTimeout(() => {
                    location.reload();
                }, 2000);
            } else {
                this.showNotification(response.data || 'Failed to import backup', 'error');
                button.prop('disabled', false).html(originalText);
            }
        },
        
        switchTab: function(e) {
            e.preventDefault();
            
            const tab = $(e.currentTarget);
            const target = tab.attr('href');
            
            // Update active tab
            $('.nav-tab').removeClass('nav-tab-active');
            tab.addClass('nav-tab-active');
            
            // Show corresponding content
            $('.tab-content').removeClass('active');
            $(target).addClass('active');
        },
        
        validateForm: function(e) {
            const form = $(e.currentTarget);
            const requiredFields = form.find('[required]');
            let isValid = true;
            
            requiredFields.each(function() {
                const field = $(this);
                if (!field.val()) {
                    field.addClass('error');
                    isValid = false;
                } else {
                    field.removeClass('error');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                this.showNotification('Please fill in all required fields', 'error');
            }
        },
        
        showNotification: function(message, type = 'info') {
            const notification = $(`<div class="ld-wp-backup-notification ${type}">${message}</div>`);
            
            $('body').append(notification);
            
            setTimeout(() => {
                notification.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 5000);
        }
    };
    
    // Initialize when document is ready
    $(document).ready(function() {
        LdWpBackup.init();
    });
    
    // Handle page unload
    $(window).on('beforeunload', function() {
        LdWpBackup.stopProgressMonitoring();
    });
    
})(jQuery);