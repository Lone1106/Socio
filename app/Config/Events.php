<?php

declare(strict_types=1);

namespace Config;

use App\Libraries\Auth;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\FrameworkException;

/*
 * --------------------------------------------------------------------
 * Application Events
 * --------------------------------------------------------------------
 * Events allow you to tap into the execution of the program without
 * modifying or extending core files.
 *
 * Example:
 *      Events::on('create', [$myInstance, 'myMethod']);
 */

Events::on('pre_system', static function (): void {
    if (ENVIRONMENT !== 'testing') {
        $value = ini_get('zlib.output_compression');

        if (filter_var($value, FILTER_VALIDATE_BOOLEAN) || (int) $value > 0) {
            throw FrameworkException::forEnabledZlibOutputCompression();
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        ob_start(static fn ($buffer) => $buffer);
    }

    // Stack traces in the error log without function arguments – they could contain passwords or member data
    ini_set('zend.exception_ignore_args', '1');

    // Sessions live in writable/session, not in the server's temp folder, which is often shared on cheap hosting –
    // they can contain member data (a pending CSV import). PHP cleans them up itself: some hosts switch that off and use
    // a cron job with its own (shorter) lifetime instead, which would also cut the idle timeout.
    ini_set('session.gc_maxlifetime', (string) (Auth::SESSION_IDLE + 300));
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
});
