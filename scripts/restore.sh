#!/usr/bin/env bash
set -euo pipefail

# Usage: ./scripts/restore.sh /var/backups/amoj/20261130_020000

if [ $# -lt 1 ]; then
    echo "Usage: $0 <backup_directory>" >&2
    exit 1
fi

BACKUP_DIR="$1"
APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"

if [ ! -f "${BACKUP_DIR}/amoj_db.dump" ]; then
    echo "Backup dump not found: ${BACKUP_DIR}/amoj_db.dump" >&2
    exit 1
fi

echo "Restoring PostgreSQL database from ${BACKUP_DIR}/amoj_db.dump ..."
cat "${BACKUP_DIR}/amoj_db.dump" | docker compose -f "${APP_DIR}/docker-compose.yml" exec -T postgres \
    sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner'

if [ -f "${BACKUP_DIR}/testcases.tar.gz" ]; then
    echo "Restoring test cases archive ..."
    mkdir -p "${APP_DIR}/storage/app/private"
    tar -xzf "${BACKUP_DIR}/testcases.tar.gz" -C "${APP_DIR}/storage/app/private"
fi

echo "Restore complete."
