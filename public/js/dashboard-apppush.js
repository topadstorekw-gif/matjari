// لوحة التحكم ← إشعارات التطبيق: ربط Firebase، إرسال الإشعارات أو جدولتها، والسجل
(function () {
  const $ = id => document.getElementById(id);
  if (!$('apForm')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dt = d => d ? new Date(String(d).replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(d) ? '' : 'Z')).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  const imgUrl = p => !p ? '' : /^https?:/.test(p) ? p : '/' + p.replace(/^\//, '');
  const ST = { scheduled: ['p-new', '⏰ مجدول'], sending: ['p-pr', 'جارٍ الإرسال'], pending: ['p-pr', 'جارٍ الإرسال'], sent: ['p-ok', '✓ أُرسل'], failed: ['p-x', 'فشل'], cancelled: ['', 'ملغي'] };
  const TG = { all: 'الجميع', android: 'أندرويد', ios: 'آيفون' };
  let loaded = false, page = 1, image = '', link = '', files = {}, remove = null;

  const radio = name => document.querySelector(`[name="${name}"]:checked`).value;
  function msg(id, t, type) { $(id).textContent = t || ''; $(id).className = 'save-msg ' + (type || ''); }
  function errs(form, f) {
    form.querySelectorAll('[data-err]').forEach(e => { const v = f && f[e.dataset.err]; e.textContent = v ? (Array.isArray(v) ? v[0] : v) : ''; });
  }
  const setTg = (el, on) => { el.classList.toggle('on', on); el.setAttribute('aria-checked', on); };
  [$('apEnabled'), $('apOrderStatus'), $('apCart'), $('apStock'), $('apPriceDrop'), $('apReview')].forEach(el => el.addEventListener('click', () => {
    setTg(el, !el.classList.contains('on'));
    $('apCartBox').hidden = !$('apCart').classList.contains('on');
  }));

  // ===== المعاينة =====
  function preview() {
    $('apPvTitle').textContent = $('apTitle').value.trim() || 'عنوان الإشعار';
    $('apPvBody').textContent = $('apBody').value.trim() || 'نص الإشعار يظهر هنا';
    $('apBodyN').textContent = $('apBody').value.length;
    $('apPvImg').hidden = !image;
    if (image) $('apPvImg').src = imgUrl(image);
    $('apImgBox').innerHTML = image ? `<img src="${esc(imgUrl(image))}" alt="">` : '<span>بدون صورة</span>';
    $('apImgDel').hidden = !image;
  }
  ['apTitle', 'apBody'].forEach(id => $(id).addEventListener('input', preview));
  const now = new Date();
  $('apPvTime').textContent = now.toLocaleTimeString('ar-KW', { hour: 'numeric', minute: '2-digit' });
  // أيقونة التطبيق في المعاينة: شعار المتجر الصغير
  $('apPvIcon').onerror = () => { $('apPvIcon').style.visibility = 'hidden'; };
  $('apPvIcon').src = '/images/store-logo-192.png';

  $('apImgPick').addEventListener('click', async () => {
    const f = await MediaLibrary.pick({ title: 'صورة الإشعار (1024×512)' });
    if (f) { image = f.url; preview(); }
  });
  $('apImgDel').addEventListener('click', () => { image = ''; preview(); });

  // ===== الرابط =====
  const LINK_PH = { product: 'ابحث باسم المنتج أو SKU…', category: 'ابحث باسم القسم…', brand: 'ابحث باسم العلامة…' };
  let cats = null, brands = null, sugT;
  function linkType() {
    const t = $('apLinkType').value;
    $('apLinkPick').hidden = !['product', 'category', 'brand'].includes(t);
    $('apLinkUrl').hidden = t !== 'url';
    $('apLinkQ').placeholder = LINK_PH[t] || '';
    $('apLinkQ').value = ''; $('apSug').hidden = true; $('apChosen').hidden = true;
    link = t === 'deals' ? '/deals' : '';
  }
  $('apLinkType').addEventListener('change', linkType);
  const flat = (list, out = []) => { (list || []).forEach(c => { out.push(c); flat(c.children, out); }); return out; };
  async function suggest() {
    const t = $('apLinkType').value, q = $('apLinkQ').value.trim().toLowerCase();
    let items = [];
    try {
      if (t === 'product') {
        if (q.length < 2) { $('apSug').hidden = true; return; }
        const r = await Api.get('admin/products?q=' + encodeURIComponent(q));
        items = (r.products || []).slice(0, 8).map(p => ({ path: '/p/' + p.slug, name: p.name, img: p.image }));
      } else if (t === 'category') {
        cats = cats || flat((await Api.get('categories')).categories);
        items = cats.filter(c => !q || String(c.name || c.name_ar || '').toLowerCase().includes(q)).slice(0, 10).map(c => ({ path: '/c/' + c.slug, name: c.name || c.name_ar }));
      } else if (t === 'brand') {
        brands = brands || (await Api.get('brands')).brands || [];
        items = brands.filter(b => !q || `${b.name || ''} ${b.name_ar || ''}`.toLowerCase().includes(q)).slice(0, 10).map(b => ({ path: '/b/' + b.slug, name: b.name_ar || b.name, img: b.logo }));
      }
    } catch (e) { items = []; }
    $('apSug').innerHTML = items.length
      ? items.map(i => `<li><button type="button" data-path="${esc(i.path)}" data-name="${esc(i.name)}">${i.img ? `<img src="${esc(imgUrl(i.img))}" alt="">` : ''}<span>${esc(i.name)}</span></button></li>`).join('')
      : '<li class="ap-sug-none">لا توجد نتائج</li>';
    $('apSug').hidden = false;
  }
  $('apLinkQ').addEventListener('input', () => { clearTimeout(sugT); sugT = setTimeout(suggest, 250); });
  $('apLinkQ').addEventListener('focus', () => { if ($('apLinkType').value !== 'product') suggest(); });
  $('apSug').addEventListener('click', e => {
    const b = e.target.closest('[data-path]'); if (!b) return;
    link = b.dataset.path;
    $('apChosen').innerHTML = `✓ ${esc(b.dataset.name)} <bdi dir="ltr">${esc(link)}</bdi>`;
    $('apChosen').hidden = false; $('apSug').hidden = true; $('apLinkQ').value = '';
  });

  // ===== وقت الإرسال =====
  document.querySelectorAll('[name="apWhen"]').forEach(r => r.addEventListener('change', () => {
    const later = radio('apWhen') === 'later';
    $('apAt').hidden = !later;
    if (later && !$('apAt').value) {
      const d = new Date(Date.now() + 60 * 60 * 1000); d.setMinutes(0, 0, 0);
      $('apAt').value = new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    }
    $('apSend').textContent = later ? 'جدولة الإشعار' : 'إرسال الإشعار';
  }));

  function payload() {
    const t = $('apLinkType').value;
    return {
      title: $('apTitle').value.trim(), body: $('apBody').value.trim(), image: image || null,
      link: t === 'url' ? $('apLinkUrl').value.trim() || null : link || null
    };
  }

  $('apForm').addEventListener('submit', async e => {
    e.preventDefault();
    errs($('apForm')); msg('apMsg', '');
    const d = payload();
    const t = $('apLinkType').value;
    if (['product', 'category', 'brand'].includes(t) && !link) { errs($('apForm'), { link: 'اختر من نتائج البحث.' }); return; }
    d.target = radio('apTarget');
    const later = radio('apWhen') === 'later';
    if (later) {
      const at = new Date($('apAt').value);
      if (isNaN(at) || at < new Date()) { errs($('apForm'), { send_at: 'اختر وقتاً قادماً.' }); return; }
      d.send_at = at.toISOString();
    }
    if (!later && !confirm(`إرسال الإشعار الآن إلى ${TG[d.target]}؟ لا يمكن التراجع بعد الإرسال.`)) return;
    $('apSend').disabled = true;
    try {
      const r = await Api.post('admin/app-push', d);
      msg('apMsg', '✓ ' + r.message, 'ok');
      $('apTitle').value = ''; $('apBody').value = ''; image = ''; $('apLinkType').value = ''; linkType(); preview();
      load(true);
    } catch (err) { errs($('apForm'), err.fields); msg('apMsg', err.message, 'err'); load(true); }
    finally { $('apSend').disabled = false; }
  });

  $('apTestBtn').addEventListener('click', async () => {
    errs($('apForm')); msg('apTestMsg', '');
    const d = payload();
    d.customer = $('apTestTo').value.trim();
    if (!d.customer) { errs($('apForm'), { customer: 'اكتب بريد العميل أو جواله.' }); return; }
    $('apTestBtn').disabled = true;
    try { const r = await Api.post('admin/app-push/test', d); msg('apTestMsg', '✓ ' + r.message, 'ok'); }
    catch (err) { errs($('apForm'), err.fields); if (!err.fields) msg('apTestMsg', err.message, 'err'); }
    finally { $('apTestBtn').disabled = false; }
  });

  // ===== السجل =====
  function item(n) {
    const st = ST[n.status] || ['', n.status];
    const when = n.status === 'scheduled' ? `يُرسل ${dt(n.scheduled_at)}` : n.sent_at ? dt(n.sent_at) : dt(n.created_at);
    return `<li class="ap-row" data-id="${n.id}">
      ${n.image ? `<img class="ap-row-img" src="${esc(imgUrl(n.image))}" alt="">` : '<span class="ap-row-img ap-row-ph">🔔</span>'}
      <div class="ap-row-main">
        <div class="ap-row-top"><b>${esc(n.title)}</b><span class="pill ${st[0]}">${st[1]}</span></div>
        <p>${esc(n.body)}</p>
        <small>${esc(when)} · ${TG[n.target] || n.target}${n.link ? ` · <bdi dir="ltr">${esc(n.link)}</bdi>` : ''}${n.admin ? ` · ${esc(n.admin)}` : ''}</small>
        ${(n.status === 'sent' || n.status === 'failed') && n.total > 0 ? `<small class="ap-row-res">وصل ${n.success} جهاز${n.failed ? ` · تعذّر ${n.failed}` : ''}</small>` : ''}
        ${n.error ? `<small class="ap-row-err">${esc(n.error)}</small>` : ''}
      </div>
      <div class="ap-row-acts">
        <button type="button" class="link" data-act="reuse">استخدام كقالب</button>
        ${n.status === 'scheduled' ? '<button type="button" class="link" data-act="cancel">إلغاء الجدولة</button>' : ''}
        ${n.status !== 'sending' ? '<button type="button" class="link danger" data-act="delete">حذف</button>' : ''}
      </div>
    </li>`;
  }
  let rows = [];
  function fileState(id, ok, text) { $(id).textContent = ok ? '✓ ' + text : 'لم يُرفع بعد'; $(id).className = 'ap-file-st ' + (ok ? 'ok' : ''); }

  async function load(quiet) {
    try {
      const r = await Api.get('admin/app-push?page=' + page);
      loaded = true;
      rows = r.notifications;
      const s = r.settings;
      $('apAndroid').textContent = r.devices.android.toLocaleString('ar-KW');
      $('apIos').textContent = r.devices.ios.toLocaleString('ar-KW');
      $('apCustomers').textContent = r.devices.customers.toLocaleString('ar-KW');
      $('apState').textContent = r.ready ? '✓ جاهز للإرسال' : s.enabled ? 'ينقص ملف حساب الخدمة' : 'غير مفعّل';
      $('apState').className = r.ready ? 'ok' : 'warn';
      setTg($('apEnabled'), s.enabled); setTg($('apOrderStatus'), s.order_status);
      setTg($('apCart'), s.cart_reminder); setTg($('apStock'), s.stock_push); setTg($('apPriceDrop'), s.price_drop !== false); setTg($('apReview'), s.review_request !== false);
      $('apCartBox').hidden = !s.cart_reminder;
      $('apCartHours').value = s.cart_hours; $('apCartTitle').value = s.cart_title; $('apCartBody').value = s.cart_body;
      fileState('apStSa', !!s.project_id, `مشروع ${s.project_id || ''} · ${s.service_account_email || ''}`);
      fileState('apStAndroid', !!s.android, s.android ? `مشروع ${s.android.project_id} · ${s.android.package}` : '');
      fileState('apStIos', !!s.ios, s.ios ? `مشروع ${s.ios.project_id} · ${s.ios.bundle}` : '');
      $('apSend').disabled = !r.ready;
      if (!r.ready && !quiet) msg('apMsg', 'اربط Firebase وفعّل الإشعارات من القسم بالأسفل أولاً.', '');
      $('apList').innerHTML = rows.map(item).join('');
      $('apEmpty').hidden = rows.length > 0;
      $('apPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
    } catch (e) { if (!quiet) msg('apMsg', e.message, 'err'); }
  }

  $('apList').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const id = Number(b.closest('[data-id]').dataset.id), n = rows.find(x => x.id === id);
    if (b.dataset.act === 'reuse') {
      $('apTitle').value = n.title; $('apBody').value = n.body; image = n.image || '';
      const m = (n.link || '').match(/^\/(p|c|b)\//);
      $('apLinkType').value = n.link === '/deals' ? 'deals' : m ? { p: 'product', c: 'category', b: 'brand' }[m[1]] : n.link ? 'url' : '';
      linkType();
      if (m) { link = n.link; $('apChosen').innerHTML = `✓ <bdi dir="ltr">${esc(link)}</bdi>`; $('apChosen').hidden = false; }
      if ($('apLinkType').value === 'url') $('apLinkUrl').value = n.link;
      preview(); $('apForm').scrollIntoView({ behavior: 'smooth', block: 'start' }); $('apTitle').focus();
      return;
    }
    try {
      let r;
      if (b.dataset.act === 'cancel') { if (!confirm('إلغاء هذا الإشعار المجدول؟')) return; r = await Api.post(`admin/app-push/${id}/cancel`); }
      else { if (!confirm('حذف الإشعار من السجل؟ (لا يُحذف من أجهزة من وصلهم)')) return; r = await Api.del(`admin/app-push/${id}`); }
      msg('apMsg', '✓ ' + r.message, 'ok'); load(true);
    } catch (err) { msg('apMsg', err.message, 'err'); }
  });
  $('apPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { page = Number(b.dataset.page); load(); } });
  $('apRefresh').addEventListener('click', () => load());

  // ===== الإعداد: رفع ملفات Firebase (تُقرأ في المتصفح وتُرسل كنص) =====
  $('apSetup').addEventListener('change', async e => {
    const input = e.target.closest('[data-up]'); if (!input || !input.files[0]) return;
    const f = input.files[0];
    if (f.size > 60000) { errs($('apSetup'), { file: 'الملف كبير. تأكد أنك اخترت ملف Firebase الصحيح.' }); input.value = ''; return; }
    files[input.dataset.up] = await f.text();
    const st = { service_account: 'apStSa', google_services: 'apStAndroid', ios_plist: 'apStIos' }[input.dataset.up];
    $(st).textContent = `📎 ${f.name} — اضغط «حفظ الإعدادات»`; $(st).className = 'ap-file-st new';
    input.value = '';
  });
  $('apSetup').addEventListener('submit', async e => {
    e.preventDefault();
    errs($('apSetup')); msg('apSetupMsg', '');
    $('apSave').disabled = true;
    try {
      const r = await Api.put('admin/app-push/settings', {
        enabled: $('apEnabled').classList.contains('on'), order_status: $('apOrderStatus').classList.contains('on'),
        cart_reminder: $('apCart').classList.contains('on'), cart_hours: Number($('apCartHours').value) || 0,
        cart_title: $('apCartTitle').value.trim(), cart_body: $('apCartBody').value.trim(),
        stock_push: $('apStock').classList.contains('on'), price_drop: $('apPriceDrop').classList.contains('on'), review_request: $('apReview').classList.contains('on'), ...files, remove
      });
      files = {}; remove = null;
      msg('apSetupMsg', '✓ ' + r.message, 'ok'); load(true);
    } catch (err) { errs($('apSetup'), err.fields); msg('apSetupMsg', err.message, 'err'); }
    finally { $('apSave').disabled = false; }
  });

  document.addEventListener('admin:ready', e => {
    const can = ['owner', 'manager'].includes(e.detail.role);
    $('navAppPush').hidden = !can;
    if (can && location.hash.replace('#', '').split('/')[0] === 'apppush') load();
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'apppush') load(loaded); });
  preview();
})();
