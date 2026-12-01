// كتالوج المنتجات التجريبي + بطاقة المنتج (مشترك بين الصفحة الرئيسية وصفحة السلة)
// يُستبدل ببيانات لوحة التحكم عند ربط المنتجات بالخادم
const Catalog = (function () {
  const IMG = {
    headset: 'images/headset.webp', ear: 'images/earphones.webp', hub: 'images/hub.webp',
    fan: 'images/fan.webp', phoneBlue: 'images/cat-1.webp', phoneBlack: 'images/cat-2.webp'
  };

  // [الاسم، الصورة، السعر، السعر قبل الخصم، التقييم، عدد التقييمات، شارة]
  const SECTIONS = [
    { id: 'headsets', title: 'سماعات جيمنج', products: [
      ['سماعة HyperX Cloud II جيمنج بمايك قابل للفصل، صوت محيطي 7.1', 'headset', 24.900, 32.000, 4.7, 1284, 'الأكثر مبيعاً'],
      ['سماعة أذن HyperX Cloud Earbuds II مع علبة حمل وسدادات إضافية', 'ear', 12.500, 15.000, 4.5, 642, null],
      ['سماعة جيمنج سلكية خفيفة بوسائد مريحة لجلسات اللعب الطويلة', 'headset', 18.750, null, 4.3, 318, null],
      ['سماعة أذن للألعاب بتأخير منخفض ومايك مدمج، أحمر', 'ear', 8.900, 11.500, 4.4, 207, 'عرض محدود'],
      ['سماعة HyperX Cloud II أحمر وأسود، متوافقة مع الجوال والكمبيوتر', 'headset', 26.000, null, 4.8, 956, null],
      ['سماعة أذن سلكية مع مايك وتحكم بالصوت، تشمل 3 مقاسات سدادات', 'ear', 6.250, null, 4.1, 89, null],
      ['سماعة جيمنج احترافية مع إلغاء ضوضاء للمايك', 'headset', 29.500, 35.000, 4.6, 431, 'جديد'],
      ['سماعة أذن ببجي بصوت ثلاثي الأبعاد لتحديد اتجاه الخطوات', 'ear', 9.750, null, 4.2, 156, null]
    ] },
    { id: 'adapters', title: 'أدابترات', products: [
      ['أدابتر جيمنج شفاف RGB متعدد المنافذ HDMI و USB 3.0 و Type-C', 'hub', 19.900, 24.000, 4.6, 512, 'الأكثر مبيعاً'],
      ['موزّع USB-C بإضاءة RGB وشحن PD 100W، 10Gbps', 'hub', 22.500, null, 4.5, 274, null],
      ['قاعدة جوال للألعاب مع منافذ HDMI و USB وتبريد', 'hub', 27.000, 31.500, 4.4, 133, 'عرض محدود'],
      ['أدابتر Type-C إلى HDMI 4K لعرض الجوال على الشاشة', 'hub', 7.500, null, 4.3, 389, null],
      ['محطة توصيل شفافة 8 في 1 لأجهزة الألعاب والجوال', 'hub', 24.750, null, 4.7, 98, 'جديد'],
      ['أدابتر شحن وصوت في نفس الوقت للجوال أثناء اللعب', 'hub', 5.900, 7.000, 4.0, 211, null]
    ] },
    { id: 'chargers', title: 'شواحن', products: [
      ['شاحن جيمنج سريع 65W مع منفذين Type-C و USB', 'hub', 9.900, 12.500, 4.6, 742, 'الأكثر مبيعاً'],
      ['شاحن سريع 120W للجوالات المدعومة مع كابل', 'hub', 14.500, null, 4.5, 365, null],
      ['قاعدة شحن جيمنج بإضاءة RGB وتبريد مدمج', 'fan', 16.750, 19.900, 4.4, 128, 'عرض محدود'],
      ['شاحن سيارة سريع 45W بمنفذين', 'hub', 6.500, null, 4.2, 196, null],
      ['شاحن مغناطيسي لاسلكي مع مروحة تبريد', 'fan', 13.250, null, 4.3, 87, 'جديد'],
      ['شاحن جداري صغير 30W Type-C', 'hub', 4.750, 5.500, 4.1, 403, null]
    ] },
    { id: 'fans', title: 'مراوح تبريد', products: [
      ['مروحة تبريد RedMagic مغناطيسية بإضاءة RGB للجوال', 'fan', 17.900, 21.000, 4.8, 1093, 'الأكثر مبيعاً'],
      ['مروحة تبريد ببجي بمشبك قابل للتعديل وتبريد سريع', 'fan', 11.500, null, 4.5, 538, null],
      ['مروحة تبريد كربون فايبر بشاشة حرارة', 'fan', 19.750, 23.000, 4.6, 247, 'عرض محدود'],
      ['مروحة تبريد صامتة للجوال مع شحن مرور', 'fan', 9.900, null, 4.2, 176, null],
      ['مروحة تبريد مغناطيسية نحيفة لأجهزة MagSafe', 'fan', 13.000, null, 4.4, 92, 'جديد'],
      ['مروحة تبريد احترافية بتبريد أشباه الموصلات', 'fan', 22.500, 26.000, 4.7, 311, null]
    ] },
    { id: 'phones', title: 'هواتف الألعاب', products: [
      ['RedMagic 10 Pro أزرق، 512GB، شاشة 120Hz وتبريد نشط', 'phoneBlue', 289.000, 319.000, 4.8, 864, 'الأكثر مبيعاً'],
      ['RedMagic 10 Pro أسود، 512GB، معالج Snapdragon', 'phoneBlack', 279.000, 309.000, 4.7, 702, null],
      ['RedMagic 10 Pro أزرق، 256GB', 'phoneBlue', 249.000, null, 4.6, 315, 'عرض محدود'],
      ['RedMagic 10 Pro أسود، 1TB، إصدار المحترفين', 'phoneBlack', 339.000, 365.000, 4.9, 128, 'جديد'],
      ['RedMagic 10 Pro أزرق مع مروحة تبريد هدية', 'phoneBlue', 299.000, null, 4.8, 96, null]
    ] }
  ];

  // ===== أقسام بعرض شبكة (بدون تمرير): 12 منتجاً لتمتلئ الصفوف على كل المقاسات =====
  const bySection = id => SECTIONS.find(x => x.id === id).products;
  const pick = (list, badge) => list.map(([id, i]) => {
    const p = [...bySection(id)[i]];
    if (badge !== undefined) p[6] = badge;
    return p;
  });
  SECTIONS.push(
    { id: 'deals', title: 'عروض اليوم', layout: 'grid', products: pick([
      ['headsets', 0], ['fans', 0], ['adapters', 0], ['chargers', 0], ['headsets', 1], ['fans', 2],
      ['adapters', 2], ['chargers', 2], ['headsets', 3], ['fans', 5], ['phones', 0], ['headsets', 6]
    ], 'عرض محدود') },
    { id: 'new', title: 'وصل حديثاً', layout: 'grid', products: pick([
      ['phones', 3], ['headsets', 6], ['fans', 4], ['adapters', 4], ['chargers', 4], ['headsets', 4],
      ['adapters', 1], ['fans', 1], ['chargers', 1], ['headsets', 2], ['fans', 3], ['adapters', 3]
    ], 'جديد') },
    { id: 'best', title: 'الأكثر مبيعاً', layout: 'grid', products: pick([
      ['phones', 0], ['headsets', 0], ['fans', 0], ['adapters', 0], ['chargers', 0], ['phones', 1],
      ['headsets', 4], ['fans', 2], ['adapters', 1], ['chargers', 1], ['headsets', 7], ['fans', 1]
    ], 'الأكثر مبيعاً') }
  );

  // مخزون تجريبي ثابت لكل منتج (يُستبدل بالمخزون الحقيقي من لوحة التحكم)
  function stockFor(name) {
    let h = 0;
    for (const ch of name) h = (h * 31 + ch.charCodeAt(0)) % 1000;
    if (h % 11 === 0) return 0;          // نفد
    if (h % 5 === 0) return 1 + (h % 4); // كمية قليلة
    return 6 + (h % 40);
  }

  const fmt = n => n.toFixed(3);
  // السعر بأسلوب أمازون: الرقم الكبير والفلوس أصغر
  const priceHtml = n => {
    const [whole, fils] = fmt(n).split('.');
    return `<span class="pc-price"><span class="pc-cur">د.ك</span><span class="pc-whole">${whole}</span><span class="pc-fils">.${fils}</span></span>`;
  };

  // رابط صفحة المنتج: معرّف أول ظهور للمنتج (نفس المنتج يظهر في أكثر من قسم)
  const firstIdByName = {};
  SECTIONS.forEach(sec => sec.products.forEach((p, i) => { if (!firstIdByName[p[0]]) firstIdByName[p[0]] = `${sec.id}-${i}`; }));
  const productUrl = name => `product.html?id=${firstIdByName[name]}`;

  function card(p, sectionId, i) {
    const [name, img, price, old, , , badge] = p;   // التقييم غير معروض حالياً
    const off = old ? Math.round((1 - price / old) * 100) : 0;
    const stock = stockFor(name);
    return `<article class="pc" data-id="${sectionId}-${i}">
      <a href="${productUrl(name)}" class="pc-img">
        ${badge ? `<span class="pc-badge${badge === 'الأكثر مبيعاً' ? ' best' : ''}">${badge}</span>` : ''}
        <img src="${IMG[img]}" alt="${name}" loading="lazy">
      </a>
      <div class="pc-body">
        <a href="${productUrl(name)}" class="pc-name">${name}</a>
        <div class="pc-prices">
          ${off ? `<span class="pc-off">-${off}%</span>` : ''}
          ${priceHtml(price)}
        </div>
        ${old ? `<div class="pc-old">السعر السابق: <s>${fmt(old)} د.ك</s></div>` : ''}
        ${stock === 0 ? '<span class="pc-stock out">نفد من المخزون</span>' : stock <= 5 ? `<span class="pc-stock low">${stock === 1 ? 'آخر قطعة' : `آخر ${stock} قطع`}</span>` : ''}
        ${stock === 0 ? '<button type="button" class="pc-add" disabled>غير متوفر</button>' : '<button type="button" class="pc-add">أضف إلى السلة</button>'}
      </div>
    </article>`;
  }

  // بطاقة منتج من قاعدة البيانات (الصفحة الرئيسية من لوحة التحكم)
  const escH = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  function dbCard(p) {
    const id = 'db-' + p.id;
    // للسلة وزر «أضف إلى السلة»
    byId[id] = { id, canonical: id, name: p.name, img: p.image || IMG.headset, price: p.price, old: p.old, stock: p.stock };
    const url = '/p/' + encodeURIComponent(p.slug);
    const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
    return `<article class="pc" data-id="${id}">
      <a href="${url}" class="pc-img">
        ${p.image ? `<img src="${escH(p.image)}" alt="${escH(p.alt || p.name)}" loading="lazy">` : `<img src="${IMG.headset}" alt="" loading="lazy">`}
      </a>
      <div class="pc-body">
        <a href="${url}" class="pc-name">${escH(p.name)}</a>
        <div class="pc-prices">
          ${off ? `<span class="pc-off">-${off}%</span>` : ''}
          ${priceHtml(p.price)}
        </div>
        ${p.old ? `<div class="pc-old">السعر السابق: <s>${fmt(p.old)} د.ك</s></div>` : ''}
        ${p.stock === 0 ? '<span class="pc-stock out">نفد من المخزون</span>' : p.stock <= 5 ? `<span class="pc-stock low">${p.stock === 1 ? 'آخر قطعة' : `آخر ${p.stock} قطع`}</span>` : ''}
        ${p.stock === 0 ? '<button type="button" class="pc-add" disabled>غير متوفر</button>' : '<button type="button" class="pc-add">أضف إلى السلة</button>'}
      </div>
    </article>`;
  }

  const sectionTitle = id => SECTIONS.find(s => s.id === id)?.title || '';

  // العلامات التجارية (للبحث وقسم «تسوق حسب العلامة التجارية»)
  const BRANDS = {
    ugreen: { name: 'UGREEN', ar: 'يوجرين', logo: 'images/brand-ugreen.webp', color: '#3a8a3e', desc: 'أدابترات وموزّعات وملحقات توصيل بجودة عالية' },
    xiaomi: { name: 'Xiaomi', ar: 'شاومي', logo: 'images/brand-xiaomi.webp', color: '#ff6900', desc: 'شواحن وإلكترونيات ذكية بأسعار مناسبة' },
    redmagic: { name: 'RedMagic', ar: 'ريد ماجيك', logo: 'images/brand-redmagic.webp', color: '#e8231a', desc: 'هواتف الألعاب ومراوح التبريد للاعبين المحترفين' },
    baseus: { name: 'Baseus', ar: 'بيسوس', logo: 'images/brand-baseus.webp', color: '#f5d800', desc: 'شواحن وكابلات وإكسسوارات عملية للجوال' }
  };
  // ربط تجريبي للمنتجات بالعلامات (يُحدد من لوحة التحكم لاحقاً)
  function brandFor(section, i, name) {
    if (section === 'adapters') return i % 2 ? 'baseus' : 'ugreen';
    if (section === 'chargers') return i % 2 ? 'xiaomi' : 'baseus';
    if (section === 'fans' || section === 'phones' || /redmagic/i.test(name)) return 'redmagic';
    return null;
  }

  // كل المنتجات مع معرّفاتها: { id, name, img, price, old, badge }
  const all = [];
  SECTIONS.forEach(sec => sec.products.forEach((p, i) => {
    all.push({ id: `${sec.id}-${i}`, name: p[0], img: IMG[p[1]], price: p[2], old: p[3], badge: p[6], raw: p, section: sec.id, stock: stockFor(p[0]), brand: brandFor(sec.id, i, p[0]) });
  }));
  // نسخ الأقسام المكررة تأخذ بيانات المنتج الأساسي (القسم والعلامة)
  all.forEach(x => {
    const base = all.find(y => y.id === firstIdByName[x.name]);
    x.canonical = base.id;
    if (base !== x) { x.section = base.section; x.brand = base.brand; }
  });
  const byId = Object.fromEntries(all.map(x => [x.id, x]));

  // ===== تفاصيل صفحة المنتج (تجريبية، تُكتب من لوحة التحكم لاحقاً) =====
  const IMG_KEY = Object.fromEntries(Object.entries(IMG).map(([k, v]) => [v, v.split('/').pop().replace('.webp', '')]));
  const gallery = p => [1, 2, 3, 4].map(n => `images/p/${IMG_KEY[p.img]}-${n}.webp`);
  const skuFor = p => `MJ-${p.section.slice(0, 3).toUpperCase()}-${String(1000 + Number(p.canonical.split('-').pop()) * 7 + p.section.length * 13)}`;

  function details(p) {
    const n = p.name;
    const b = p.brand ? BRANDS[p.brand] : null;
    const watt = (n.match(/(\d+)W/) || [])[1];
    const storage = (n.match(/(\d+(?:GB|TB))/) || [])[1];
    const color = /أسود/.test(n) ? 'أسود' : /أزرق/.test(n) ? 'أزرق' : /أحمر/.test(n) ? 'أحمر وأسود' : null;
    const isEar = /أذن/.test(n);
    const base = { 'العلامة التجارية': b ? `${b.name} (${b.ar})` : 'غير محددة', 'القسم': sectionTitle(p.section), 'رقم المنتج (SKU)': skuFor(p) };
    const T = {
      headsets: {
        desc: `${n}. صُممت لجلسات اللعب الطويلة بصوت واضح يساعدك على تحديد اتجاه الخطوات والطلقات، مع مايك يوصل صوتك لفريقك بوضوح. خفيفة ومريحة على ${isEar ? 'الأذن' : 'الرأس'}، ومناسبة للجوال والكمبيوتر وأجهزة الألعاب.`,
        highlights: ['صوت واضح ومجسّم لتحديد الاتجاهات في الألعاب', 'مايك مدمج بعزل للضوضاء المحيطة', `تصميم ${isEar ? 'خفيف داخل الأذن مع سدادات بمقاسات مختلفة' : 'مريح بوسائد ناعمة لجلسات طويلة'}`, 'متوافقة مع الجوال والكمبيوتر وأجهزة الألعاب'],
        specs: { 'النوع': isEar ? 'سماعة أذن' : 'سماعة رأس', 'طريقة الاتصال': 'سلكي 3.5 ملم', 'المايك': 'مدمج', 'التوافق': 'الجوال، الكمبيوتر، أجهزة الألعاب', 'اللون': color || 'أحمر وأسود' }
      },
      adapters: {
        desc: `${n}. يوسّع منافذ جوالك أو جهازك اللوحي لتوصيل الشاشة والملحقات والشحن في نفس الوقت، بتصميم شفاف وإضاءة RGB تناسب أجواء الألعاب.`,
        highlights: ['منافذ متعددة للشاشة والملحقات', 'شحن وتشغيل في نفس الوقت', 'تصميم شفاف بإضاءة RGB', 'توصيل مباشر بدون برامج'],
        specs: { 'النوع': 'أدابتر / موزّع', 'المدخل': 'USB-C', 'المنافذ': 'HDMI، USB 3.0، USB-C', 'الإضاءة': 'RGB', 'التوافق': 'الجوال، الأجهزة اللوحية، اللابتوب' }
      },
      chargers: {
        desc: `${n}. شحن سريع وآمن لجوالك وأجهزتك، مع حماية من ارتفاع الحرارة والجهد الزائد، وحجم عملي للبيت والسفر.`,
        highlights: [watt ? `قدرة شحن ${watt} واط` : 'شحن سريع', 'حماية من ارتفاع الحرارة والجهد الزائد', 'متوافق مع معظم الجوالات والأجهزة', 'تصميم صغير وخفيف'],
        specs: { 'النوع': 'شاحن', 'القدرة': watt ? `${watt} واط` : '—', 'المنافذ': 'USB-C، USB-A', 'الشحن السريع': 'مدعوم', 'الحماية': 'الحرارة، الجهد الزائد، الدائرة القصيرة' }
      },
      fans: {
        desc: `${n}. يحافظ على حرارة جوالك منخفضة أثناء اللعب الطويل حتى يبقى الأداء ثابتاً بدون تقطيع، مع إضاءة RGB وتثبيت سهل.`,
        highlights: ['تبريد سريع يمنع ارتفاع حرارة الجوال', 'أداء ثابت أثناء الألعاب الطويلة', `تثبيت ${/مغناطيس/.test(n) ? 'مغناطيسي سريع' : 'بمشبك قابل للتعديل'}`, 'إضاءة RGB'],
        specs: { 'النوع': 'مروحة تبريد للجوال', 'التثبيت': /مغناطيس/.test(n) ? 'مغناطيسي' : 'مشبك قابل للتعديل', 'التغذية': 'USB-C', 'الإضاءة': 'RGB', 'التوافق': 'معظم الجوالات' }
      },
      phones: {
        desc: `${n}. هاتف مصمم للألعاب بأداء قوي وشاشة سريعة الاستجابة 120Hz، مع نظام تبريد نشط يحافظ على الأداء أثناء اللعب الطويل.`,
        highlights: ['شاشة بمعدل تحديث 120Hz', 'نظام تبريد نشط مدمج', 'أداء مخصص للألعاب', storage ? `سعة تخزين ${storage}` : 'سعة تخزين كبيرة'],
        specs: { 'النوع': 'هاتف ألعاب', 'السعة': storage || '—', 'اللون': color || '—', 'الشاشة': '120Hz', 'التبريد': 'نشط (مروحة مدمجة)' }
      }
    };
    const t = T[p.section] || { desc: n, highlights: [], specs: {} };
    return { desc: t.desc, highlights: t.highlights, specs: { ...base, ...t.specs }, gallery: gallery(p), sku: skuFor(p) };
  }
  // نسخ أخرى من نفس المنتج (مثل ألوان وسعات الهاتف): نفس القسم وأول 3 كلمات متطابقة
  function versions(p) {
    const key = p.name.split(' ').slice(0, 3).join(' ');
    return all.filter(x => x.id === x.canonical && x.section === p.section && x.name.startsWith(key));
  }

  return { IMG, SECTIONS, BRANDS, all, byId, card, dbCard, fmt, priceHtml, sectionTitle, details, versions, productUrl };
})();
