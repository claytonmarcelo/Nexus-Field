#!/usr/bin/env bash
# =============================================================================
# NEXUS-FIELD — Backup Criptografado do Banco de Dados (MySQL 8 / TiDB Cloud)
# =============================================================================
# Variáveis obrigatórias:
#   DB_HOST, DB_PORT, DB_DATABASE, DB_BACKUP_USER, DB_BACKUP_PASSWORD
#   BACKUP_ENCRYPTION_KEY (senha longa >= 32 chars para AES-256-CBC PBKDF2)
# Opcionais:
#   BACKUP_DIR (padrão: ./backups), BACKUP_RETENTION_DAYS (padrão: 30)
#   BACKUP_S3_URI (ex: s3://meu-bucket-seguro/nexusfield/backups/)
# =============================================================================
set -euo pipefail

: "${DB_HOST:?Defina DB_HOST}"
: "${DB_DATABASE:?Defina DB_DATABASE}"
: "${DB_BACKUP_USER:?Defina DB_BACKUP_USER}"
: "${DB_BACKUP_PASSWORD:?Defina DB_BACKUP_PASSWORD}"
: "${BACKUP_ENCRYPTION_KEY:?Defina BACKUP_ENCRYPTION_KEY}"

DB_PORT="${DB_PORT:-3306}"
BACKUP_DIR="${BACKUP_DIR:-./backups}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-30}"
TIMESTAMP="$(date -u +%Y%m%d-%H%M%S)"
BASENAME="nexusfield-${DB_DATABASE}-${TIMESTAMP}.sql.gz.enc"
TARGET="${BACKUP_DIR}/${BASENAME}"

mkdir -p "${BACKUP_DIR}"
umask 077

export MYSQL_PWD="${DB_BACKUP_PASSWORD}"

mysqldump \
  --host="${DB_HOST}" \
  --port="${DB_PORT}" \
  --user="${DB_BACKUP_USER}" \
  --ssl-mode=REQUIRED \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --set-gtid-purged=OFF \
  "${DB_DATABASE}" \
  | gzip -9 \
  | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:BACKUP_ENCRYPTION_KEY -out "${TARGET}"

sha256sum "${TARGET}" > "${TARGET}.sha256"

# Envio opcional para bucket externo (credencial somente escrita / Object Lock recomendado)
if [[ -n "${BACKUP_S3_URI:-}" ]]; then
  aws s3 cp "${TARGET}" "${BACKUP_S3_URI}${BASENAME}" --sse AES256
  aws s3 cp "${TARGET}.sha256" "${BACKUP_S3_URI}${BASENAME}.sha256" --sse AES256
fi

# Retenção local
find "${BACKUP_DIR}" -type f -name "nexusfield-*.sql.gz.enc*" -mtime "+${RETENTION_DAYS}" -delete

echo "Backup criptografado concluído: ${TARGET}"
