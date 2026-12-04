<?php

/**
 * Cron job for hosts whose cron manager runs a script file without arguments (e.g. Hetzner konsoleH):
 *   /usr/bin/php /usr/www/users/<ftp-user>/<app folder>/bin/cron.php  – hourly
 * Same as `php spark socio:maintenance`. Command line only – never reachable from the web (it lies outside public/).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);

    exit;
}

$_SERVER['argv'] = [dirname(__DIR__) . '/spark', 'socio:maintenance'];
$_SERVER['argc'] = 2;

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
chdir(FCPATH);

require FCPATH . '../app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';

exit(CodeIgniter\Boot::bootSpark($paths));
