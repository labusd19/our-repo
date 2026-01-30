/**
 * LD WP Backup Admin JavaScript
 */

(function($) {
    'use strict';

    const LdWpBackup = {
        currentBackupId: null,
        progressInterval: null,
        
        init: function() {
            console.log('LdWpBackup.init() called');
            this.bindEvents();
            this.initTabs();
            this.initProviders();
            this.initFileUpload();
            this.initCloudStorage();
        },
        
        bindEvents: function() {
            console.log('LdWpBackup.bindEvents() called');
            
            // Prevent multiple bindings by unbinding first
            $(document).off('.ldwpbackup');
            
            // Backup actions
            // $('#ld-wp-backup-start').off('.ldwpbackup').on('click.ldwpbackup', this.showDestinationModal.bind(this));
            // $('#ld-wp-backup-import').off('.ldwpbackup').on('click.ldwpbackup', this.showImportModal.bind(this));
            
            // Backup table actions
            $(document).on('click.ldwpbackup', '.backup-action-restore', this.restoreBackup.bind(this));
            $(document).on('click.ldwpbackup', '.backup-action-download', this.downloadBackup.bind(this));
            $(document).on('click.ldwpbackup', '.backup-action-delete', this.deleteBackup.bind(this));
            $(document).on('click.ldwpbackup', '.backup-action-cancel', this.cancelBackup.bind(this));
            
            // Cloud storage
            $(document).on('change.ldwpbackup', '#cloud_storage_enabled', this.toggleCloudStorage.bind(this));
            $(document).on('click.ldwpbackup', '.configure-provider-btn', this.showProviderConfig.bind(this));
            $(document).on('click.ldwpbackup', '.add-connection-btn', this.showAddConnectionModal.bind(this));
            $(document).on('click.ldwpbackup', '.edit-connection-btn', this.showEditConnectionModal.bind(this));
            $(document).on('click.ldwpbackup', '.test-connection-btn', this.testConnection.bind(this));
            $(document).on('click.ldwpbackup', '.toggle-connection-btn', this.toggleConnection.bind(this));
            $(document).on('click.ldwpbackup', '.delete-connection-btn', this.deleteConnection.bind(this));
            
            // Destination modal - specific to destination modal only
            $('#ld-wp-backup-destination-modal .modal-close, #ld-wp-backup-destination-modal .modal-cancel').off('.ldwpbackup').on('click.ldwpbackup', this.hideDestinationModal.bind(this));
            
            // Import modal - specific to import modal only  
            $('#ld-wp-backup-import-modal .modal-close, #ld-wp-backup-import-modal .modal-cancel').off('.ldwpbackup').on('click.ldwpbackup', this.hideImportModal.bind(this));
            
            // Connection modal - specific to connection modal only
            $('#cloud-connection-modal .modal-close, #cloud-connection-modal .modal-cancel').off('.ldwpbackup').on('click.ldwpbackup', this.hideConnectionModal.bind(this));
            
            // Fallback modal close handlers using event delegation
            $(document).on('click.ldwpbackup', '#ld-wp-backup-destination-modal .modal-close, #ld-wp-backup-destination-modal .modal-cancel', this.hideDestinationModal.bind(this));
            $(document).on('click.ldwpbackup', '#ld-wp-backup-import-modal .modal-close, #ld-wp-backup-import-modal .modal-cancel', this.hideImportModal.bind(this));
            $(document).on('click.ldwpbackup', '#cloud-connection-modal .modal-close, #cloud-connection-modal .modal-cancel', this.hideConnectionModal.bind(this));
            
            // Also add click outside modal to close
            $(document).on('click.ldwpbackup', '.ld-wp-backup-modal', function(e) {
                if ($(e.target).hasClass('ld-wp-backup-modal')) {
                    console.log('Clicked outside modal, closing');
                    if ($(e.target).is('#ld-wp-backup-destination-modal')) {
                        this.hideDestinationModal();
                    } else if ($(e.target).is('#ld-wp-backup-import-modal')) {
                        this.hideImportModal();
                    } else if ($(e.target).is('#cloud-connection-modal')) {
                        this.hideConnectionModal();
                    }
                }
            }.bind(this));
            
            $(document).on('change.ldwpbackup', 'input[name="backup-destinations[]"]', this.updateCreateButton.bind(this));
            $('#create-backup-btn').off('.ldwpbackup').on('click.ldwpbackup', this.startBackup.bind(this));
            
            // Cloud connection modal
            $(document).on('input.ldwpbackup change.ldwpbackup', '#cloud-connection-form input, #cloud-connection-form select, #cloud-connection-form textarea', this.updateModalButtons.bind(this));
            $('#save-connection-btn').off('.ldwpbackup').on('click.ldwpbackup', this.saveConnection.bind(this));
            $('#test-connection-modal-btn').off('.ldwpbackup').on('click.ldwpbackup', this.testConnectionModal.bind(this));
            
            // Import modal
            $('input[name="import-method"]').off('.ldwpbackup').on('change.ldwpbackup', this.toggleImportMethod.bind(this));
            $('#import-backup-btn').off('.ldwpbackup').on('click.ldwpbackup', this.importBackup.bind(this));
            
            // Settings tabs
            $('.nav-tab').off('.ldwpbackup').on('click.ldwpbackup', this.switchTab.bind(this));
            
            // Form validation
            $('form').off('.ldwpbackup').on('submit.ldwpbackup', this.validateForm.bind(this));
            
            // ESC key to close modals
            $(document).off('keyup.ldwpbackup').on('keyup.ldwpbackup', function(e) {
                if (e.keyCode === 27) { // ESC key
                    console.log('ESC key pressed, closing modals');
                    if (!$('#ld-wp-backup-destination-modal').hasClass('hidden')) {
                        this.hideDestinationModal();
                    } else if (!$('#ld-wp-backup-import-modal').hasClass('hidden')) {
                        this.hideImportModal();
                    } else if (!$('#cloud-connection-modal').hasClass('hidden')) {
                        this.hideConnectionModal();
                    }
                }
            }.bind(this));
            
            console.log('Event bindings complete');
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
        
        showProviderConfig: function(e) {
            e.preventDefault();
            const provider = $(e.currentTarget).data('provider');
            
            // Hide all config sections
            $('.provider-config-section').removeClass('active');
            
            // Show the selected provider's config section
            $(`.provider-config-section[data-provider="${provider}"]`).addClass('active');
            
            // Scroll to the config section
            const configSection = $(`.provider-config-section[data-provider="${provider}"]`);
            if (configSection.length) {
                $('html, body').animate({
                    scrollTop: configSection.offset().top - 50
                }, 500);
            }
        },

        showAddConnectionModal: function(e) {
            e.preventDefault();
            const provider = $(e.currentTarget).data('provider');
            
            // Reset modal
            $('#modal-title').text('Add Cloud Connection');
            $('#connection-id').val('');
            $('#connection-provider').val(provider);
            $('#connection-name').val('');
            $('#cloud-connection-form')[0].reset();
            
            // Load provider fields
            this.loadProviderFields(provider);
            
            // Show modal
            $('#cloud-connection-modal').removeClass('hidden');
            $('body').addClass('modal-open');
        },

        showEditConnectionModal: function(e) {
            e.preventDefault();
            const connectionId = $(e.currentTarget).data('connection-id');
            
            console.log('Editing connection:', connectionId);
            
            // Load connection data from server
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_get_connection',
                    nonce: ldWpBackup.nonce,
                    connection_id: connectionId
                },
                success: (response) => {
                    if (response.success) {
                        const connection = response.data;
                        
                        // Populate modal
                        $('#modal-title').text('Edit Cloud Connection');
                        $('#connection-id').val(connectionId);
                        $('#connection-provider').val(connection.provider);
                        $('#connection-name').val(connection.name);
                        
                        // Load provider fields and then populate them
                        this.loadProviderFields(connection.provider, connection.config);
                        
                        // Show modal
                        $('#cloud-connection-modal').removeClass('hidden');
                        $('body').addClass('modal-open');
                    } else {
                        this.showNotification(response.data.message || 'Failed to load connection data', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Error loading connection data', 'error');
                }
            });
        },

        loadProviderFields: function(provider, existingConfig = null) {
            if (!provider) return;
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_get_provider_fields',
                    nonce: ldWpBackup.nonce,
                    provider: provider
                },
                success: (response) => {
                    if (response.success) {
                        this.renderProviderFields(response.data.fields, existingConfig);
                        this.updateModalButtons();
                    } else {
                        this.showNotification(response.data.message || 'Failed to load provider fields', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Error loading provider fields', 'error');
                }
            });
        },

        renderProviderFields: function(fields, existingConfig = null) {
            const container = $('#provider-config-fields');
            container.empty();
            
            Object.keys(fields).forEach(fieldName => {
                const field = fields[fieldName];
                const existingValue = existingConfig && existingConfig[fieldName] ? existingConfig[fieldName] : '';
                const fieldHtml = this.createFieldHtml(fieldName, field, existingValue);
                container.append(fieldHtml);
            });
            
            // Trigger validation after fields are rendered
            setTimeout(() => {
                this.updateModalButtons();
                
                // Also bind change events to the newly created fields
                $('#provider-config-fields input, #provider-config-fields select, #provider-config-fields textarea').on('input change keyup', () => {
                    this.updateModalButtons();
                });
            }, 100);
        },

        createFieldHtml: function(fieldName, field, existingValue = '') {
            const fieldId = 'config_' + fieldName;
            const required = field.required ? 'required' : '';
            const requiredMark = field.required ? '<span class="required">*</span>' : '';
            const value = existingValue || field.default || '';
            
            let inputHtml = '';
            
            switch (field.type) {
                case 'text':
                case 'password':
                case 'email':
                case 'url':
                case 'number':
                    inputHtml = `<input type="${field.type}" id="${fieldId}" name="config[${fieldName}]" ${required} value="${this.escapeHtml(value)}">`;
                    break;
                case 'textarea':
                    inputHtml = `<textarea id="${fieldId}" name="config[${fieldName}]" rows="4" ${required}>${this.escapeHtml(value)}</textarea>`;
                    break;
                case 'select':
                    let options = '';
                    Object.keys(field.options).forEach(optionValue => {
                        const selected = optionValue === value ? 'selected' : '';
                        options += `<option value="${optionValue}" ${selected}>${field.options[optionValue]}</option>`;
                    });
                    inputHtml = `<select id="${fieldId}" name="config[${fieldName}]" ${required}>${options}</select>`;
                    break;
                case 'checkbox':
                    const checked = value ? 'checked' : '';
                    inputHtml = `<label class="checkbox-label"><input type="checkbox" id="${fieldId}" name="config[${fieldName}]" value="1" ${checked}> ${field.label}</label>`;
                    break;
            }
            
            const description = field.description ? `<p class="description">${field.description}</p>` : '';
            
            return `
                <div class="form-field">
                    <label for="${fieldId}">${field.label} ${requiredMark}</label>
                    ${inputHtml}
                    ${description}
                </div>
            `;
        },

        updateModalButtons: function() {
            const testBtn = $('#test-connection-modal-btn');
            const saveBtn = $('#save-connection-btn');
            
            // Enable buttons when form has required fields filled
            const isValid = this.validateConnectionForm();
            console.log('Form validation result:', isValid); // Debug log
            console.log('Test button found:', testBtn.length); // Debug log
            console.log('Save button found:', saveBtn.length); // Debug log
            
            if (testBtn.length > 0) {
                testBtn.prop('disabled', !isValid);
                if (isValid) {
                    testBtn.removeClass('disabled');
                } else {
                    testBtn.addClass('disabled');
                }
            }
            
            if (saveBtn.length > 0) {
                saveBtn.prop('disabled', !isValid);
                if (isValid) {
                    saveBtn.removeClass('disabled');
                } else {
                    saveBtn.addClass('disabled');
                }
            }
        },

        validateConnectionForm: function() {
            const connectionName = $('#connection-name').val();
            const connectionProvider = $('#connection-provider').val();
            
            console.log('Connection name:', connectionName); // Debug log
            console.log('Connection provider:', connectionProvider); // Debug log
            
            // Check if basic fields are filled
            if (!connectionName || !connectionProvider) {
                console.log('Basic fields not filled');
                return false;
            }
            
            // Check required config fields
            const requiredFields = $('#provider-config-fields').find('input[required], select[required], textarea[required]');
            console.log('Required fields found:', requiredFields.length); // Debug log
            
            let isValid = true;
            let emptyFields = [];
            
            requiredFields.each(function() {
                const $field = $(this);
                const value = $field.val();
                const fieldName = $field.attr('name') || $field.attr('id') || 'unknown';
                
                console.log('Field', fieldName, 'value:', value ? 'filled' : 'empty'); // Debug log
                
                if (!value || (typeof value === 'string' && value.trim() === '')) {
                    isValid = false;
                    emptyFields.push(fieldName);
                }
            });
            
            if (emptyFields.length > 0) {
                console.log('Empty required fields:', emptyFields);
            }
            
            console.log('All required fields valid:', isValid); // Debug log
            return isValid;
        },

        hideConnectionModal: function(e) {
            console.log('hideConnectionModal called', e);
            if (e) {
                e.preventDefault();
            }
            $('#cloud-connection-modal').addClass('hidden');
            $('body').removeClass('modal-open');
        },

        saveConnection: function(e) {
            e.preventDefault();
            
            if (!this.validateConnectionForm()) {
                this.showNotification('Please fill in all required fields', 'error');
                return;
            }
            
            const form = $('#cloud-connection-form');
            const formData = new FormData(form[0]);
            
            // Convert FormData to regular object for AJAX
            const data = {
                action: $('#connection-id').val() ? 'ld_wp_backup_update_connection' : 'ld_wp_backup_create_connection',
                nonce: ldWpBackup.nonce,
                name: $('#connection-name').val(),
                provider: $('#connection-provider').val(),
                config: {}
            };
            
            if ($('#connection-id').val()) {
                data.connection_id = $('#connection-id').val();
            }
            
            // Extract config fields
            $('#provider-config-fields input, #provider-config-fields select, #provider-config-fields textarea').each(function() {
                const name = $(this).attr('name');
                if (name && name.startsWith('config[')) {
                    const fieldName = name.replace('config[', '').replace(']', '');
                    data.config[fieldName] = $(this).val();
                }
            });
            
            console.log('Saving connection with data:', data); // Debug log
            console.log('Is edit mode:', !!$('#connection-id').val()); // Debug log
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: data,
                success: (response) => {
                    if (response.success) {
                        this.showNotification(response.data.message, 'success');
                        this.hideConnectionModal();
                        location.reload(); // Refresh to show new connection
                    } else {
                        this.showNotification(response.data.message || 'Failed to save connection', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Error saving connection', 'error');
                }
            });
        },

        testConnectionModal: function(e) {
            e.preventDefault();
            
            if (!this.validateConnectionForm()) {
                this.showNotification('Please fill in all required fields', 'error');
                return;
            }
            
            const button = $(e.currentTarget);
            const originalText = button.text();
            button.prop('disabled', true).text('Testing...');
            
            // For testing, we'll create a temporary test connection
            const data = {
                action: 'ld_wp_backup_test_connection',
                nonce: ldWpBackup.nonce,
                provider: $('#connection-provider').val(),
                config: {}
            };
            
            // Extract config fields
            $('#provider-config-fields input, #provider-config-fields select, #provider-config-fields textarea').each(function() {
                const name = $(this).attr('name');
                if (name && name.startsWith('config[')) {
                    const fieldName = name.replace('config[', '').replace(']', '');
                    data.config[fieldName] = $(this).val();
                }
            });
            
            console.log('Testing connection with data:', data); // Debug log
            
            // Use the existing test connection endpoint
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: data,
                success: (response) => {
                    console.log('Connection test response:', response); // Debug log
                    if (response.success) {
                        if (response.data.success) {
                            this.showNotification(response.data.message || 'Connection test successful!', 'success');
                        } else {
                            this.showNotification(response.data.message || 'Connection test failed', 'error');
                        }
                    } else {
                        this.showNotification(response.data.message || 'Connection test failed', 'error');
                    }
                    button.prop('disabled', false).text(originalText);
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error testing connection: ' + error, 'error');
                    button.prop('disabled', false).text(originalText);
                }
            });
        },

        toggleConnection: function(e) {
            e.preventDefault();
            const button = $(e.currentTarget);
            const connectionId = button.data('connection-id');
            
            // Read the current state from both data attribute and button text for validation
            const dataEnabled = button.data('enabled');
            const buttonText = button.text().trim();
            const currentlyEnabled = dataEnabled === '1' || dataEnabled === 1;
            const newState = !currentlyEnabled;
            
            console.log('=== Toggle Connection Debug ===');
            console.log('Connection ID:', connectionId);
            console.log('Data-enabled attribute:', dataEnabled, typeof dataEnabled);
            console.log('Button text:', buttonText);
            console.log('Currently enabled (parsed):', currentlyEnabled);
            console.log('New state (target):', newState);
            console.log('Will send enabled value:', newState ? '1' : '0');
            
            if (!connectionId) {
                this.showNotification('Connection ID is missing', 'error');
                return;
            }
            
            // Validate that button text matches expected state
            const expectedButtonText = currentlyEnabled ? 'Disable' : 'Enable';
            if (buttonText !== expectedButtonText) {
                console.warn('Button text mismatch! Expected:', expectedButtonText, 'Got:', buttonText);
            }
            
            // Show loading state
            const originalText = button.html();
            const loadingText = newState ? 
                '<span class="dashicons dashicons-update-alt"></span> Enabling...' : 
                '<span class="dashicons dashicons-update-alt"></span> Disabling...';
            
            button.prop('disabled', true).html(loadingText);
            
            const requestData = {
                action: 'ld_wp_backup_toggle_connection',
                nonce: ldWpBackup.nonce,
                connection_id: connectionId,
                enabled: newState ? '1' : '0'
            };
            
            console.log('Sending AJAX request:', requestData);
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: requestData,
                success: (response) => {
                    console.log('=== Toggle Connection Response ===');
                    console.log('Full response:', response);
                    
                    if (response.success) {
                        const responseEnabled = response.data.enabled;
                        console.log('Server returned enabled state:', responseEnabled);
                        console.log('Expected enabled state:', newState);
                        
                        // Verify server response matches our expectation
                        if (responseEnabled !== newState) {
                            console.error('Server response mismatch! Expected:', newState, 'Got:', responseEnabled);
                        }
                        
                        this.showNotification(response.data.message, 'success');
                        
                        // Update button state based on server response (not our assumption)
                        const finalEnabled = responseEnabled;
                        button.data('enabled', finalEnabled ? '1' : '0');
                        button.text(finalEnabled ? 'Disable' : 'Enable');
                        button.prop('disabled', false);
                        
                        console.log('Updated button - data-enabled:', finalEnabled ? '1' : '0', 'text:', finalEnabled ? 'Disable' : 'Enable');
                        
                        // Update connection item styling based on actual final state
                        const connectionItem = button.closest('.connection-item');
                        if (finalEnabled) {
                            connectionItem.removeClass('disabled').addClass('enabled');
                            connectionItem.find('.connection-status-label').text('Enabled')
                                .removeClass().addClass('connection-status-label')
                                .css({'background': '#27ae60', 'color': 'white'});
                            connectionItem.find('.status-indicator').removeClass('disabled').addClass('enabled');
                        } else {
                            connectionItem.removeClass('enabled').addClass('disabled');
                            connectionItem.find('.connection-status-label').text('Disabled')
                                .removeClass().addClass('connection-status-label')
                                .css({'background': '#ccc', 'color': 'white'});
                            connectionItem.find('.status-indicator').removeClass('enabled').addClass('disabled');
                        }
                        
                        // Update test button tooltip
                        const testButton = connectionItem.find('.test-connection-btn');
                        testButton.attr('title', finalEnabled ? 
                            'Test this connection' : 
                            'Test this connection (currently disabled)'
                        );
                    } else {
                        console.error('Toggle failed:', response.data);
                        this.showNotification(response.data.message || 'Failed to toggle connection', 'error');
                        button.prop('disabled', false).html(originalText);
                    }
                },
                error: (xhr, status, error) => {
                    console.error('=== Toggle Connection AJAX Error ===');
                    console.error('Status:', status);
                    console.error('Error:', error);
                    console.error('Response:', xhr.responseText);
                    
                    this.showNotification('Error toggling connection: ' + error, 'error');
                    button.prop('disabled', false).html(originalText);
                }
            });
        },

        deleteConnection: function(e) {
            e.preventDefault();
            const connectionId = $(e.currentTarget).data('connection-id');
            
            console.log('Deleting connection:', connectionId);
            
            if (!confirm('Are you sure you want to delete this connection? This action cannot be undone.')) {
                return;
            }
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_delete_connection',
                    nonce: ldWpBackup.nonce,
                    connection_id: connectionId
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification(response.data.message, 'success');
                        location.reload(); // Refresh to update the interface
                    } else {
                        this.showNotification(response.data.message || 'Failed to delete connection', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Error deleting connection', 'error');
                }
            });
        },

        showDestinationModal: function(e) {
            e.preventDefault();
            $('#ld-wp-backup-destination-modal').removeClass('hidden');
            $('body').addClass('modal-open');
            this.updateCreateButton();
        },

        hideDestinationModal: function(e) {
            console.log('hideDestinationModal called', e);
            if (e) {
                e.preventDefault();
            }
            $('#ld-wp-backup-destination-modal').addClass('hidden');
            $('body').removeClass('modal-open');
        },

        updateCreateButton: function() {
            const checkedBoxes = $('input[name="backup-destinations[]"]:checked');
            const createBtn = $('#create-backup-btn');
            
            if (checkedBoxes.length > 0) {
                createBtn.prop('disabled', false);
            } else {
                createBtn.prop('disabled', true);
            }
        },

        startBackup: function(e) {
            e.preventDefault();
            
            // Get selected destinations
            const selectedDestinations = [];
            $('input[name="backup-destinations[]"]:checked').each(function() {
                selectedDestinations.push($(this).val());
            });
            
            if (selectedDestinations.length === 0) {
                this.showNotification('Please select at least one backup destination', 'error');
                return;
            }
            
            // Hide modal
            this.hideDestinationModal();
            
            const button = $(e.currentTarget);
            const originalText = button.html();
            const startButton = $('#ld-wp-backup-start');
            
            // Debug logging
            console.log('LD WP Backup: Starting backup...');
            console.log('LD WP Backup: Selected destinations:', selectedDestinations);
            console.log('LD WP Backup: AJAX URL:', ldWpBackup.ajax_url);
            console.log('LD WP Backup: Nonce:', ldWpBackup.nonce);
            
            // Disable main button and show loading
            startButton.prop('disabled', true).html('<span class="dashicons dashicons-update-alt"></span> Creating Backup...');
            
            // Show progress bar
            $('#ld-wp-backup-progress').removeClass('hidden');
            
            // Prepare backup options
            const backupData = {
                action: 'ld_wp_backup_start',
                nonce: ldWpBackup.nonce,
                destinations: selectedDestinations
            };
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: backupData,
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
                        this.resetBackupButton(startButton, '<span class="dashicons dashicons-backup"></span> Create Backup');
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotification('Error starting backup: ' + error, 'error');
                    this.resetBackupButton(startButton, '<span class="dashicons dashicons-backup"></span> Create Backup');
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
                            
                            // Update the total backups counter
                            LdWpBackup.updateBackupStats();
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
            const connectionId = button.data('connection-id');
            
            console.log('Testing existing connection:', connectionId);
            
            if (!connectionId) {
                this.showNotification('Connection ID is missing', 'error');
                return;
            }
            
            const originalText = button.html();
            const connectionItem = button.closest('.connection-item');
            const isDisabled = connectionItem.hasClass('disabled');
            const testingText = isDisabled ? 
                '<span class="dashicons dashicons-update-alt"></span> Testing (Disabled)...' : 
                '<span class="dashicons dashicons-update-alt"></span> Testing...';
            
            button.prop('disabled', true).html(testingText);
            
            $.ajax({
                url: ldWpBackup.ajax_url,
                type: 'POST',
                data: {
                    action: 'ld_wp_backup_test_cloud_connection',
                    nonce: ldWpBackup.nonce,
                    connection_id: connectionId
                },
                success: (response) => {
                    console.log('Test connection response:', response);
                    if (response.success) {
                        this.showNotification(response.data.message || 'Connection test successful!', 'success');
                    } else {
                        this.showNotification(response.data.message || 'Connection test failed', 'error');
                    }
                    button.prop('disabled', false).html(originalText);
                },
                error: (xhr, status, error) => {
                    console.log('Test connection error:', error);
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
            console.log('hideImportModal called', e);
            if (e) {
                e.preventDefault();
            }
            $('#ld-wp-backup-import-modal').addClass('hidden');
            $('body').removeClass('modal-open');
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
                        console.error('Import file AJAX error:', {xhr, status, error});
                        let errorMessage = 'Error importing backup';
                        
                        if (xhr.responseJSON && xhr.responseJSON.data) {
                            if (typeof xhr.responseJSON.data === 'string') {
                                errorMessage = xhr.responseJSON.data;
                            } else if (xhr.responseJSON.data.message) {
                                errorMessage = xhr.responseJSON.data.message;
                            }
                        } else if (error) {
                            errorMessage = 'Error importing backup: ' + error;
                        }
                        
                        this.showNotification(errorMessage, 'error');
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
                        console.error('Import URL AJAX error:', {xhr, status, error});
                        let errorMessage = 'Error importing backup';
                        
                        if (xhr.responseJSON && xhr.responseJSON.data) {
                            if (typeof xhr.responseJSON.data === 'string') {
                                errorMessage = xhr.responseJSON.data;
                            } else if (xhr.responseJSON.data.message) {
                                errorMessage = xhr.responseJSON.data.message;
                            }
                        } else if (error) {
                            errorMessage = 'Error importing backup: ' + error;
                        }
                        
                        this.showNotification(errorMessage, 'error');
                        button.prop('disabled', false).html(originalText);
                    }
                });
            }
        },
        
        handleImportResponse: function(response, button, originalText) {
            console.log('Import response received:', response);
            
            if (response.success) {
                this.showNotification('Backup imported successfully!', 'success');
                // Close the modal without event parameter
                $('#ld-wp-backup-import-modal').addClass('hidden');
                setTimeout(() => {
                    location.reload();
                }, 2000);
            } else {
                // Handle different types of error responses
                let errorMessage = 'Failed to import backup';
                
                if (response.data) {
                    if (typeof response.data === 'string') {
                        errorMessage = response.data;
                    } else if (response.data.message) {
                        errorMessage = response.data.message;
                    } else if (response.data.error) {
                        errorMessage = response.data.error;
                    } else {
                        // Log the full object for debugging
                        console.error('Import failed with object response:', response.data);
                        errorMessage = 'Import failed. Check console for details.';
                    }
                }
                
                this.showNotification(errorMessage, 'error');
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
        
        updateBackupStats: function() {
            console.log('Updating backup stats...');
            
            // Count remaining backup rows in the table (only count rows with backup data)
            const remainingBackups = $('.ld-wp-backup-table-container tbody tr[data-backup-id]').length;
            console.log('Remaining backups in table:', remainingBackups);
            
            // Update the stat card counter
            const statCard = $('.stat-card').first();
            const statNumber = statCard.find('.stat-number');
            
            if (statNumber.length > 0) {
                const oldCount = statNumber.text();
                statNumber.text(remainingBackups);
                console.log('Updated backup count from', oldCount, 'to', remainingBackups);
                
                // Add a brief animation to highlight the change
                statCard.addClass('updated');
                setTimeout(() => {
                    statCard.removeClass('updated');
                }, 1000);
            }
            
            // If no backups remain, show empty state
            if (remainingBackups === 0) {
                this.showEmptyBackupsState();
            }
        },
        
        showEmptyBackupsState: function() {
            console.log('Showing empty backups state');
            
            // First, remove any existing empty state row from the table
            $('.ld-wp-backup-table-container tbody tr').find('td.ld-wp-backup-empty').closest('tr').remove();
            
            // Check if our custom empty state already exists outside the table
            if ($('.ld-wp-backup-empty').not('td').length > 0) {
                return;
            }
            
            // Hide the table and show empty state
            const tableContainer = $('.ld-wp-backup-table-container');
            if (tableContainer.length > 0) {
                tableContainer.fadeOut(300, function() {
                    const emptyStateHtml = `
                        <div class="ld-wp-backup-empty">
                            <div class="empty-state">
                                <span class="dashicons dashicons-backup"></span>
                                <h3>No Backups Found</h3>
                                <p>You haven't created any backups yet. Click "Create Backup" to get started.</p>
                            </div>
                        </div>
                    `;
                    $(this).after(emptyStateHtml);
                });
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
        },
        
        escapeHtml: function(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, function(m) { return map[m]; });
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