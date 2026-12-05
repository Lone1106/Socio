<?php

declare(strict_types=1);

/*
 * Socio helpers used everywhere: translation, links, flash messages, formatting and shortcuts to the services.
 * Loaded on every request (Config\Autoload::$helpers). View helpers (icons, form fields …) are in ui_helper.php.
 */

use App\Libraries\Iban;
use App\Libraries\Logo;
use App\Libraries\Text;
use App\Libraries\Theme;
use App\Models\AuditModel;
use App\Models\MemberModel;
use App\Models\SettingModel;

// ---------------------------------------------------------------- translation

/** Current UI language: club setting, or (before setup) the language chosen on the setup page. */
function ui_lang(): string
{
    $lang = setting('language') ?: ((is_cli() ? '' : (string) session('lang')) ?: 'en'); // no session in cron jobs

    return isset(LANGUAGES[$lang]) ? $lang : 'en';
}

/**
 * Translate an English source string. Placeholders: t('Hello {name}', ['name' => 'Anna']).
 * Translations live in app/Language/<code>/App.php, keyed by the English text (English needs no file).
 */
function t(string $text, array $params = []): string
{
    $lang = ui_lang();
    if ($lang !== 'en') {
        $key  = 'App.' . $text;
        $line = service('language')->setLocale($lang)->getLine($key);
        if (is_string($line) && $line !== $key) {
            $text = $line;
        }
    }
    if ($params) {
        $replace = [];
        foreach ($params as $k => $v) {
            $replace['{' . $k . '}'] = (string) $v;
        }
        $text = strtr($text, $replace);
    }

    return $text;
}

// ---------------------------------------------------------------- links (built by CodeIgniter from app.baseURL and app.indexPage)

/**
 * Path of a page relative to the app: member-edit/12?x=1 – the page name with "-", the id as part of the path.
 * The routes are in app/Config/Routes.php.
 */
function page_path(string $page, array $params = []): string
{
    $path = str_replace('_', '-', $page);
    if (isset($params['id']) && ctype_digit((string) $params['id'])) {
        $path .= '/' . $params['id'];
        unset($params['id']);
    }

    return $path . ($params ? '?' . http_build_query($params) : '');
}

/** Address of a page, never shortened to the site address – e.g. for form actions. */
function page_url(string $page, array $params = []): string
{
    [$path, $query] = array_pad(explode('?', page_path($page, $params), 2), 2, '');

    return site_url($path) . ($query !== '' ? '?' . $query : '');
}

/** Address of a page. The start page (the dashboard) without parameters is just the site address. */
function url(string $page, array $params = []): string
{
    return ! $params && $page === 'dashboard' ? rtrim(base_url(), '/') . '/' : page_url($page, $params);
}

/** Link to a member's detail view (editing only via the explicit "Edit" button). */
function member_url(int $id): string
{
    return url('member_view', ['id' => $id]);
}

// ---------------------------------------------------------------- request

function is_post(): bool
{
    return service('request')->getMethod() === 'POST';
}

/** Trimmed string from POST data. */
function post(string $key): string
{
    $v = service('request')->getPost($key);

    return is_string($v) ? trim($v) : '';
}

/** Raw (untrimmed) string from POST data – for passwords. */
function post_raw(string $key): string
{
    $v = service('request')->getPost($key);

    return is_string($v) ? $v : '';
}

/** Trimmed string from the query string. */
function query(string $key): string
{
    $v = service('request')->getGet($key);

    return is_string($v) ? trim($v) : '';
}

// ---------------------------------------------------------------- flash messages

function flash(string $type, string $message): void
{
    $flashes   = session('flash') ?? [];
    $flashes[] = [$type, $message];
    session()->set('flash', $flashes);
}

function take_flashes(): array
{
    $flashes = session('flash') ?? [];
    session()->remove('flash');

    return is_array($flashes) ? $flashes : [];
}

// ---------------------------------------------------------------- settings and branding

/**
 * A test version (.env: socio.testMode): its sign-in is public, so it can only be looked at – no changes
 * (App\Filters\PageAccess, assets/js/testmode.js), no e-mails (App\Libraries\Mailer).
 */
function test_mode(): bool
{
    return config('Socio')->testMode;
}

/** A club setting (settings table), or $default if it is missing or empty. */
function setting(string $key, string $default = ''): string
{
    return model(SettingModel::class)->value($key, $default);
}

function club_name(): string
{
    return setting('club_name', 'My Club');
}

function logo_url(): ?string
{
    $logo = setting('logo');

    return $logo !== '' && is_file(FCPATH . 'uploads/' . $logo) ? base_url('uploads/' . rawurlencode($logo)) : null;
}

/**
 * Addresses of the icons made from the logo (keys: Logo::iconNames()), or null without a logo – or while one of them
 * is missing, e.g. for a logo from before there were icons until the next housekeeping makes them.
 *
 * @return array<string, string>|null
 */
function logo_icons(): ?array
{
    $logo = setting('logo');
    if ($logo === '') {
        return null;
    }
    $urls = [];
    foreach (Logo::iconNames($logo) as $key => $name) {
        if (! is_file(Logo::DIR . DIRECTORY_SEPARATOR . $name)) {
            return null;
        }
        $urls[$key] = base_url('uploads/' . rawurlencode($name));
    }

    return $urls;
}

/** The accent for buttons, the light theme and e-mails (see Theme::accentColors()). */
function primary_color(): string
{
    return Theme::accentColors(setting('primary_color', Theme::DEFAULT_COLOR))['primary'];
}

/** CSS custom properties for the accent, set on <html> so every colour derived from them in the CSS follows. */
function accent_css(): string
{
    $c = Theme::accentColors(setting('primary_color', Theme::DEFAULT_COLOR));

    return '--primary: ' . $c['primary'] . '; --primary-dark-theme: ' . $c['primary_dark'];
}

/** Is this an absolute http(s) address (max. 500 characters)? */
function valid_web_url(string $url): bool
{
    return mb_strlen($url) <= 500 && filter_var($url, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
}

// ---------------------------------------------------------------- the signed-in user

function current_user(): ?array
{
    return service('auth')->user();
}

function is_admin(): bool
{
    return service('auth')->isAdmin();
}

// ---------------------------------------------------------------- records

function member_name(array $m): string
{
    return MemberModel::displayName($m);
}

function status_label(string $status): string
{
    return MemberModel::statusLabel($status);
}

/** Masked IBAN of a member for display ('' if none, a notice if it can't be decrypted). */
function member_iban_masked(array $member): string
{
    if (empty($member['iban'])) {
        return '';
    }
    $plain = Iban::decrypt($member['iban']);

    return $plain === null ? t('(cannot be decrypted – encryption key missing?)') : Iban::mask($plain);
}

/** Write a change log entry (see AuditModel::write()). */
function audit(string $action, ?string $entityType = null, ?int $entityId = null, ?string $entityLabel = null,
    array $details = [], ?array $user = null): void
{
    model(AuditModel::class)->write($action, $entityType, $entityId, $entityLabel, $details, $user);
}

// ---------------------------------------------------------------- database

/**
 * Run $work in one database transaction (CodeIgniter's transBegin/transCommit; the Socio SQLite driver starts it
 * with BEGIN IMMEDIATE, so checks and writes can't be interleaved with another request). Rolled back if $work throws.
 * Nested calls join the outer transaction. Returns $work's result.
 */
function transaction(callable $work): mixed
{
    $db = db_connect();
    $db->transBegin();

    try {
        $result = $work();
        $db->transCommit();

        return $result;
    } catch (Throwable $ex) {
        $db->transRollback();

        throw $ex;
    }
}

// ---------------------------------------------------------------- formatting and validation

/** Current date and time as stored in the database. */
function datetime_now(): string
{
    return date('Y-m-d H:i:s');
}

function format_date(?string $date): string
{
    if (! $date) {
        return '';
    }
    $ts = strtotime($date);

    return $ts ? date(ui_lang() === 'de' ? 'd.m.Y' : 'd M Y', $ts) : $date;
}

function format_datetime(?string $date): string
{
    if (! $date) {
        return '–';
    }
    $ts = strtotime($date);

    return $ts ? date(ui_lang() === 'de' ? 'd.m.Y, H:i' : 'd M Y, H:i', $ts) : $date;
}

/** LIKE pattern for a case-insensitive "contains" search, see Text::likeContains(). */
function like_contains(string $search): string
{
    return Text::likeContains($search);
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);

    return $d !== false && $d->format('Y-m-d') === $value;
}

function valid_email(string $value): bool
{
    return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
}

function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $visible          = mb_substr($local, 0, min(2, mb_strlen($local)));

    return $visible . str_repeat('•', max(1, mb_strlen($local) - mb_strlen($visible))) . '@' . $domain;
}

/** A file name made from the club name, e.g. "SV-Musterstadt". */
function club_file_name(): string
{
    return trim((string) preg_replace('/[^a-z0-9]+/i', '-', club_name()), '-') ?: 'club';
}

// ---------------------------------------------------------------- errors and views

/**
 * Write an error to the log (writable/logs/) with request context: method, page and user ID – no names, e-mail
 * addresses or form data.
 */
function log_error(string $message, ?Throwable $ex = null): void
{
    $page = is_cli() ? '-' : (explode('/', trim(service('request')->getUri()->getRoutePath(), '/'))[0] ?: '/');
    $line = sprintf('[%s %s user=%s] %s', is_cli() ? 'CLI' : service('request')->getMethod(),
        preg_replace('/[^a-z_\/-]/', '', $page) ?: '-', session('uid') ?? '-', $message);
    if ($ex) {
        $line .= ' | ' . $ex::class . ': ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine()
            . "\n" . $ex->getTraceAsString();
    }
    // As context value, so nothing in the message is read as a placeholder ({session_vars} …)
    log_message('error', '{message}', ['message' => $line]);
}

