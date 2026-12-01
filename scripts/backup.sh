#!/usr/bin/env bash
set -euo pipefail

# =============================================================================
# AMOJ Automated Backup Script (PostgreSQL + Test Case Storage)
# Suggested cron (daily at 02:00):
#   0 2 * * * /opt/amoj/scripts/backup.sh >> /var/log/amoj-backup.log 2>&1
# =============================================================================

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/amoj}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
DEST="${BACKUP_ROOT}/${TIMESTAMP}"

mkdir -p "${DEST}"

echo "[$(date -Iseconds)] Starting AMOJ backup -> ${DEST}"

# 1. PostgreSQL custom-format dump (compressed, supports parallel pg_restore)
docker compose -f "${APP_DIR}/docker-compose.yml" exec -T postgres \
    sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' \
    > "${DEST}/amoj_db.dump"

# 2. Test case archive (inputs/outputs on disk)
if [ -d "${APP_DIR}/storage/app/private/testcases" ]; then
    tar -czf "${DEST}/testcases.tar.gz" -C "${APP_DIR}/storage/app/private" testcases
fi

# 3. Verify non-empty DB dump
if [ ! -s "${DEST}/amoj_db.dump" ]; then
    echo "[ERROR] Database backup file is empty!" >&2
    exit 1
fi

# 4. Prune backups older than retention window
find "${BACKUP_ROOT}" -maxdepth 1 -mindepth 1 -type d -mtime "+${RETENTION_DAYS}" -exec rm -rf {} +

echo "[$(date -Iseconds)] Backup completed successfully ($(du -sh "${DEST}" | cut -f1))."
