#!/usr/bin/env bash
# استرجاع متختبر: بيرجّع نسخة على قاعدة staging ويتأكد إن الـschema سليمة.
# الاستخدام: ./scripts/restore-check.sh /var/backups/nexora-store/nexora-YYYYmmdd-HHMMSS.sql.gz
set -euo pipefail
FILE=${1:?مطلوب مسار النسخة}
TARGET=${TARGET_DB:-nexora_store_restore_test}

gunzip -c "$FILE" | mysql -h "${DB_HOST:-127.0.0.1}" -u "${DB_USERNAME:?}" "${MYSQL_PWD:+}" "$TARGET"
COUNT=$(mysql -N -B -h "${DB_HOST:-127.0.0.1}" -u "$DB_USERNAME" "$TARGET" -e "SELECT COUNT(*) FROM products")
echo "تم الاسترجاع إلى $TARGET — عدد الأصناف: $COUNT"
