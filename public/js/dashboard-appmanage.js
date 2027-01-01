// لوحة التحكم ← التطبيق: تحكم وإحصاءات (التحديث الإجباري / الصيانة / النافذة الإعلانية / أرقام الاستخدام)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('amControl')) return;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));   // ' لأن data-wp='…' (منتج مثل Levi's)
  const n = x => Number(x || 0).toLocaleString('ar-KW');
  const kwd = x => Number(x || 0).toLocaleString('ar-KW', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' د.ك';
  const tg = (b, on) => { b.classList.toggle('on', !!on); b.setAttribute('aria-checked', !!on); };
  const isOn = b => b.getAttribute('aria-checked') === 'true';
  const say = (id, t, type) => { $(id).textContent = t || ''; $(id).className = 'save-msg ' + (type || ''); };
  // UTC ← قيمة datetime-local بتوقيت الكويت
  const toLocal = iso => { if (!iso) return ''; const d = new Date(new Date(iso).getTime() + 3 * 3600e3); return d.toISOString().slice(0, 16); };
  let popImg = '', loaded = false;

  function errors(form, e) {
    form.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    Object.entries(e.fields || {}).forEach(([k, v]) => {
      const el = form.querySelector(`[data-err="${k}"]`) || form.querySelector(`[name="${k}"]`)?.closest('.fld')?.querySelector('.ferr');
      if (el) el.textContent = [].concat(v)[0];
    });
  }
  function drawImg(url) {
    popImg = url || '';
    $('amPopImg').innerHTML = popImg ? `<img src="${esc(/^https?:/.test(popImg) ? popImg : '/' + popImg.replace(/^\//, ''))}" alt="">` : '<span>بدون صورة</span>';
  }

  // شكل بطاقة المنتج في التطبيق: يُحفظ فوراً ويتغير عند العملاء بدون تحديث التطبيق
  const CARDS = ['الأساسي (الحالي)', 'الأنيق الناعم', 'الكلاسيكي', 'الفاخر', 'الملصق', 'البسيط', 'الزر العريض الداكن',
    'الغامر', 'الإطار الذهبي', 'الملوّن الهادئ', 'شريط السعر', 'التذكرة', 'الكبسولة العائمة'];
  function drawCards(cur) {
    $('amCards').innerHTML = CARDS.map((t, i) => `<button type="button" class="am-card${i === cur ? ' on' : ''}" role="radio" aria-checked="${i === cur}" data-cs="${i}"><img src="/images/ac/${i}.webp" alt="" loading="lazy"><b>${i ? i + ' · ' : ''}${esc(t)}</b></button>`).join('');
  }
  $('amCards').addEventListener('click', async e => {
    const b = e.target.closest('[data-cs]');
    if (!b || b.classList.contains('on')) return;
    const prev = $('amCards').querySelector('.on')?.dataset.cs;
    drawCards(+b.dataset.cs); say('amCardMsg', '…');
    try { const r = await Api.put('admin/app-manage/card-style', { card_style: +b.dataset.cs }); say('amCardMsg', '✓ ' + r.message, 'ok'); }
    catch (err) { drawCards(+(prev || 0)); say('amCardMsg', err.message, 'err'); }
  });

  // خط التطبيق: نفس الفكرة (0 الافتراضي، 1 Cairo، 2 IBM Plex Sans Arabic)
  const FONTS = [
    ['الافتراضي', 'آيفون: خط النظام · أندرويد: Cairo', 'system-ui, -apple-system, sans-serif'],
    ['Cairo', 'خط عربي عصري ومستدير', 'AMCairo, sans-serif'],
    ['IBM Plex Sans Arabic', 'خط واضح ومرتب', 'AMPlex, sans-serif'],
  ];
  function drawFonts(cur) {
    $('amFonts').innerHTML = FONTS.map(([t, d, f], i) => `<button type="button" class="am-font${i === cur ? ' on' : ''}" role="radio" aria-checked="${i === cur}" data-fs="${i}"><span style="font-family:${f}">توباد — تسوق أحدث الأجهزة<small style="font-family:${f}">سماعات · ساعات · إكسسوارات 25.500 د.ك</small></span><b>${esc(t)}</b><em>${esc(d)}</em></button>`).join('');
  }
  $('amFonts').addEventListener('click', async e => {
    const b = e.target.closest('[data-fs]');
    if (!b || b.classList.contains('on')) return;
    const prev = $('amFonts').querySelector('.on')?.dataset.fs;
    drawFonts(+b.dataset.fs); say('amFontMsg', '…');
    try { const r = await Api.put('admin/app-manage/font-style', { font_style: +b.dataset.fs }); say('amFontMsg', '✓ ' + r.message, 'ok'); }
    catch (err) { drawFonts(+(prev || 0)); say('amFontMsg', err.message, 'err'); }
  });

  // شكل الشريط السفلي وصفحة الأقسام في التطبيق (نفس الفكرة: يُحفظ فوراً)
  const NAVS = ['الكبسولة البيضاء (الحالي)', 'الليلي الفاخر', 'الزجاجي', 'الزر البارز', 'الذهبي', 'الموجة', 'نيون الجيمنج', 'أمازون العائم (يحتاج نسخة 0.11.26)'];
  const CATS = ['الأساسي (الحالي)', 'القائمة الجانبية', 'البطاقات الملوّنة', 'القائمة الأنيقة', 'البنتو', 'التبويبات', 'الشرائح'];
  const BARS = ['الأساسي (الحالي)', 'الكبسولة الذكية', 'اللوحة الموحدة', 'الترتيب السريع'];
  const SUGS = ['الأساسي (الحالي)', 'الشرائح والبطاقات', 'أمازون المرتب', 'العصري الجريء'];
  const PDS = ['الأساسي (الحالي)', 'الورقة', 'النظيف', 'العصري'];
  const BRDS = ['الحالي', 'صور من منتجاتها', 'نظيف مع زر', 'لون العلامة', 'شريط منتجات'];
  // صفحة تسجيل الدخول: القيمة المحفوظة = رقم التصميم المعتمد (Settings::AUTH_STYLES)
  const AUTHS = { 0: 'الحالي', 1: 'صور المنتجات', 2: 'أصفر كامل', 4: 'خطوة بخطوة', 6: 'فوق المتجر', 7: 'ليلي', 12: 'مرقّمة', 15: 'قسمين', 16: 'مع الفوائد' };
  // صفحة «حسابي» وصفحاتها (تبويب «واجهات أخرى»): Settings::ACCOUNT_STYLES
  const ACCS = ['الحالي', 'الطلب أولاً', 'رأس أصفر', 'قائمة نظيفة', 'كل شي بصفحة', 'خط الزمن', 'فاتورة'];
  const LOOKS = {
    account_style: { box: 'amAccs', msg: 'amAccMsg', names: ACCS, img: 'aacc', cls: 'am-nav am-pd' },
    nav_style: { box: 'amNavs', msg: 'amNavMsg', names: NAVS, img: 'an', cls: 'am-nav' },
    cats_style: { box: 'amCatsDesigns', msg: 'amCatsMsg', names: CATS, img: 'acat', cls: 'am-card' },
    bar_style: { box: 'amBars', msg: 'amBarMsg', names: BARS, img: 'abar', cls: 'am-nav am-bar' },
    suggest_style: { box: 'amSugs', msg: 'amSugMsg', names: SUGS, img: 'asug', cls: 'am-nav am-sug' },
    product_style: { box: 'amPds', msg: 'amPdMsg', names: PDS, img: 'apd', cls: 'am-nav am-pd' },
    auth_style: { box: 'amAuths', msg: 'amAuthMsg', names: AUTHS, img: 'aauth', cls: 'am-nav am-pd' },
    brand_style: { box: 'amBrds', msg: 'amBrdMsg', names: BRDS, img: 'abrd', v: '?v=2', cls: 'am-nav am-brd' },
    brand_style_web: { box: 'amBrdsWeb', msg: 'amBrdWebMsg', names: BRDS, img: 'abrd', v: '?v=2', cls: 'am-nav am-brd' },
  };
  function drawLook(key, cur) {
    const L = LOOKS[key];
    $(L.box).innerHTML = Object.keys(L.names).map(Number).map(i => `<button type="button" class="${L.cls}${i === cur ? ' on' : ''}" role="radio" aria-checked="${i === cur}" data-lk="${i}"><img src="/images/${L.img}/${i}.webp${L.v || ''}" alt="" loading="lazy"><b>${i ? i + ' · ' : ''}${esc(L.names[i])}</b></button>`).join('');
  }
  Object.entries(LOOKS).forEach(([key, L]) => {
    $(L.box).addEventListener('click', async e => {
      const b = e.target.closest('[data-lk]');
      if (!b || b.classList.contains('on')) return;
      const prev = $(L.box).querySelector('.on')?.dataset.lk;
      drawLook(key, +b.dataset.lk); say(L.msg, '…');
      try { const r = await Api.put('admin/app-manage/look', { [key]: +b.dataset.lk }); say(L.msg, '✓ ' + r.message, 'ok'); }
      catch (err) { drawLook(key, +(prev || 0)); say(L.msg, err.message, 'err'); }
    });
  });

  // تبويبا الصفحة: «التحكم والإحصاءات» و«واجهات أخرى»
  $('amTabs').addEventListener('click', e => {
    const b = e.target.closest('[data-amt]');
    if (!b) return;
    $('amTabs').querySelectorAll('[data-amt]').forEach(x => { const on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-selected', on); $(x.dataset.amt).hidden = !on; });
  });

  // تقليب صور المنتج داخل البطاقة (تشغيل/إيقاف، يُحفظ فوراً)
  $('amGallery').addEventListener('click', async () => {
    const b = $('amGallery'), on = !isOn(b);
    tg(b, on); say('amGalMsg', '…');
    try { const r = await Api.put('admin/app-manage/look', { card_gallery: on }); say('amGalMsg', '✓ ' + r.message, 'ok'); }
    catch (err) { tg(b, !on); say('amGalMsg', err.message, 'err'); }
  });

  async function load() {
    try {
      const r = await Api.get('admin/app-manage');
      loaded = true;
      const c = r.control, p = r.popup;
      $('amMin').value = c.min_version || ''; $('amLatest').value = c.latest_version || ''; $('amUpdMsg').value = c.update_message || '';
      tg($('amMaint'), c.maintenance); $('amMaintMsg').value = c.maintenance_message || '';
      $('amVersions').textContent = r.store_links.android_url || r.store_links.ios_url ? '' : '⚠️ أضف روابط التطبيق في المتاجر (الصفحات والفوتر) حتى يفتح زر «تحديث» صفحة التطبيق.';
      drawCards(+c.card_style || 0);
      drawFonts(+c.font_style || 0);
      drawLook('nav_style', +c.nav_style || 0);
      drawLook('cats_style', +c.cats_style || 0);
      drawLook('bar_style', +c.bar_style || 0);
      drawLook('suggest_style', +c.suggest_style || 0);
      drawLook('product_style', +c.product_style || 0);
      drawLook('auth_style', +c.auth_style || 0);
      drawLook('account_style', +c.account_style || 0);
      drawLook('brand_style', +c.brand_style || 0);
      drawLook('brand_style_web', +(c.brand_style_web ?? c.brand_style) || 0);
      tg($('amGallery'), c.card_gallery !== false);
      tg($('amPopOn'), p.enabled); drawImg(p.image);
      $('amPopLink').value = p.link || ''; $('amPopBtn').value = p.button || ''; $('amPopFreq').value = p.frequency || 'once';
      $('amPopFrom').value = toLocal(p.starts_at); $('amPopTo').value = toLocal(p.ends_at);
      if (r.week) drawWeek(r.week);
      stCats = r.categories || [];
      if (r.stories) drawStories(r.stories);
    } catch (e) { say('amCtlMsg', e.message, 'err'); }
    loadStats();
    loadErrors();
  }

  // «منتج الأسبوع» في رئيسية التطبيق والمتجر
  // أكثر من منتج بالترتيب (حتى 10): ↑↓ للترتيب و ✕ للحذف
  let weekList = [], wqT = 0;
  const WEEK_MAX = 10;
  const wkImg = p => p.image ? `<img src="${esc(/^https?:/.test(p.image) ? p.image : '/' + String(p.image).replace(/^\//, ''))}" alt="">` : '<i></i>';
  function drawWeekSel(list) {
    weekList = list || [];
    $('amWeekSel').innerHTML = weekList.length ? weekList.map((p, i) => `<div class="am-wk-pick${p.hidden ? ' off' : ''}">
        <em>${i + 1}</em>${wkImg(p)}<b>${esc(p.name)}${p.hidden ? ' <small class="ferr">مخفي في المتجر</small>' : ''}</b>
        <span>${p.price != null ? kwd(p.price) : ''}${p.old ? ` <s>${kwd(p.old)}</s>` : ''}</span>
        <span class="am-wk-act">
          <button type="button" class="btn o sm" data-wk-up="${i}" ${i ? '' : 'disabled'} aria-label="لفوق">↑</button>
          <button type="button" class="btn o sm" data-wk-down="${i}" ${i < weekList.length - 1 ? '' : 'disabled'} aria-label="لتحت">↓</button>
          <button type="button" class="btn o sm" data-wk-del="${i}" aria-label="حذف">✕</button>
        </span></div>`).join('') : '<div class="am-wk-pick"><span class="hint">لم يُختر منتج</span></div>';
    $('amWeekQ').disabled = weekList.length >= WEEK_MAX;
    $('amWeekQ').placeholder = weekList.length >= WEEK_MAX ? `وصلت الحد (${WEEK_MAX} منتجات)` : 'ابحث باسم المنتج أو SKU لإضافته';
  }
  $('amWeekSel').addEventListener('click', e => {
    const b = e.target.closest('[data-wk-up],[data-wk-down],[data-wk-del]'); if (!b) return;
    const l = weekList.slice();
    if (b.dataset.wkDel != null) l.splice(+b.dataset.wkDel, 1);
    else {
      const i = +(b.dataset.wkUp ?? b.dataset.wkDown), j = b.dataset.wkUp != null ? i - 1 : i + 1;
      [l[i], l[j]] = [l[j], l[i]];
    }
    drawWeekSel(l);
  });
  function drawWeek(w) {
    tg($('amWeekOn'), w.enabled); drawWeekSel(w.products || (w.product ? [w.product] : []));
    $('amWeekTitle').value = w.title || ''; $('amWeekNote').value = w.note || ''; $('amWeekEnd').value = toLocal(w.ends_at);
    weekTimer(w.timer !== false);
    // شكل البطاقة: نفس الاختيار للتطبيق (من 1.0.6) والمتجر
    ($('amWeekStyles').querySelector(`input[value="${w.style || 'classic'}"]`) || $('amWeekStyles').querySelector('input')).checked = true;
    $('amWeekSec').value = w.seconds || 3; weekAuto(w.auto !== false);
    say('amWeekMsg', w.enabled ? (w.live ? '● ظاهر الآن في التطبيق والمتجر' : '⚠️ لا يظهر الآن (انتهى الوقت أو المنتج مخفي)') : '', w.enabled ? (w.live ? 'ok' : 'err') : '');
  }
  $('amWeekQ').addEventListener('input', () => {
    clearTimeout(wqT);
    const q = $('amWeekQ').value.trim();
    if (!q) { $('amWeekRes').hidden = true; return; }
    wqT = setTimeout(async () => {
      try {
        const r = await Api.get('admin/slider/products?q=' + encodeURIComponent(q));
        $('amWeekRes').innerHTML = r.products.length ? r.products.map(p => `<button type="button" data-wp='${esc(JSON.stringify(p))}'>${p.image ? `<img src="${esc(/^https?:/.test(p.image) ? p.image : '/' + String(p.image).replace(/^\//, ''))}" alt="">` : '<i></i>'}<b>${esc(p.name)}</b><span>${kwd(p.price)}</span></button>`).join('') : '<p class="hint">لا توجد نتائج.</p>';
        $('amWeekRes').hidden = false;
      } catch (e) { $('amWeekRes').innerHTML = `<p class="save-msg err">${esc(e.message)}</p>`; $('amWeekRes').hidden = false; }
    }, 250);
  });
  $('amWeekRes').addEventListener('click', e => {
    const b = e.target.closest('[data-wp]'); if (!b) return;
    const p = JSON.parse(b.dataset.wp);
    if (!weekList.some(x => x.id === p.id) && weekList.length < WEEK_MAX) drawWeekSel([...weekList, p]);
    $('amWeekRes').hidden = true; $('amWeekQ').value = '';
  });
  $('amWeekOn').addEventListener('click', () => tg($('amWeekOn'), !isOn($('amWeekOn'))));
  // عدّاد الوقت: موقّف = بدون عدّاد ولا نهاية، فحقل «ينتهي» يختفي
  function weekTimer(on) { tg($('amWeekTimer'), on); $('amWeekEndBox').hidden = !on; }
  $('amWeekTimer').addEventListener('click', () => weekTimer(!isOn($('amWeekTimer'))));
  // أُوقف أو شُغّل من «واجهة المتجر»: نفس الإعداد، فلا يرجّعه الحفظ هنا للقيمة القديمة
  document.addEventListener('home:week', e => {
    if (!loaded) return;
    tg($('amWeekOn'), e.detail.is_active); say('amWeekMsg', e.detail.is_active ? '● ظاهر الآن في التطبيق والمتجر' : '', e.detail.is_active ? 'ok' : '');
  });
  // التغيير التلقائي: للشكل الأصفر فقط؛ موقّف = حقل الثواني يختفي
  function weekAuto(on) { tg($('amWeekAuto'), on); $('amWeekSecBox').hidden = !on; $('amWeekAutoBox').hidden = $('amWeekStyles').querySelector('input:checked')?.value !== 'hero'; }
  $('amWeekAuto').addEventListener('click', () => weekAuto(!isOn($('amWeekAuto'))));
  $('amWeekStyles').addEventListener('change', () => weekAuto(isOn($('amWeekAuto'))));
  $('amWeek').addEventListener('submit', async e => {
    e.preventDefault();
    try {
      const r = await Api.put('admin/app-manage/week', { enabled: isOn($('amWeekOn')), product_ids: weekList.map(p => p.id), title: $('amWeekTitle').value.trim(), note: $('amWeekNote').value.trim(), ends_at: $('amWeekEnd').value || null, timer: isOn($('amWeekTimer')), auto: isOn($('amWeekAuto')), ...(isOn($('amWeekAuto')) && !$('amWeekAutoBox').hidden ? { seconds: Number($('amWeekSec').value) } : {}), style: $('amWeekStyles').querySelector('input:checked')?.value });
      errors($('amWeek'), {}); drawWeek(r.week); say('amWeekMsg', '✓ ' + r.message, 'ok');
    } catch (err) { errors($('amWeek'), err); say('amWeekMsg', err.message, 'err'); }
  });

  // «ستوري المنتجات» تحت البحث في التطبيق: منتجات وصور (برابط أو قسم) بالترتيب (حتى 20) + مدة العرض
  let stList = [], stT = 0, stN = 0, stCats = [], stEdit = -1, stImg = '', stAuto = {};
  const ST_MAX = 20, ST_TOTAL = 100;
  const ST_SORT = { new: 'الأحدث', old: 'الأقدم', best: 'الأكثر مبيعاً', random: 'عشوائي' };
  const stSum = l => l.reduce((a, p) => a + (p.type === 'category' ? p.count : 1), 0);
  const ST_OFF = { empty: 'لا يوجد فيه منتج متوفر، لا يظهر الآن', stock: 'نافد، لا يظهر الآن', hidden: 'مخفي في المتجر، لا يظهر', image: 'الصورة محذوفة من المكتبة، لا يظهر', link: 'القسم مخفي أو محذوف، لا يظهر' };
  const stCat = id => stCats.find(c => c.id === +id);
  const stTo = p => p.link_type === 'category' ? 'قسم: ' + esc(stCat(p.link_id)?.name_ar || 'محذوف') : `<bdi dir="ltr">${esc(p.link_url)}</bdi>`;
  // سطر القسم: العدد والترتيب، وكم يظهر الآن إذا المتوفر أقل من المطلوب (بعد الحفظ)
  const stCatLine = p => `قسم${p.title ? ' ' + esc(p.name) : ''} · ${ST_SORT[p.sort]} · ${p.count === 1 ? 'منتج واحد' : p.count === 2 ? 'منتجين' : p.count + (p.count < 11 ? ' منتجات' : ' منتج')}${p.now && p.now < p.count ? ` · المتوفر الآن ${p.now}` : ''}`;
  function drawStSel(list) {
    stList = list;
    $('amStoriesSel').innerHTML = list.length ? list.map((p, i) => `<div class="am-wk-pick${p.off ? ' off' : ''}">
        <em>${i + 1}</em>${wkImg(p)}<b>${esc(p.type === 'category' && p.title || p.name)}${p.type === 'image' ? `<small class="am-st-to">${stTo(p)}</small>` : p.type === 'category' ? `<small class="am-st-to">${stCatLine(p)}</small>` : ''}${p.off ? ` <small class="ferr">${ST_OFF[p.off]}</small>` : ''}${p.type === 'image' || p.type === 'category' ? '' : `<input class="fi am-st-short" data-short="${i}" maxlength="20" value="${esc(p.short || '')}" placeholder="اسم قصير (اختياري)" aria-label="الاسم القصير: ${esc(p.name)}" autocomplete="off">`}</b>
        <span>${p.price != null ? kwd(p.price) : ''}${p.old ? ` <s>${kwd(p.old)}</s>` : ''}</span>
        <span class="am-wk-act">
          ${p.type === 'image' || p.type === 'category' ? `<button type="button" class="btn o sm" data-st="edit" data-i="${i}">تعديل</button>` : ''}
          <button type="button" class="btn o sm" data-st="up" data-i="${i}" ${i ? '' : 'disabled'} aria-label="لفوق">↑</button>
          <button type="button" class="btn o sm" data-st="down" data-i="${i}" ${i < list.length - 1 ? '' : 'disabled'} aria-label="لتحت">↓</button>
          <button type="button" class="btn o sm" data-st="del" data-i="${i}" aria-label="حذف">✕</button>
        </span></div>`).join('') : '<div class="am-wk-pick"><span class="hint">لم يُضف شيء</span></div>';
    const full = list.length >= ST_MAX;
    $('amStoriesQ').disabled = $('amStNew').disabled = full;
    $('amStoriesQ').placeholder = full ? `وصلت الحد (${ST_MAX})` : 'ابحث باسم المنتج أو SKU لإضافته';
  }
  function drawStories(s) {
    tg($('amStoriesOn'), s.enabled); tg($('amStoriesWeb'), s.web); drawStSel(s.items); $('amStoriesSec').value = s.seconds;
    say('amStoriesMsg', s.enabled || s.web ? (s.live ? '● يظهر في ' + (s.enabled && s.web ? 'التطبيق والمتجر' : s.web ? 'المتجر فقط' : 'التطبيق فقط') : '⚠️ لا يظهر الآن (كل ما اخترته نافد أو مخفي)') : '', s.live ? 'ok' : 'err');
  }
  // نافذة «قسم أو صورة»: منتجات القسم (عدد وترتيب)، أو صورة تفتح قسماً أو رابطاً (اختيار القسم يعبّي صورته واسمه، وتقدر تغيّرهم)
  function stDrawImg(url) { stImg = String(url || '').replace(/^\//, ''); $('amStImg').innerHTML = stImg ? `<img src="/${esc(stImg)}" alt="">` : '<span>بدون صورة</span>'; }
  function stType() {
    const t = $('amStType').value;
    $('amStCatF').hidden = t === 'url'; $('amStUrlF').hidden = t !== 'url';
    $('amStProdF').hidden = t !== 'products'; $('amStImgF').hidden = t === 'products';
    stFill();
  }
  function stOpen(i) {
    const p = i >= 0 ? stList[i] : null, out = [];
    stEdit = i; stAuto = {};
    const walk = (pid, d) => stCats.filter(c => (c.parent_id || null) === pid).forEach(c => { out.push(`<option value="${c.id}">${'— '.repeat(d)}${esc(c.name_ar)}${c.is_active ? '' : ' (مخفي)'}</option>`); walk(c.id, d + 1); });
    walk(null, 0);
    $('amStCat').innerHTML = '<option value="">اختر القسم</option>' + out.join('');
    const cid = p?.category_id || p?.link_id;
    $('amStType').value = p?.link_type || 'products';
    $('amStCat').value = cid && stCat(cid) ? String(cid) : '';
    $('amStCount').value = p?.count || 5; $('amStSort').value = p?.sort || 'new';
    $('amStUrl').value = p?.link_url || ''; $('amStTitle').value = p?.type === 'image' ? p.name : p?.title || '';
    $('amStErr').textContent = ''; $('amStAdd').textContent = p ? 'تم' : 'إضافة';
    stDrawImg(p?.type === 'image' ? p.image : ''); stType();
    $('amStBox').hidden = false; $('amStNew').hidden = true;
    $('amStType').focus();
  }
  function stClose() { $('amStBox').hidden = true; $('amStNew').hidden = false; stEdit = -1; }
  function stCommit() {
    const type = $('amStType').value, title = $('amStTitle').value.trim(), url = $('amStUrl').value.trim(), cat = stCat($('amStCat').value);
    if (type === 'products') return stCommitCat(cat);
    const m = type === 'category' && !cat ? 'اختر القسم.' : type === 'url' && !url ? 'اكتب الرابط.' : !stImg ? 'اختر الصورة من المكتبة.' : !title ? 'اكتب الاسم تحت الدائرة.' : !stList[stEdit] && stList.length >= ST_MAX ? `وصلت الحد (${ST_MAX}).` : '';
    $('amStErr').textContent = m;
    if (m) return false;
    const old = stList[stEdit]?.type === 'image' ? stList[stEdit] : null, it = { type: 'image', id: old?.id || null, name: title, image: stImg, link_type: type, link_id: cat && type === 'category' ? cat.id : null, link_url: type === 'url' ? url : '', off: type === 'category' && !cat.is_active ? 'link' : null };
    return stPut(it);
  }
  function stPut(it) {
    const l = stList.slice();
    if (stList[stEdit]) l[stEdit] = it; else l.push(it);
    stClose(); drawStSel(l);
    say('amStoriesMsg', 'اضغط «حفظ» حتى يوصل العملاء.');
    return true;
  }
  function stCommitCat(cat) {
    const count = Number($('amStCount').value), rest = stList.filter((_, i) => i !== stEdit), left = ST_TOTAL - stSum(rest);
    const m = !cat ? 'اختر القسم.' : !Number.isInteger(count) || count < 1 || count > ST_MAX ? `اكتب عدد المنتجات من 1 إلى ${ST_MAX}.`
      : rest.some(p => p.type === 'category' && p.category_id === cat.id) ? 'القسم مضاف من قبل، عدّل عدد منتجاته من القائمة.'
      : rest.length >= ST_MAX ? `وصلت الحد (${ST_MAX}).` : count > left ? `الستوري كله حتى ${ST_TOTAL} منتج، والباقي لك ${Math.max(0, left)}.` : '';
    $('amStErr').textContent = m;
    const title = $('amStTitle').value.trim();
    return !m && stPut({ type: 'category', category_id: cat.id, name: cat.name_ar, title: title === cat.name_ar ? '' : title, image: cat.image_url, count, sort: $('amStSort').value, off: cat.is_active ? null : 'link' });
  }
  $('amStNew').addEventListener('click', () => { if (loaded) stOpen(-1); });
  $('amStCancel').addEventListener('click', stClose);
  $('amStAdd').addEventListener('click', stCommit);
  $('amStType').addEventListener('change', stType);
  $('amStCat').addEventListener('change', () => { stFill(); });
  function stFill() {
    const c = stCat($('amStCat').value), t = $('amStType').value;
    // منتجات القسم: الاسم فاضي = اسم القسم نفسه، فيتغير معه لو غيّرته
    $('amStTitle').placeholder = t === 'products' && c ? c.name_ar : 'مثل: عروض الشتاء';
    if (t === 'products' && $('amStTitle').value === (stAuto.title || c?.name_ar)) $('amStTitle').value = '';
    if (!c || t !== 'category') return;
    if (!$('amStTitle').value.trim() || $('amStTitle').value === stAuto.title) $('amStTitle').value = stAuto.title = c.name_ar.slice(0, 40);
    if (c.image_url && !/^https?:/.test(c.image_url) && (!stImg || stImg === stAuto.image)) { stDrawImg(c.image_url); stAuto.image = stImg; }
  }
  $('amStPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'صورة الستوري (1080×1920)' }); if (f) stDrawImg(f.url); });
  $('amStBox').addEventListener('input', () => { $('amStErr').textContent = ''; });
  $('amStBox').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); stCommit(); } });
  $('amStoriesOn').addEventListener('click', () => tg($('amStoriesOn'), !isOn($('amStoriesOn'))));
  $('amStoriesWeb').addEventListener('click', () => tg($('amStoriesWeb'), !isOn($('amStoriesWeb'))));
  $('amStoriesSel').addEventListener('click', e => {
    const b = e.target.closest('[data-st]'); if (!b) return;
    const l = stList.slice(), i = +b.dataset.i;
    if (b.dataset.st === 'edit') return stOpen(i);
    if (!$('amStBox').hidden && stEdit >= 0) stClose();   // الترتيب تغيّر والتعديل مفتوح على رقم قديم
    if (b.dataset.st === 'del') l.splice(i, 1);
    else { const j = i + (b.dataset.st === 'up' ? -1 : 1); [l[i], l[j]] = [l[j], l[i]]; }
    drawStSel(l);
  });
  // الاسم القصير يُحفظ مع القائمة نفسها، فيبقى مع منتجه لو تغيّر الترتيب
  $('amStoriesSel').addEventListener('input', e => { const i = e.target.dataset.short; if (i !== undefined) stList[i].short = e.target.value; });
  $('amStoriesSel').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('.am-st-short')) e.preventDefault(); });
  $('amStoriesQ').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });   // Enter = بحث وليس حفظ
  $('amStoriesQ').addEventListener('input', () => {
    clearTimeout(stT);
    const q = $('amStoriesQ').value.trim(), n = ++stN, box = $('amStoriesRes');
    if (!q) { box.hidden = true; return; }
    stT = setTimeout(async () => {
      let html;
      try {
        const r = await Api.get('admin/slider/products?q=' + encodeURIComponent(q));
        html = r.products.length ? r.products.map(p => `<button type="button" data-sp='${esc(JSON.stringify(p))}'>${wkImg(p)}<b>${esc(p.name)}</b><span>${kwd(p.price)}</span></button>`).join('') : '<p class="hint">لا توجد نتائج.</p>';
      } catch (e) { html = `<p class="save-msg err">${esc(e.message)}</p>`; }
      if (n !== stN) return;   // كتب شيئاً آخر أثناء البحث
      box.innerHTML = html; box.hidden = false;
    }, 250);
  });
  $('amStoriesRes').addEventListener('click', e => {
    const b = e.target.closest('[data-sp]'); if (!b) return;
    const p = JSON.parse(b.dataset.sp);
    if (!stList.some(x => x.type === 'product' && x.id === p.id) && stList.length < ST_MAX) drawStSel([...stList, { ...p, type: 'product' }]);
    $('amStoriesRes').hidden = true; $('amStoriesQ').value = '';
  });
  $('amStories').addEventListener('submit', async e => {
    e.preventDefault();
    if (!loaded) return;   // قبل وصول القائمة المحفوظة: الحفظ يمسحها
    if (!$('amStBox').hidden && !stCommit()) return;   // صورة مفتوحة لم تُضف بعد
    try {
      const r = await Api.put('admin/app-manage/stories', { enabled: isOn($('amStoriesOn')), web: isOn($('amStoriesWeb')), items: stList.map(p => p.type === 'image' ? { type: 'image', id: p.id, image: p.image, title: p.name, link_type: p.link_type, link_id: p.link_id, link_url: p.link_url } : p.type === 'category' ? { type: 'category', category_id: p.category_id, count: p.count, sort: p.sort, title: p.title || '' } : { type: 'product', id: p.id, short: (p.short || '').trim() }), seconds: Number($('amStoriesSec').value) });
      errors($('amStories'), {}); drawStories(r.stories); if (r.stories.live || !(r.stories.enabled || r.stories.web)) say('amStoriesMsg', '✓ ' + r.message, 'ok');
    } catch (err) { errors($('amStories'), err); say('amStoriesMsg', err.message, 'err'); }
  });

  // أعطال التطبيق (تصل تلقائياً من التطبيق)
  const ago = s => { const m = Math.round((Date.now() - new Date(String(s).replace(' ', 'T') + (/[zZ+]/.test(s) ? '' : 'Z')).getTime()) / 60000); return m < 60 ? `قبل ${Math.max(1, m)} د` : m < 1440 ? `قبل ${Math.round(m / 60)} س` : `قبل ${Math.round(m / 1440)} يوم`; };
  function drawErrors(r) {
    $('amErrClear').hidden = !r.errors.length;
    $('amErrList').innerHTML = r.errors.length ? `<p class="hint">آخر 7 أيام: <b>${n(r.last_7)}</b> مرة · أخطاء مختلفة: <b>${n(r.total)}</b></p>` + r.errors.map(x => `<details class="am-err${x.fatal ? ' fatal' : ''}">
        <summary><span class="am-err-m">${x.fatal ? '<em>توقّف</em> ' : ''}${esc(x.message.split('\n')[0].slice(0, 160))}</span>
        <small>${x.platform === 'ios' ? '🍏 آيفون' : '🤖 أندرويد'} · <bdi dir="ltr">${esc(x.version || '')}</bdi> · ${n(x.count)} مرة · ${ago(x.last_at)}</small></summary>
        <p class="hint">${esc([x.model, x.os].filter(Boolean).join(' · '))} · أول مرة ${ago(x.first_at)}</p>
        <pre dir="ltr">${esc(x.message)}${x.stack ? '\n\n' + esc(x.stack) : ''}</pre>
        <button type="button" class="btn o sm" data-err-del="${x.id}">✓ تم الإصلاح</button></details>`).join('') : '<p class="hint">👍 لا توجد أعطال.</p>';
  }
  async function loadErrors() {
    try { drawErrors(await Api.get('admin/app-manage/errors')); } catch (e) { $('amErrList').innerHTML = `<p class="save-msg err">${esc(e.message)}</p>`; }
  }
  $('amErrList').addEventListener('click', async e => {
    const b = e.target.closest('[data-err-del]'); if (!b) return;
    b.disabled = true;
    try { drawErrors(await Api.del('admin/app-manage/errors/' + b.dataset.errDel)); } catch (err) { b.disabled = false; alert(err.message); }
  });
  $('amErrClear').addEventListener('click', async () => {
    if (!confirm('مسح كل الأعطال؟')) return;
    try { drawErrors(await Api.del('admin/app-manage/errors')); } catch (err) { alert(err.message); }
  });

  const list = (title, rows, fmt, empty) => `<div class="am-list"><h4>${title}</h4>${rows.length ? `<ol>${rows.map(fmt).join('')}</ol>` : `<p class="hint">${empty}</p>`}</div>`;
  async function loadStats() {
    try {
      const s = await Api.get('admin/app-manage/stats');
      const d = s.devices;
      $('amKpis').innerHTML = [
        ['الأجهزة', n(d.total), `أندرويد ${n(d.android)} · آيفون ${n(d.ios)}`],
        ['نشطون آخر 7 أيام', n(d.active_7), `آخر 30 يوماً: ${n(d.active_30)}`],
        ['أجهزة جديدة (30 يوماً)', n(d.new_30), `بحسابات عملاء: ${n(d.logged_in)}`],
        ['طلبات التطبيق (30 يوماً)', n(s.orders.app.count), `${kwd(s.orders.app.total)} · الموقع ${n(s.orders.web.count)}`],
        ['تذكير السلة', n(s.cart.recovered), `من ${n(s.cart.sent)} تذكير · ${kwd(s.cart.recovered_total)}`]
      ].map(([a, b, c]) => `<div class="ap-stat"><span>${a}</span><b>${b}</b><small>${c}</small></div>`).join('');
      const link = r => `<li><a href="/p/${encodeURIComponent(r.slug)}" target="_blank" rel="noopener">${esc(r.name)}</a> <b>${n(r.n)}</b></li>`;
      $('amStats').innerHTML =
        list('الإصدارات المستخدمة', s.versions, v => `<li><bdi dir="ltr">${esc(v.v)}</bdi> · ${v.platform === 'ios' ? 'آيفون' : 'أندرويد'} <b>${n(v.n)}</b></li>`, 'لا توجد أجهزة نشطة بعد.') +
        list('الأكثر في المفضلة', s.favorites, link, 'لا توجد بيانات بعد (تحتاج إصدار 0.11 من التطبيق).') +
        list('الأكثر طلباً «أعلمني عند التوفر»', s.alerts, link, 'لا توجد طلبات حالياً.') +
        list('أكثر الكلمات بحثاً (30 يوماً)', s.searches, q => `<li>${esc(q.q)} <b>${n(q.n)}</b></li>`, 'لا توجد عمليات بحث.') +
        list('بحث بدون نتائج — منتجات يطلبها العملاء', s.empty, q => `<li>${esc(q.q)} <b>${n(q.n)}</b></li>`, 'ممتاز، كل عمليات البحث وجدت نتائج.');
    } catch (e) { $('amStats').innerHTML = `<p class="save-msg err">${esc(e.message)}</p>`; }
  }

  [$('amMaint'), $('amPopOn')].forEach(b => b.addEventListener('click', () => tg(b, !isOn(b))));
  $('amPopPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'صورة النافذة الإعلانية (1080×1350)' }); if (f) drawImg(f.url); });
  $('amPopClear').addEventListener('click', () => drawImg(''));
  $('amControl').addEventListener('submit', async e => {
    e.preventDefault();
    try {
      const r = await Api.put('admin/app-manage/control', { min_version: $('amMin').value.trim(), latest_version: $('amLatest').value.trim(), update_message: $('amUpdMsg').value.trim() || 'نسخة جديدة متوفرة، حدّث التطبيق الآن.', maintenance: isOn($('amMaint')), maintenance_message: $('amMaintMsg').value.trim() || 'نعمل على تحسين التطبيق، نعود قريباً.' });
      errors($('amControl'), {}); say('amCtlMsg', '✓ ' + r.message, 'ok');
    } catch (err) { errors($('amControl'), err); say('amCtlMsg', err.message, 'err'); }
  });
  $('amPopup').addEventListener('submit', async e => {
    e.preventDefault();
    try {
      const r = await Api.put('admin/app-manage/popup', { enabled: isOn($('amPopOn')), image: popImg || null, link: $('amPopLink').value.trim(), button: $('amPopBtn').value.trim(), frequency: $('amPopFreq').value, starts_at: $('amPopFrom').value || null, ends_at: $('amPopTo').value || null });
      errors($('amPopup'), {}); say('amPopMsg', '✓ ' + r.message, 'ok');
    } catch (err) { errors($('amPopup'), err); say('amPopMsg', err.message, 'err'); }
  });
  $('amRefresh').addEventListener('click', load);

  document.addEventListener('admin:ready', e => {
    $('navAppManage').hidden = !['owner', 'manager'].includes(e.detail.role);
    if (location.hash.replace('#', '').split('/')[0] === 'appmanage') load();
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'appmanage' && !loaded) load(); });
})();
