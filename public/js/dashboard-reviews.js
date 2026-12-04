// لوحة التحكم ← التقييمات: مراجعة تقييمات العملاء (نشر / رفض / رد المتجر / حذف)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('rvRows')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dt = d => d ? new Date(d).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  const starsTxt = n => '★'.repeat(n) + '☆'.repeat(5 - n);
  const ST = { pending: ['p-pr', 'بانتظار المراجعة'], approved: ['p-ok', 'منشور'], rejected: ['p-x', 'مرفوض'] };
  const state = { status: 'pending', q: '', rating: '', page: 1 };
  let rows = [], canEdit = false, loaded = false, token = 0;

  function msg(t, type) { $('rvMsg').textContent = t || ''; $('rvMsg').className = 'save-msg ' + (type || ''); }
  function badge(n) { $('rvPending').hidden = !n; $('rvPending').textContent = n; }

  function row(r) {
    const st = ST[r.status] || ['', r.status];
    return `<li class="rvd-row" data-id="${r.id}">
      ${canEdit ? `<input type="checkbox" class="rvd-chk" aria-label="تحديد التقييم" data-chk="${r.id}">` : ''}
      <a class="rvd-img" href="/p/${encodeURIComponent(r.product.slug)}#reviews" target="_blank" rel="noopener" title="فتح المنتج في المتجر">${r.product.image ? `<img src="/${esc(r.product.image.replace(/^\//, ''))}" alt="" loading="lazy">` : ''}</a>
      <div class="rvd-main">
        <div class="rvd-top">
          <span class="rvd-stars" role="img" aria-label="${r.rating} من 5">${starsTxt(r.rating)}</span>
          <span class="pill ${st[0]}">${st[1]}</span>
          ${r.edited_at ? '<span class="rvd-tag">معدّل</span>' : ''}
          <small class="rvd-date">${dt(r.created_at)}</small>
        </div>
        <a class="rvd-prod" href="/p/${encodeURIComponent(r.product.slug)}#reviews" target="_blank" rel="noopener">${esc(r.product.name)}</a>
        ${r.title ? `<b class="rvd-title">${esc(r.title)}</b>` : ''}
        <p class="rvd-body">${esc(r.body)}</p>
        <p class="rvd-who">
          <span>يظهر باسم: <b>${esc(r.author)}</b></span>
          ${r.customer_name ? `<span>العميل: ${esc(r.customer_name)} · <bdi dir="ltr">${esc(r.customer_email)}</bdi></span>` : '<span>حساب العميل محذوف</span>'}
          ${r.order ? `<span class="rvd-ver">✓ شراء موثّق · طلب <bdi dir="ltr">#${esc(r.order.number)}</bdi></span>` : ''}
        </p>
        ${r.status === 'rejected' && r.reject_reason ? `<p class="rvd-reason">سبب الرفض: ${esc(r.reject_reason)}</p>` : ''}
        ${r.reply ? `<div class="rvd-reply"><b>رد المتجر</b> <small>${dt(r.replied_at)}</small><p>${esc(r.reply)}</p></div>` : ''}
        <form class="rvd-rform" data-rform="${r.id}" hidden>
          <textarea class="fi" rows="3" maxlength="1000" placeholder="اكتب رد المتجر (يظهر للعملاء تحت التقييم)">${esc(r.reply || '')}</textarea>
          <div class="rvd-acts"><button type="submit" class="btn">حفظ الرد</button>${r.reply ? '<button type="button" class="btn o danger-o" data-act="unreply">حذف الرد</button>' : ''}<button type="button" class="btn o" data-act="cancel">إلغاء</button></div>
        </form>
        ${canEdit ? `<div class="rvd-acts" data-acts>
          ${r.status !== 'approved' ? '<button type="button" class="btn" data-act="approve">✓ نشر</button>' : ''}
          ${r.status !== 'rejected' ? '<button type="button" class="btn o" data-act="reject">رفض</button>' : ''}
          <button type="button" class="btn o" data-act="reply">${r.reply ? 'تعديل الرد' : 'رد المتجر'}</button>
          <button type="button" class="btn o danger-o" data-act="delete">حذف</button>
        </div>` : ''}
      </div>
    </li>`;
  }

  async function load(quiet) {
    const my = ++token;
    const qs = new URLSearchParams({ status: state.status, page: state.page });
    if (state.q) qs.set('q', state.q);
    if (state.rating) qs.set('rating', state.rating);
    try {
      const r = await Api.get('admin/reviews?' + qs);
      if (my !== token) return;
      loaded = true;
      rows = r.reviews;
      state.page = r.page;
      $('rvOff').hidden = r.enabled;
      $('rvTabs').querySelectorAll('button').forEach(b => { b.querySelector('b').textContent = r.counts[b.dataset.st] ?? ''; });
      badge(r.counts.pending);
      $('rvRows').innerHTML = rows.map(row).join('');
      $('rvEmpty').hidden = rows.length > 0;
      $('rvEmpty').innerHTML = state.q || state.rating ? '<b>لا توجد تقييمات مطابقة</b><p>غيّر البحث أو الفلتر.</p>'
        : state.status === 'pending' ? '<b>لا توجد تقييمات بانتظار المراجعة</b><p>عندما يقيّم عميل منتجاً اشتراه سيظهر هنا لتوافق عليه قبل نشره.</p>'
        : '<b>لا توجد تقييمات هنا</b>';
      $('rvBulk').hidden = !canEdit || !rows.length;
      $('rvAll').checked = false;
      selCount();
      $('rvPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
      if (!quiet) msg('');
    } catch (e) { if (!quiet) msg(e.message, 'err'); }
  }

  function selected() { return [...$('rvRows').querySelectorAll('[data-chk]:checked')].map(c => Number(c.dataset.chk)); }
  function selCount() { const n = selected().length; $('rvSel').textContent = n ? `${n} محدد` : ''; $('rvBulk').querySelectorAll('[data-bulk]').forEach(b => { b.disabled = !n; }); }

  $('rvRows').addEventListener('change', e => { if (e.target.matches('[data-chk]')) selCount(); });
  $('rvAll').addEventListener('change', () => { $('rvRows').querySelectorAll('[data-chk]').forEach(c => { c.checked = $('rvAll').checked; }); selCount(); });
  $('rvBulk').addEventListener('click', async e => {
    const b = e.target.closest('[data-bulk]'); if (!b) return;
    const ids = selected(); if (!ids.length) return;
    const action = b.dataset.bulk;
    if (action === 'delete' && !confirm(`حذف ${ids.length} تقييم نهائياً؟`)) return;
    b.disabled = true;
    try { const r = await Api.post('admin/reviews/bulk', { ids, action }); badge(r.pending); msg('✓ ' + r.message, 'ok'); load(true); }
    catch (err) { msg(err.message, 'err'); b.disabled = false; }
  });

  $('rvRows').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const li = b.closest('[data-id]'), id = Number(li.dataset.id), form = li.querySelector('[data-rform]');
    const act = b.dataset.act;
    if (act === 'reply') { form.hidden = false; li.querySelector('[data-acts]').hidden = true; form.querySelector('textarea').focus(); return; }
    if (act === 'cancel') { form.hidden = true; li.querySelector('[data-acts]').hidden = false; return; }
    try {
      let r;
      if (act === 'approve') r = await Api.post(`admin/reviews/${id}/status`, { status: 'approved' });
      else if (act === 'reject') {
        const reason = prompt('سبب الرفض (اختياري — يراه العميل في صفحة المنتج):', '');
        if (reason === null) return;
        r = await Api.post(`admin/reviews/${id}/status`, { status: 'rejected', reason: reason.trim() || null });
      } else if (act === 'delete') {
        if (!confirm('حذف هذا التقييم نهائياً؟ لن يظهر في المتجر، ويستطيع العميل كتابة تقييم جديد.')) return;
        r = await Api.del(`admin/reviews/${id}`);
      } else if (act === 'unreply') {
        if (!confirm('حذف رد المتجر؟')) return;
        r = await Api.post(`admin/reviews/${id}/reply`, { reply: '' });
      } else return;
      b.disabled = true;
      if (r.pending !== undefined) badge(r.pending);
      msg('✓ ' + r.message, 'ok');
      load(true);
    } catch (err) { msg(err.message, 'err'); b.disabled = false; }
  });
  $('rvRows').addEventListener('submit', async e => {
    const f = e.target.closest('[data-rform]'); if (!f) return;
    e.preventDefault();
    const btn = f.querySelector('[type="submit"]'); btn.disabled = true;
    try { const r = await Api.post(`admin/reviews/${f.dataset.rform}/reply`, { reply: f.querySelector('textarea').value }); msg('✓ ' + r.message, 'ok'); load(true); }
    catch (err) { msg(err.message, 'err'); btn.disabled = false; }
  });

  let qt;
  $('rvQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.q = $('rvQ').value.trim(); state.page = 1; load(); }, 300); });
  $('rvStars').addEventListener('change', () => { state.rating = $('rvStars').value; state.page = 1; load(); });
  $('rvTabs').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    $('rvTabs').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    state.status = b.dataset.st; state.page = 1; load();
  });
  $('rvPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.page = Number(b.dataset.page); load(); window.scrollTo(0, 0); } });
  $('rvRefresh').addEventListener('click', () => load());

  document.addEventListener('admin:ready', e => {
    canEdit = ['owner', 'manager'].includes(e.detail.role);
    // عدد التقييمات بانتظار المراجعة في القائمة الجانبية
    Api.get('admin/reviews?status=pending').then(r => badge(r.counts.pending)).catch(() => {});
    if (location.hash.replace('#', '').split('/')[0] === 'reviews') load();
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'reviews') load(loaded); });
})();
