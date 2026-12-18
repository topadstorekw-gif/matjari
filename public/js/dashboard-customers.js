// لوحة التحكم: العملاء — القائمة (تتحدث تلقائياً)، التفاصيل، التعديل، التفعيل والتعطيل، والطلبات
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = n => `${Number(n || 0).toFixed(3)} د.ك`;
  const dt = d => { if (!d) return '—'; try { return new Date(String(d).replace(' ', 'T')).toLocaleDateString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric' }); } catch (e) { return d; } };
  const ago = d => {
    if (!d) return 'لم يدخل بعد';
    const m = Math.round((Date.now() - new Date(String(d).replace(' ', 'T')).getTime()) / 60000);
    if (m < 2) return 'الآن'; if (m < 60) return `قبل ${m} دقيقة`; const h = Math.round(m / 60);
    if (h < 24) return `قبل ${h} ساعة`; return dt(d);
  };
  const flag = code => typeof flagSVG === 'function' && code ? `<span class="flag">${flagSVG(code)}</span>` : '';
  const dial = code => (typeof COUNTRIES !== 'undefined' && COUNTRIES.find(c => c.code === code)?.dial) || '';
  const word = n => n === 1 ? 'طلب واحد' : n === 2 ? 'طلبان' : (n % 100 >= 3 && n % 100 <= 10) ? `${n} طلبات` : `${n} طلباً`;
  const STATUS = { new: 'p-new', processing: 'p-pr', on_hold: 'p-pr', shipped: 'p-sh', completed: 'p-ok', cancelled: 'p-x', refunded: 'p-x' };
  function statusPill(c) {
    if (c.status === 'blocked') return '<span class="pill p-x">موقوف</span>';
    if (!c.verified) return '<span class="pill p-pr">غير مفعّل</span>';
    return '<span class="pill p-ok">نشط</span>';
  }
  let canEdit = true, state = { status: 'all', page: 1 }, rows = [], current = null, token = 0, poll = null;

  // ===== القائمة =====
  function msg(t, type) { const m = $('cuMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); }
  async function load(quiet) {
    const my = ++token;
    const qs = new URLSearchParams({ status: state.status, page: state.page });
    const q = $('cuQ').value.trim(); if (q) qs.set('q', q);
    try {
      const r = await Api.get('admin/customers?' + qs);
      if (my !== token) return;
      rows = r.customers;
      state.page = r.page;
      $('cuTabs').querySelectorAll('button').forEach(b => { b.querySelector('b').textContent = r.counts[b.dataset.st] ?? ''; });
      // عدد العملاء الجدد خلال 24 ساعة في القائمة الجانبية
      $('custNew').hidden = !r.counts.today;
      $('custNew').textContent = r.counts.today;
      $('cuRows').innerHTML = rows.map(c => `<li>
        <button type="button" class="cu-row" data-id="${c.id}">
          <span class="cu-av">${esc((c.name || '?').trim().charAt(0))}</span>
          <span class="cu-main"><b>${esc(c.name)}</b><small dir="ltr">${esc(c.email)}</small></span>
          <span class="cu-phone" dir="ltr">${flag(c.phone_country)}+${dial(c.phone_country)} ${esc(c.phone)}</span>
          <span class="cu-orders-n">${c.orders ? `${word(c.orders)}<small>${kwd(c.spent)}</small>` : '<small>لا توجد طلبات</small>'}</span>
          ${statusPill(c)}
          <small class="cu-date">${dt(c.created_at)}</small>
        </button></li>`).join('');
      const empty = !rows.length;
      $('cuEmpty').hidden = !empty;
      $('cuEmpty').innerHTML = q || state.status !== 'all' ? '<b>لا يوجد عملاء مطابقون</b><p>غيّر البحث أو الفلتر.</p>' : '<b>لا يوجد عملاء بعد</b><p>عندما يسجّل أول عميل في المتجر سيظهر هنا مباشرة.</p>';
      $('cuPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
      if (!quiet) msg('');
    } catch (e) { if (!quiet) msg(e.message, 'err'); }
  }
  let qt;
  $('cuQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.page = 1; load(); }, 300); });
  $('cuTabs').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    $('cuTabs').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    state.status = b.dataset.st; state.page = 1; load();
  });
  $('cuPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.page = Number(b.dataset.page); load(); } });
  $('cuRefresh').addEventListener('click', () => load());
  $('cuRows').addEventListener('click', e => { const b = e.target.closest('[data-id]'); if (b) open(Number(b.dataset.id)); });

  // ===== تفاصيل العميل =====
  function vmsg(t, type) { const m = $('cuVMsg'); m.textContent = t; m.className = 'save-msg cu-vmsg ' + (type || ''); }
  async function open(id) {
    try {
      const r = await Api.get('admin/customers/' + id);
      current = r;
      $('cuList').hidden = true;
      $('cuView').hidden = false;
      vmsg('');
      draw();
      window.scrollTo(0, 0);
    } catch (e) { msg(e.message, 'err'); }
  }
  function back() { current = null; $('cuView').hidden = true; $('cuList').hidden = false; load(); }
  $('cuBack').addEventListener('click', back);

  function draw() {
    const c = current.customer;
    $('cuName').innerHTML = `${esc(c.name)} ${statusPill(c)}`;
    $('cuFraud').innerHTML = window.FraudBox ? FraudBox(current.fraud) : '';
    $('cuSub').innerHTML = `<span dir="ltr">${esc(c.email)}</span> · سجّل ${dt(c.created_at)} · آخر دخول: ${ago(c.last_login_at)}`;
    // الإجراءات حسب حالة الحساب
    const acts = [['info', 'ℹ️ معلومات العميل', 'btn o']];
    if (canEdit) {
      if (!c.verified) acts.push(['activate', 'تفعيل الحساب', 'btn'], ['resend', 'إعادة إرسال رابط التفعيل', 'btn o']);
      if (c.status === 'blocked') acts.push(['unblock', 'إعادة تفعيل الحساب', 'btn']);
      else acts.push(['block', 'تعطيل الحساب', 'btn danger']);
      acts.push(['reset', 'إرسال رابط كلمة مرور جديدة', 'btn o']);
    }
    $('cuActions').innerHTML = acts.map(([a, t, cls]) => `<button type="button" class="${cls}" data-act="${a}">${t}</button>`).join('');
    const avg = c.orders ? c.spent / c.orders : 0;
    $('cuKpis').innerHTML = [
      ['عدد الطلبات', c.orders], ['إجمالي المشتريات', kwd(c.spent)], ['متوسط الطلب', kwd(avg)], ['تفعيل البريد', c.verified ? dt(c.verified_at) : 'غير مفعّل']
    ].map(([k, v]) => `<div class="card kpi"><span>${k}</span><b>${v}</b></div>`).join('');
    // النموذج
    $('cuFCountry').innerHTML = (typeof COUNTRIES !== 'undefined' ? COUNTRIES : [{ code: c.phone_country, name: c.phone_country, dial: '' }])
      .map(x => `<option value="${x.code}">${esc(x.name)} +${x.dial}</option>`).join('');
    $('cuFName').value = c.name; $('cuFEmail').value = c.email; $('cuFCountry').value = c.phone_country; $('cuFPhone').value = c.phone;
    $('cuForm').querySelectorAll('input, select, button').forEach(el => { el.disabled = !canEdit; });
    $('cuFMsg').textContent = '';
    // العناوين
    drawAddresses();
    // الطلبات
    const os = current.orders;
    $('cuOrdersSub').textContent = os.length ? `${word(os.length)} لهذا العميل` : '';
    $('cuOrders').innerHTML = os.map(o => `<li>
      <button type="button" class="cu-order" data-order="${o.id}" aria-expanded="false">
        <b dir="ltr">#${esc(o.number)}</b><small>${dt(o.created_at)}</small>
        <span>${o.items.reduce((a, i) => a + i.qty, 0)} منتج</span>
        <span class="pill ${STATUS[o.status] || ''}">${esc(o.status_ar)}</span>
        <b class="cu-o-total">${kwd(o.total)}</b>
      </button>
      <div class="cu-o-body" hidden>
        <ul class="cu-items">${o.items.map(i => `<li>${i.image ? `<img src="${esc(i.image)}" alt="">` : '<i></i>'}<span>${esc(i.name)}${i.variant ? ` · ${esc(i.variant)}` : ''}<small>${i.qty} × ${kwd(i.price)}</small></span><b>${kwd(i.total)}</b></li>`).join('')}</ul>
        <div class="cu-o-foot">
          <span>المجموع ${kwd(o.subtotal)}${o.discount ? ` · خصم ${kwd(o.discount)}` : ''} · توصيل ${o.shipping_fee ? kwd(o.shipping_fee) : 'مجاني'}</span>
          <span>الدفع: ${o.payment_method === 'cod' ? 'عند الاستلام' : esc(o.payment_method)}</span>
          ${o.address ? `<span>العنوان: ${esc(Object.values(o.address).filter(v => typeof v === 'string' && v).join('، '))}</span>` : ''}
          ${o.notes ? `<span>ملاحظة العميل: ${esc(o.notes)}</span>` : ''}
        </div>
      </div></li>`).join('') || '<li class="cu-none">لا توجد طلبات لهذا العميل بعد.</li>';
  }
  $('cuOrders').addEventListener('click', e => {
    const b = e.target.closest('[data-order]'); if (!b) return;
    const body = b.nextElementSibling, open = body.hidden;
    body.hidden = !open; b.setAttribute('aria-expanded', open); b.classList.toggle('open', open);
  });

  // الإجراءات
  const CONFIRM = {
    block: 'تعطيل الحساب؟ لن يستطيع العميل تسجيل الدخول، وسيُسجَّل خروجه إن كان داخلاً.',
    activate: 'تفعيل الحساب بدون رابط البريد؟ تأكد أن البريد يخص العميل فعلاً.'
  };
  $('cuActions').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    if (b.dataset.act === 'info') { if (window.CustInfo) CustInfo.open(`admin/customers/${current.customer.id}/info`); return; }
    if (CONFIRM[b.dataset.act] && !confirm(CONFIRM[b.dataset.act])) return;
    b.disabled = true;
    try {
      const r = await Api.post(`admin/customers/${current.customer.id}/action`, { action: b.dataset.act });
      current.customer = { ...current.customer, ...r.customer, orders: current.customer.orders, spent: current.customer.spent };
      draw();
      vmsg('✓ ' + r.message, /تعذّر|انتظر/.test(r.message) ? 'err' : 'ok');
    } catch (err) { vmsg(err.message, 'err'); b.disabled = false; }
  });

  // التعديل
  $('cuForm').addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));
  $('cuForm').addEventListener('submit', async e => {
    e.preventDefault();
    $('cuForm').querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    const btn = $('cuSave'); btn.disabled = true;
    try {
      const r = await Api.post('admin/customers/' + current.customer.id, {
        full_name: $('cuFName').value.trim(), email: $('cuFEmail').value.trim(), phone_country: $('cuFCountry').value, phone: $('cuFPhone').value.trim()
      });
      current = r; draw();
      $('cuFMsg').textContent = '✓ ' + r.message; $('cuFMsg').className = 'save-msg ok';
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => { const f = $('cuForm').querySelector(`[name="${k}"]`)?.closest('.fld'); if (f) { f.classList.add('invalid'); f.querySelector('.ferr').textContent = m[0]; } });
      $('cuFMsg').textContent = err.message; $('cuFMsg').className = 'save-msg err';
    } finally { btn.disabled = !canEdit; }
  });

  // ===== الصلاحيات والتحديث التلقائي =====
  // ===== عناوين العميل: إضافة، تعديل، افتراضي، حذف =====
  const cname = code => (typeof COUNTRIES !== 'undefined' && COUNTRIES.find(x => x.code === code)?.name) || code;
  function drawAddresses() {
    $('cuAddrAdd').hidden = !canEdit;
    $('cuAddrs').innerHTML = current.addresses.map(a => `<li class="${a.is_default ? 'def' : ''}">
      <b>${esc(a.label || 'عنوان')}${a.is_default ? ' <span class="pill p-ok">الافتراضي</span>' : ''}</b>
      <span>${esc(a.recipient)} · <span dir="ltr">${esc(a.phone)}</span></span>
      <span>${esc([cname(a.country_code), a.city, a.area, a.block && 'قطعة ' + a.block, 'شارع ' + a.street, 'منزل ' + a.building, a.floor && 'الدور ' + a.floor, a.apartment && 'شقة ' + a.apartment].filter(Boolean).join('، '))}</span>
      ${a.notes ? `<small>${esc(a.notes)}</small>` : ''}
      ${canEdit ? `<div class="cu-addr-act">
        <button type="button" class="link" data-aedit="${a.id}">تعديل</button>
        ${a.is_default ? '' : `<button type="button" class="link" data-adef="${a.id}">اجعله الافتراضي</button>`}
        <button type="button" class="link danger-text" data-adel="${a.id}">حذف</button>
      </div>` : ''}</li>`).join('') || '<li class="cu-none">لا توجد عناوين محفوظة.</li>';
  }
  const addrDlg = $('cuAddrDlg'), addrForm = $('cuAddrForm');
  let editingAddr = null;
  $('caCountry').innerHTML = ['KW', 'SA', 'AE', 'QA', 'OM'].map(c => `<option value="${c}">${esc(cname(c))}</option>`).join('');
  function fillCities(keep) {
    const r = (typeof REGIONS !== 'undefined' && REGIONS[$('caCountry').value]) || { label: 'المحافظة', list: [] };
    $('caCityLbl').textContent = r.label;
    const list = r.list.slice();
    if (keep && !list.includes(keep)) list.unshift(keep);
    $('caCity').innerHTML = `<option value="">اختر ${esc(r.label)}</option>` + list.map(x => `<option${x === keep ? ' selected' : ''}>${esc(x)}</option>`).join('');
    $('caBlockBox').hidden = $('caCountry').value !== 'KW';
  }
  $('caCountry').addEventListener('change', () => fillCities(''));
  function openAddr(a) {
    editingAddr = a || null;
    $('cuAddrT').textContent = a ? 'تعديل العنوان' : 'عنوان جديد';
    addrForm.reset();
    addrForm.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    $('caMsg').textContent = '';
    $('caCountry').value = a ? a.country_code : (current.customer.phone_country && ['KW', 'SA', 'AE', 'QA', 'OM'].includes(current.customer.phone_country) ? current.customer.phone_country : 'KW');
    fillCities(a ? a.city : '');
    const v = (id, x) => { $(id).value = x || ''; };
    v('caLabel', a?.label); v('caRecipient', a ? a.recipient : current.customer.name); v('caPhone', a ? a.phone : current.customer.phone);
    v('caArea', a?.area); v('caBlock', a?.block); v('caStreet', a?.street); v('caBuilding', a?.building);
    v('caFloor', a?.floor); v('caApt', a?.apartment); v('caNotes', a?.notes);
    $('caDefault').checked = a ? !!a.is_default : !current.addresses.length;
    addrDlg.showModal();
    setTimeout(() => $('caRecipient').focus(), 50);
  }
  $('cuAddrAdd').addEventListener('click', () => openAddr(null));
  addrDlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => addrDlg.close()));
  addrForm.addEventListener('submit', async e => {
    e.preventDefault();
    addrForm.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    const body = Object.fromEntries(['label', 'country_code', 'recipient', 'phone', 'city', 'area', 'block', 'street', 'building', 'floor', 'apartment', 'notes'].map(k => [k, (addrForm.elements[k].value || '').trim() || null]));
    body.is_default = $('caDefault').checked;
    const btn = $('caSave'); btn.disabled = true; $('caMsg').textContent = 'جارٍ الحفظ…'; $('caMsg').className = 'save-msg';
    try {
      const url = `admin/customers/${current.customer.id}/addresses` + (editingAddr ? '/' + editingAddr.id : '');
      const r = await Api.post(url, body);
      current.addresses = r.addresses; drawAddresses();
      addrDlg.close();
      $('cuAMsg').textContent = '✓ ' + r.message; $('cuAMsg').className = 'save-msg ok';
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => { const el = addrForm.querySelector(`[data-err="${k}"]`); if (el) el.textContent = [].concat(v)[0]; });
      $('caMsg').textContent = err.fields ? 'راجع الحقول المعلّمة.' : err.message; $('caMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });
  $('cuAddrs').addEventListener('click', async e => {
    const ed = e.target.closest('[data-aedit]'), df = e.target.closest('[data-adef]'), dl = e.target.closest('[data-adel]');
    if (ed) { openAddr(current.addresses.find(a => a.id === +ed.dataset.aedit)); return; }
    if (!df && !dl) return;
    if (dl && !confirm('حذف هذا العنوان؟')) return;
    try {
      const id = current.customer.id, aid = (df || dl).dataset[df ? 'adef' : 'adel'];
      const r = df ? await Api.post(`admin/customers/${id}/addresses/${aid}/default`) : await Api.del(`admin/customers/${id}/addresses/${aid}`);
      current.addresses = r.addresses; drawAddresses();
      $('cuAMsg').textContent = '✓ ' + r.message; $('cuAMsg').className = 'save-msg ok';
    } catch (err) { $('cuAMsg').textContent = err.message; $('cuAMsg').className = 'save-msg err'; }
  });

  function applyRole(admin) { canEdit = admin.role !== 'staff'; if (current) draw(); }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => { applyRole(e.detail); load(true); });
  function startPoll() { stopPoll(); poll = setInterval(() => { if (!document.hidden && !$('cuList').hidden && !$('customers').hidden) load(true); }, 30000); }
  function stopPoll() { clearInterval(poll); }
  document.addEventListener('dash:view', e => { if (e.detail === 'customers') { if (current) back(); else load(); startPoll(); } else stopPoll(); });
  // رابط مباشر: dashboard.html#customers/15 (مثلاً من صفحة الطلب)
  document.addEventListener('dash:open', e => { if (e.detail.view === 'customers' && parseInt(e.detail.id, 10)) open(parseInt(e.detail.id, 10)); });
  { const h = location.hash.slice(1).split('/'); if (h[0] === 'customers' && parseInt(h[1], 10)) open(parseInt(h[1], 10)); }
  if (!$('customers').hidden) { load(); startPoll(); }
})();
