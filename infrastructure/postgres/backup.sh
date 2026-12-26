#!/bin/sh
# Backup periódico do PostgreSQL: pg_dump (formato SQL) comprimido + retenção.
# Restauração: gunzip -c arquivo.sql.gz | docker compose exec -T postgres psql -U sissa -d sissa_agents
set -eu
INTERVAL="${BACKUP_INTERVAL_SECONDS:-86400}"
RETENTION="${BACKUP_RETENTION_DAYS:-14}"

while true; do
  STAMP=$(date -u +%Y%m%dT%H%M%SZ)
  TMP="/backups/.${PGDATABASE}-${STAMP}.sql.gz.part"
  FINAL="/backups/${PGDATABASE}-${STAMP}.sql.gz"
  if pg_dump --no-owner --no-privileges | gzip -9 > "$TMP"; then
    mv "$TMP" "$FINAL"
    echo "{\"level\":\"info\",\"message\":\"backup_ok\",\"file\":\"$FINAL\",\"bytes\":$(wc -c < "$FINAL")}"
  else
    rm -f "$TMP"
    echo "{\"level\":\"error\",\"message\":\"backup_failed\"}"
  fi
  find /backups -name '*.sql.gz' -mtime +"$RETENTION" -delete
  sleep "$INTERVAL"
done
