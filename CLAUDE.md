# ملاحظات المشروع

- المتجر الرئيسي (الإنتاج): **https://topadstore.com** (سيرفر aaPanel + OpenLiteSpeed + PHP 8.3).
  الدومين القديم new.topadstore.com لم يعد مستخدماً.
- مسار الموقع على السيرفر: /www/wwwroot/topadstore.com وفيه matjari-app/ و public_html/ بجانب بعض.
- التحديثات تُبنى بـ ./build.sh وتُرفع كـ zip، ثم «تحديث الآن» من لوحة التحكم لتشغيل الـ migrations.
- لا يوجد دومين مكتوب داخل الكود؛ الروابط تأتي من APP_URL في matjari-app/.env.
