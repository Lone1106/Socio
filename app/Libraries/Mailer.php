<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;
use Config\Socio;
use RuntimeException;

/**
 * Templated e-mails (HTML + plain-text alternative), sent with CodeIgniter's Email library. Service: service('mailer').
 * Transport, SMTP server and sender are CodeIgniter's email settings (email.protocol, email.SMTPHost … in .env).
 */
final class Mailer
{
    /**
     * Send a templated e-mail. $content keys (all optional except greeting/lines):
     *   title     heading shown in the HTML version
     *   greeting  "Hello Anna,"
     *   lines     paragraphs before the highlighted code
     *   code      highlighted code box (e.g. login code)
     *   after     paragraphs after the code
     *   note      small grey hint at the bottom
     *
     * @throws RuntimeException if the mail could not be sent
     */
    public function send(string $to, string $subject, array $content): void
    {
        if (! valid_email($to)) {
            throw new RuntimeException('Invalid recipient address.');
        }
        if (config(Socio::class)->testMode) {
            $this->showInstead($to, $subject, $content);

            return;
        }
        [$text, $html] = $this->render($content);

        $email = Services::email(null, false);
        $email->setFrom($this->fromAddress(), $this->fromName());
        $email->setTo($to);
        $email->setSubject(str_replace(["\r", "\n"], '', $subject));
        $email->setMessage($html);
        $email->setAltMessage($text);

        if (! $email->send(false)) {
            throw new RuntimeException('Sending the e-mail failed: ' . trim(strip_tags($email->printDebugger([]))));
        }
    }

    /** Test version: instead of the e-mail, a message on the next page with what matters in it (the code). */
    private function showInstead(string $to, string $subject, array $content): void
    {
        $message = t('Test version – e-mail to {to} not sent: "{subject}".', ['to' => $to, 'subject' => $subject]);
        if (($content['code'] ?? null) !== null) {
            $message .= ' ' . t('Code: {code}', ['code' => $content['code']]);
        }
        if (is_cli()) {
            log_message('info', $message); // cron job: nobody to show it to

            return;
        }
        flash('info', $message);
    }

    public function transport(): string
    {
        return config('Email')->protocol;
    }

    /** Sender address: email.fromEmail, or noreply@ the domain of app.baseURL. */
    public function fromAddress(): string
    {
        $from = config('Email')->fromEmail;
        if ($from !== '' && valid_email($from)) {
            return $from;
        }
        $host = (string) preg_replace('/^www\./', '', (string) parse_url(base_url(), PHP_URL_HOST));

        return 'noreply@' . ($host !== '' ? $host : 'localhost');
    }

    /** Sender name: email.fromName, or the club name. */
    public function fromName(): string
    {
        $name = config('Email')->fromName;

        return str_replace(['"', "\r", "\n"], '', $name !== '' ? $name : club_name());
    }

    /**
     * Render the template: [plain text, HTML].
     *
     * @return array{string, string}
     */
    public function render(array $content): array
    {
        $c    = $content + ['title' => '', 'greeting' => '', 'lines' => [], 'code' => null, 'after' => [], 'note' => ''];
        $club = club_name();

        $text = $c['greeting'] . "\n\n";
        foreach ($c['lines'] as $line) {
            $text .= $line . "\n\n";
        }
        if ($c['code'] !== null) {
            $text .= '    ' . $c['code'] . "\n\n";
        }
        foreach ($c['after'] as $line) {
            $text .= $line . "\n\n";
        }
        if ($c['note'] !== '') {
            $text .= $c['note'] . "\n\n";
        }
        $text .= "-- \n" . $club . "\n";

        $html = view('emails/message', $c + ['club' => $club, 'color' => primary_color(), 'lang' => ui_lang()]);

        return [$text, $html];
    }
}
