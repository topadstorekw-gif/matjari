// لوحة التحكم ← التطبيق: تحكم وإحصاءات (التحديث الإجباري / الصيانة / النافذة الإعلانية / أرقام الاستخدام)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('amControl')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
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
  const LOOKS = {
    nav_style: { box: 'amNavs', msg: 'amNavMsg', names: NAVS, img: 'an', cls: 'am-nav' },
    cats_style: { box: 'amCatsDesigns', msg: 'amCatsMsg', names: CATS, img: 'acat', cls: 'am-card' },
  };
  function drawLook(key, cur) {
    const L = LOOKS[key];
    $(L.box).innerHTML = L.names.map((t, i) => `<button type="button" class="${L.cls}${i === cur ? ' on' : ''}" role="radio" aria-checked="${i === cur}" data-lk="${i}"><img src="/images/${L.img}/${i}.webp" alt="" loading="lazy"><b>${i ? i + ' · ' : ''}${esc(t)}</b></button>`).join('');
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
      tg($('amPopOn'), p.enabled); drawImg(p.image);
      $('amPopLink').value = p.link || ''; $('amPopBtn').value = p.button || ''; $('amPopFreq').value = p.frequency || 'once';
      $('amPopFrom').value = toLocal(p.starts_at); $('amPopTo').value = toLocal(p.ends_at);
    } catch (e) { say('amCtlMsg', e.message, 'err'); }
    loadStats();
  }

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
