// لوحة التحكم ← طلبات الإرجاع والاستبدال: مراجعة الطلب والصور وتحديث الحالة مع إشعار العميل + إعدادات الإلغاء والإرجاع
(function () {
  const $ = id => document.getElementById(id);
  if (!$('rtRows')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dt = d => d ? new Date(d).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  const PILL = { pending: 'p-pr', approved: 'p-ok', received: 'p-ok', completed: 'p-ok', rejected: 'p-x' };
  const state = { status: 'open', page: 1 };
  let statuses = {}, loaded = false, token = 0, canEdit = false;

  const msg = (t, type) => { $('rtMsg').textContent = t || ''; $('rtMsg').className = 'save-msg ' + (type || ''); };
  const badge = n => { $('rtPending').hidden = !n; $('rtPending').textContent = n; };

  function row(r) {
    return `<li class="rvd-row rt-row" data-id="${r.id}">
      <div class="rvd-main">
        <div class="rvd-top">
          <span class="pill ${r.type === 'exchange' ? 'p-pr' : ''}">${r.type_ar}</span>
          <span class="pill ${PILL[r.status] || ''}">${esc(r.status_ar)}</span>
          <small class="rvd-date">${dt(r.created_at)}</small>
        </div>
        <p class="rvd-prod">طلب <a href="#orders/${r.order_id}" dir="ltr">#${esc(r.number)}</a> — ${esc(r.customer?.name || '')} · <bdi dir="ltr">${esc(r.customer?.phone || '')}</bdi></p>
        <p class="rvd-body"><b>السبب:</b> ${esc(r.reason_ar)}${r.note ? `<br>${esc(r.note)}` : ''}</p>
        <ul class="rt-items">${r.items.map(i => `<li>${esc(i.name)} <b>× ${i.qty}</b></li>`).join('')}</ul>
        ${r.images.length ? `<div class="rt-imgs">${r.images.map(u => `<a href="${esc(u)}" target="_blank" rel="noopener"><img src="${esc(u)}" alt="صورة من العميل" loading="lazy"></a>`).join('')}</div>` : ''}
        ${canEdit ? `<form class="rt-form" data-rform="${r.id}">
          <div class="form-grid">
            <div class="fld"><label>الحالة</label><select class="fi" name="status">${Object.entries(statuses).map(([k, v]) => `<option value="${k}"${k === r.status ? ' selected' : ''}>${v}</option>`).join('')}</select></div>
            <div class="fld"><label>ملاحظة للعميل <span class="opt">(اختياري)</span></label><input class="fi" name="admin_note" maxlength="1000" value="${esc(r.admin_note || '')}" placeholder="مثال: أرسل المنتج للمحل خلال 3 أيام"></div>
          </div>
          <div class="rvd-acts"><label class="chk-row"><input type="checkbox" name="notify" checked> إشعار العميل (التطبيق والبريد)</label><button type="submit" class="btn">حفظ</button></div>
        </form>` : (r.admin_note ? `<p class="rvd-reason">ملاحظة: ${esc(r.admin_note)}</p>` : '')}
      </div>
    </li>`;
  }

  async function load(quiet) {
    const my = ++token;
    try {
      const r = await Api.get(`admin/returns?status=${state.status}&page=${state.page}`);
      if (my !== token) return;
      loaded = true;
      statuses = r.statuses;
      const open = (r.counts.pending || 0) + (r.counts.approved || 0) + (r.counts.received || 0);
      $('rtTabs').querySelectorAll('button').forEach(b => { b.querySelector('b').textContent = b.dataset.st === 'open' ? open : b.dataset.st === 'all' ? '' : (r.counts[b.dataset.st] ?? ''); });
      badge(r.counts.pending);
      $('rtRows').innerHTML = r.returns.map(row).join('');
      $('rtEmpty').hidden = r.returns.length > 0;
      $('rtEmpty').innerHTML = '<b>لا توجد طلبات هنا</b><p>عندما يطلب عميل إرجاع أو استبدال منتج من صفحة طلبه سيظهر هنا.</p>';
      $('rtPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
      const s = r.settings || {};
      tg($('rtCancel'), s.customer_cancel !== false); tg($('rtReturns'), s.returns_enabled !== false);
      $('rtDays').value = s.returns_days || 14;
      if (!quiet) msg('');
    } catch (e) { if (!quiet) msg(e.message, 'err'); }
  }
  const tg = (b, on) => { b.classList.toggle('on', !!on); b.setAttribute('aria-checked', !!on); };
  const isOn = b => b.getAttribute('aria-checked') === 'true';

  $('rtRows').addEventListener('submit', async e => {
    const f = e.target.closest('[data-rform]'); if (!f) return;
    e.preventDefault();
    const btn = f.querySelector('[type="submit"]'); btn.disabled = true;
    try {
      const r = await Api.put(`admin/returns/${f.dataset.rform}`, { status: f.status.value, admin_note: f.admin_note.value.trim(), notify: f.notify.checked });
      msg('✓ ' + r.message, 'ok'); load(true);
    } catch (err) { msg(err.message, 'err'); btn.disabled = false; }
  });
  [$('rtCancel'), $('rtReturns')].forEach(b => b.addEventListener('click', () => { if (canEdit) tg(b, !isOn(b)); }));
  $('rtSettings').addEventListener('submit', async e => {
    e.preventDefault();
    const m = $('rtSetMsg');
    try {
      const r = await Api.put('admin/returns-settings', { customer_cancel: isOn($('rtCancel')), returns_enabled: isOn($('rtReturns')), returns_days: Number($('rtDays').value) || 14 });
      m.textContent = '✓ ' + r.message; m.className = 'save-msg ok';
    } catch (err) { m.textContent = err.message; m.className = 'save-msg err'; }
  });
  $('rtTabs').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    $('rtTabs').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    state.status = b.dataset.st; state.page = 1; load();
  });
  $('rtPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.page = Number(b.dataset.page); load(); window.scrollTo(0, 0); } });
  $('rtRefresh').addEventListener('click', () => load());

  document.addEventListener('admin:ready', e => {
    canEdit = true;
    const owner = ['owner', 'manager'].includes(e.detail.role);
    $('rtSettings').hidden = !owner;
    Api.get('admin/returns?status=pending').then(r => badge(r.counts.pending)).catch(() => {});
    if (location.hash.replace('#', '').split('/')[0] === 'returns') load();
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'returns') load(loaded); });
})();
