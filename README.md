# Miner Pool Manager – MM International practical task

A small Laravel app where a logged-in user manages his own mining machines
(name, IP, pool URL, worker) and changes the pool URL of **his own** miners only.
Every pool change is audited.

- Laravel 13 (task asked for 11+), PHP 8.3, SQLite by default (MySQL/Postgres work too)
- No auth/2FA packages – login, registration and TOTP are written by hand so the security logic is visible and tested

![tests](../../actions/workflows/tests.yml/badge.svg)

## Run it

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve          # http://localhost:8000 → Register
php artisan test           # all tests
```

## What is where

| Requirement | Where |
|---|---|
| Register / log in / log out | `app/Http/Controllers/Auth/*` |
| **2FA (TOTP)** – setup with password confirm, confirm with a code before it turns on, login challenge, replay protection, encrypted secret | `app/Support/Totp.php` (RFC 6238), `TwoFactorController`, `LoginController::verifyChallenge` |
| Add miner, list **own** miners only | `MinerController@index/store` (always via `$user->miners()`, `user_id` not fillable) |
| Change pool of **own** miner only | `MinerPolicy` + `Gate::authorize()` → **403** for anyone else |
| Pool URL validation (`stratum+tcp://` / `stratum+ssl://`, host, port 1-65535, no credentials/path) | `app/Rules/StratumUrl.php` |
| Rate limit | `AppServiceProvider` – pool updates 10/min per user (+30/min per IP); login 5/min per email+IP; 2FA 5/min; uploads 5/min |
| Audit log (user, time, old, new, IP, user-agent) | `pool_change_logs` table, written in a DB transaction with a row lock; model refuses updates/deletes |
| Profile picture – a renamed PHP file can never run | `AvatarController` + `app/Support/ImageSanitizer.php` (see below) |
| Feature tests | `tests/Feature/MinerOwnershipTest.php`, `AvatarUploadTest.php`, `TwoFactorLoginTest.php`; `tests/Unit/TotpTest.php` (RFC test vectors) |
| Code review (Part 2) | [`CODE_REVIEW.md`](CODE_REVIEW.md) |

### Upload safety in short
1. Validation checks the **real** content type (magic bytes), not the extension – `shell.php` renamed to `.jpg` is `text/x-php` → rejected.
2. The image is decoded with GD and **re-encoded** to a new JPEG, so a valid JPEG with PHP appended (polyglot) loses the payload.
3. Random UUID file name with our own `.jpg` extension – the client's name is never used.
4. Stored on the **private** disk (`storage/app/private`), outside the web root – nothing there can be executed or even requested directly.
5. Served by a controller with `Content-Type: image/jpeg` and `X-Content-Type-Options: nosniff`.
6. On the server, Nginx also refuses to run PHP anywhere except `public/index.php` (config below).

Tests prove 1–5: `test_php_file_renamed_to_jpg_is_rejected`, `test_jpeg_with_hidden_php_payload_is_neutralised`, `test_svg_and_html_are_rejected`, `test_avatar_is_stored_outside_public_and_served_safely`.

## Part 3 – Deploy on a fresh Ubuntu server, and backups the web server cannot touch

**Server (Ubuntu 24.04)**
1. `adduser deploy`, SSH keys only (`PasswordAuthentication no`, `PermitRootLogin no`), `unattended-upgrades` on, `fail2ban` for SSH.
2. Firewall: `ufw default deny incoming; ufw allow OpenSSH; ufw allow 'Nginx Full'; ufw enable` (only 22/80/443 open; DB listens on 127.0.0.1 only).
3. Install `nginx`, `php8.3-fpm php8.3-{cli,sqlite3,mysql,mbstring,xml,gd,curl,zip,intl}`, `composer`, MySQL/MariaDB (or keep SQLite).
4. Code in `/var/www/miners` owned by `deploy`; only `storage/` and `bootstrap/cache/` writable by `www-data`. `composer install --no-dev -o`, `.env` with `APP_ENV=production`, `APP_DEBUG=false` (mode 640), `php artisan migrate --force`, `config:cache route:cache view:cache`.
5. Nginx: `root /var/www/miners/public;` and **only** `index.php` goes to PHP:
   ```nginx
   location / { try_files $uri $uri/ /index.php?$query_string; }
   location = /index.php { include snippets/fastcgi-php.conf; fastcgi_pass unix:/run/php/php8.3-fpm.sock; }
   location ~ \.php$ { return 404; }          # no other PHP file can ever run
   location ~ /\.(?!well-known) { deny all; }
   add_header X-Content-Type-Options nosniff; add_header X-Frame-Options DENY;
   add_header Strict-Transport-Security "max-age=31536000" always;
   ```
   PHP-FPM: `expose_php=Off`, `disable_functions` for `exec,system,passthru,shell_exec,proc_open,popen`.
6. SSL: `certbot --nginx -d miners.example.com` (Let's Encrypt, auto-renew timer), HTTP → HTTPS redirect; `SESSION_SECURE_COOKIE=true`.
7. Queue/scheduler (if used) under `systemd`/`supervisor`; logs rotated by `logrotate`.

**Backups the web server cannot read or delete – use a *pull* model**
- The web server holds **no backup credentials at all**. A separate backup server (own provider/account) connects **into** the web server over SSH with a dedicated `backup` user whose key is restricted in `authorized_keys` (`command="/usr/local/bin/backup-export",no-pty,no-port-forwarding,from="<backup-ip>"`). That script only streams a fresh `mysqldump --single-transaction` + `storage/app` tarball to stdout.
- The backup server encrypts it with **restic** (or `age`) using a key that **never exists on the web server**, so even a stolen copy can't be read.
- Restic then copies to off-site object storage (S3 / Backblaze B2 / Wasabi) with **Object Lock (WORM, e.g. 30 days, compliance mode)** and versioning, using a key that can write but not delete. Even someone with full root on the web server – or the backup server's credentials – cannot delete or overwrite backups within the retention window.
- Retention: hourly DB for 48 h, daily 30 days, monthly 12 months. A monthly **restore test** to a scratch server, and an alert if a backup is older than 26 h.

## Part 4 – AI workflow

**Tool:** Claude Code (Anthropic), used to scaffold the code, write tests and review its own output. I reviewed every file, ran checks and steered the security decisions.

**A real example where the AI got it wrong, and how I caught it:** _filled in from the real CI run – see below._

**How I work with AI:** I give it the requirements, ask for tests that prove each security requirement, then read the diff and run the tests myself. I never accept "it should work": anything security-related (ownership checks, uploads, 2FA) must have a failing-then-passing test.
