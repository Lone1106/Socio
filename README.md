# Socio – lightweight club member management

Member management for clubs: members, CSV import and export, GDPR helpers. Built on
[CodeIgniter 4](https://codeigniter.com), made for the cheapest shared hosting – PHP and Apache, upload via FTP, done.

| Needs | Doesn't need |
|---|---|
| PHP ≥ 8.3 with `sqlite3`, `intl`, `mbstring`, `openssl` | A database server – everything lives in one SQLite file |
| Apache with `.htaccess` | Node, a build step, cron jobs (optional, see below) |
| Writable `writable/` and `public/uploads/` | Composer or a command line on the server |
| | Composer, a command line, CDNs, Google Fonts, tracking – no external requests at all |
| Mail via PHP `mail()` or SMTP | |

## Features

- **Members:** create, edit, search, filter, sort; auto-assigned member numbers; exit date; privacy policy consent date;
  optional IBAN (encrypted, shown masked)
- **CSV import & export** (Excel-compatible, preview with row-by-row validation before anything is saved)
- **Login with 2FA** via e-mail code · roles **Administrator** and **Read-only**
- **GDPR helpers:** recycle bin (30 days), retention period with anonymisation of former members, change log
- **Duplicate warning**, **backup download**, dashboard with statistics
- **English / German**, dark mode, club name/logo/accent colour, links to imprint and privacy policy, accessible (WCAG 2.2 AA)

## Setup

**Local (DDEV)**

```bash
cp .env.example .env                                 # set socio.setupPassword
ddev start && ddev composer install
ddev exec php spark key:generate                     # IBAN encryption key → .env
ddev launch                                          # https://socio.ddev.site → setup page
ddev launch -m                                       # Mailpit – login codes arrive here
ddev exec vendor/bin/phpunit                         # tests
```

**Webhost**

1. Download `socio-<version>.zip` from the [latest release](https://github.com/Lone1106/Socio/releases/latest) and
   unpack it – it already contains everything (`vendor/` included).
2. Copy `.env.example` to `.env`; set `app.baseURL`, `socio.setupPassword` and the mail settings (`email.*`).
3. Upload the folder's contents to your webspace (including `.env`).
4. Point the domain's web root to `public/` (if you can't, the root `.htaccess` forwards there).
5. Make `writable/`, `public/uploads/` and – for the first setup – `.env` writable for PHP.
6. Open the site and finish setup with the setup password. The setup creates the encryption key and writes it into
   `.env` (if it can't, it shows the line to add yourself). **Then download a copy of `.env` and keep it safe** – without
   its key, stored IBANs are lost.
7. Check that `/.env` and `/writable/data/socio.sqlite` return 403/404. The dashboard also warns administrators if
   either can be downloaded.
8. *Settings → Send test e-mail* – without working mail nobody can sign in.

**From source** – instead of step 1: clone the repository, run `composer install --no-dev --optimize-autoloader`, and
upload everything except `.ddev/`, `tests/`, `writable/data/`.

**Updating:** upload the new release over the old files. The zip contains no `.env` and no data, so yours stay as they
are; database migrations run automatically with the first request after the update.

### Cron job (optional)

The housekeeping (exit dates reached → status "Former", emptying the recycle bin after 30 days, removing old change
log entries, sign-in blocks and log files) runs hourly. Without a cron job it is started by signed-in visitors – at
most once an hour, after their page has been sent. A cron job makes it punctual:

| Host | Set up |
|---|---|
| Command line / crontab | `0 * * * * php /path/to/app/spark socio:maintenance` |
| Hetzner (konsoleH → *Cronjob-Manager*) | Interpreter: PHP (same version as the site), script: `/usr/www/users/<ftp-user>/<app folder>/bin/cron.php`, hourly |
| Other cron managers that run a script file | the same `bin/cron.php` |

`bin/cron.php` lies outside `public/` and refuses to run from the web. A run is skipped if the housekeeping ran less than
5 minutes before; the visitor-triggered runs keep working alongside.

### Test version

Set `socio.testMode = true` in `.env` (set it back to `false` – don't delete the line) for a public dummy of the app:
no e-mails are sent – login codes appear on screen – and every page says it's a test version. Use test data only.

Because the demo sign-in is public, a test version can only be looked at:

- Nothing can be changed or deleted – members, settings, users, the demo account itself. Every such form is disabled
  and says so; the server refuses them too. Signing in and out and showing an IBAN still work.
- The hourly housekeeping leaves the data alone: no status changes, nothing leaves the recycle bin, the change log stays.
  Only expired sign-in blocks and old log files are cleaned up.
- Wrong login codes don't lock the demo account (they still block the visitor's IP address).

So fill the test copy with its data *before* setting `testMode = true` (or switch it off briefly to make changes).

The sign-in page then shows a demo account below the form: `login@admin.de` with the password `Admin12345`.
Create this account in the test copy yourself – the app doesn't add it.

## Configuration

Server settings live in `.env` (template: `.env.example`): `app.baseURL` (required), `app.forceGlobalSecureRequests`,
`app.indexPage` (`index.php` without URL rewriting), `app.appTimezone`, `email.*`, `encryption.key`,
`socio.setupPassword`, `socio.testMode`, `socio.hsts`, `socio.dataDir`, `socio.trustedProxies` /
`socio.clientIpHeader` (behind a proxy/CDN). Leave `CI_ENVIRONMENT` out on the server – `development` shows error
details to everyone.

Everything else (club name, logo, colour, language, retention period, legal links) is under *Settings* in the app.

## Folder structure

```
app/
  Config/Routes.php      addresses and who may open them
  Controllers/           one controller per page
  Models/                database access, one model per table
  Libraries/             sign-in, mail, CSV, IBAN, accent colour, housekeeping …
  Commands/              spark commands (socio:maintenance)
  Views/                 templates (layouts/, pages/, auth/, emails/)
  Cells/                 reusable view components (form fields, menu, change log list)
  Database/Migrations/   database schema (runs automatically)
  Language/de/App.php    German translations
public/                  web root
  assets/css/            one file per area; colours in tokens.css (+ tokens-dark.css)
  assets/js/             small standalone scripts, no build
  uploads/               logo
writable/
  data/                  SQLite database
  logs/                  error log (12 months)
tests/                   PHPUnit tests
bin/cron.php             cron job entry for hosts that run a script file
docs/                    upgrade guide
```

## Good to know

- **Backup:** *Settings → Backup*, or copy `writable/data/socio.sqlite` and `public/uploads/`. Keep `.env` too.
- **IBAN:** optional per member, stored encrypted with `encryption.key` from `.env` (not part of the backup). **Keep a
  copy of the key in a safe place** – without it, IBANs can't be restored from a backup. IBANs are shown masked, never
  exported or written to the change log. Socio does no payment processing.
- **Error log:** `writable/logs/` – readable via SFTP, blocked from the web.
- **Lost admin access:** another admin can recreate your account, or reset it on the server:
  ```bash
  php -r 'echo password_hash("NewPassword123", PASSWORD_DEFAULT);'
  sqlite3 writable/data/socio.sqlite "UPDATE users SET password_hash='<hash>', role='admin', failed_logins=0, locked_until=NULL WHERE id=1; DELETE FROM login_throttle;"
  ```
- **Security:** bcrypt passwords, e-mail 2FA (a code only works in the browser that asked for it), brute-force
  protection (per IP address and account), signing out ends the session everywhere, CSRF protection, strict
  Content-Security-Policy, query builder with bound values, uploads re-encoded as images, only `public/` reachable from
  the web, no e-mail addresses or secrets in the error log.
- **Add a member field:** a migration (`ALTER TABLE members ADD COLUMN …`), an entry in `MemberModel::FIELDS`, the
  label in `app/Language/de/App.php` – form, validation and CSV pick it up.
- **Add a language:** copy `app/Language/de/App.php`, translate, add it to `LANGUAGES` in `app/Config/Constants.php`.
- **Change the design:** edit the CSS variables in `public/assets/css/tokens.css` – changes apply everywhere, no build.
- **Updating from the pre-CodeIgniter version** (`src/`, `config.php`): see [docs/UPGRADING.md](docs/UPGRADING.md).
- **Third-party code:** CodeIgniter 4 (MIT), [Lucide](https://lucide.dev) icons (ISC), Sora font (OFL) – no CDN.

---

Made by Jan – [janrei.de](https://janrei.de)
