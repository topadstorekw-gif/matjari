// لوحة التحكم ← الكوبونات والعروض: أكواد خصم وعروض تلقائية بكل شروطها
(function () {
  const $ = id => document.getElementById(id);
  if (!$('cpList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = n => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' د.ك';
  const num = v => v === null || v === undefined ? '' : String(Number(v));
  const dt = d => d ? new Date(d).toLocaleString('ar-KW', { timeZone: 'Asia/Kuwait', year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  // ISO ← قيمة datetime-local بتوقيت الكويت
  const toLocal = iso => {
    if (!iso) return '';
    const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kuwait', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
      .formatToParts(new Date(iso)).map(x => [x.type, x.value]));
    return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
  };
  const STATE = { active: ['p-ok', 'فعّال'], scheduled: ['p-new', 'مجدول'], expired: ['p-x', 'منتهي'], used_up: ['p-x', 'مستنفد'], off: ['p-pr', 'متوقف'] };
  const APPLIES = { all: 'كل المنتجات', products: 'منتجات محددة', categories: 'أقسام محددة', brands: 'علامات محددة' };
  const SCOPES = { all: '', registered: 'المسجّلون فقط', new: 'العملاء الجدد' };
  const ICON = {
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    copy: '<svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>'
  };

  let data = null, loaded = false, loading = false, canEdit = true, filter = 'all';
  let editing = null, deleting = null;
  const picked = { products: new Map(), exclude: new Map() };

  const msg = (t, type) => { $('cpMsg').textContent = t || ''; $('cpMsg').className = 'save-msg ' + (type || ''); };
  const setTg = (b, on) => { b.classList.toggle('on', !!on); b.setAttribute('aria-checked', !!on); };
  const isOn = b => b.getAttribute('aria-checked') === 'true';

  async function load(force) {
    if ((loaded && !force) || loading) return;
    loading = true;
    if (!loaded) msg('جارٍ التحميل…');
    try {
      data = await Api.get('admin/coupons');
      loaded = true;
      msg('');
      setTg($('cpCodesOn'), data.settings.codes_enabled);
      setTg($('cpOffersOn'), data.settings.offers_enabled);
      render();
    } catch (e) { msg(e.message, 'err'); }
    finally { loading = false; }
  }

  const group = c => c.state === 'expired' || c.state === 'used_up' ? 'ended' : c.state;

  function render() {
    const all = data.coupons;
    const live = all.filter(c => c.state === 'active');
    const sum = (k) => all.reduce((s, c) => s + (c.stats[k] || 0), 0);
    $('cpK1').textContent = live.length;
    $('cpK2').textContent = sum('orders');
    $('cpK3').textContent = kwd(sum('discount'));
    $('cpK4').textContent = kwd(sum('sales'));
    $('cpTabs').querySelectorAll('button').forEach(b => {
      const f = b.dataset.f;
      b.querySelector('b').textContent = f === 'all' ? all.length : all.filter(c => group(c) === f).length;
      b.classList.toggle('on', f === filter);
    });
    const q = $('cpQ').value.trim().toLowerCase(), kind = $('cpKind').value;
    const shown = all.filter(c => (filter === 'all' || group(c) === filter)
      && (!kind || (kind === 'auto') === c.is_auto)
      && (!q || (c.code + ' ' + (c.title || '') + ' ' + (c.note || '')).toLowerCase().includes(q)));
    $('cpEmpty').hidden = shown.length > 0;
    if (!shown.length && all.length) $('cpEmpty').innerHTML = '<b>لا نتائج</b><p>غيّر البحث أو التبويب.</p>';
    $('cpList').innerHTML = shown.map(row).join('');
  }

  function row(c) {
    const st = STATE[c.state] || ['', c.state];
    const conds = [];
    conds.push(APPLIES[c.applies_to] + (c.applies_to !== 'all' ? ` (${c.target_ids.length})` : ''));
    if (c.min_order > 0) conds.push('من ' + kwd(c.min_order));
    if (c.min_items > 0) conds.push(`${c.min_items} قطع على الأقل`);
    if (c.countries.length) conds.push(c.countries.map(code => (data.countries.find(x => x.code === code) || {}).name || code).join('، '));
    if (SCOPES[c.customer_scope]) conds.push(SCOPES[c.customer_scope]);
    if (c.exclude_sale) conds.push('بدون المخفّض');
    if (c.exclude_ids.length) conds.push(`استثناء ${c.exclude_ids.length} منتج`);
    if (c.per_customer_limit > 0) conds.push(`${c.per_customer_limit} لكل عميل`);
    const dates = [c.starts_at ? 'من ' + dt(c.starts_at) : '', c.ends_at ? 'حتى ' + dt(c.ends_at) : ''].filter(Boolean).join(' ');
    const uses = c.usage_limit ? `${c.used_count} / ${c.usage_limit}` : String(c.used_count);
    return `<li class="cp-row${c.is_active ? '' : ' off'}" data-id="${c.id}">
      <div class="cp-main">
        <div class="cp-top">
          ${c.is_auto ? `<b class="cp-title">🎁 ${esc(c.title)}</b><span class="cp-tag">عرض تلقائي</span>` : `<button type="button" class="cp-code" data-act="copycode" title="نسخ الكود"><bdi dir="ltr">${esc(c.code)}</bdi></button>${c.title ? `<span class="cp-sub">${esc(c.title)}</span>` : ''}`}
          <span class="pill ${st[0]}">${st[1]}</span>
        </div>
        <p class="cp-label">${esc(c.label)}${c.max_discount ? ` <small>(بحد أقصى ${kwd(c.max_discount)})</small>` : ''}</p>
        <p class="cp-conds">${conds.map(esc).join(' · ')}</p>
        ${dates ? `<p class="cp-dates">${esc(dates)}</p>` : ''}
        ${c.note ? `<p class="cp-note">📝 ${esc(c.note)}</p>` : ''}
      </div>
      <div class="cp-stats">
        <span><small>الاستخدام</small><b>${uses}</b></span>
        <span><small>الخصومات</small><b>${kwd(c.stats.discount)}</b></span>
        <span><small>المبيعات</small><b>${kwd(c.stats.sales)}</b></span>
      </div>
      ${canEdit ? `<div class="cp-acts">
        <button type="button" class="tg${c.is_active ? ' on' : ''}" role="switch" aria-checked="${c.is_active}" aria-label="تفعيل ${esc(c.title || c.code)}" data-act="toggle"></button>
        <button type="button" class="ic" data-act="edit" title="تعديل" aria-label="تعديل">${ICON.edit}</button>
        <button type="button" class="ic" data-act="dup" title="نسخة مكررة" aria-label="نسخة مكررة">${ICON.copy}</button>
        <button type="button" class="ic" data-act="del" title="حذف" aria-label="حذف">${ICON.del}</button>
      </div>` : ''}
    </li>`;
  }

  // ===== أحداث القائمة =====
  $('cpTabs').addEventListener('click', e => { const b = e.target.closest('button[data-f]'); if (!b) return; filter = b.dataset.f; render(); });
  $('cpQ').addEventListener('input', () => loaded && render());
  $('cpKind').addEventListener('change', () => loaded && render());
  $('cpList').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const c = data.coupons.find(x => x.id === +b.closest('.cp-row').dataset.id); if (!c) return;
    const act = b.dataset.act;
    if (act === 'copycode') {
      try { await navigator.clipboard.writeText(c.code); msg('✓ نُسخ الكود ' + c.code, 'ok'); } catch (_) {}
    } else if (act === 'edit') openForm(c, false);
    else if (act === 'dup') openForm(c, true);
    else if (act === 'del') {
      deleting = c;
      $('cpDelText').textContent = `حذف «${c.is_auto ? c.title : c.code}» نهائياً؟` + (c.stats.orders ? ` الطلبات السابقة (${c.stats.orders}) تحتفظ بالكود ومبلغ الخصم.` : '') + ' يمكنك إيقافه بدلاً من الحذف.';
      $('cpDel').showModal();
    } else if (act === 'toggle') {
      const on = !c.is_active;
      b.disabled = true;
      try {
        const r = await Api.patch(`admin/coupons/${c.id}/active`, { active: on });
        await load(true);
        msg('✓ ' + r.message, 'ok');
      } catch (err) { msg(err.message, 'err'); b.disabled = false; }
    }
  });
  $('cpDelOk').addEventListener('click', async () => {
    if (!deleting) return;
    $('cpDelOk').disabled = true;
    try {
      const r = await Api.del(`admin/coupons/${deleting.id}`);
      $('cpDel').close();
      await load(true);
      msg('✓ ' + r.message, 'ok');
    } catch (err) { msg(err.message, 'err'); $('cpDel').close(); }
    finally { $('cpDelOk').disabled = false; deleting = null; }
  });

  // ===== إعدادات عامة =====
  async function saveSettings(btn) {
    const prev = !isOn(btn);
    const body = { codes_enabled: isOn($('cpCodesOn')), offers_enabled: isOn($('cpOffersOn')) };
    const m = $('cpSetMsg');
    m.textContent = 'جارٍ الحفظ…'; m.className = 'save-msg';
    try {
      const r = await Api.put('admin/coupons/settings', body);
      data.settings = r.settings;
      m.textContent = '✓ ' + r.message; m.className = 'save-msg ok';
    } catch (err) { setTg(btn, prev); m.textContent = err.message; m.className = 'save-msg err'; }
  }
  [$('cpCodesOn'), $('cpOffersOn')].forEach(b => b.addEventListener('click', () => { if (!canEdit || !loaded) return; setTg(b, !isOn(b)); saveSettings(b); }));

  // ===== النموذج =====
  const dlg = $('cpDlg'), form = $('cpForm');
  const kindVal = () => form.querySelector('[name="cp_kind"]:checked').value;
  dlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
  $('cpDel').querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => $('cpDel').close()));
  $('cpActive').addEventListener('click', () => { setTg($('cpActive'), !isOn($('cpActive'))); summary(); });

  function clearErrors() {
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    form.querySelectorAll('.ferr').forEach(f => { f.textContent = ''; });
    $('cpFormMsg').textContent = ''; $('cpFormMsg').className = 'save-msg';
  }

  function checks(box, items, name, sel) {
    box.innerHTML = items.map(it => `<label class="chk-row"><input type="checkbox" value="${esc(it.id)}"${sel.includes(it.id) ? ' checked' : ''} data-${name}> ${esc(it.label)}</label>`).join('') || '<p class="hint">لا توجد عناصر.</p>';
  }

  function catItems() {
    // ترتيب شجري: القسم ثم فروعه
    const cats = data.categories, out = [];
    const walk = (pid, depth) => cats.filter(c => (c.parent_id || null) === pid).forEach(c => { out.push({ id: c.id, label: '— '.repeat(depth) + c.name_ar }); walk(c.id, depth + 1); });
    walk(null, 0);
    cats.forEach(c => { if (!out.some(o => o.id === c.id)) out.push({ id: c.id, label: c.name_ar }); });
    return out;
  }

  function chips(which) {
    const box = which === 'products' ? $('cpPChips') : $('cpXChips');
    box.innerHTML = [...picked[which].values()].map(p => `<li data-id="${p.id}">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : ''}<span>${esc(p.name)}</span><button type="button" aria-label="إزالة ${esc(p.name)}" data-rm>×</button></li>`).join('');
  }

  async function fillPicked(ids, which) {
    picked[which].clear();
    ids.forEach(id => picked[which].set(id, { id, name: '#' + id }));
    chips(which);
    if (!ids.length) return;
    try {
      const r = await Api.get('admin/coupons/products?ids=' + ids.join(','));
      r.products.forEach(p => picked[which].set(p.id, p));
      chips(which);
    } catch (_) {}
  }

  function openForm(c, dup) {
    editing = c && !dup ? c : null;
    clearErrors();
    form.reset();
    const auto = c ? c.is_auto : openForm.auto;
    form.querySelector(`[name="cp_kind"][value="${auto ? 'auto' : 'code'}"]`).checked = true;
    $('cpDlgTitle').textContent = editing ? (auto ? 'تعديل العرض' : 'تعديل الكوبون') : (auto ? 'عرض تلقائي جديد' : 'كوبون جديد');
    $('cpCode').value = c && !dup && !c.is_auto ? c.code : '';
    $('cpTitle').value = c ? (c.title || '') + (dup && c.title ? ' (نسخة)' : '') : '';
    $('cpType').value = c ? c.type : 'percent';
    $('cpValue').value = c && c.type !== 'free_shipping' ? num(c.value) : '';
    $('cpMax').value = c && c.max_discount ? num(c.max_discount) : '';
    $('cpFree').checked = !!(c && c.free_shipping);
    $('cpApplies').value = c ? c.applies_to : 'all';
    $('cpExSale').checked = !!(c && c.exclude_sale);
    $('cpMinOrder').value = c && c.min_order > 0 ? num(c.min_order) : '';
    $('cpMinItems').value = c && c.min_items > 0 ? c.min_items : '';
    $('cpScope').value = c ? c.customer_scope : 'all';
    $('cpLimit').value = c && c.usage_limit ? c.usage_limit : '';
    $('cpPer').value = c && c.per_customer_limit > 0 ? c.per_customer_limit : '';
    $('cpStart').value = c && !dup ? toLocal(c.starts_at) : '';
    $('cpEnd').value = c && !dup ? toLocal(c.ends_at) : '';
    $('cpNote').value = c ? (c.note || '') : '';
    $('cpUsed').textContent = editing ? `استُخدم ${editing.used_count} مرة حتى الآن.` : '';
    setTg($('cpActive'), c ? (dup ? true : c.is_active) : true);
    const tgt = c ? c.target_ids : [];
    checks($('cpCats'), catItems(), 'cat', c && c.applies_to === 'categories' ? tgt : []);
    checks($('cpBrands'), data.brands.map(b => ({ id: b.id, label: b.name_ar || b.name })), 'brand', c && c.applies_to === 'brands' ? tgt : []);
    checks($('cpCountries'), data.countries.map(x => ({ id: x.code, label: x.name })), 'cty', c ? c.countries : []);
    fillPicked(c && c.applies_to === 'products' ? tgt : [], 'products');
    fillPicked(c ? c.exclude_ids : [], 'exclude');
    $('cpExBox').open = !!(c && (c.exclude_sale || c.exclude_ids.length));
    $('cpPQ').value = ''; $('cpXQ').value = '';
    $('cpPRes').hidden = true; $('cpXRes').hidden = true;
    sync();
    dlg.showModal();
    (auto ? $('cpTitle') : $('cpCode')).focus();
  }
  openForm.auto = false;
  $('cpAdd').addEventListener('click', () => { openForm.auto = false; openForm(null); });
  $('cpAddOffer').addEventListener('click', () => { openForm.auto = true; openForm(null); });

  // يحدّث الحقول الظاهرة حسب الاختيارات
  function sync() {
    const auto = kindVal() === 'auto', type = $('cpType').value, ap = $('cpApplies').value;
    $('cpCodeFld').hidden = auto;
    $('cpTitleOpt').hidden = auto;
    $('cpTitleHint').textContent = auto ? 'يظهر للعميل في السلة، مثال: «خصم 10% على الإكسسوارات».' : 'للتنظيم في اللوحة ويظهر للعميل بجانب الكود.';
    $('cpValueFld').hidden = type === 'free_shipping';
    $('cpValueLbl').textContent = type === 'percent' ? 'النسبة %' : 'المبلغ (د.ك)';
    $('cpValue').max = type === 'percent' ? 100 : 100000;
    $('cpMaxFld').hidden = type !== 'percent';
    $('cpFreeFld').hidden = type === 'free_shipping';
    $('cpTgtProducts').hidden = ap !== 'products';
    $('cpTgtCategories').hidden = ap !== 'categories';
    $('cpTgtBrands').hidden = ap !== 'brands';
    summary();
  }
  form.addEventListener('change', e => { if (e.target.matches('[name="cp_kind"], #cpType, #cpApplies')) sync(); else summary(); });
  form.addEventListener('input', summary);

  function summary() {
    const type = $('cpType').value, v = Number($('cpValue').value || 0), ap = $('cpApplies').value;
    let s = type === 'percent' ? `خصم ${v || '…'}%` : type === 'fixed' ? `خصم ${v ? kwd(v) : '…'}` : 'شحن مجاني';
    if (type === 'percent' && Number($('cpMax').value) > 0) s += ` بحد أقصى ${kwd($('cpMax').value)}`;
    if (type !== 'free_shipping' && $('cpFree').checked) s += ' + شحن مجاني';
    const n = ap === 'products' ? picked.products.size : ap === 'categories' ? $('cpCats').querySelectorAll(':checked').length : ap === 'brands' ? $('cpBrands').querySelectorAll(':checked').length : 0;
    s += ' على ' + (ap === 'all' ? 'كل المنتجات' : `${n} ${{ products: 'منتج', categories: 'قسم', brands: 'علامة' }[ap]}`);
    if (Number($('cpMinOrder').value) > 0) s += `، عند سلة ${kwd($('cpMinOrder').value)} فأكثر`;
    if (Number($('cpMinItems').value) > 0) s += `، ${$('cpMinItems').value} قطع على الأقل`;
    const ctys = [...$('cpCountries').querySelectorAll(':checked')].map(i => i.closest('label').textContent.trim());
    if (ctys.length) s += '، للشحن إلى ' + ctys.join(' أو ');
    if ($('cpScope').value !== 'all') s += '، ' + SCOPES[$('cpScope').value];
    s += kindVal() === 'auto' ? ' — يُطبّق تلقائياً.' : ($('cpCode').value.trim() ? ` — بالكود ${$('cpCode').value.trim().toUpperCase()}.` : '.');
    $('cpSummary').textContent = s;
  }

  $('cpGen').addEventListener('click', () => {
    const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const rnd = crypto.getRandomValues(new Uint32Array(8));
    $('cpCode').value = 'TOPAD' + [...rnd].map(x => abc[x % abc.length]).join('').slice(0, 5);
    summary();
  });

  // بحث المنتجات (للتحديد وللاستثناء)
  function productSearch(input, res, which) {
    let t = null, token = 0;
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      t = setTimeout(async () => {
        const my = ++token;
        try {
          const r = await Api.get('admin/coupons/products?q=' + encodeURIComponent(q));
          if (my !== token) return;
          res.innerHTML = r.products.map(p => `<li><button type="button" data-pid="${p.id}"${picked[which].has(p.id) ? ' class="on"' : ''}>${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : '<i></i>'}<span>${esc(p.name)}<small>${p.sku ? esc(p.sku) + ' · ' : ''}${kwd(p.price)}</small></span></button></li>`).join('') || '<li class="hint">لا نتائج</li>';
          res._items = r.products;
          res.hidden = false;
        } catch (_) {}
      }, 250);
    });
    input.addEventListener('focus', () => { if (!res.innerHTML) input.dispatchEvent(new Event('input')); else res.hidden = false; });
    input.addEventListener('keydown', e => { if (e.key === 'Escape' && !res.hidden) { e.preventDefault(); e.stopPropagation(); res.hidden = true; } });
    res.addEventListener('click', e => {
      const b = e.target.closest('[data-pid]'); if (!b) return;
      const p = (res._items || []).find(x => x.id === +b.dataset.pid); if (!p) return;
      if (picked[which].has(p.id)) picked[which].delete(p.id); else picked[which].set(p.id, p);
      b.classList.toggle('on', picked[which].has(p.id));
      chips(which); summary();
    });
    document.addEventListener('click', e => { if (!e.target.closest('.cp-psearch')) res.hidden = true; });
  }
  productSearch($('cpPQ'), $('cpPRes'), 'products');
  productSearch($('cpXQ'), $('cpXRes'), 'exclude');
  [['cpPChips', 'products'], ['cpXChips', 'exclude']].forEach(([id, which]) => $(id).addEventListener('click', e => {
    const b = e.target.closest('[data-rm]'); if (!b) return;
    picked[which].delete(+b.closest('li').dataset.id); chips(which); summary();
  }));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    clearErrors();
    const ap = $('cpApplies').value, auto = kindVal() === 'auto';
    const ids = box => [...box.querySelectorAll(':checked')].map(i => +i.value);
    const target = ap === 'products' ? [...picked.products.keys()] : ap === 'categories' ? ids($('cpCats')) : ap === 'brands' ? ids($('cpBrands')) : [];
    const val = id => $(id).value.trim() === '' ? null : $(id).value.trim();
    const payload = {
      is_auto: auto,
      code: auto ? (editing && editing.is_auto ? editing.code : '') : $('cpCode').value.trim(),
      title: $('cpTitle').value.trim(),
      note: $('cpNote').value.trim(),
      type: $('cpType').value,
      value: $('cpType').value === 'free_shipping' ? 0 : val('cpValue'),
      max_discount: val('cpMax'),
      free_shipping: $('cpFree').checked,
      applies_to: ap,
      target_ids: target,
      exclude_ids: [...picked.exclude.keys()],
      exclude_sale: $('cpExSale').checked,
      countries: [...$('cpCountries').querySelectorAll(':checked')].map(i => i.value),
      customer_scope: $('cpScope').value,
      min_order: val('cpMinOrder'),
      min_items: val('cpMinItems'),
      usage_limit: val('cpLimit'),
      per_customer_limit: val('cpPer'),
      starts_at: val('cpStart'),
      ends_at: val('cpEnd'),
      is_active: isOn($('cpActive'))
    };
    const btn = $('cpSave');
    btn.disabled = true;
    $('cpFormMsg').textContent = 'جارٍ الحفظ…';
    try {
      const r = editing ? await Api.put(`admin/coupons/${editing.id}`, payload) : await Api.post('admin/coupons', payload);
      dlg.close();
      await load(true);
      msg('✓ ' + r.message, 'ok');
      const li = $('cpList').querySelector(`li[data-id="${r.coupon.id}"]`);
      li?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      li?.classList.add('flash');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => {
        if (k.startsWith('target_ids')) { $('cpTgtErr').textContent = m[0]; return; }
        const key = k.split('.')[0];
        const f = form.querySelector(`[name="${key}"]`)?.closest('.fld') || form.querySelector(`[data-err="${key}"]`)?.closest('.fld');
        if (f) { f.classList.add('invalid'); f.querySelector('.ferr').textContent = m[0]; }
      });
      $('cpFormMsg').textContent = err.message;
      $('cpFormMsg').className = 'save-msg err';
      form.querySelector('.fld.invalid .fi')?.focus();
    } finally { btn.disabled = false; }
  });

  // ===== الصلاحيات والتحميل =====
  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('cpAdd').hidden = $('cpAddOffer').hidden = !canEdit;
    $('cpReadonly').hidden = canEdit;
    [$('cpCodesOn'), $('cpOffersOn')].forEach(b => { b.disabled = !canEdit; });
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'coupons') load(); });
  if (!$('coupons').hidden) load();
})();
