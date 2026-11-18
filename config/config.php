<?php declare(strict_types=1);
/**
 * Central configuration for the QR‑Scan project
 */

// Pin the app clock to Myanmar time. MySQL's TIMESTAMP columns are read back in
// the DB session timezone, so both sides must agree or "time ago" breaks
// (a UTC PHP clock vs a +06:30 MySQL session makes every row look future-dated).
date_default_timezone_set('Asia/Yangon');

// ------------------- Database -------------------
// Values come from environment variables when set (e.g. Docker / docker-compose),
// otherwise they fall back to the local-development defaults below.
$DB_HOST = getenv('DB_HOST') ?: 'localhost';        // MySQL host (usually localhost on the same machine)
$DB_NAME = getenv('DB_NAME') ?: 'digital_museum';   // Database name – will be created by schema.sql
$DB_USER = getenv('DB_USER') ?: 'qruser';
$DB_PASS = getenv('DB_PASS') ?: 'qrpass123';        // <‑‑ change this to the actual MySQL root password

// ------------------- Application -------------------
// Base URL used for QR codes (the LAN IP of the museum intranet server, or the
// public URL when hosted behind a tunnel/reverse proxy).
$BASE_URL = getenv('APP_BASE_URL') ?: 'http://192.168.10.20';   // adjust to your network's IP address

// Feature flags – toggle optional capabilities
$enablePrinting = false;   // set true when a printer is available

// Directory where uploaded images and generated QR PNGs are stored.
// Must be writable by the web server user (www‑data, _www, etc.)
$UPLOAD_DIR = __DIR__ . '/../public/uploads';
?>