<?php
/**
 * Socio configuration.
 * Copy this file to config.php and adjust it. config.php is never overwritten by updates
 * and is not accessible via the web (see .htaccess).
 */
return [
    // Password for the initial setup (at least 10 characters). Until it is set, the setup page can't be used –
    // so nobody else can create the first administrator. Not needed after the setup; you may remove it then.
    'setup_password' => '',

    // Redirect all requests to HTTPS. Keep this on in production – passwords and member data must never travel unencrypted.
    'force_https' => true,

    // Send an HSTS header (browsers will then refuse plain HTTP for this domain for one year).
    // Only enable if the WHOLE domain (incl. other sites on it) is reachable via HTTPS.
    'hsts' => false,

    // Folder for the SQLite database (absolute path).
    // Empty = the data/ folder inside the app, protected by .htaccess – fine on normal Apache hosts.
    // Set a folder OUTSIDE the web root (e.g. '/home/youruser/socio-data') if https://your-domain/data/socio.sqlite
    // is downloadable, or for extra safety. Move the existing socio.sqlite AND encryption.key there before
    // changing this – without the key, stored IBANs can't be decrypted.
    'data_dir' => '',

    // Only if the site runs behind a proxy or CDN (e.g. Cloudflare): the request header with the visitor's real IP
    // address, e.g. 'CF-Connecting-IP' or 'X-Forwarded-For'. Sign-in attempts are limited per IP address – behind a
    // proxy without this setting, all visitors share the proxy's address. Leave empty otherwise: the header could be
    // forged by anyone if no proxy sets it.
    'client_ip_header' => '',

    // Public address of the app, e.g. 'https://members.example.org' (with the folder, if the app runs in one).
    // Used for the redirect to HTTPS and the default sender address. Recommended: when empty, these are taken from the
    // address in the visitor's request, which a visitor can choose freely.
    'base_url' => '',

    // Time zone for dates and the change log, e.g. 'Europe/Berlin', 'Europe/Vienna', 'Europe/London'
    'timezone' => 'Europe/Berlin',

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
        ],
    ],
];
