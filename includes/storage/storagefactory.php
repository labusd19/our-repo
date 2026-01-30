<?php
/**
 * Storage Factory - Creates storage providers
 */

namespace LdWpBackup\Storage;

use LdWpBackup\Storage\Providers\AmazonS3;
use LdWpBackup\Storage\Providers\GoogleDrive;
use LdWpBackup\Storage\Providers\Dropbox;
use LdWpBackup\Storage\Providers\OneDrive;
use LdWpBackup\Storage\Providers\BackblazeB2;

class StorageFactory {
    private $providers = [
        's3' => AmazonS3::class,
        'google_drive' => GoogleDrive::class,
        'dropbox' => Dropbox::class,
        'onedrive' => OneDrive::class,
        'backblaze_b2' => BackblazeB2::class,
    ];
    
    public function create($provider, $config) {
        if (!isset($this->providers[$provider])) {
            throw new \Exception("Unknown storage provider: $provider");
        }
        
        $class = $this->providers[$provider];
        return new $class($config);
    }
    
    public function get_available_providers() {
        return array_keys($this->providers);
    }
    
    public function get_provider_info($provider) {
        $info = [
            's3' => [
                'name' => 'Amazon S3',
                'icon' => 'amazon-s3.svg',
                'fields' => [
                    'access_key' => ['type' => 'text', 'label' => 'Access Key', 'required' => true],
                    'secret_key' => ['type' => 'password', 'label' => 'Secret Key', 'required' => true],
                    'bucket' => ['type' => 'text', 'label' => 'Bucket Name', 'required' => true],
                    'region' => ['type' => 'select', 'label' => 'Region', 'required' => true, 'options' => $this->get_s3_regions()],
                    'path' => ['type' => 'text', 'label' => 'Path (optional)', 'required' => false],
                ]
            ],
            'google_drive' => [
                'name' => 'Google Drive',
                'icon' => 'google-drive.svg',
                'fields' => [
                    'client_id' => [
                        'type' => 'text', 
                        'label' => 'Client ID', 
                        'required' => true,
                        'description' => 'OAuth 2.0 Client ID from Google Cloud Console'
                    ],
                    'client_secret' => [
                        'type' => 'password', 
                        'label' => 'Client Secret', 
                        'required' => true,
                        'description' => 'OAuth 2.0 Client Secret from Google Cloud Console'
                    ],
                    'refresh_token' => [
                        'type' => 'password', 
                        'label' => 'Refresh Token', 
                        'required' => true,
                        'description' => 'Get this from Google OAuth 2.0 Playground using your Client ID/Secret'
                    ],
                    'folder_id' => ['type' => 'text', 'label' => 'Folder ID (optional)', 'required' => false],
                ]
            ],
            'dropbox' => [
                'name' => 'Dropbox',
                'icon' => 'dropbox.svg',
                'fields' => [
                    'access_token' => [
                        'type' => 'password', 
                        'label' => 'Access Token', 
                        'required' => true,
                        'description' => 'Generate an access token in Dropbox App Console with files.content.write permission'
                    ],
                    'path' => [
                        'type' => 'text', 
                        'label' => 'Path (optional)', 
                        'required' => false,
                        'description' => 'Dropbox folder path where backups will be stored (e.g., /backups)'
                    ],
                ]
            ],
            'onedrive' => [
                'name' => 'Microsoft OneDrive',
                'icon' => 'onedrive.svg',
                'fields' => [
                    'access_token' => [
                        'type' => 'password', 
                        'label' => 'Access Token', 
                        'required' => true,
                        'description' => 'Get a long-lived access token from Microsoft Graph API with Files.ReadWrite permission'
                    ],
                    'folder_id' => [
                        'type' => 'text', 
                        'label' => 'Folder ID (optional)', 
                        'required' => false,
                        'description' => 'OneDrive folder ID where backups will be stored (leave empty for root folder)'
                    ],
                ]
            ],
            'backblaze_b2' => [
                'name' => 'Backblaze B2',
                'icon' => 'backblaze-b2.svg',
                'fields' => [
                    'account_id' => ['type' => 'text', 'label' => 'Account ID', 'required' => true],
                    'application_key' => ['type' => 'password', 'label' => 'Application Key', 'required' => true],
                    'bucket_name' => ['type' => 'text', 'label' => 'Bucket Name', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Path (optional)', 'required' => false],
                ]
            ],
            'digitalocean_spaces' => [
                'name' => 'DigitalOcean Spaces',
                'icon' => 'digitalocean-spaces.svg',
                'fields' => [
                    'access_key' => ['type' => 'text', 'label' => 'Access Key', 'required' => true],
                    'secret_key' => ['type' => 'password', 'label' => 'Secret Key', 'required' => true],
                    'bucket' => ['type' => 'text', 'label' => 'Space Name', 'required' => true],
                    'region' => ['type' => 'text', 'label' => 'Region', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Path (optional)', 'required' => false],
                ]
            ],
            'google_cloud_storage' => [
                'name' => 'Google Cloud Storage',
                'icon' => 'google-cloud-storage.svg',
                'fields' => [
                    'project_id' => ['type' => 'text', 'label' => 'Project ID', 'required' => true],
                    'key_file' => ['type' => 'textarea', 'label' => 'Service Account Key (JSON)', 'required' => true],
                    'bucket' => ['type' => 'text', 'label' => 'Bucket Name', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Path (optional)', 'required' => false],
                ]
            ],
            'ftp' => [
                'name' => 'FTP',
                'icon' => 'ftp.svg',
                'fields' => [
                    'host' => ['type' => 'text', 'label' => 'Host', 'required' => true],
                    'port' => ['type' => 'number', 'label' => 'Port', 'required' => false, 'default' => 21],
                    'username' => ['type' => 'text', 'label' => 'Username', 'required' => true],
                    'password' => ['type' => 'password', 'label' => 'Password', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Remote Path', 'required' => false],
                    'passive' => ['type' => 'checkbox', 'label' => 'Passive Mode', 'required' => false, 'default' => true],
                ]
            ],
            'sftp' => [
                'name' => 'SFTP',
                'icon' => 'sftp.svg',
                'fields' => [
                    'host' => ['type' => 'text', 'label' => 'Host', 'required' => true],
                    'port' => ['type' => 'number', 'label' => 'Port', 'required' => false, 'default' => 22],
                    'username' => ['type' => 'text', 'label' => 'Username', 'required' => true],
                    'password' => ['type' => 'password', 'label' => 'Password', 'required' => false],
                    'private_key' => ['type' => 'textarea', 'label' => 'Private Key', 'required' => false],
                    'path' => ['type' => 'text', 'label' => 'Remote Path', 'required' => false],
                ]
            ],
            'box' => [
                'name' => 'Box',
                'icon' => 'box.svg',
                'fields' => [
                    'client_id' => ['type' => 'text', 'label' => 'Client ID', 'required' => true],
                    'client_secret' => ['type' => 'password', 'label' => 'Client Secret', 'required' => true],
                    'refresh_token' => ['type' => 'password', 'label' => 'Refresh Token', 'required' => true],
                    'folder_id' => ['type' => 'text', 'label' => 'Folder ID (optional)', 'required' => false],
                ]
            ],
            'mega' => [
                'name' => 'MEGA',
                'icon' => 'mega.svg',
                'fields' => [
                    'username' => ['type' => 'text', 'label' => 'Username/Email', 'required' => true],
                    'password' => ['type' => 'password', 'label' => 'Password', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Remote Path', 'required' => false],
                ]
            ],
            'pcloud' => [
                'name' => 'pCloud',
                'icon' => 'pcloud.svg',
                'fields' => [
                    'username' => ['type' => 'text', 'label' => 'Username/Email', 'required' => true],
                    'password' => ['type' => 'password', 'label' => 'Password', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Remote Path', 'required' => false],
                ]
            ],
            'webdav' => [
                'name' => 'WebDAV',
                'icon' => 'webdav.svg',
                'fields' => [
                    'url' => ['type' => 'text', 'label' => 'WebDAV URL', 'required' => true],
                    'username' => ['type' => 'text', 'label' => 'Username', 'required' => true],
                    'password' => ['type' => 'password', 'label' => 'Password', 'required' => true],
                    'path' => ['type' => 'text', 'label' => 'Remote Path', 'required' => false],
                ]
            ]
        ];
        
        return $info[$provider] ?? null;
    }
    
    private function get_s3_regions() {
        return [
            'us-east-1' => 'US East (N. Virginia)',
            'us-east-2' => 'US East (Ohio)',
            'us-west-1' => 'US West (N. California)',
            'us-west-2' => 'US West (Oregon)',
            'eu-central-1' => 'Europe (Frankfurt)',
            'eu-west-1' => 'Europe (Ireland)',
            'eu-west-2' => 'Europe (London)',
            'eu-west-3' => 'Europe (Paris)',
            'ap-northeast-1' => 'Asia Pacific (Tokyo)',
            'ap-northeast-2' => 'Asia Pacific (Seoul)',
            'ap-southeast-1' => 'Asia Pacific (Singapore)',
            'ap-southeast-2' => 'Asia Pacific (Sydney)',
            'ap-south-1' => 'Asia Pacific (Mumbai)',
            'ca-central-1' => 'Canada (Central)',
            'sa-east-1' => 'South America (São Paulo)',
        ];
    }
}