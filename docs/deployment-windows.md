# Deployment & Operations (Windows / XAMPP)

This is the production guide for running QR Scan on the **museum Windows PC**, served over the museum Wi‑Fi with XAMPP (Apache + PHP + MySQL).

Companion guide: `deployment.md` is the macOS version, useful for local development.

> **Why XAMPP and not IIS?** The `.htaccess` files in this project only work with **Apache**. IIS ignores them, which would expose `config.php`. XAMPP bundles Apache, so the protections work.

Replace `192.168.10.20` with the museum PC's LAN IP and `C:\museum\qr-scan` with wherever you put the project.

---

## 1. How it works

```text
Phone (museum Wi-Fi)  ──►  Museum PC: XAMPP (Apache + PHP + MySQL)
   scan QR                     http://192.168.10.20/
```

- Phones on the museum Wi‑Fi open `http://192.168.10.20/index.php?id=1`.
- Phones **not** on the museum Wi‑Fi cannot reach a `192.168.x.x` address, so the page won't load. That is the intended behaviour.
- The PC must stay on and awake whenever visitors scan.

---

## 2. Install XAMPP

1. Download the Windows installer from <https://www.apachefriends.org/>.
2. Install to the default location: `C:\xampp`.
3. Open the **XAMPP Control Panel** (`C:\xampp\xampp-control.exe`).
4. Click **Start** next to **Apache** and **MySQL**.
5. Test: open `http://localhost/` — you should see the XAMPP dashboard.

Useful paths:

| Item | Path |
|---|---|
| Web root | `C:\xampp\htdocs` |
| Apache config | `C:\xampp\apache\conf\httpd.conf` |
| Virtual hosts | `C:\xampp\apache\conf\extra\httpd-vhosts.conf` |
| PHP config | `C:\xampp\php\php.ini` |
| MySQL tools | `C:\xampp\mysql\bin` |
| phpMyAdmin | `http://localhost/phpmyadmin` |

---

## 3. Put the project on the PC

Copy the whole project folder (including `vendor/`) to, for example:

```text
C:\museum\qr-scan
```

Do **not** place it inside `C:\xampp\htdocs`. Serving it as the site root (below) is what makes the `.htaccess` rules for `/scripts`, `/vendor`, and `/rules` work.

---

## 4. Make Apache serve the project at the site root

Open `C:\xampp\apache\conf\httpd.conf` and change the `DocumentRoot` and its matching `<Directory>` block:

```apache
DocumentRoot "C:/museum/qr-scan/public"

<Directory "C:/museum/qr-scan/public">
    Options Indexes FollowSymLinks Includes ExecCGI
    AllowOverride All
    Require all granted
</Directory>
```

Notes:

- `AllowOverride All` is **required** — without it, the `.htaccess` files are ignored.
- Use forward slashes (`C:/museum/qr-scan`) or double backslashes in Apache config.
- This makes `http://192.168.10.20/` serve the app directly.

Save, then **Restart Apache** in the XAMPP Control Panel.

> If you must serve from a subfolder (e.g. `/qrscan`), the `config.php` protection still works, but the `/scripts`, `/vendor`, `/rules` block will not. Serving at the site root avoids that.

### Optional: use a hostname

If you prefer `http://museum-intranet.local/` instead of an IP, add a virtual host in `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

```apache
<VirtualHost *:80>
    ServerName museum-intranet.local
    DocumentRoot "C:/museum/qr-scan/public"
    <Directory "C:/museum/qr-scan/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Make sure `Include conf/extra/httpd-vhosts.conf` is uncommented in `httpd.conf`, and add the name to each phone's DNS or your router's DNS. Using the plain IP is simpler.

---

## 5. PHP settings

Open `C:\xampp\php\php.ini` and set:

```ini
display_errors = Off
log_errors = On
expose_php = Off
upload_max_filesize = 2M
post_max_size = 3M
```

Confirm these extensions are enabled (remove the leading `;` if needed). XAMPP enables most by default:

```ini
extension=mysqli
extension=pdo_mysql
extension=fileinfo
extension=gd
```

`gd` is required by the QR-code library; `fileinfo` is required for validating uploaded images.

Restart Apache after editing.

---

## 6. Create the database

XAMPP's MySQL has a `root` user with **no password** by default. Create the app database, a least-privilege user, and import the schema.

Open phpMyAdmin (`http://localhost/phpmyadmin`) → **SQL** tab, and run:

```sql
CREATE DATABASE IF NOT EXISTS digital_museum
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'qruser'@'localhost' IDENTIFIED BY 'CHANGE_ME';
GRANT SELECT, INSERT, UPDATE, DELETE ON digital_museum.* TO 'qruser'@'localhost';
FLUSH PRIVILEGES;
```

Then import the schema. Easiest via phpMyAdmin: select `digital_museum` → **Import** → choose `schema.sql` → **Go**.

Or from the command line (Command Prompt):

```bat
C:\xampp\mysql\bin\mysql.exe -u root digital_museum < C:\museum\qr-scan\schema.sql
```

If you have an older database, run the migration:

```bat
C:\xampp\php\php.exe C:\museum\qr-scan\scripts\migrations\migrate-audit-log.php
```

### Point the app at the database

Edit `config.php`:

```php
$DB_HOST = 'localhost';
$DB_NAME = 'digital_museum';
$DB_USER = 'qruser';
$DB_PASS = 'CHANGE_ME';                  // same password as above

$BASE_URL = 'http://192.168.10.20';      // the museum PC's LAN IP
```

### Create an admin login

```bat
C:\xampp\php\php.exe C:\museum\qr-scan\scripts\create-admin.php
```

It will prompt for a username and password (the password is hidden while typing).

---

## 7. Set a stable IP and open the firewall

### Static IP

Run `ipconfig` and note the **IPv4 Address** (e.g. `192.168.10.20`). Set a **DHCP reservation** on the museum router so the PC always gets the same IP — otherwise every printed QR code will break if the IP changes.

Put that same IP in `$BASE_URL`.

### Firewall

Windows Defender Firewall must allow inbound connections to Apache:

1. Open **Windows Defender Firewall with Advanced Security**.
2. **Inbound Rules** → **New Rule…** → **Port** → **TCP** → specific port `80` → **Allow the connection** → apply to **Private** (and Domain) → name it "QR Scan Apache".
3. The first time Apache starts, Windows may also show a prompt — tick **Private networks** and allow.

### Network profile

Set the museum Wi‑Fi to **Private**, or other devices will be blocked:

Settings → Network & Internet → Wi‑Fi → (your network) → **Network profile type** → **Private**.

### Keep the PC awake

Settings → System → Power & sleep → set **Sleep** to **Never** (at least while plugged in).

---

## 8. Start XAMPP automatically

So Apache and MySQL start when the PC boots:

1. Right-click the XAMPP Control Panel and **Run as administrator**.
2. Use **Config → Service and Port Settings**, then install **Apache** and **MySQL** as Windows services (there is a Service option per module).
3. Confirm they show as running services, then reboot to verify.

---

## 9. Verify the deployment

From another device on the museum Wi‑Fi, or on the PC itself:

```text
http://192.168.10.20/index.php?id=1     -> exhibit page
http://192.168.10.20/admin/login.php    -> admin login
```

Confirm the `.htaccess` protections are active:

```text
http://192.168.10.20/config.php     -> 403 Forbidden
http://192.168.10.20/schema.sql     -> 403 Forbidden
http://192.168.10.20/scripts/       -> 403 or 404
```

If those open instead of returning 403/404, `AllowOverride All` is not set (see section 4).

---

## 10. Optional: HTTPS

On a closed museum Wi‑Fi, plain HTTP is often acceptable. If you want HTTPS (for example because staff log in), XAMPP ships with OpenSSL:

```bat
cd C:\museum\qr-scan
mkdir certs

C:\xampp\apache\bin\openssl.exe req -x509 -newkey rsa:2048 -sha256 -days 825 -nodes ^
  -keyout certs\museum.key -out certs\museum.crt ^
  -subj "/C=MM/O=National Museum/CN=192.168.10.20" ^
  -addext "subjectAltName=IP:192.168.10.20"
```

Then enable SSL in Apache:

- In `httpd.conf`, uncomment `Include conf/extra/httpd-ssl.conf` and ensure `LoadModule ssl_module modules/mod_ssl.so` is enabled.
- In `httpd-ssl.conf` (or a vhost), point the certificate at your files:
  ```apache
  SSLCertificateFile "C:/museum/qr-scan/certs/museum.crt"
  SSLCertificateKeyFile "C:/museum/qr-scan/certs/museum.key"
  ```
- Restart Apache and browse `https://192.168.10.20/`.

Because it is self-signed, browsers warn until the certificate is trusted on each device (see the macOS guide for the trust steps; iOS/Android/macOS are similar). Update `$BASE_URL` to `https://...` and regenerate QR codes if you switch. Do not enable HSTS until every device trusts the certificate.

---

## 11. Backups on Windows

The Unix `scripts/backup.sh` does not run natively on Windows. Use **`scripts/backup.ps1`** (PowerShell) instead.

### 11.1 Create a backup user and credentials file

In phpMyAdmin:

```sql
CREATE USER IF NOT EXISTS 'qrbackup'@'localhost' IDENTIFIED BY 'CHANGE_ME';
GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER
  ON digital_museum.* TO 'qrbackup'@'localhost';
FLUSH PRIVILEGES;
```

Create `%USERPROFILE%\.my.cnf` (e.g. `C:\Users\You\.my.cnf`):

```ini
[client]
host=localhost
user=qrbackup
password=CHANGE_ME
```

Restrict access to it:

```powershell
icacls "$env:USERPROFILE\.my.cnf" /inheritance:r /grant:r "$env:USERNAME:(R)"
```

### 11.2 Run the backup

```powershell
powershell -ExecutionPolicy Bypass -File C:\museum\qr-scan\scripts\backup.ps1
```

Result:

```text
C:\Users\You\Backups\qr-scan\
├─ backup.log
├─ daily\
│  ├─ db-YYYY-MM-DD_HHMMSS.sql.gz
│  └─ uploads-YYYY-MM-DD_HHMMSS.zip
└─ weekly\
```

Overrides: `-BackupDir`, `-DbName`, `-DefaultsFile`, `-RetentionDailyDays`, `-RetentionWeeklyDays`, `-MysqlBin`, `-ProjectRoot`.

### 11.3 Schedule with Task Scheduler

1. Open **Task Scheduler** → **Create Basic Task**.
2. Name it `QR Scan backup`, trigger **Daily** at **2:00 AM**.
3. Action **Start a program**:
   - Program: `powershell.exe`
   - Arguments: `-ExecutionPolicy Bypass -File "C:\museum\qr-scan\scripts\backup.ps1"`
   - Start in: `C:\museum\qr-scan`
4. Finish, then open the task's properties and tick **Run whether user is logged on or not**.

### 11.4 Restore

Decompress the database dump and load it:

```powershell
$gz = [System.IO.File]::OpenRead('C:\Users\You\Backups\qr-scan\daily\db-YYYY-MM-DD_HHMMSS.sql.gz')
$out = [System.IO.File]::Create('C:\Users\You\Backups\qr-scan\daily\db-restore.sql')
$zip = New-Object System.IO.Compression.GZipStream($gz, [System.IO.Compression.CompressionMode]::Decompress)
$zip.CopyTo($out); $zip.Dispose(); $out.Dispose(); $gz.Dispose()

cmd /c "C:\xampp\mysql\bin\mysql.exe -u root digital_museum < C:\Users\You\Backups\qr-scan\daily\db-restore.sql"
```

Restore uploads:

```powershell
Expand-Archive -Path "C:\Users\You\Backups\qr-scan\daily\uploads-YYYY-MM-DD_HHMMSS.zip" `
  -DestinationPath "C:\museum\qr-scan" -Force
```

Test a restore into a throwaway database before you need it in an emergency. Keep an offsite copy (external drive, NAS, or encrypted cloud).

---

## 12. Operations checklist

- [ ] XAMPP installed; Apache + MySQL set as auto-start services
- [ ] Project copied to `C:\museum\qr-scan` (with `vendor/`)
- [ ] `DocumentRoot` points at the `public/` folder; `AllowOverride All` set
- [ ] `.htaccess` and `uploads/.htaccess` active (`config.php` returns 403)
- [ ] `php.ini`: `display_errors=Off`, `gd` + `fileinfo` enabled
- [ ] Database + least-privilege `qruser` created; `schema.sql` imported
- [ ] `config.php` updated (`$DB_*`, `$BASE_URL`)
- [ ] Admin account created
- [ ] Static IP / DHCP reservation; `$BASE_URL` matches
- [ ] Firewall allows port 80; Wi‑Fi profile set to **Private**
- [ ] Sleep disabled on the PC
- [ ] QR codes point at the correct IP
- [ ] Nightly `backup.ps1` task runs and writes `backup.log`
- [ ] A restore has been tested
- [ ] Offsite backup copy exists
