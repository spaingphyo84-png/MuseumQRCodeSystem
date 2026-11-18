# Deployment with Docker (free demo)

Run QR Scan locally in Docker and expose it on a free public URL with Cloudflare
Tunnel. Everything here costs nothing.

- **App:** PHP 8.3 + Apache (`php:8.3-apache`), web root `public/`
- **Database:** MySQL 8
- **Tunnel:** `cloudflare/cloudflared` (free, no account needed for a quick tunnel)

Prerequisites: [Docker Desktop](https://www.docker.com/products/docker-desktop/).

---

## 1. Configure

```bash
cp .env.example .env
```

Edit `.env` if you want different passwords or a different local port. The
defaults are fine for a demo. (`.env` is excluded from the image via
`.dockerignore`, so secrets stay on your machine.)

## 2. Start it

```bash
docker compose up -d --build
```

On first run MySQL imports `schema.sql` (tables only). Then open:

```
http://localhost:8080
```

## 3. Create the first admin user

The schema ships no accounts, so create one:

```bash
docker compose exec app php scripts/create-admin.php
```

It prompts for a username, role, and password. Then log in at
`http://localhost:8080/admin/login.php`.

To script it non-interactively:

```bash
printf 'admin\nadmin\nYourStrongPass123\nYourStrongPass123\n' \
  | docker compose exec -T app php scripts/create-admin.php
```

## 4. Public demo URL (Cloudflare Tunnel)

Start the tunnel profile:

```bash
docker compose --profile tunnel up -d
docker compose logs tunnel | grep trycloudflare
```

You'll get a URL like `https://random-words.trycloudflare.com`. Open it — that's
your public demo.

**Point the QR codes at the public URL.** QR codes are generated from
`APP_BASE_URL`, so set it to the tunnel URL and restart the app:

```bash
# put the URL in .env, e.g. APP_BASE_URL=https://random-words.trycloudflare.com
docker compose up -d app
```

> A quick tunnel URL is random and changes every time the tunnel restarts. That's
> fine for a short demo. For a stable link, see "Stable URL" below.

## 5. Stable URL (optional, still free)

Create a free Cloudflare account, add your domain, then create a **named
tunnel** in the Zero Trust dashboard and copy its token. Add to `.env`:

```
CLOUDFLARE_TUNNEL_TOKEN=eyJhIjoi...
```

Then run the tunnel with the token instead of the quick URL:

```bash
docker compose run --rm tunnel tunnel --no-autoupdate run --token "$CLOUDFLARE_TUNNEL_TOKEN"
```

(or edit the `tunnel` service `command` to use `run --token ...`). Map a hostname
like `museum.example.com` to the tunnel in the dashboard.

---

## Everyday commands

```bash
docker compose logs -f app        # app logs
docker compose logs -f tunnel     # tunnel URL / errors
docker compose exec app bash      # shell into the app container
docker compose down               # stop (keeps data)
docker compose down -v            # stop and DELETE database + uploads
docker compose up -d --build      # rebuild after code changes
```

## Migrating your existing data

Export from your local MySQL and import into the container:

```bash
mysqldump -h 127.0.0.1 -u qruser -pqrpass123 digital_museum > dump.sql
docker compose exec -T db mysql -uroot -p"${MYSQL_ROOT_PASSWORD:-rootpass123}" digital_museum < dump.sql
```

Uploaded images and generated QR PNGs live in the `uploads` Docker volume; copy
your `public/uploads/` contents in with:

```bash
docker compose cp public/uploads/. app:/var/www/html/public/uploads
```

## How it's wired

- The image sets Apache's document root to `public/`, so `config/`, `vendor/`
  and `scripts/` are **not** web-reachable (safer than a bare shared host).
- `config/config.php` reads `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` and
  `APP_BASE_URL` from the environment, falling back to the local defaults — so
  the same code runs on your Mac and in the container unchanged.
- `gd` is installed for `getimagesize()` and the endroid QR `PngWriter`.
- MySQL runs with `TZ=Asia/Yangon` to match the app clock.
