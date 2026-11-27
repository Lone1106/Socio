<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

const LANGUAGES = ['en' => 'English', 'de' => 'Deutsch'];

/** Current UI language: club setting, or (before setup) the language chosen on the setup page. */
function lang(): string
{
    $lang = setting('language') ?: ($_SESSION['lang'] ?? 'en');
    return isset(LANGUAGES[$lang]) ? $lang : 'en';
}

/**
 * Translate an English source string. Placeholders: t('Hello {name}', ['name' => 'Anna']).
 * Translations live in src/lang/<code>.php (English is the source language and needs no file).
 */
function t(string $text, array $params = []): string
{
    static $dicts = [];
    $lang = lang();
    if ($lang !== 'en') {
        $dicts[$lang] ??= require APP_ROOT . "/src/lang/$lang.php";
        $text = $dicts[$lang][$text] ?? $text;
    }
    if ($params) {
        $replace = [];
        foreach ($params as $k => $v) {
            $replace['{' . $k . '}'] = (string)$v;
        }
        $text = strtr($text, $replace);
    }
    return $text;
}
