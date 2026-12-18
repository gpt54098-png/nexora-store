#!/usr/bin/env bash
# فحص سباق حقيقي على آخر قطعة، من بره التطبيق (HTTP).
# المتطلبات: السيرفر شغال، وTOKEN من تسجيل الدخول.
set -uo pipefail
BASE=${BASE:-http://127.0.0.1:8000}
: "${TOKEN:?TOKEN مطلوب}"

PRODUCT_ID=${1:?مطلوب product_id لصنف مخزونه 1}
BODY=$(printf '{"customer_name":"عميل سباق","phone":"01000000000","items":[{"product_id":%s,"unit":"piece","quantity":1}]}' "$PRODUCT_ID")

for i in 1 2; do
  curl -s -o "/tmp/race-$i.json" -w "%{http_code}" \
    -X POST "$BASE/api/orders" \
    -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -d "$BODY" > "/tmp/race-$i.code" &
done
wait

echo "أوردر ١: $(cat /tmp/race-1.code) — $(head -c 160 /tmp/race-1.json)"
echo "أوردر ٢: $(cat /tmp/race-2.code) — $(head -c 160 /tmp/race-2.json)"
