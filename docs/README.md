# QR Scan – Digital Museum Intranet Project

A lightweight **PHP** web application for the museum staff to manage exhibits, generate QR codes, and let visitors view exhibit information on the museum’s internal Wi‑Fi network.

## Folder structure
```
QR Scan/
├─ public/                # WEB ROOT – the only directory Apache serves
│   ├─ index.php          # visitor page: bilingual carousel + lightbox + related
│   ├─ admin/             # admin UI (login, dashboard, CRUD)
│   │   ├─ lib/           # shared admin code (NOT reachable as pages)
│   │   │   ├─ auth.php       # session, CSRF, login guard & rate limiting
│   │   │   ├─ i18n.php       # admin UI strings + language cookie (EN / Myanmar)
│   │   │   ├─ _header.php    # shared shell: <head>, sidebar, language switch
│   │   │   ├─ _footer.php    # shared shell: modal/confirm/toast hosts + scripts
│   │   │   └─ exhibit_files.php # validated image uploads + safe cleanup
│   │   ├─ login.php
│   │   ├─ logout.php
│   │   ├─ set_lang.php   # writes the admin_lang cookie and redirects back
│   │   ├─ index.php      # dashboard (stats + recent activity)
│   │   ├─ exhibits.php   # list + search (Add/Edit open a modal)
│   │   ├─ exhibit_form.php   # form fragment loaded into the modal (create/edit)
│   │   ├─ exhibit_save.php   # create + update handler
│   │   ├─ delete_exhibit.php # delete an exhibit (POST + CSRF, removes QR PNG)
│   │   ├─ generate_qr.php
│   │   └─ assets/        # admin CSS/JS + self-hosted Bootstrap 5
│   ├─ assets/            # visitor-page assets
│   │   ├─ css/visitor.css    # visitor-page styles (extracted from index.php)
│   │   ├─ js/visitor.js      # visitor-page behaviour (extracted from index.php)
│   │   ├─ fonts/             # self-hosted WOFF2 (EN + Myanmar)
│   │   └─ img/placeholder.svg
│   ├─ uploads/           # uploaded exhibit images + generated QR PNGs (writable)
│   │   └─ .htaccess      # no directory listing / PHP execution here
│   └─ .htaccess          # Options -Indexes
├─ config/
│   └─ config.php         # DB connection & basic settings (OUTSIDE the web root)
├─ docs/
│   ├─ deployment-windows.md # production guide: XAMPP on the museum Windows PC
│   ├─ deployment.md         # macOS Apache/PHP-FPM guide (dev reference)
│   ├─ PRD.md
│   └─ README.md
├─ scripts/               # CLI helpers
│   ├─ backup.sh          # DB + uploads backup (macOS/Linux, bash)
│   ├─ backup.ps1         # DB + uploads backup (Windows, PowerShell)
│   ├─ create-admin.php   # create/reset an admin or viewer account
│   └─ migrations/        # one-off schema upgrade scripts (idempotent)
│       ├─ migrate-audit-log.php # upgrade an old audit_log table
│       ├─ migrate-i18n-images.php # add Myanmar columns + exhibit_images table
│       └─ migrate-object-details.php # add object-detail columns
├─ rules/                 # editor rule: strict_types header on all PHP files
├─ vendor/                # Composer dependencies (endroid/qr-code)
├─ .htaccess              # safety net if DocumentRoot is mispointed at the root
├─ schema.sql             # MySQL schema (exhibits + exhibit_images + audit_log)
├─ composer.json          # PHP dependencies
└─ composer.lock
```

## Quick setup (macOS / Linux)
```bash
# Install PHP, MySQL and Composer if not present
brew install php mysql composer   # macOS (Homebrew)
# or on Debian/Ubuntu
sudo apt-get install php php-mbstring php-gd php-mysql mysql-server composer

# Clone / copy this project to the desired location
# (already here at /Users/minthant/Projects/Archaeology/QR Scan)

# Create the database
mysql -u root -p < schema.sql

# Upgrading an existing install? Migrate audit_log so delete entries survive
# (safe to run repeatedly; fresh installs already have the new schema)
php scripts/migrations/migrate-audit-log.php

# Upgrading an existing install? Add Myanmar columns + exhibit_images table
# and backfill one image per exhibit from the legacy image_path
php scripts/migrations/migrate-i18n-images.php

# Upgrading an existing install? Add the object-detail columns
php scripts/migrations/migrate-object-details.php

# Create the first login account (prompts for a password)
# role is optional and defaults to admin; use "viewer" for read-only staff
php scripts/create-admin.php curator admin

# Forgot the password? Reset it (keeps the same account):
# php scripts/create-admin.php curator admin --update

# Install PHP dependencies (qr code library)
composer install

# Edit config/config.php with your DB credentials and the server's LAN IP.

# Configure your web server (Apache or Nginx) to point DocumentRoot to this folder.
# Example Apache VirtualHost (adjust IP):
# <VirtualHost *:80>
#     ServerName museum-intranet.local
#     DocumentRoot "/Users/minthant/Projects/Archaeology/QR Scan/public"
#     <Directory "/Users/minthant/Projects/Archaeology/QR Scan/public">
#         AllowOverride All
#         Require all granted
#     </Directory>
# </VirtualHost>

# Restart the web server and browse to:
# http://<server‑LAN‑IP>/
```

## Operations

The museum server runs on **Windows with XAMPP (Apache)**. See **[deployment-windows.md](deployment-windows.md)** for the full production setup: installing XAMPP, serving the project at the site root, database + admin setup, firewall/static IP, HTTPS, and Windows Task Scheduler backups.

For local development on macOS, see **[deployment.md](deployment.md)**.

> `.htaccess` protections require **Apache**. Do not deploy under IIS, which ignores them.

Quick backup (pick your OS):

```bash
bash scripts/backup.sh          # macOS / Linux
```
```powershell
powershell -ExecutionPolicy Bypass -File scripts\backup.ps1   # Windows
```

Backups go to `~/Backups/qr-scan/{daily,weekly}` on macOS and `%USERPROFILE%\Backups\qr-scan` on Windows (7 daily + 35 weekly by default), and include both the database and the `uploads/` folder.

## Features (as per the PRD) 
- Core fields: name, description, image, historical period, origin.
- **Custom attributes** stored as a JSON column (`extra_attributes`).
- **Validated image uploads**: JPEG/PNG/WebP/GIF, 2 MB max, content-sniffed MIME and random filenames.
- **Admin-only management**: `/admin` requires a user with role `admin`; visitors do not log in and go straight to `index.php` from a QR scan.
- QR code generation (PNG) using `endroid/qr-code`.
- **Visitor page**: bilingual EN/Myanmar toggle (Myanmar default, remembered), multi-image auto-advancing carousel with swipe, a full-image lightbox (pinch/wheel/double-tap zoom, drag-to-pan, keyboard), shimmer skeletons, and a **related-exhibits** strip filtered by the same historical period.
- **Bilingual content**: `name_mm` / `description_mm` columns fall back to the English `name` / `description` when empty.
- **Multiple images per exhibit** via the `exhibit_images` table (`sort_order` controls carousel order).
- Daily DB + uploads backups with rotation via `scripts/backup.sh` (NFR‑6).
- Optional printer integration (NFR‑8) can be enabled later.

Feel free to ask for any of the individual source files (config, schema, admin pages, etc.) or to add more functionality!
