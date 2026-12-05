<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Log\Handlers\FileHandler;

/**
 * The error log (writable/logs/) without personal data or secrets: CodeIgniter's file handler, with every entry cleaned
 * first – also those CodeIgniter writes itself (Config\Logger). Its mail library logs the mail server's replies, and
 * servers quote the recipients they refuse: e-mail addresses are masked. What the library quotes when it couldn't hand
 * data to the server – the SMTP password while signing in, or a message with a login code – is left out.
 * Self-contained on purpose (no helpers, no language files): logging must work even when nothing else does.
 */
final class PrivateLogHandler extends FileHandler
{
    /** How CodeIgniter's mail library starts quoting the data it couldn't send (Email.SMTPDataFailure). */
    private const UNSENT_DATA = 'Unable to send data:';

    public function handle($level, $message): bool
    {
        return parent::handle($level, self::clean((string) $message));
    }

    /** $message with e-mail addresses masked ("an••@example.org") and without data the mail library couldn't send. */
    public static function clean(string $message): string
    {
        $at = strpos($message, self::UNSENT_DATA);
        if ($at !== false) {
            $message = substr($message, 0, $at) . self::UNSENT_DATA . ' […]';
        }

        return (string) (preg_replace_callback('/[^\s<>"\'(),;:\[\]]+@[^\s<>"\'(),;:\[\]]+/', static function (array $m): string {
            [$local, $domain] = explode('@', $m[0], 2);

            return mb_substr($local, 0, 2) . str_repeat('•', max(1, mb_strlen($local) - 2)) . '@' . $domain;
        }, $message) ?? $message);
    }
}
