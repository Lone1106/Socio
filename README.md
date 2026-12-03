# Socio – lightweight club member management

**Built to run on the cheapest shared hosting.** Socio is a member management for clubs that needs nothing but
PHP and Apache – upload the files via FTP and you're done.

| Needs | Doesn't need |
|---|---|
| PHP ≥ 8.1 with `pdo_sqlite` | MySQL / database server – data lives in one SQLite file |
| Apache with `.htaccess` | Composer, Node, build step, framework |
| A writable folder | Cron jobs – housekeeping runs automatically during normal use |
| Mail via PHP `mail()` or SMTP | External services, CDNs, Google Fonts – no external requests at all |

## Features

- **Members:** create, edit, search, filter, sort; auto-assigned member numbers; exit date; privacy policy consent date
- **CSV import & export** (Excel-compatible, preview with row-by-row validation before anything is saved)
- **Login with 2FA** via e-mail code · roles **Administrator** and **Read-only**
- **GDPR helpers:** recycle bin (30 days), retention period with anonymisation of former members, change log
- **Duplicate warning**, **backup download**, dashboard with statistics
- **English / German**, dark mode, club name/logo/accent colour via the settings, accessible (WCAG 2.2 AA)

## Installation on a webhost

1. Upload all files except `.ddev/` and `config.php`.
2. Copy `config.sample.php` to `config.php`, enter your mail settings (SMTP or PHP `mail()`) and a `setup_password`.
3. Make `data/` and `uploads/` writable for PHP (SQLite also needs to write to the *folder*, not just the file).
4. Open the site and complete the setup with the setup password from `config.php`.
5. Check that `https://your-domain/data/socio.sqlite` and `/config.php` return **403**.
   If not, your host ignores `.htaccess` → set `data_dir` in `config.php` to a folder outside the web root
   (move `socio.sqlite` **and** `encryption.key` there). The dashboard also warns administrators if the database
   can be downloaded.
6. *Settings → Send test e-mail* – without working mail nobody can sign in.

## Configuration (`config.php`)

| Key | Meaning |
|---|---|
| `setup_password` | Required for the initial setup (min. 10 characters) – can be removed afterwards |
| `force_https` | Redirect to HTTPS (recommended) |
| `data_dir` | Folder for database, encryption key, sessions and logs – ideally outside the web root (default: `data/`) |
| `client_ip_header` | Only behind a proxy/CDN: header with the visitor's IP, e.g. `CF-Connecting-IP` (for the sign-in limits; also makes the proxy's `X-Forwarded-Proto` count) |
| `base_url` | Public address, e.g. `https://members.example.org` – for the HTTPS redirect and the default sender. Recommended (default: taken from the request) |
| `timezone` | Time zone for dates and the change log (default: `Europe/Berlin`) |
| `mail.transport` | `mail` (PHP mail()) or `smtp` with `mail.smtp.host/port/encryption/username/password` |
| `mail.from`, `mail.from_name` | Sender (default: `noreply@<domain>` / club name) |

Everything else (club name, logo, colour, language, retention period) is set in the app under *Settings*.

## Local development

```bash
ddev start && ddev launch    # https://socio.ddev.site
ddev launch -m               # Mailpit – login codes arrive here
```

## Good to know

- **Backup:** *Settings → Backup* downloads the complete database – or copy `data/socio.sqlite` and `uploads/`.
- **IBAN:** optional per member, stored encrypted with the key in `data/encryption.key` (created automatically, not part
  of the backup). **Keep a copy of this key in a safe place** – without it, IBANs can't be restored from a backup.
  If the key goes missing while IBANs are stored, Socio does not create a new one – restore the file instead.
  IBANs are shown masked, never exported or written to the change log. Socio does no payment processing.
- **Error log:** `data/logs/error-YYYY-MM.log` – readable via SFTP, blocked from the web.
- **Lost access:** another admin can recreate your account. Otherwise reset it on the server:
  ```bash
  php -r 'echo password_hash("NewPassword123", PASSWORD_DEFAULT);'
  sqlite3 data/socio.sqlite "UPDATE users SET password_hash='<hash>', role='admin', failed_logins=0, locked_until=NULL WHERE id=1; DELETE FROM login_throttle;"
  ```
- **Security:** bcrypt passwords, e-mail 2FA, brute-force protection (per IP address and account), CSRF protection, strict Content-Security-Policy,
  prepared statements, safe uploads, no web access to `data/`, `src/` and `config.php`.

## Customising

```
src/pages/        one file per page          assets/css/tokens.css      all colours (+ tokens-dark.css)
src/members.php   member fields              assets/css/*.css           one file per area, no build step
src/lang/de.php   German translations        src/view/email.php         e-mail template
```

- **Add a member field:** add a migration in `src/db.php` (next number, e.g. `6 => 'ALTER TABLE members ADD COLUMN birthday TEXT;'`),
  an entry in `member_field_definitions()` in `src/members.php` and the German label in `src/lang/de.php`.
  Form, validation and CSV import/export pick it up automatically.
- **Add a language:** copy `src/lang/de.php` (e.g. to `fr.php`), translate it and add it to `LANGUAGES` in `src/i18n.php`.
- **Change the design:** edit the CSS variables in `assets/css/tokens.css` – changes apply everywhere, no build needed.

---

Made by Jan – [janrei.de](https://janrei.de)
