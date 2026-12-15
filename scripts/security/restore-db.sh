#!/usr/bin/env bash
# =============================================================================
# NEXUS-FIELD — Restauração Verificada de Backup Criptografado
# =============================================================================
# Uso:
#   CONFIRM_RESTORE=SIM ./scripts/security/restore-db.sh ./backups/arquivo.sql.gz.enc
# =============================================================================
set -euo pipefail

BACKUP_FILE="${1:?Informe o caminho do arquivo .sql.gz.enc}"
: "${DB_HOST:?Defina DB_HOST}"
: "${DB_DATABASE:?Defina DB_DATABASE}"
: "${DB_MIGRATOR_USER:?Defina DB_MIGRATOR_USER}"
: "${DB_MIGRATOR_PASSWORD:?Defina DB_MIGRATOR_PASSWORD}"
: "${BACKUP_ENCRYPTION_KEY:?Defina BACKUP_ENCRYPTION_KEY}"

if [[ "${CONFIRM_RESTORE:-}" != "SIM" ]]; then
  echo "Restauração abortada. Defina CONFIRM_RESTORE=SIM para confirmar." >&2
  exit 1
fi

if [[ -f "${BACKUP_FILE}.sha256" ]]; then
  sha256sum -c "${BACKUP_FILE}.sha256"
fi

DB_PORT="${DB_PORT:-3306}"
export MYSQL_PWD="${DB_MIGRATOR_PASSWORD}"

openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:BACKUP_ENCRYPTION_KEY -in "${BACKUP_FILE}" \
  | gunzip \
  | mysql --host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_MIGRATOR_USER}" --ssl-mode=REQUIRED "${DB_DATABASE}"

echo "Restauração concluída com sucesso em ${DB_DATABASE}."
