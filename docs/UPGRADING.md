# Updating from a version before CodeIgniter

Versions before the move to CodeIgniter kept their code in `src/` and their settings in `config.php`. Your database
and the club settings are taken over as they are; the schema is recognised and not changed.

1. Download a backup (*Settings → Backup*) and keep a copy of `data/`, `uploads/` and `config.php`.
2. Install the new version (README → Setup → Webhost, steps 1–4). Transfer your settings from `config.php` to `.env`:

   | `config.php` | `.env` |
   |---|---|
   | `base_url` | `app.baseURL` (now required, with a trailing slash) |
   | `force_https` | `app.forceGlobalSecureRequests` |
   | `timezone` | `app.appTimezone` |
   | `setup_password`, `hsts`, `data_dir` | `socio.setupPassword`, `socio.hsts`, `socio.dataDir` |
   | `client_ip_header` | `socio.clientIpHeader` plus the proxy's addresses in `socio.trustedProxies` |
   | `mail.transport`, `mail.from`, `mail.from_name` | `email.protocol`, `email.fromEmail`, `email.fromName` |
   | `mail.smtp.host/port/encryption/username/password/timeout` | `email.SMTPHost/SMTPPort/SMTPCrypto/SMTPUser/SMTPPass/SMTPTimeout` (`none` → `''`) |

   Leave `encryption.key` empty: the update creates the new IBAN key and writes it into `.env` (so make `.env`
   writable for PHP for the first request – or run `php spark key:generate` yourself). Keep a copy of `.env`.
3. Move the logo files (`uploads/logo-…`) to `public/uploads/`, and `data/socio.sqlite` **and** `data/encryption.key`
   to `writable/data/`. (If `socio.dataDir` is set, the data stays where it is.)
4. Open the site once: stored IBANs are converted to the new key from `encryption.key` in `.env` – this needs the old key
   file `encryption.key` in the data folder. Until both keys are there, the site shows an error (details in the log).
5. Only then delete the old `src/`, `assets/`, `uploads/` and `data/` folders, `config.php`, `config.sample.php` and the
   old key file `writable/data/encryption.key`.
6. Everyone has to sign in once more; old links (`index.php?p=…`, e.g. bookmarks) keep working.
