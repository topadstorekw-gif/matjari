/*
 * ===== إعدادات صفحة الروابط (Bio Link) — /links =====
 * كل النصوص والأرقام والروابط هنا فقط، ولا حاجة لتعديل أي ملف آخر.
 * الروابط الحالية تجريبية (Placeholder) لمعاينة التصميم فقط: استبدلها بالروابط الحقيقية.
 * كل نص له نسخة عربية (ar) وإنجليزية (en) للدعم المستقبلي للغة الإنجليزية.
 */
window.LINKS_CONFIG = {
  // اللغة الافتراضية: 'ar' أو 'en' (يمكن المعاينة بالإنجليزية عبر ?lang=en)
  defaultLang: 'ar',
  // إظهار زر تبديل اللغة أعلى الصفحة
  showLangSwitch: true,

  store: {
    name: { ar: 'توب اد ستور', en: 'TopAd Store' },
    tagline: {
      ar: 'إكسسوارات وأجهزة تقنية أصلية بأفضل الأسعار في الكويت',
      en: 'Original tech gadgets & accessories at the best prices in Kuwait',
    },
    logo: '/images/store-logo.png',
    verified: true,
    // مزايا قصيرة تظهر تحت الوصف
    perks: [
      { icon: 'truck', ar: 'توصيل سريع', en: 'Fast delivery' },
      { icon: 'cash', ar: 'الدفع عند الاستلام', en: 'Cash on delivery' },
      { icon: 'shield', ar: 'منتجات أصلية', en: '100% original' },
    ],
    // صور المنتجات في البطاقة البصرية
    showcase: ['/images/headset.webp', '/images/earphones.webp', '/images/hub.webp', '/images/fan.webp'],
  },

  // الزر الرئيسي
  shop: {
    url: '/',
    label: { ar: 'تسوّق الآن', en: 'Shop now' },
    hint: { ar: 'تصفّح أحدث المنتجات والعروض', en: 'Browse the latest products & deals' },
  },

  // التواصل والخدمات (type يحدد الأيقونة واللون: whatsapp | location | phone | instagram)
  contact: [
    {
      type: 'whatsapp',
      url: 'https://wa.me/96500000000',
      label: { ar: 'تواصل عبر واتساب', en: 'Chat on WhatsApp' },
      sub: { ar: 'نرد عليك بأسرع وقت', en: 'We reply fast' },
    },
    {
      type: 'location',
      url: 'https://maps.google.com/?q=Kuwait',
      label: { ar: 'موقع المحل', en: 'Store location' },
      sub: { ar: 'الكويت — افتح في خرائط Google', en: 'Kuwait — open in Google Maps' },
    },
    {
      type: 'phone',
      url: 'tel:+96500000000',
      label: { ar: 'اتصل بنا', en: 'Call us' },
      sub: { ar: '+965 0000 0000', en: '+965 0000 0000' },
      ltrSub: true, // رقم الهاتف يُعرض دائماً من اليسار لليمين
    },
    {
      type: 'instagram',
      url: 'https://instagram.com/',
      label: { ar: 'تابعنا على إنستغرام', en: 'Follow us on Instagram' },
      sub: { ar: '@topadstore', en: '@topadstore' },
      ltrSub: true,
    },
  ],

  // تطبيق المتجر
  apps: {
    title: { ar: 'حمّل تطبيق المتجر', en: 'Get our app' },
    text: { ar: 'تسوّق أسرع، وتابع طلباتك، ووصلك العروض أولاً بأول', en: 'Shop faster, track orders and get deals first' },
    android: { url: '#', small: { ar: 'متوفر على', en: 'GET IT ON' }, label: 'Google Play' },
    ios: { url: '#', small: { ar: 'حمّله من', en: 'Download on the' }, label: 'App Store' },
  },

  // نصوص عامة
  ui: {
    contactTitle: { ar: 'تواصل معنا', en: 'Get in touch' },
    visitStore: { ar: 'زيارة المتجر', en: 'Visit store' },
    rights: { ar: 'جميع الحقوق محفوظة', en: 'All rights reserved' },
    verified: { ar: 'متجر موثّق', en: 'Verified store' },
    switchTo: { ar: 'EN', en: 'ع' },
  },
};
