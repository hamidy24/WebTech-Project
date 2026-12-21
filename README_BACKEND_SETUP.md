# BRUTBOX & CO. — PHP 8.1+ MVC & MySQL 8.4 / MariaDB Backend Setup Guide

This guide covers installing, configuring, and verifying the **BRUTBOX & CO.** plain PHP 8.1+ MVC (`PDO_MYSQL`) application on **Windows 11 + XAMPP** (or any Apache 2.4 + PHP 8.1+ + MySQL 8.0/8.4 or MariaDB 10.6+ server).

> **This project runs on PHP alone.**
> - There is no Node.js, npm, Composer, or build step. Apache + PHP + MySQL is the whole stack.
> - `public/index.php` serves every browser page; `public/api/v1/index.php` serves the JSON API.
> - Web fonts are served from `public/assets/fonts/`, so the storefront looks identical with no internet connection.

---

## 1. Prerequisites & Required PHP Extensions

Ensure PHP **8.1, 8.2, or 8.3+** is active and these extensions are enabled in `php.ini` (remove the leading `;` semicolon if commented out):

- `extension=pdo_mysql` (PDO MySQL driver)
- `extension=mbstring` (UTF-8 string handling)
- `extension=json` (built-in in PHP 8+)
- `extension=fileinfo` (MIME inspection for bulk media uploads)
- `extension=gd` (image dimension inspection / processing)
- `extension=openssl` (CSPRNG tokens & password hashing)

Also enable Apache `mod_rewrite` in `C:\xampp\apache\conf\httpd.conf`:

```apache
LoadModule rewrite_module modules/mod_rewrite.so
```

Verify every `<Directory>` block serving your project permits `.htaccess`:

```apache
AllowOverride All
```

---

## 2. Folder Layout & DocumentRoot Options (XAMPP `htdocs` vs. VirtualHost)

The application supports **two** Apache hosting layouts automatically via `Bootstrap::detectBasePath()` in PHP and `APP_BASE` detection in `public/assets/js/admin-core.js`:

### Option A: Quick XAMPP Subfolder (`C:\xampp\htdocs\brutbox`)
1. Copy the entire project folder into `C:\xampp\htdocs\brutbox\`.
2. The root `.htaccess` blocks direct HTTP access to `/config`, `/core`, `/controllers`, `/models`, `/services`, `/middleware`, `/views`, `/database`, `/scripts`, `/storage`, `.env`, and `server.ts`.
3. Open your browser to:
   - Storefront: `http://localhost/brutbox/public/` (or configure VirtualHost below for `/`)
   - Admin Control Center: `http://localhost/brutbox/public/admin/login`
   - Storeboy Portal: `http://localhost/brutbox/public/storeboy/login`

### Option B: Recommended Apache VirtualHost (`public/` as `DocumentRoot`)
For clean root URLs (`http://brutbox.local/`) without exposing parent MVC directories:

1. Edit `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

```apache
<VirtualHost *:80>
    ServerName brutbox.local
    DocumentRoot "C:/xampp/htdocs/brutbox/public"
    <Directory "C:/xampp/htdocs/brutbox/public">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

2. Add `127.0.0.1 brutbox.local` to `C:\Windows\System32\drivers\etc\hosts` (as Administrator).
3. Restart Apache from the **XAMPP Control Panel**.
4. Browse:
   - Storefront: `http://brutbox.local/`
   - Shop & PDP: `http://brutbox.local/products`, `http://brutbox.local/products/p-uw-01`
   - Admin Sign In: `http://brutbox.local/admin/login`
   - Storeboy Sign In: `http://brutbox.local/storeboy/login`

> **Never open templates via `file://...`!** Always browse via `http://localhost/...` or `http://brutbox.local/...` so sessions, cookies, CSRF tokens, and `/api/v1/` calls work properly.

---

## 3. Resolving MySQL 8.4 vs. XAMPP MariaDB Port `3306` Conflicts

Windows machines with standalone **MySQL 8.4** AND **XAMPP (MariaDB)** often collide on port `3306`:

- **If using standalone MySQL 8.4**: Stop MariaDB inside XAMPP Control Panel, confirm the Windows `MySQL84` service is running on `3306` (or `3307`), and set `DB_PORT=3306` (or `3307`) in `.env`.
- **If using XAMPP MariaDB**: Open XAMPP Control Panel -> **Config** next to MySQL (`my.ini`) -> verify `port=3306` (or change to `3307` if MySQL 8.4 uses `3306`), and update `DB_PORT` in `.env` to match.
- Set `DB_HOST=127.0.0.1` (prefer TCP over `localhost` socket ambiguities on Windows).

---

## 4. Environment Configuration (`.env`)

1. Copy `.env.example` to `.env` in the project root:

```cmd
copy .env.example .env
```

2. Edit `.env` with your local credentials:

```ini
APP_ENV=development
APP_DEBUG=true

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=brutbox_db
DB_USER=root
DB_PASS=

SESSION_NAME=BRUTBOXSESSID
SESSION_LIFETIME=7200
ADMIN_SESSION_TTL=1800
ADMIN_MAX_SESSIONS=3

UPLOAD_MAX_BYTES=15728640
STAGING_MAX_BATCH=24
GALLERY_MAX_PHOTOS=8
RECOMMENDED_IMAGE_SIZE=1200x1200
```

3. Verify `php.ini` upload settings (`C:\xampp\php\php.ini`) support single uploads up to `UPLOAD_MAX_BYTES` (`15M`) and chunked batches:

```ini
file_uploads = On
upload_max_filesize = 16M
post_max_size = 32M
max_file_uploads = 24
```

**Security rules:**
- **Never commit `.env` to Git** (`.gitignore` already excludes `.env`).
- **Keep `APP_DEBUG=false` when `APP_ENV=production`** (startup validation suppresses PHP debug errors in production).
- **Never expose database credentials to frontend JS or HTTP JSON responses.**

---

## 5. Creating the MySQL Database & Importing Data

Create a database named `brutbox_db` (character set `utf8mb4`), then import the four
SQL files **in this exact order**. You can do this entirely in phpMyAdmin
(Import tab) — no command line needed.

| Order | File | What it creates | Required? |
|-------|------|-----------------|-----------|
| 1 | `database/schema.sql` | All 40 tables, keys and indexes | Yes |
| 2 | `database/seed.sql` | Categories, colours, sizes, attributes, coupons | Yes |
| 3 | `database/catalog.sql` | 60 products, 330 variants, photos, QR codes, 150 reviews | Yes |
| 4 | `database/demo_orders.sql` | 45 demo orders over 14 days, so dashboard charts have data | Optional |

From the command line instead:

```powershell
mysql -h 127.0.0.1 -P 3306 -u root -p -e "CREATE DATABASE brutbox_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -h 127.0.0.1 -P 3306 -u root -p brutbox_db < database/schema.sql
mysql -h 127.0.0.1 -P 3306 -u root -p brutbox_db < database/seed.sql
mysql -h 127.0.0.1 -P 3306 -u root -p brutbox_db < database/catalog.sql
mysql -h 127.0.0.1 -P 3306 -u root -p brutbox_db < database/demo_orders.sql
```

The demo orders are all tagged `source = 'demo'`. Remove them at any time with
`DELETE FROM orders WHERE source = 'demo';` — real storefront orders are untouched.

### Creating the first admin account

Open `http://localhost/brutbox/public/admin/login` in a browser. The first time
there is no admin in the database, the page shows a **first-run setup** form:
choose an admin ID and a strong password there. No command line is required.

## 6. CLI Verification & Setup Scripts

Run the bundled PHP CLI helpers from the project root (`C:\xampp\htdocs\brutbox`):

```powershell
# 1. Check .env validation, php.ini upload settings, PHP extensions, writable dirs, and MySQL connection
php scripts/check_environment.php

# 2. Import the catalogue into MySQL (idempotent; same result as catalog.sql)
php scripts/import_catalog.php --dry-run
php scripts/import_catalog.php

# 3. Create an Admin account (the script prompts for the password; it is never
#    passed on the command line, so it cannot end up in your shell history)
php scripts/create_admin.php admin1 owner

# 4. Backfill variant QR codes and add a Storeboy account
php scripts/backfill_qr_codes.php
php scripts/seed_storeboy.php storeboy1 "YourStrong#Pass1" "Warehouse Storeboy"

# 5. Optional demo order history for the dashboard charts
php scripts/seed_demo_orders.php
php scripts/seed_demo_orders.php --clear      # removes them again

# 6. Clean abandoned staging uploads older than 24 hours
php scripts/cleanup_staging.php
```

---

## 7. Health Check, Media Rules & Admin / Storeboy Governance

1. Verify API connectivity in a browser or PowerShell:
   - `http://brutbox.local/api/v1/health` -> HTTP `200`, `"ok": true`, `"engine": "PHP 8 + PDO MySQL"`, non-secret `limits`.
2. **3-Admin Concurrent Session Governance**:
   - Up to `ADMIN_MAX_SESSIONS` (`3`) admins can stay signed in concurrently via atomic MySQL transactions (`SELECT ... FOR UPDATE`), with auto-expiration after `ADMIN_SESSION_TTL` (`1800` seconds).
3. **Chunked Media Staging & Gallery Rules**:
   - Server validates extension (`jpg`, `jpeg`, `png`, `webp`), `finfo` MIME type, byte size (`<= 15 MB`), and dimensions (`1200x1200` recommended).
   - Staging supports up to `24` images via sequential chunks; published products allow max `8` gallery photos.
4. **STOREBOY Isolated QR Stock Checker**:
   - Accessible from the storefront `ADMIN` dropdown (`STOREBOY` -> `/storeboy/login`) or directly at `/storeboy/login`.
   - Enforces read-only Storeboy role permissions via `StoreboyMiddleware::guard()`; cannot access Admin APIs, edit products, modify stock, or inspect customer records or `cost_price`.
