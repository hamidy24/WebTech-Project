# BRUTBOX & CO. — Quick Start (Windows 11 + XAMPP)

Six steps, about ten minutes. Everything runs offline on your own machine.

---

## 1. Install XAMPP

Install XAMPP with **PHP 8.1 or newer**. Open the XAMPP Control Panel and
start **Apache** and **MySQL**.

## 2. Enable the PHP extensions

Open `C:\xampp\php\php.ini` (XAMPP Control Panel → Config → PHP (php.ini)) and
make sure these lines have **no** leading semicolon:

```ini
extension=pdo_mysql
extension=mbstring
extension=fileinfo
extension=gd
extension=openssl
```

In the same file raise the upload limits (the Product Studio accepts 15 MB photos):

```ini
upload_max_filesize = 16M
post_max_size = 32M
max_file_uploads = 24
```

Also open `C:\xampp\apache\conf\httpd.conf` and make sure this line is not commented:

```apache
LoadModule rewrite_module modules/mod_rewrite.so
```

Restart Apache from the Control Panel.

## 3. Copy the project

Copy this whole folder into `C:\xampp\htdocs\` so that it becomes:

```
C:\xampp\htdocs\brutbox\
```

## 4. Create the database

Open `http://localhost/phpmyadmin` → **New** → database name `brutbox_db`,
collation `utf8mb4_unicode_ci` → **Create**.

Select `brutbox_db`, open the **Import** tab, and import these files **in order**:

1. `database/schema.sql` — the 40 tables
2. `database/seed.sql` — categories, colours, sizes, coupons
3. `database/catalog.sql` — 60 products, 330 size/colour variants, 150 reviews
4. `database/demo_orders.sql` — 45 demo orders (optional, but it fills the dashboard charts)

## 5. Create the `.env` file

In the project root, copy `.env.example` and rename the copy to `.env`.
Open it and set your MySQL login. On a default XAMPP install this is:

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=brutbox_db
DB_USER=root
DB_PASS=
```

## 6. Open the site

```
Storefront       http://localhost/brutbox/public/
Admin panel      http://localhost/brutbox/public/admin/login
Storeboy portal  http://localhost/brutbox/public/storeboy/login
```

The first time you open the admin page there is no admin account yet, so the
page shows a **first-run setup** form. Pick your own admin ID and password
there — nothing is hardcoded.

---

## If something does not work

Run this from the project folder in a terminal (`cmd`), it checks every
requirement above and tells you exactly what is missing:

```cmd
C:\xampp\php\php.exe scripts\check_environment.php
```

Common issues:

| Symptom | Cause |
|---|---|
| Page shows PHP code instead of the site | You opened the file directly. Always use `http://localhost/...` |
| "404 Not Found" on `/products` | `mod_rewrite` is off, or `AllowOverride All` is not set for `htdocs` |
| Database connection error | `.env` is missing, or `DB_USER` / `DB_PASS` do not match your MySQL |
| Port 3306 already in use | A separate MySQL service is running. Stop it, or change `DB_PORT` |
| Shop page shows no products | `database/catalog.sql` was not imported |

Full details, including the Apache VirtualHost setup for a clean
`http://brutbox.local/` address, are in **README_BACKEND_SETUP.md**.
