# Syntraiq on-premise installation

Syntraiq can run on your own server, inside the factory network.
Two routes are supported: **Docker** (recommended, everything in one
package) and a **native** installation (existing PHP + MariaDB +
nginx environment).

## System mode: demo or live

The system runs in one of two modes, stored in the `app_mode` key of
the `settings` table; the safe default is **demo**:

- **Demo**: sample data, prefilled demo login and one-click role
  buttons on the login page, “Demo 2.0” labels.
- **Live**: empty master data, no demo login and no role buttons
  (also blocked server-side), live labels in the UI, in PDFs and in
  notifications.

Only the **jenci** super administrator can switch modes, in the
danger zone of the Settings page or from the command line (see
“Factory reset” below). Switching the flag alone deletes nothing;
going live properly uses the factory reset, which also removes the
demo users and tokens.

## Requirements

With Docker:

- Docker Engine + Compose plugin (Linux server or VM).
- About 2 GB RAM and 10 GB free disk (more with backups).
- Building the image needs internet access (base images, Composer
  packages); at runtime the system needs no internet (see “Offline”).

Native installation:

- PHP 8.1+ (8.3/8.4 recommended) with `pdo_mysql`, `mbstring`,
  `json`, `zip`, `gd`.
- MariaDB 10.6+ (or MySQL 8) with `utf8mb4`.
- nginx + PHP-FPM (Apache works too, but the bundled configuration
  targets nginx).
- Composer, to install the PDF generator (mPDF).
- For Korean PDFs, the Nanum Gothic font (`fonts-nanum` package,
  `/usr/share/fonts/truetype/nanum/`).

## Docker installation

```bash
cp .env.example .env
# Edit .env: strong DB_PASSWORD and DB_ROOT_PASSWORD,
# APP_MODE=live for a real start, APP_MODE=demo for a showcase.
docker compose up -d --build
```

- The UI is at `http://<server>:8080` (`APP_PORT`).
- On first start the installer runs automatically: it loads the
  schema into the empty database according to `APP_MODE` (with sample
  data in demo mode, without in live mode) and creates the **jenci**
  super administrator account.
- The initial jenci password is in the storage volume:
  `docker compose exec app cat storage/jenci-initial-password.txt`
  A password change is forced at first login; delete the file after:
  `docker compose exec app rm storage/jenci-initial-password.txt`
- `APP_MODE` applies to the first installation only. On an existing
  database the installer deletes nothing and switches no mode, no
  matter how often the container restarts.
- Data lives in the `db-data` volume (database) and the
  `app-storage` volume (backups, uploads, logs). Back these up.
- The database is not exposed externally; put the web port behind a
  firewall/reverse proxy. For HTTPS use your own reverse proxy (e.g.
  Caddy, nginx, Traefik) that sets `X-Forwarded-Proto: https`; the
  bundled nginx honours it, so the web port must not be directly
  reachable from outside.

## Native installation

```bash
composer install --no-dev
php tools/install.php --mode=live \
    --db-host=127.0.0.1 --db-name=syntraiq --db-user=syntraiq \
    --db-password='...' --company='Your Company Ltd.'
```

The installer checks the environment, writes `config.php` (0600),
creates the database (if permitted), loads the schema and creates
the jenci account; the initial password goes to
`storage/jenci-initial-password.txt` by default (0600, override with
`--jenci-password-file`). Environment variables work too: `DB_HOST`,
`DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_TIMEZONE`,
`APP_MODE`, `APP_COMPANY`.

Web server:

- The document root must be the `public/` directory only;
  `config.php`, `storage/` and `tools/` must not be web-accessible.
- The PHP-FPM user needs write access to `storage/` and its
  subdirectories.
- HTTPS is strongly recommended; the session cookie Secure flag is
  enabled automatically over HTTPS.

For a sample-data showcase use `--mode=demo`; to reseed later:
`php tools/seed.php` (warning: it drops and recreates tables,
including the jenci account; in live mode it refuses to run without
`--force-demo`).

## Updating

1. **Back up** (see below) — always, before updating.
2. New code: `git pull`; with Docker `docker compose up -d --build`,
   natively `composer install --no-dev`.
3. Run the migrations (idempotent, safe to run repeatedly):

   ```bash
   php tools/migrate-system.php
   php tools/migrate-industry.php
   # plus any other tools/migrate-*.php shipped with the release
   ```

   In live mode migrations only create schema; they never reload
   sample data.
4. Verify: log in, check the system mode on the Settings page (as
   jenci), download a PDF.

With Docker: `docker compose exec app php tools/migrate-system.php`.

## Backup and restore

Manual backup at any time:

```bash
php tools/factory-reset.php --backup-only
# Docker: docker compose exec app php tools/factory-reset.php --backup-only
```

The backup is a full SQL file (schema + data) in `storage/backups/`,
mode 0600. **It contains password hashes and machine token hashes**,
so treat it as sensitive data and copy it off the server (a volume
alone is not a backup).

Restore with the MariaDB client while the application is stopped:

```bash
mariadb -h <host> -u <user> -p <database> < syntraiq-backup-....sql
```

The backup does not include files under `storage/uploads/` or the
raw token list `storage/machine-tokens.txt`; copy those separately
if needed. For scheduled backups, run the command above from cron
with rotation of old backups.

## Factory reset and demo restore

Only the **jenci** super administrator can do this, in two ways:

- In the UI: Settings → Danger zone. Password plus typed
  confirmation are required (`NULLÁZÁS` for reset,
  `DEMO VISSZAÁLLÍTÁS` for demo restore). Other admins do not see
  the danger zone and cannot POST to it either.
- From the command line:

  ```bash
  php tools/factory-reset.php --confirm=NULLAZAS
  php tools/factory-reset.php --restore-demo --confirm=DEMO
  ```

Both operations create an automatic SQL backup first and show its
path afterwards. A reset deletes all business data, all users except
jenci, machine tokens and uploaded files, and switches to live mode.
A demo restore reloads the sample data, keeps the jenci account and
organisation settings, and switches to demo mode. The `settings`
table and the audit log (`system_events`) survive both operations;
every operation leaves an audit event.

## Offline operation and external dependencies

Honestly, what the system needs from outside:

- **At runtime: nothing.** No external API, CDN, web fonts or
  telemetry upload; the UI uses system fonts. Machine telemetry is
  inbound (machines send data to the system).
- **At install/update time** internet is needed for the Docker base
  images and Composer packages (mPDF and dependencies), unless you
  pre-download them and serve them from a local registry/mirror. The
  `vendor/` directory can also be bundled into an install package.
- **E-mail sending is not connected**: the Notifications page shows
  templates, and “sending” is simulated and logged in both modes
  (`storage/logs/mail.log`). Real SMTP integration is separate work.
- **PDF**: the mPDF library (vendor) plus the Nanum Gothic system
  font for Korean text. Other languages use mPDF's embedded font.
- **HTTPS certificates** are not part of the installation; use your
  own reverse proxy or internal CA.

## Troubleshooting

- Installer database error: check the `DB_*` values and that the DB
  user can reach the server (`bind-address`, grants).
- Blank page / 500: PHP error log and `storage/logs/`; common causes
  are `storage/` write permissions or a missing `vendor/`
  (composer install).
- Forgotten jenci password: there is no self-service reset; with
  server access set a new initial password in the database (update
  `users.password_hash` and set `must_change_password=1`).
