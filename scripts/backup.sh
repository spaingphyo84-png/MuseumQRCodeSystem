#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

BACKUP_DIR="${BACKUP_DIR:-$HOME/Backups/qr-scan}"
DB_NAME="${DB_NAME:-digital_museum}"
MYSQL_DEFAULTS_FILE="${MYSQL_DEFAULTS_FILE:-$HOME/.my.cnf}"
RETENTION_DAILY_DAYS="${RETENTION_DAILY_DAYS:-7}"
RETENTION_WEEKLY_DAYS="${RETENTION_WEEKLY_DAYS:-35}"

STAMP="$(date '+%Y-%m-%d_%H%M%S')"
DAILY_DIR="$BACKUP_DIR/daily"
WEEKLY_DIR="$BACKUP_DIR/weekly"
LOG_FILE="$BACKUP_DIR/backup.log"

umask 077
mkdir -p "$DAILY_DIR" "$WEEKLY_DIR"

log() {
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" | tee -a "$LOG_FILE"
}

fail() {
    log "ERROR: $*"
    exit 1
}

command -v mysqldump >/dev/null 2>&1 || fail "mysqldump not found"
command -v gzip >/dev/null 2>&1 || fail "gzip not found"
command -v tar >/dev/null 2>&1 || fail "tar not found"
[ -f "$MYSQL_DEFAULTS_FILE" ] || fail "MySQL defaults file not found: $MYSQL_DEFAULTS_FILE (see docs/deployment.md)"
[ -d "$ROOT/public/uploads" ] || fail "uploads directory not found: $ROOT/public/uploads"

tmp_db="$(mktemp "$DAILY_DIR/.db-$STAMP.XXXXXX")"
tmp_uploads="$(mktemp "$DAILY_DIR/.uploads-$STAMP.XXXXXX")"

cleanup() {
    rm -f "$tmp_db" "$tmp_uploads"
}
trap cleanup EXIT

log "Starting backup of database '$DB_NAME' and uploads/"

if ! mysqldump \
    --defaults-extra-file="$MYSQL_DEFAULTS_FILE" \
    --single-transaction \
    --no-tablespaces \
    --routines \
    --triggers \
    --default-character-set=utf8mb4 \
    "$DB_NAME" | gzip > "$tmp_db"; then
    fail "mysqldump failed"
fi

gzip -t "$tmp_db" || fail "database dump is corrupt"
mv "$tmp_db" "$DAILY_DIR/db-$STAMP.sql.gz"
log "Database dump: $DAILY_DIR/db-$STAMP.sql.gz"

if ! tar -czf "$tmp_uploads" -C "$ROOT/public" uploads; then
    fail "uploads archive failed"
fi

mv "$tmp_uploads" "$DAILY_DIR/uploads-$STAMP.tar.gz"
log "Uploads archive: $DAILY_DIR/uploads-$STAMP.tar.gz"

if [ "$(date '+%u')" = "7" ]; then
    cp "$DAILY_DIR/db-$STAMP.sql.gz" "$WEEKLY_DIR/db-$STAMP.sql.gz"
    cp "$DAILY_DIR/uploads-$STAMP.tar.gz" "$WEEKLY_DIR/uploads-$STAMP.tar.gz"
    log "Weekly copy created"
fi

find "$DAILY_DIR" -type f -mtime +"$RETENTION_DAILY_DAYS" -delete
find "$WEEKLY_DIR" -type f -mtime +"$RETENTION_WEEKLY_DAYS" -delete

log "Backup complete: $BACKUP_DIR"
