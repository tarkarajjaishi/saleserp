<?php

return [
    // Add-on executable archives may only be fetched from these vendor hosts.
    // The install endpoint must return JSON with both `url` and a SHA-256
    // checksum, which is verified before any archive is extracted.
    'trusted_hosts' => [
        'lion-coders.com',
        'www.lion-coders.com',
    ],

    // The installed SalePro version. A SaaS add-on package installs only on
    // the exact core version named in its addon.json `requires_core`.
    'core_version' => env('VERSION'),

    // SaaS add-on upload. Large packages can also be copied to
    // storage/app/addon-upload/salepro-saas-addon.zip and installed from there
    // when the server's PHP upload limit is lower than the package size.
    'saas_upload_max_kb' => 512000,
    'saas_server_copy' => 'app/addon-upload/salepro-saas-addon.zip',
];
