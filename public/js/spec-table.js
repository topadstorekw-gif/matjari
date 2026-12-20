// جدول المواصفات لكل تصاميم صفحة المنتج (product-page.js و product-modern.js) + أيقونات المواصفات لمحرر المنتج في اللوحة.
// الأيقونة لكل صف: specs[].icon (تختارها من المحرر، نفس App\Services\SpecIcons::KEYS) وإلا تلقائياً من اسم الخاصية.
(function () {
  const I = {
    brand: ['العلامة التجارية', '<rect x="3" y="4" width="18" height="16" rx="3"/><rect x="6.5" y="7.5" width="11" height="3.6" rx="1"/><rect x="6.5" y="12.9" width="11" height="3.6" rx="1"/>'],
    tag: ['علامة / سعر', '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".6"/>'],
    hash: ['الموديل / الرقم', '<path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/>'],
    zap: ['القدرة', '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>'],
    charge: ['الشحن', '<path d="M15 7h1a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-2M6 7H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h1"/><path d="m11 7-3 5h4l-3 5M22 11v2"/>'],
    battery: ['البطارية', '<rect x="2" y="7" width="17" height="10" rx="2"/><path d="M22 11v2M6 10v4M10 10v4"/>'],
    plug: ['جهد الإدخال', '<path d="M12 22v-5M9 8V2M15 8V2M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8Z"/>'],
    cpu: ['المعالج / الشريحة', '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6" rx="1"/><path d="M15 2v2M15 20v2M2 15h2M2 9h2M20 15h2M20 9h2M9 2v2M9 20v2"/>'],
    memory: ['الرام / الذاكرة', '<path d="M6 19v-3M10 19v-3M14 19v-3M18 19v-3M8 11V9M16 11V9M12 11V9M2 15h20"/><path d="M2 7a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v1.1a2 2 0 0 0 0 3.84V17a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-5.06a2 2 0 0 0 0-3.84Z"/>'],
    storage: ['التخزين', '<path d="M22 12H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><path d="M6 16h.01M10 16h.01"/>'],
    usb: ['المنفذ', '<rect x="2" y="8" width="20" height="8" rx="4"/><path d="M7 12h10"/>'],
    cable: ['الكابل', '<path d="M17 21v-2a1 1 0 0 1-1-1v-1a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1a1 1 0 0 1-1 1M19 15V6.5a3.5 3.5 0 0 0-7 0v11a3.5 3.5 0 0 1-7 0V9M21 21v-2h-4M3 5h4V3M7 5a1 1 0 0 1 1 1v1a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a1 1 0 0 1 1-1V3"/>'],
    devs: ['التوافق', '<path d="M11 20H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v3"/><rect x="13" y="9" width="9" height="13" rx="2"/><path d="M17.5 18.5h.01"/>'],
    phone: ['الهاتف', '<rect x="5" y="2" width="14" height="20" rx="2.5"/><path d="M11 18.5h2"/>'],
    laptop: ['الكمبيوتر', '<path d="M18 5a2 2 0 0 1 2 2v8.53a2 2 0 0 0 .21.9l1.07 2.12a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45l1.07-2.12a2 2 0 0 0 .21-.9V7a2 2 0 0 1 2-2zM20.05 16H3.95"/>'],
    watch: ['الساعة الذكية', '<circle cx="12" cy="12" r="6"/><path d="M12 10v2l1 1M16.13 7.66l-.81-4.05a2 2 0 0 0-2-1.61h-2.68a2 2 0 0 0-2 1.61l-.78 4.05M7.88 16.36l.8 4a2 2 0 0 0 2 1.61h2.72a2 2 0 0 0 2-1.61l.81-4.05"/>'],
    screen: ['الشاشة', '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'],
    camera: ['الكاميرا', '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3.2"/>'],
    sound: ['الصوت', '<path d="M11 5 6 9H2v6h4l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/>'],
    headphones: ['السماعة', '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/>'],
    mic: ['الميكروفون', '<rect x="9" y="2" width="6" height="13" rx="3"/><path d="M19 10v2a7 7 0 0 1-14 0v-2M12 19v3"/>'],
    gamepad: ['الألعاب', '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 12h4M8 10v4M15 13h.01M18 11h.01"/>'],
    keyboard: ['لوحة المفاتيح', '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M6 8h.01M10 8h.01M14 8h.01M18 8h.01M8 12h.01M12 12h.01M16 12h.01M7 16h10"/>'],
    mouse: ['الماوس', '<rect x="5" y="2" width="14" height="20" rx="7"/><path d="M12 6v4"/>'],
    wifi: ['الواي فاي', '<path d="M2 8.8a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><path d="M12 19.5h.01"/>'],
    bt: ['البلوتوث', '<path d="m7 7 10 10-5 5V2l5 5L7 17"/>'],
    signal: ['الشبكة', '<path d="M2 20h.01M7 20v-4M12 20v-8M17 20V8M22 4v16"/>'],
    sim: ['شريحة الاتصال', '<path d="M7 2h7l5 5v13a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"/><rect x="8.5" y="11" width="7" height="7" rx="1"/><path d="M12 11v7M8.5 14.5h7"/>'],
    gps: ['الموقع', '<path d="M20 10c0 5-5.54 10.19-7.4 11.8a1 1 0 0 1-1.2 0C9.54 20.19 4 15 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>'],
    globe: ['بلد المنشأ', '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20M2 12h20"/>'],
    shield: ['الحماية / الضمان', '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>'],
    lock: ['الأمان', '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'],
    drop: ['مقاومة الماء', '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/>'],
    temp: ['الحرارة', '<path d="M14 4v10.54a4 4 0 1 1-4 0V4a2 2 0 0 1 4 0Z"/>'],
    wind: ['التبريد', '<path d="M12.8 19.6A2 2 0 1 0 14 16H2M17.5 8a2.5 2.5 0 1 1 2 4H2M9.8 4.4A2 2 0 1 1 11 8H2"/>'],
    sun: ['السطوع', '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>'],
    bulb: ['الإضاءة', '<path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5M9 18h6M10 22h4"/>'],
    speed: ['السرعة', '<path d="m12 14 4-4M3.34 19a10 10 0 1 1 17.32 0"/>'],
    clock: ['المدة / الوقت', '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>'],
    calendar: ['التاريخ / الإصدار', '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/>'],
    size: ['الأبعاد', '<path d="M21 3 3 21M21 3h-6M21 3v6M3 21h6M3 21v-6"/>'],
    ruler: ['الطول / المقاس', '<path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2M11.5 9.5l2-2M8.5 6.5l2-2M17.5 15.5l2-2"/>'],
    feather: ['الوزن (خفيف)', '<path d="M12.67 19a2 2 0 0 0 1.42-.59l6.15-6.17a6 6 0 0 0-8.49-8.49L5.59 9.91A2 2 0 0 0 5 11.33V18a1 1 0 0 0 1 1z"/><path d="M16 8 2 22M17.5 15H9"/>'],
    weight: ['الوزن', '<path d="M6.5 8h11l3 12h-17z"/><circle cx="12" cy="5" r="2"/>'],
    color: ['اللون', '<circle cx="13.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/><circle cx="8.5" cy="7.5" r="1"/><circle cx="6.5" cy="12.5" r="1"/><path d="M12 2a10 10 0 0 0 0 20c.93 0 1.5-.75 1.5-1.66 0-.43-.17-.82-.44-1.11-.28-.3-.45-.7-.45-1.13 0-.92.75-1.66 1.67-1.66h1.99A5.73 5.73 0 0 0 22 10.7C22 5.9 17.52 2 12 2z"/>'],
    layers: ['المادة / الخامة', '<path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65M22 12.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>'],
    box: ['محتويات العلبة', '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>'],
    gift: ['هدية', '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/>'],
    truck: ['التوصيل', '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>'],
    gear: ['الميزات / الإعدادات', '<circle cx="12" cy="12" r="3"/><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/>'],
    star: ['ميزة', '<path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z"/>'],
    heart: ['الصحة', '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>'],
    check: ['عام', '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>']
  };
  // التلقائي: حسب كلمات اسم الخاصية (الأول المطابق)
  const RULES = [
    [/علام|ماركة|براند|brand/i, 'brand'], [/موديل|طراز|\bmodel\b|رقم/i, 'hash'], [/تقني|شريح|معالج|chip|cpu|processor/i, 'cpu'], [/شحن|charg/i, 'charge'], [/قدر|واط|قوة|power|watt/i, 'zap'],
    [/بطاري|battery|mah/i, 'battery'], [/جهد|إدخال|ادخال|فولت|input|volt/i, 'plug'], [/(^|[\s(])(ال)?رام($|[\s):])|ذاكر|\bram\b|memory/i, 'memory'],
    [/تخزين|سعة|storage/i, 'storage'], [/منفذ|مخرج|منافذ|\bports?\b|usb/i, 'usb'],
    [/كابل|سلك|cable/i, 'cable'], [/توافق|متوافق|compat/i, 'devs'], [/شاش|عرض|screen|display/i, 'screen'], [/كاميرا|camera/i, 'camera'],
    [/سماع|headphone|earbud/i, 'headphones'], [/مايك|ميكروفون|\bmic\b|microphone/i, 'mic'], [/صوت|audio|sound|سبيكر/i, 'sound'],
    [/واي|wifi|wi-fi/i, 'wifi'], [/بلوتوث|bluetooth/i, 'bt'], [/شبك|اتصال|network|\b[45]g\b/i, 'signal'], [/موقع|gps/i, 'gps'],
    [/منشأ|صنع|origin|country/i, 'globe'], [/ضمان|حماي|warranty/i, 'shield'], [/أمان|امان|بصمة|security/i, 'lock'],
    [/ماء|مياه|water|ip6|ip5/i, 'drop'], [/حرار|temp/i, 'temp'], [/تبريد|مروح|\bfans?\b|cooling/i, 'wind'], [/سطوع|brightness/i, 'sun'],
    [/إضاء|اضاء|ضوء|\bled\b|light/i, 'bulb'], [/سرع|speed/i, 'speed'], [/وزن|weight/i, 'feather'], [/طول|length/i, 'ruler'],
    [/مقاس|حجم|أبعاد|ابعاد|size|dimension/i, 'size'], [/لون|color|colour/i, 'color'], [/مادة|خامة|material/i, 'layers'],
    [/مدة|وقت|ساعة|time/i, 'clock'], [/تاريخ|إصدار|اصدار|سنة|year/i, 'calendar'], [/محتوي|العلبة|\bbox\b/i, 'box'], [/توصيل|شحنة|delivery/i, 'truck']
  ];
  const BRAND = /علام|ماركة|براند|brand/i;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const src = u => (u && !/^(https?:)?\/\//i.test(u) && u[0] !== '/' ? '/' + u : u);
  const auto = k => (RULES.find(r => r[0].test(k || '')) || [0, 'check'])[1];
  const key = s => (s && I[s.icon] ? s.icon : auto(s && s.k));
  const svg = (k, cls) => `<svg class="pst-i${cls ? ' ' + cls : ''}" viewBox="0 0 24 24" aria-hidden="true">${(I[k] || I.check)[1]}</svg>`;

  // specs: [{k, v, icon?}] — صف العلامة التجارية بشعارها (ويُضاف أولاً إذا للمنتج علامة وما في صف لها)؛ aside: HTML بجانب الجدول (اختياري)
  function html(specs, brand, aside) {
    const list = (specs || []).filter(s => s && (s.k || s.v));
    if (!list.length && !aside) return '';
    const logo = brand && brand.logo ? `<img class="pst-logo" src="${esc(src(brand.logo))}" alt="${esc(brand.name)}" loading="lazy">` : '';
    if (brand && brand.name && list.length && !list.some(s => BRAND.test(s.k || ''))) list.unshift({ k: 'العلامة التجارية', v: brand.name, icon: 'brand' });
    const rows = list.map(s => {
      const isB = logo && BRAND.test(s.k || '');
      return `<div${isB ? ' class="pst-b"' : ''}><dt>${svg(key(s))}<span>${esc(s.k)}</span></dt><dd>${isB ? logo : `<span dir="auto">${esc(s.v)}</span>`}</dd></div>`;
    }).join('');
    return `<section class="pst-w"><h3 class="pst-h">المواصفات الفنية</h3><div class="pst-g${aside && list.length ? '' : ' pst-g1'}">${list.length ? `<dl class="pst">${rows}</dl>` : ''}${aside || ''}</div></section>`;
  }

  window.SpecTable = { ICONS: I, auto, key, svg, html };
})();
