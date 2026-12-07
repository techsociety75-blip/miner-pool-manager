# Miner Pool Manager – MM International practical task

A small Laravel app where a logged-in user manages his own mining machines
(name, IP, pool URL, worker) and changes the pool URL of **his own** miners only.
Every pool change is audited.

- Laravel 13 (task asked for 11+), PHP 8.3, SQLite by default (MySQL/Postgres work too)
- No auth/2FA packages – login, registration and TOTP are written by hand so the security logic is visible and tested

![tests](https://github.com/techsociety75-blip/miner-pool-manager/actions/workflows/tests.yml/badge.svg)

## Reviewer quick guide

**Result:** 34 tests, 146 assertions, all green on [GitHub Actions](https://github.com/techsociety75-blip/miner-pool-manager/actions) (every push). A deliberately broken branch, [`mutation-check`](https://github.com/techsociety75-blip/miner-pool-manager/tree/mutation-check), shows the ownership test going red when the check is removed.

| Task requirement | Done in | Proven by test |
|---|---|---|
| 1. Register / log in | [`Auth/RegisterController`](app/Http/Controllers/Auth/RegisterController.php), [`Auth/LoginController`](app/Http/Controllers/Auth/LoginController.php) | `test_user_can_register_and_log_in_without_2fa`, `test_login_is_rate_limited` |
| 1. 2FA (TOTP), built | [`Support/Totp`](app/Support/Totp.php) (RFC 6238), [`TwoFactorController`](app/Http/Controllers/TwoFactorController.php), `LoginController::verifyChallenge` | `test_matches_rfc_6238_test_vectors`, `test_password_alone_is_not_enough_when_2fa_is_on`, `test_a_used_code_cannot_be_replayed`, `test_secret_is_encrypted_in_the_database` |
| 2. Add miner (name, IP, pool URL, worker) | [`MinerController@store`](app/Http/Controllers/MinerController.php) | `test_adding_a_miner_sets_owner_from_session_not_from_input` |
| 2. Change pool of **own** miners only | [`MinerPolicy`](app/Policies/MinerPolicy.php) + `Gate::authorize()` → 403 | `test_user_cannot_change_another_users_miner`, `test_user_cannot_view_another_users_miner` |
| 2. Validate `stratum+tcp://` / `stratum+ssl://` | [`Rules/StratumUrl`](app/Rules/StratumUrl.php) | `test_invalid_pool_url_is_rejected` (9 bad cases) |
| 2. Rate-limit the endpoint | [`AppServiceProvider`](app/Providers/AppServiceProvider.php) `pool-updates` (10/min per user), [`routes/web.php`](routes/web.php) | `test_pool_update_endpoint_is_rate_limited` |
| 2. Audit log: user, time, old, new, IP | [`pool_change_logs` migration](database/migrations/2026_12_07_000200_create_miners_table.php), [`PoolChangeLog`](app/Models/PoolChangeLog.php) (append-only), written in a locked transaction | `test_owner_can_change_pool_and_change_is_audited`, `test_audit_log_rows_cannot_be_edited` |
| 3. Avatar: PHP renamed to `.jpg` can never run | [`AvatarController`](app/Http/Controllers/AvatarController.php) + [`Support/ImageSanitizer`](app/Support/ImageSanitizer.php) | `test_php_file_renamed_to_jpg_is_rejected`, `test_jpeg_with_hidden_php_payload_is_neutralised`, `test_avatar_is_stored_outside_public_and_served_safely` |
| 4. Feature tests (other user's miner, fake image) | [`tests/Feature`](tests/Feature) | all of the above |
| Part 2 – code review + fixed version | [`CODE_REVIEW.md`](CODE_REVIEW.md) | – |
| Part 3 – Ubuntu deploy + backups the web server can't read/delete | [below](#part-3--deploy-on-a-fresh-ubuntu-server-and-backups-the-web-server-cannot-touch) | – |
| Part 4 – AI workflow, real AI mistake and how it was caught | [below](#part-4--ai-workflow) | `test_unknown_email_and_wrong_password_look_the_same` |

**Key security choices in one line each**
- Ownership is checked by a Policy before validation, so another user's miner returns 403 and nothing is changed or logged.
- Uploads are re-encoded by GD and stored outside the web root under a random name, so no uploaded byte can ever be executed.
- 2FA codes are claimed with one atomic UPDATE, so a code works once even under parallel requests, and login takes the same path for known and unknown emails.

## Run it

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve          # http://localhost:8000 → Register
php artisan test           # all tests
```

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

**Tool:** Claude Code (Anthropic). I used it in two roles:

1. **Builder** – to write the code and tests from the task requirements.
2. **Attacker** – after each part was built, I asked it to *break* the app: "act as an attacker, how
   would you change someone else's miner / run code through the upload / get past 2FA?" Every attack
   it suggested became a test that must fail safely:

| Attack tried | Result | Test |
|---|---|---|
| Change another user's miner by editing the id in the URL (IDOR) | 403, nothing changed, nothing logged | `test_user_cannot_change_another_users_miner` |
| Send `user_id` in the form to create a miner for someone else | ignored, owner always comes from the session | `test_adding_a_miner_sets_owner_from_session_not_from_input` |
| `shell.php` renamed to `avatar.jpg` | rejected (real type is `text/x-php`) | `test_php_file_renamed_to_jpg_is_rejected` |
| Real JPEG with PHP code appended (polyglot) | image re-encoded, payload gone | `test_jpeg_with_hidden_php_payload_is_neutralised` |
| SVG with JavaScript | rejected | `test_svg_and_html_are_rejected` |
| Pool URL tricks (`http://`, credentials, paths, bad IP, `javascript:`) | rejected | `test_invalid_pool_url_is_rejected` (9 cases) |
| Flood the pool endpoint / brute-force the login | 429 after the limit | `test_pool_update_endpoint_is_rate_limited`, `test_login_is_rate_limited` |
| Log in with password only when 2FA is on; re-use an old 2FA code | blocked | `test_password_alone_is_not_enough_when_2fa_is_on`, `test_a_used_code_cannot_be_replayed` |
| Edit the audit log to hide a change | refused | `test_audit_log_rows_cannot_be_edited` |

**A real example where the AI got it wrong, and how I caught it:**
The attacker review found a weakness in the AI's *own* login code. The first version did
`if (! $user || ! Hash::check($password, $user->password))`. It looks correct and all tests passed – but for an
email that does not exist, PHP skips the bcrypt check, so the reply is much faster. By timing replies an
attacker can find out which emails are registered (user enumeration). The fix always runs exactly one bcrypt
check. The AI's **first fix was also wrong**: it called `Hash::make()` on every request, which made unknown
emails *slower* instead of faster – still a timing leak. I caught that by asking "what does each path cost?"
and fixed it by caching the dummy hash. A test now checks both cases return the same error.

**How I check the tests themselves:** a test only helps if it can fail. On a throw-away branch
(`mutation-check`, kept so the red run is visible under Actions) I deleted the ownership check
(`Gate::authorize('updatePool', $miner)`): CI went red on exactly `user cannot change another users miner`
(31 passed, 1 failed).

**My rule with AI:** I don't trust code because it looks right. Every security rule needs a test that fails
when the protection is removed, and I use the AI to attack the code as hard as it builds it.
