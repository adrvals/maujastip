#!/usr/bin/env bash
# bin/capture_demo.sh — menangkap HTML asli tiap halaman ke /tmp/demo,
# memakai database demo (data fiktif) agar tidak ada data customer nyata yang ikut.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${PORT:-8098}"
BASE="http://127.0.0.1:$PORT/index.php"
JAR="$(mktemp)"; OUT=/tmp/demo; mkdir -p "$OUT"; rm -f "$OUT"/*.html

rm -f "$ROOT/storage/demo.sqlite"
JASTIP_SQLITE="$ROOT/storage/demo.sqlite" php bin/seed.php --tanpa-csv-asli >/dev/null
JASTIP_SQLITE="$ROOT/storage/demo.sqlite" php -S 127.0.0.1:$PORT -t "$ROOT/public" >/tmp/demo-server.log 2>&1 &
SRV=$!; trap 'kill $SRV 2>/dev/null; rm -f "$JAR"' EXIT
for i in $(seq 1 40); do curl -s -o /dev/null "$BASE?r=login" && break; sleep 0.25; done

CSRF=$(curl -s -c "$JAR" "$BASE?r=login" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "_csrf=$CSRF&username=owner&password=jastip12345" "$BASE?r=login"

ambil () { curl -s -b "$JAR" -c "$JAR" "$BASE?r=$2" > "$OUT/$1.html"; printf '  %-12s %6s bita\n' "$1" "$(stat -c%s "$OUT/$1.html")"; }
ambil portal     "portal"
ambil verifikasi "portal/verify&cid=1"
ambil dashboard  "dashboard"
ambil tulis      "orders/bulk"
ambil invoice    "invoices/view&id=1"
ambil packing    "packing"
ambil belanja    "packing/belanja"
ambil inbox      "inbox"
ambil mutasi     "bank"
ambil customer   "customers/view&id=1"
ambil laporan    "reports"
ambil order      "orders"
ambil shopee     "shopee"
ambil qris       "bank/import&jenis=qris"
ambil pengaturan "settings&tab=portal"
ambil perawatan  "settings&tab=perawatan"

# Invoice versi web di portal customer: perlu melewati verifikasi dulu,
# persis seperti yang dialami customer sungguhan.
JAR2="$(mktemp)"
WA4=$(JASTIP_SQLITE="$ROOT/storage/demo.sqlite" php -r 'require "'"$ROOT"'/app/boot.php"; $c=Db::first("SELECT wa FROM customers WHERE id=1"); echo substr(Util::normPhone($c["wa"]??""),-4);')
T2=$(curl -s -c "$JAR2" "$BASE?r=portal/verify&cid=1" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -b "$JAR2" -c "$JAR2" -o /dev/null -X POST -d "_csrf=$T2&cid=1&kode=$WA4" "$BASE?r=portal/verify"
INV1=$(curl -s -b "$JAR2" "$BASE?r=portal/invoices&cid=1" | grep -oE 'portal(/|%2F)invoice&(amp;)?id=[0-9]+' | grep -oE '[0-9]+$' | head -1)
curl -s -b "$JAR2" "$BASE?r=portal/invoices&cid=1" > "$OUT/portal-invoice-daftar.html"
curl -s -b "$JAR2" "$BASE?r=portal/invoice&id=${INV1:-1}" > "$OUT/portal-invoice.html"
printf '  %-12s %6s bita\n' "portal-inv" "$(stat -c%s "$OUT/portal-invoice.html")"
rm -f "$JAR2"
