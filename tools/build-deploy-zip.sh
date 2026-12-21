#!/usr/bin/env bash
# RP Master CRM — Hostinger/XAMPP deploy zip banayein.
# Secrets (config.local.php), runtime logs, sqlite aur purani config-backups
# zip me NAHI jatein. Sirf source jata hai — server par credentials
# db-setup.php wizard se ya config.php edit karke set karein.
set -euo pipefail
cd "$(dirname "$0")/.."

OUT="rp-crm-deploy-$(date +%Y%m%d-%H%M).zip"
rm -f rp-crm-deploy-*.zip

zip -r "$OUT" . \
  -x ".git/*" \
     "config.local.php" \
     "storage/*.log" \
     "storage/*.sqlite" \
     "storage/*.sqlite3" \
     "storage/config-backup-*.txt" \
     "*.zip" \
     "node_modules/*" \
  >/dev/null

echo "Ban gaya: $OUT"
echo "Check (koi secret/log nahi hona chahiye):"
unzip -l "$OUT" | grep -E "config\.local|\.log$|\.sqlite|config-backup" && echo "!! CHETAVNI: zip me sensitive file mili !!" || echo "OK — zip clean hai"
