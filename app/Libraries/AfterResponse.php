<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * Work that must not hold up the page: it runs once the response has been sent. Used for the hourly housekeeping
 * (Maintenance).
 *
 * With PHP-FPM or LiteSpeed the request is finished first. Elsewhere the response is sent with its length and
 * "Connection: close", so the browser has all of it and stops waiting – unless the web server holds the output back
 * until PHP is done (e.g. mod_fcgid's output buffer); then the visitor waits for the work. On the command line (cron
 * jobs, tests) there is no response to wait for: the work runs right away.
 */
final class AfterResponse
{
    /** Responses up to this size are completed early on servers without fastcgi_finish_request() (see finishResponse()). */
    private const MAX_BUFFERED = 1_048_576;

    /** @var list<array{callable, string}> */
    private static array $tasks = [];

    /** Run $task after the response. $label names it in the error log if it fails ("… failed"). */
    public static function run(callable $task, string $label): void
    {
        if (is_cli()) {
            self::attempt($task, $label);

            return;
        }
        if (self::$tasks === []) {
            register_shutdown_function([self::class, 'runTasks']);
        }
        self::$tasks[] = [$task, $label];
    }

    /** @internal The shutdown function: finish the response, then do the work. */
    public static function runTasks(): void
    {
        $tasks       = self::$tasks;
        self::$tasks = [];
        // Release the session first – it is locked while open, so the visitor's next click would wait for us
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        self::finishResponse();
        ignore_user_abort(true);
        foreach ($tasks as [$task, $label]) {
            self::attempt($task, $label);
        }
    }

    private static function attempt(callable $task, string $label): void
    {
        try {
            $task();
        } catch (Throwable $ex) {
            log_error($label . ' failed', $ex);
        }
    }

    /** Hand the complete response to the browser, so it doesn't wait for the work. */
    private static function finishResponse(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();

            return;
        }
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();

            return;
        }
        // Other servers: send what is buffered with its length. Not possible once output has left PHP, nor when PHP
        // compresses it; large responses (downloads) aren't copied in memory – their browser waits instead.
        if (headers_sent() || in_array('ob_gzhandler', ob_list_handlers(), true) || ob_get_level() !== 1
            || (int) ob_get_length() > self::MAX_BUFFERED) {
            return;
        }
        $body = (string) ob_get_clean();
        header('Content-Length: ' . strlen($body));
        header('Connection: close');
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1'); // mod_deflate would hold the response back until PHP is done
        }
        echo $body;
        flush();
    }
}
