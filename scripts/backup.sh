#!/usr/bin/env bash
# نسخة احتياطية يومية من قاعدة البيانات. تُشغّل من cron:
#   15 2 * * * /path/to/scripts/backup.sh >> /var/log/nexora-backup.log 2>&1
set -euo pipefail

: "${DB_DATABASE:?DB_DATABASE مطلوب}"
: "${DB_USERNAME:?DB_USERNAME مطلوب}"
: "${DB_PASSWORD:=}"
: "${DB_HOST:=127.0.0.1}"
: "${BACKUP_DIR:=/var/backups/nexora-store}"
: "${KEEP_DAYS:=7}"

mkdir -p "$BACKUP_DIR"
STAMP=$(date +%Y%m%d-%H%M%S)
FILE="$BACKUP_DIR/nexora-$STAMP.sql.gz"

MYSQL_PWD="$DB_PASSWORD" mysqldump \
  --host="$DB_HOST" --user="$DB_USERNAME" \
  --single-transaction --routines --triggers --quick \
  "$DB_DATABASE" | gzip -9 > "$FILE"

# نسخة فاضية أو صغيرة جدًا = فشل، منسجلهوش كنسخة ناجحة.
SIZE=$(stat -c%s "$FILE")
if [ "$SIZE" -lt 1024 ]; then
  echo "FAIL: النسخة $FILE حجمها $SIZE بايت — مش نسخة صالحة" >&2
  exit 1
fi

echo "OK $FILE ($SIZE bytes)"

# النسخ اليومي بيتشال بعد KEEP_DAYS؛ النسخ الأسبوعية بتتحفظ بره السيرفر.
find "$BACKUP_DIR" -name 'nexora-*.sql.gz' -mtime +"$KEEP_DAYS" -delete
