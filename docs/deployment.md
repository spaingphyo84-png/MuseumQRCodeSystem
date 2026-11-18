# Deployment & Operations (macOS)

> **Note:** the museum production server is Windows/XAMPP. For deployment, use **[deployment-windows.md](deployment-windows.md)**. This macOS guide is kept for local development and reference.

This guide covers running QR Scan on a museum LAN from a macOS host:

1. Apache + PHP-FPM + MySQL
2. HTTPS with a self-signed certificate or an internal CA
3. Blocking web access to sensitive files
4. Nightly database + uploads backups with rotation
5. Restore testing and an operations checklist

Replace `192.168.10.20` and the project path with your own values. The examples use `/opt/homebrew` (Apple Silicon); on Intel Macs use `/usr/local`.

---

## 1. Development vs production

For local development:

```bash
cd "/Users/minthant/Projects/Archaeology/QR Scan"
php -S 127.0.0.1:8000 -t public
```

For LAN testing only:

```bash
php -S 0.0.0.0:8000 -t public
```

The built-in PHP server is **not** for production: it has no TLS, ignores `.htaccess`, and handles one request at a time. Use Apache for the real deployment.

---

## 2. Install the web stack

```bash
brew install httpd php mysql
brew services start mysql
brew services start php
brew services start httpd
```

Find your Homebrew prefix and Apache config:

```bash
brew --prefix
# /opt/homebrew  (Apple Silicon)
# /usr/local     (Intel)

grep -E '^(Listen|User|Group)' "$(brew --prefix)/etc/httpd/httpd.conf"
```

Check that PHP-FPM is running:

```bash
lsof -nP -iTCP:9000 -sTCP:LISTEN
```

Check your LAN IP:

```bash
ipconfig getifaddr en0
ipconfig getifaddr en1   # Wi-Fi may be en1 depending on the Mac
```

### 2.1 Homebrew ports

Homebrew Apache listens on **8080** by default. Binding to ports 80/443 requires starting it as root:

```bash
sudo brew services start httpd
```

If you prefer not to do that, keep `8080` for HTTP and `8443` for HTTPS. The examples below use `8080`/`8443`; change them consistently if you switch.

### 2.2 Enable Apache modules

Edit `$(brew --prefix)/etc/httpd/httpd.conf` and remove the leading `#` from:

```apache
LoadModule proxy_module lib/httpd/modules/mod_proxy.so
LoadModule proxy_fcgi_module lib/httpd/modules/mod_proxy_fcgi.so
LoadModule ssl_module lib/httpd/modules/mod_ssl.so
```

Set your `Listen` lines. If you keep the Homebrew ports:

```apache
Listen 192.168.10.20:8080
Listen 192.168.10.20:8443
```

Enable the vhosts file:

```apache
Include /opt/homebrew/etc/httpd/extra/httpd-vhosts.conf
```

### 2.3 Apache vhosts

Edit `$(brew --prefix)/etc/httpd/extra/httpd-vhosts.conf`:

```apache
<VirtualHost *:8080>
    ServerName museum-intranet.local
    Redirect permanent / https://museum-intranet.local:8443/
</VirtualHost>

<VirtualHost *:8443>
    ServerName museum-intranet.local
    DocumentRoot "/Users/minthant/Projects/Archaeology/QR Scan/public"

    SSLEngine on
    SSLCertificateFile "/Users/minthant/Projects/Archaeology/QR Scan/certs/museum.crt"
    SSLCertificateKeyFile "/Users/minthant/Projects/Archaeology/QR Scan/certs/museum.key"

    <Directory "/Users/minthant/Projects/Archaeology/QR Scan/public">
        AllowOverride All
        Require all granted
    </Directory>

    <FilesMatch \.php$>
        SetHandler "proxy:fcgi://127.0.0.1:9000"
    </FilesMatch>

    ErrorLog "/opt/homebrew/var/log/httpd/qrscan-error_log"
    CustomLog "/opt/homebrew/var/log/httpd/qrscan-access_log" common
</VirtualHost>
```

Important:

- `AllowOverride All` is required for the `.htaccess` protections in this repo.
- The `ServerName` and redirect must match the exact host you put in `$BASE_URL` and your QR codes. If you scan by IP, use the IP in the redirect.
- If a device cannot resolve `museum-intranet.local`, add an `/etc/hosts` entry or use the IP everywhere:
  ```apache
  Redirect permanent / https://192.168.10.20:8443/
  ```

Restart Apache after changes:

```bash
brew services restart httpd
```

The Apache/PHP-FPM user must be able to write to `uploads/`. Check the Apache user:

```bash
grep '^User' "$(brew --prefix)/etc/httpd/httpd.conf"
ps -o user= -C php-fpm | sort -u
```

If needed:

```bash
sudo chown -R _www:_www "/Users/minthant/Projects/Archaeology/QR Scan/uploads"
```

Adjust the owner/group to whatever your Apache and PHP-FPM processes actually use.

### 2.4 PHP settings

Find the loaded config:

```bash
php --ini
```

In the `Loaded Configuration File`, set:

```ini
display_errors = Off
log_errors = On
expose_php = Off
upload_max_filesize = 2M
post_max_size = 3M
```

Restart PHP-FPM:

```bash
brew services restart php
```

### 2.5 Firewall

Keep the server on the LAN:

- Bind Apache to the LAN IP, not `0.0.0.0`.
- Enable the macOS Application Firewall and allow `httpd`, or add it manually:
  ```bash
  sudo /usr/libexec/ApplicationFirewall/socketfilterfw --add /opt/homebrew/opt/httpd/bin/httpd
  ```
- Do not forward ports 8080/8443 from the public internet.

---

## 3. HTTPS

You need a certificate whose **subject alternative name (SAN)** includes the exact host/IP used by the QR codes. Modern browsers ignore the older `CN` field.

### 3.1 Option A: self-signed certificate

```bash
cd "/Users/minthant/Projects/Archaeology/QR Scan"
mkdir -p certs

openssl req -x509 -newkey rsa:2048 -sha256 -days 825 -nodes \
  -keyout certs/museum.key \
  -out certs/museum.crt \
  -subj "/C=MM/ST=Yangon/L=Yangon/O=National Museum/CN=192.168.10.20" \
  -addext "subjectAltName=IP:192.168.10.20,DNS:museum-intranet.local"

chmod 600 certs/museum.key
```

If your `openssl` does not support `-addext`, use a config file:

```bash
cat > certs/san.cnf <<'EOF'
[req]
distinguished_name = dn
x509_extensions = v3_req
prompt = no

[dn]
C = MM
ST = Yangon
L = Yangon
O = National Museum
CN = 192.168.10.20

[v3_req]
subjectAltName = @alt_names

[alt_names]
IP.1 = 192.168.10.20
DNS.1 = museum-intranet.local
EOF

openssl req -x509 -newkey rsa:2048 -sha256 -days 825 -nodes \
  -keyout certs/museum.key -out certs/museum.crt -config certs/san.cnf

chmod 600 certs/museum.key
```

Browsers will warn until the certificate is trusted. To trust it on managed devices:

- **macOS:**
  ```bash
  sudo security add-trusted-cert -d -r trustRoot \
    -k /Library/Keychains/System.keychain certs/museum.crt
  ```
- **iOS:** send the `.crt` file to the device, install the profile, then enable it under Settings → General → About → Certificate Trust Settings.
- **Android:** install it as a CA certificate (menu names vary by version).

Visitors' personal phones will usually still show a warning unless the certificate is installed. Plan for that, or use an internal CA on managed devices.

### 3.2 Option B: internal CA

Create a root CA once, keep its private key offline, and sign the server certificate:

```bash
cd "/Users/minthant/Projects/Archaeology/QR Scan"
mkdir -p certs && cd certs

# Root CA (protect this key)
openssl genrsa -out museum-root.key 4096
openssl req -x509 -new -nodes -sha256 -days 3650 \
  -key museum-root.key -out museum-root.crt \
  -subj "/C=MM/O=National Museum/CN=Museum Internal CA"

# Server key + CSR
openssl genrsa -out museum.key 2048
openssl req -new -key museum.key -out museum.csr \
  -subj "/C=MM/O=National Museum/CN=192.168.10.20"

# Sign with SAN
cat > server-ext.cnf <<'EOF'
subjectAltName = IP:192.168.10.20, DNS:museum-intranet.local
EOF

openssl x509 -req -in museum.csr \
  -CA museum-root.crt -CAkey museum-root.key -CAcreateserial \
  -out museum.crt -days 825 -sha256 -extfile server-ext.cnf

chmod 600 museum-root.key museum.key
```

Install **`museum-root.crt`** (not the server certificate) on staff devices. The server only needs `museum.crt` and `museum.key`.

### 3.3 Certificate permissions

Apache must be able to read the key. If Apache runs as `_www`:

```bash
sudo chown root:_www certs/museum.key
sudo chmod 640 certs/museum.key
chmod 644 certs/museum.crt
```

Check the actual user in `httpd.conf` before running this.

### 3.4 After enabling HTTPS

Update the base URL for QR codes in `config.php`:

```php
$BASE_URL = 'https://192.168.10.20:8443';
```

Then:

- Regenerate every QR code; old HTTP-only codes will follow the redirect but may not match the new certificate host if you use a different name.
- Existing sessions may need a fresh login because the cookie now has the `Secure` flag.
- Do **not** enable HSTS until every device trusts the certificate, or users will be locked out.

---

## 4. Sensitive files and least privilege

This repo includes:

- `.htaccess` — denies `config.php`, `schema.sql`, `composer.json`, `composer.lock`, dotfiles, `.sql`/`.log`/`.ini`/`.sh` files, and the `scripts/`, `vendor/`, and `rules/` folders.
- `uploads/.htaccess` — disables directory listings and blocks PHP execution inside uploads.

These only work when Apache has `AllowOverride All` (see the vhost above).

Verify after deployment:

```bash
curl -I https://192.168.10.20:8443/config.php
# expect 403

curl -I https://192.168.10.20:8443/schema.sql
# expect 403

curl -I https://192.168.10.20:8443/scripts/
# expect 403 or 404
```

Other hardening:

- Keep `config.php` credentials out of version control if the repo is shared. Consider environment variables or a git-ignored `config.local.php`.
- Use a least-privilege database user for the app:
  ```sql
  CREATE USER 'qruser'@'localhost' IDENTIFIED BY 'CHANGE_ME';
  GRANT SELECT, INSERT, UPDATE, DELETE ON digital_museum.* TO 'qruser'@'localhost';
  FLUSH PRIVILEGES;
  ```
  Run `schema.sql` and migrations with a separate admin account.
- Bind MySQL to `127.0.0.1` only.
- Keep `display_errors = Off` in production.

---

## 5. Backups

Back up:

- the `digital_museum` database
- the `uploads/` folder

Keep backups **outside** the web root. The script stores 7 daily backups and 35 days of weekly copies (a weekly copy is made on Sundays).

### 5.1 Create a backup database user

```sql
CREATE USER 'qrbackup'@'localhost' IDENTIFIED BY 'CHANGE_ME';
GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER
  ON digital_museum.* TO 'qrbackup'@'localhost';
FLUSH PRIVILEGES;
```

### 5.2 Create `~/.my.cnf`

```ini
[client]
host=localhost
user=qrbackup
password=CHANGE_ME
```

```bash
chmod 600 ~/.my.cnf
```

Do not put the password in the crontab, the repo, or a web-accessible file.

### 5.3 Run the backup

```bash
cd "/Users/minthant/Projects/Archaeology/QR Scan"
BACKUP_DIR="$HOME/Backups/qr-scan" bash scripts/backup.sh
```

Result:

```text
$HOME/Backups/qr-scan/
├─ backup.log
├─ daily/
│  ├─ db-YYYY-MM-DD_HHMMSS.sql.gz
│  └─ uploads-YYYY-MM-DD_HHMMSS.tar.gz
└─ weekly/
   ├─ db-YYYY-MM-DD_HHMMSS.sql.gz
   └─ uploads-YYYY-MM-DD_HHMMSS.tar.gz
```

Environment overrides:

| Variable | Default |
|---|---|
| `BACKUP_DIR` | `$HOME/Backups/qr-scan` |
| `DB_NAME` | `digital_museum` |
| `MYSQL_DEFAULTS_FILE` | `$HOME/.my.cnf` |
| `RETENTION_DAILY_DAYS` | `7` |
| `RETENTION_WEEKLY_DAYS` | `35` |

### 5.4 Schedule with launchd

Create `~/Library/LaunchAgents/com.museum.qrscan.backup.plist`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
  <key>Label</key>
  <string>com.museum.qrscan.backup</string>

  <key>ProgramArguments</key>
  <array>
    <string>/bin/bash</string>
    <string>/Users/minthant/Projects/Archaeology/QR Scan/scripts/backup.sh</string>
  </array>

  <key>StartCalendarInterval</key>
  <dict>
    <key>Hour</key><integer>2</integer>
    <key>Minute</key><integer>0</integer>
  </dict>

  <key>StandardOutPath</key>
  <string>/Users/minthant/Backups/qr-scan/launchd.out.log</string>
  <key>StandardErrorPath</key>
  <string>/Users/minthant/Backups/qr-scan/launchd.err.log</string>

  <key>RunAtLoad</key>
  <false/>
</dict>
</plist>
```

Load and test it:

```bash
mkdir -p "$HOME/Backups/qr-scan"

launchctl bootout gui/$(id -u) ~/Library/LaunchAgents/com.museum.qrscan.backup.plist 2>/dev/null || true
launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/com.museum.qrscan.backup.plist
launchctl kickstart -k gui/$(id -u)/com.museum.qrscan.backup

tail -n 20 "$HOME/Backups/qr-scan/backup.log"
```

If launchd cannot find your `$HOME` or `mysqldump`, add an `EnvironmentVariables` dictionary to the plist with `HOME` and `PATH`.

### 5.5 Restore

Restore the database:

```bash
gunzip < "$HOME/Backups/qr-scan/daily/db-YYYY-MM-DD_HHMMSS.sql.gz" \
  | mysql -u root -p digital_museum
```

Restore uploads:

```bash
tar -xzf "$HOME/Backups/qr-scan/daily/uploads-YYYY-MM-DD_HHMMSS.tar.gz" \
  -C "/Users/minthant/Projects/Archaeology/QR Scan"
```

Test a restore without touching production:

```bash
mysql -u root -p -e 'DROP DATABASE IF EXISTS digital_museum_restore; CREATE DATABASE digital_museum_restore'
gunzip < "$HOME/Backups/qr-scan/daily/db-YYYY-MM-DD_HHMMSS.sql.gz" \
  | mysql -u root -p digital_museum_restore
mysql -u root -p -e 'SELECT COUNT(*) FROM digital_museum_restore.exhibits'
mysql -u root -p -e 'DROP DATABASE digital_museum_restore'
```

A backup is only a backup after you have successfully restored it.

Keep an offsite copy as well: external drive, NAS, or encrypted cloud storage.

---

## 6. Operations checklist

- [ ] Apache bound to the LAN IP (not the public interface)
- [ ] PHP-FPM and MySQL running
- [ ] `AllowOverride All` enabled
- [ ] `.htaccess` and `uploads/.htaccess` active (test with `curl -I`)
- [ ] HTTPS working with the correct SAN for the QR host
- [ ] `$BASE_URL` matches the scheme/host/port in the QR codes
- [ ] QR codes regenerated after a URL change
- [ ] Cookie sent with `Secure`, `HttpOnly`, `SameSite=Lax`
- [ ] `display_errors = Off`, `log_errors = On`
- [ ] App database user has only `SELECT/INSERT/UPDATE/DELETE`
- [ ] `uploads/` writable by the web/PHP user, not world-writable
- [ ] Nightly backup job runs and logs to `backup.log`
- [ ] A restore has been tested
- [ ] Offsite copy exists
- [ ] Firewall blocks access from outside the museum network
