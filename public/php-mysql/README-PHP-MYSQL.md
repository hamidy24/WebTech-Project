# BRUTBOX & CO. — Portable PHP 8 + MySQL Backend Guide

Your live app inside AI Studio runs on **Node.js + Express + SQLite** (`server.ts` + `data/brutbox.db`) with the **Database Explorer** inside `admin.html#database`, and this `php-mysql/` folder provides the exact matching **PHP 8 + MySQL (PDO)** backend for Apache / XAMPP / Laragon / cPanel.

## 1. Create the MySQL Database & Import Data

1. Open **phpMyAdmin** (usually `http://localhost/phpmyadmin`).
2. Create a database named **`brutbox_db`** (`utf8mb4_unicode_ci`).
3. To populate both the schema **and** all 60 products, categories, reviews, orders, coupons, and customer accounts:
   - Log into the Admin Control Center (`admin.html#database`) and click **Export MySQL (.sql)** to download `brutbox-mysql-dump.sql`, **OR**
   - Import `php-mysql/schema.sql` directly into `brutbox_db` for a clean empty schema.

## 2. Configure MySQL Credentials

Edit `php-mysql/config/database.php` (or set server environment variables):

- `DB_HOST` (`127.0.0.1`)
- `DB_PORT` (`3306`)
- `DB_NAME` (`brutbox_db`)
- `DB_USER` (`root`)
- `DB_PASS` (`""` on default XAMPP)
- Optional: set `ADMIN_ID` and `ADMIN_PASSCODE` in Apache `SetEnv` / environment, or leave blank to claim your admin password on first visit to `admin-login.html`.

## 3. Deploy to XAMPP / Laragon / cPanel

1. Copy all files from `public/` (HTML, `css/`, `js/`, `images/`, `php-mysql/`) into your Apache web root (e.g. `C:\xampp\htdocs\brutbox\`).
2. Move or copy `php-mysql/.htaccess` to the web root `.htaccess` (make sure Apache `mod_rewrite` is enabled).
3. Open `http://localhost/brutbox/index.html` and `http://localhost/brutbox/admin-login.html`. All `/api/*` requests automatically route through `php-mysql/api/index.php` into MySQL via PDO prepared statements!
