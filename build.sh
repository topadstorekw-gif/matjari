#!/usr/bin/env bash
# تجهيز ملف التركيب للسيرفر: dist/matjari.zip
#   matjari-app/  ← ملفات Laravel (خارج المجلد العام، لا يمكن فتحها من المتصفح)
#   public_html/  ← ملفات المتجر + index.php + install.php
set -euo pipefail
cd "$(dirname "$0")"
rm -rf dist && mkdir -p dist/matjari-app dist/public_html

rsync -a ./ dist/matjari-app/ \
  --exclude dist --exclude public --exclude .env --exclude .git --exclude node_modules \
  --exclude tests --exclude 'storage/logs/*.log' --exclude 'storage/framework/sessions/*' \
  --exclude 'storage/framework/views/*.php' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/installed.lock' --exclude 'storage/app/backups/*' --exclude build.sh --exclude INSTALL.md --exclude phpunit.xml \
  --exclude package.json --exclude vite.config.js --exclude resources/css --exclude resources/js
rsync -a public/ dist/public_html/ --exclude 'uploads/*/'

# رقم إصدار لملفات CSS و JS حتى يحمّل المتصفح النسخة الجديدة بعد كل تحديث
VER=$(date +%Y%m%d%H%M)
sed -i -E "s#(href=\"css/[^\"]+\.css)\"#\1?v=$VER\"#g; s#(src=\"js/[^\"]+\.js)\"#\1?v=$VER\"#g" dist/public_html/*.html dist/matjari-app/resources/pages/*.html
# نقطة البيع: ملفات SYSTEMPOS/ بنفس رقم الإصدار
sed -i -E "s#((href|src)=\"SYSTEMPOS/[^\"?]+\.(css|js))\"#\1?v=$VER\"#g" dist/matjari-app/resources/pages/systempos.html
echo "$VER" > dist/public_html/version.txt

# مكتبات الإنتاج فقط، بدون ملفات git
(cd dist/matjari-app && COMPOSER_NO_INTERACTION=1 composer install --no-dev --optimize-autoloader --no-scripts --quiet)
find dist/matjari-app/vendor -name .git -type d -prune -exec rm -rf {} +
# mPDF (فاتورة PDF): خطوطنا في resources/fonts، فلا حاجة لخطوط المكتبة (~90MB) ولا اختباراتها
rm -rf dist/matjari-app/vendor/mpdf/mpdf/ttfonts dist/matjari-app/vendor/mpdf/mpdf/tests dist/matjari-app/vendor/mpdf/mpdf/utils
rm -f dist/matjari-app/bootstrap/cache/*.php

cp INSTALL.md dist/
(cd dist && zip -qr matjari.zip INSTALL.md matjari-app public_html)
echo "✓ dist/matjari.zip ($(du -h dist/matjari.zip | cut -f1))"
