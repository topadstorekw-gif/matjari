// SEO في لوحة التحكم:
// 1) SeoBox: صندوق «تحسين الظهور في جوجل» مع عدّاد الأحرف ومعاينة نتيجة البحث (الأقسام، العلامات، الصفحة الرئيسية)
// 2) صفحة «SEO ومحركات البحث»: عنوان ووصف المتجر، صورة المشاركة، تحقق جوجل وبينج، Google Analytics، وفحص سريع
const SeoBox = (function () {
  const LIM = { t: [30, 60, 70], d: [70, 160, 170] };
  function count(el, n, [lo, hi]) {
    if (!n) return;
    const len = el.value.trim().length;
    n.textContent = len ? `${len} حرف` : '';
    n.className = 'seo-n' + (len && (len < lo || len > hi) ? ' warn' : '');
  }
  /**
   * opts: { title, desc (عناصر الإدخال), box (الحاوية), url(), fallbackTitle(), fallbackDesc(), suffix }
   */
  function attach(o) {
    const box = o.box, pv = box.querySelector('.seo-prev');
    const nT = box.querySelector(`.seo-n[data-for="${o.title.id}"]`), nD = box.querySelector(`.seo-n[data-for="${o.desc.id}"]`);
    function update() {
      count(o.title, nT, LIM.t); count(o.desc, nD, LIM.d);
      if (!pv) return;
      const t = (o.title.value.trim() || (o.fallbackTitle ? o.fallbackTitle() : '')) + (o.suffix ? o.suffix() : '');
      const d = o.desc.value.trim() || (o.fallbackDesc ? o.fallbackDesc() : '');
      pv.querySelector('.seo-prev-url').textContent = o.url ? o.url() : location.host;
      pv.querySelector('.seo-prev-t').textContent = t.length > 65 ? t.slice(0, 63) + '…' : t;
      pv.querySelector('.seo-prev-d').textContent = d.length > 160 ? d.slice(0, 158) + '…' : d;
    }
    box.addEventListener('input', update);
    (o.watch || []).forEach(el => el && el.addEventListener('input', update));
    update();
    return { update };
  }
  const storeName = () => (window.StoreName || document.getElementById('sNameAr')?.value || 'متجري');
  return { attach, storeName };
})();

// ===== صفحة «SEO ومحركات البحث» =====
(function () {
  const $ = id => document.getElementById(id);
  const form = $('seoForm');
  if (!form) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const F = { home_title: 'seoHomeT', home_description: 'seoHomeD', keywords: 'seoKeys', google_verification: 'seoGsc', bing_verification: 'seoBing', ga4_id: 'seoGa', gtm_id: 'seoGtm' };
  let data = null, img = '', loaded = false, canEdit = true;
  function msg(t, type) { $('seoMsg').textContent = t || ''; $('seoMsg').className = 'save-msg ' + (type || ''); }

  const box = SeoBox.attach({
    box: $('seoHomeBox'), title: $('seoHomeT'), desc: $('seoHomeD'),
    url: () => data ? data.urls.home.replace(/^https?:\/\//, '') : location.host,
    fallbackTitle: () => (data ? data.store.name : SeoBox.storeName()) + ' | تسوّق أونلاين في الكويت',
    fallbackDesc: () => (data ? data.store.name : SeoBox.storeName()) + ' — تسوّق أونلاين بأفضل الأسعار مع توصيل سريع والدفع عند الاستلام.'
  });

  function drawImg() {
    const shown = img || (data && data.store.logo) || '';
    $('seoImgPrev').style.backgroundImage = shown ? `url("${String(shown).replace(/["\\]/g, '')}")` : '';
    $('seoImgPrev').textContent = shown ? '' : 'لا توجد صورة';
    $('seoImgPrev').style.backgroundSize = img ? 'cover' : 'contain';
    $('seoImgDel').hidden = !img || !canEdit;
  }
  // زر «عرضها» في فحص وصف المنتجات: يفتح المنتجات بفلتر «بدون وصف بحث»
  $('seoChecks').addEventListener('click', e => { const b = e.target.closest('[data-pfilter]'); if (b) try { sessionStorage.setItem('p-filter', b.dataset.pfilter); } catch (err) {} }, true);
  function drawChecks(list) {
    $('seoChecks').innerHTML = list.map(c => `<li><span class="${c.ok ? 'ic-ok' : 'ic-warn'}" aria-hidden="true">${c.ok ? '✓' : '⚠️'}</span>
      <span style="flex:1"><b>${esc(c.title)}</b><small>${esc(c.text)}</small></span>
      ${!c.ok && c.go ? `<button type="button" class="btn o" data-v="${esc(c.go)}"${c.filter ? ` data-pfilter="${esc(c.filter)}"` : ''}>${c.filter === 'no_desc' ? 'عرضها' : 'فتح'}</button>` : ''}</li>`).join('');
  }
  function fill(r) {
    data = r;
    Object.entries(F).forEach(([k, id]) => { $(id).value = r.seo[k] || ''; });
    img = r.seo.og_image || '';
    $('seoSitemap').href = r.urls.sitemap; $('seoRobots').href = r.urls.robots;
    drawImg(); drawChecks(r.checks); box.update();
    if (r.merchant) drawGmc(r.merchant);
  }

  // ===== تسوق جوجل (Merchant Center) =====
  const kwd = n => Number(n || 0).toFixed(3) + ' د.ك';
  const days = ([a, b]) => a === b ? (a === 0 ? 'نفس اليوم' : `${a} يوم`) : `${a}-${b} يوم`;
  function retToggle() {
    const on = $('gmcRet').value === '1';
    document.querySelectorAll('#gmcForm .gmc-r').forEach(el => { el.hidden = !on; });
  }
  function drawGmc(m) {
    const st = m.stats, sk = m.stats.skipped, s = m.settings;
    $('gmcUrl').value = m.feed_url; $('gmcOpen').href = m.feed_url;
    $('gmcStats').innerHTML = [
      `<span>✓ ${st.included} منتج يصل لجوجل</span>`,
      st.out_of_stock ? `<span>${st.out_of_stock} منها نفد مخزونها (تظهر «غير متوفر»)</span>` : '',
      sk.no_image ? `<span class="warn">⚠️ ${sk.no_image} منتج بدون صورة (لا يُرسل)</span>` : '',
      sk.no_price ? `<span class="warn">⚠️ ${sk.no_price} منتج بدون سعر (لا يُرسل)</span>` : ''
    ].join('');
    $('gmcOn').checked = !!s.feed_enabled;
    $('gmcHMin').value = s.handling_min; $('gmcHMax').value = s.handling_max;
    $('gmcRet').value = s.returns_enabled ? '1' : '0';
    $('gmcDays').value = s.return_days; $('gmcFees').value = s.return_fees; $('gmcMethod').value = s.return_method;
    const sh = m.shipping;
    $('gmcShip').innerHTML = sh
      ? `يُرسل لجوجل من <a href="#settings">إعدادات الشحن</a> تلقائياً: داخل الكويت ${esc(sh.service)} بسعر <b>${sh.price ? kwd(sh.price) : 'مجاني'}</b>`
        + (sh.free_over !== null && sh.free_over !== '' && sh.price ? `، ومجاني للطلبات فوق ${kwd(sh.free_over)}` : '')
        + `، ومدة التوصيل ${days(sh.transit)}. الدول: ${sh.countries.map(esc).join('، ')}.`
      : 'الشحن داخل الكويت غير مفعّل في إعدادات الشحن.';
    $('gmcRetNote').textContent = m.returns_page ? 'صفحة «الإرجاع والاستبدال» في متجرك تُرسل لجوجل كرابط للسياسة. تأكد أن المدة المكتوبة فيها نفس المدة هنا.' : '';
    retToggle();
  }
  function gmcMsg(t, type) { $('gmcMsg').textContent = t || ''; $('gmcMsg').className = 'save-msg ' + (type || ''); }
  $('gmcRet').addEventListener('change', retToggle);
  $('gmcCopy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText($('gmcUrl').value); gmcMsg('✓ نُسخ رابط المنتجات', 'ok'); } catch (e) { $('gmcUrl').select(); }
  });
  $('gmcForm').addEventListener('submit', async e => {
    e.preventDefault();
    $('gmcForm').querySelectorAll('[data-err]').forEach(x => { x.textContent = ''; });
    const body = {
      feed_enabled: $('gmcOn').checked, returns_enabled: $('gmcRet').value === '1',
      return_days: $('gmcDays').value === '' ? null : +$('gmcDays').value, return_fees: $('gmcFees').value, return_method: $('gmcMethod').value,
      handling_min: +$('gmcHMin').value || 0, handling_max: +$('gmcHMax').value || 0
    };
    $('gmcSave').disabled = true; gmcMsg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/seo/merchant', body);
      data.merchant = r.merchant; data.checks = r.checks;
      drawGmc(r.merchant); drawChecks(r.checks);
      gmcMsg('✓ ' + r.message, 'ok');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => { const x = $('gmcForm').querySelector(`[data-err="${k}"]`); if (x) x.textContent = Array.isArray(m) ? m[0] : m; });
      gmcMsg(err.message, 'err');
    } finally { $('gmcSave').disabled = false; }
  });
  async function load() {
    try { fill(await Api.get('admin/seo')); loaded = true; } catch (e) { msg(e.message, 'err'); }
  }
  document.addEventListener('dash:view', e => { if (e.detail === 'seo') load(); });
  document.addEventListener('admin:ready', e => {
    canEdit = e.detail.role !== 'staff';
    $('seoReadonly').hidden = canEdit; $('seoSave').hidden = !canEdit; $('gmcSave').hidden = !canEdit;
    form.querySelectorAll('input, textarea, button').forEach(el => { el.disabled = !canEdit; });
    $('gmcForm').querySelectorAll('input:not(#gmcUrl), select').forEach(el => { el.disabled = !canEdit; });
    if (location.hash === '#seo' && !loaded) load();
  });

  $('seoImgPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'صورة المشاركة (1200×630)' }); if (f) { img = f.url; drawImg(); } });
  $('seoImgDel').addEventListener('click', () => { img = ''; drawImg(); });
  $('seoCopySitemap').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText($('seoSitemap').href); msg('✓ نُسخ رابط خريطة الموقع', 'ok'); } catch (e) { msg($('seoSitemap').href); }
  });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    form.querySelectorAll('[data-err]').forEach(x => { x.textContent = ''; });
    const body = { og_image: img || null };
    Object.entries(F).forEach(([k, id]) => { body[k] = $(id).value.trim() || null; });
    $('seoSave').disabled = true; msg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/seo', body);
      fill(Object.assign(data, { seo: r.seo, checks: r.checks }));
      msg('✓ ' + r.message, 'ok');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => { const x = form.querySelector(`[data-err="${k}"]`); if (x) x.textContent = Array.isArray(m) ? m[0] : m; });
      msg(err.message, 'err');
    } finally { $('seoSave').disabled = false; }
  });
})();
