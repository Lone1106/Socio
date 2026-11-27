<?php
/**
 * Socio configuration.
 * Copy this file to config.php and adjust it. config.php is never overwritten by updates
 * and is not accessible via the web (see .htaccess).
 */
return [
    // Redirect all requests to HTTPS. Keep this on in production – passwords and member data must never travel unencrypted.
    'force_https' => true,

    // Send an HSTS header (browsers will then refuse plain HTTP for this domain for one year).
    // Only enable if the WHOLE domain (incl. other sites on it) is reachable via HTTPS.
    'hsts' => false,

    // Folder for the SQLite database (absolute path).
    // Empty = the data/ folder inside the app, protected by .htaccess – fine on normal Apache hosts.
    // Set a folder OUTSIDE the web root (e.g. '/home/youruser/socio-data') if https://your-domain/data/socio.sqlite
    // is downloadable, or for extra safety. Move an existing socio.sqlite there before changing this!
    'data_dir' => '',

    'mail' => [
        // Sender address. Empty = noreply@<your-domain>
        'from'      => '',
        // Sender name. Empty = club name from the settings
        'from_name' => '',

        // 'mail' = PHP's built-in mail() function, 'smtp' = SMTP server below
        'transport' => 'mail',

        'smtp' => [
            'host'       => 'smtp.example.org',
            'port'       => 587,
            'encryption' => 'tls',      // 'tls' (STARTTLS, usually port 587), 'ssl' (usually port 465) or 'none'
            'username'   => '',
            'password'   => '',
            'timeout'    => 15,
        ],
    ],
];
