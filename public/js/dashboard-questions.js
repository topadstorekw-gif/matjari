// لوحة التحكم ← أسئلة المنتجات: الرد على أسئلة العملاء (الرد ينشر السؤال) / إخفاء / حذف
(function () {
  const $ = id => document.getElementById(id);
  if (!$('pqRows')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dt = d => d ? new Date(d).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  const ST = { pending: ['p-pr', 'بانتظار الرد'], published: ['p-ok', 'منشور'], hidden: ['p-x', 'مخفي'] };
  const state = { status: 'pending', q: '', page: 1 };
  let loaded = false, token = 0;

  const msg = (t, type) => { $('pqMsg').textContent = t || ''; $('pqMsg').className = 'save-msg ' + (type || ''); };
  const badge = n => { $('pqPending').hidden = !n; $('pqPending').textContent = n; };

  function row(q) {
    const st = ST[q.status] || ['', q.status];
    return `<li class="rvd-row" data-id="${q.id}">
      <div class="rvd-main">
        <div class="rvd-top"><span class="pill ${st[0]}">${st[1]}</span><small class="rvd-date">${dt(q.created_at)}</small></div>
        <a class="rvd-prod" href="/p/${encodeURIComponent(q.slug)}#questions" target="_blank" rel="noopener">${esc(q.product)}</a>
        <p class="rvd-body"><b>س:</b> ${esc(q.question)}</p>
        <p class="rvd-who"><span>يظهر باسم: <b>${esc(q.name)}</b></span>${q.customer ? `<span>العميل: ${esc(q.customer)} · <bdi dir="ltr">${esc(q.customer_email)}</bdi></span>` : ''}</p>
        ${q.answer ? `<div class="rvd-reply"><b>جواب المتجر</b> <small>${dt(q.answered_at)}</small><p>${esc(q.answer)}</p></div>` : ''}
        <form class="rvd-rform" data-aform="${q.id}"${q.answer ? ' hidden' : ''}>
          <textarea class="fi" rows="2" maxlength="2000" placeholder="اكتب الجواب — يُنشر السؤال مع الجواب في صفحة المنتج ويصل العميل إشعار">${esc(q.answer || '')}</textarea>
          <div class="rvd-acts"><button type="submit" class="btn">${q.answer ? 'حفظ الجواب' : 'رد ونشر'}</button></div>
        </form>
        <div class="rvd-acts">
          ${q.answer ? '<button type="button" class="btn o" data-act="edit">تعديل الجواب</button>' : ''}
          ${q.status === 'hidden' ? (q.answer ? '<button type="button" class="btn o" data-act="publish">إظهار</button>' : '') : '<button type="button" class="btn o" data-act="hide">إخفاء</button>'}
          <button type="button" class="btn o danger-o" data-act="delete">حذف</button>
        </div>
      </div>
    </li>`;
  }

  async function load(quiet) {
    const my = ++token;
    const qs = new URLSearchParams({ status: state.status, page: state.page });
    if (state.q) qs.set('q', state.q);
    try {
      const r = await Api.get('admin/questions?' + qs);
      if (my !== token) return;
      loaded = true;
      $('pqOff').hidden = r.enabled;
      $('pqTabs').querySelectorAll('button').forEach(b => { b.querySelector('b').textContent = r.counts[b.dataset.st] ?? ''; });
      badge(r.counts.pending);
      $('pqRows').innerHTML = r.questions.map(row).join('');
      $('pqEmpty').hidden = r.questions.length > 0;
      $('pqEmpty').innerHTML = state.status === 'pending' ? '<b>لا توجد أسئلة بانتظار الرد</b><p>عندما يسأل عميل عن منتج سيظهر سؤاله هنا.</p>' : '<b>لا توجد أسئلة هنا</b>';
      $('pqPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
      if (!quiet) msg('');
    } catch (e) { if (!quiet) msg(e.message, 'err'); }
  }

  $('pqRows').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const li = b.closest('[data-id]'), id = li.dataset.id;
    if (b.dataset.act === 'edit') { li.querySelector('[data-aform]').hidden = false; li.querySelector('textarea').focus(); return; }
    try {
      let r;
      if (b.dataset.act === 'hide') r = await Api.put(`admin/questions/${id}`, { status: 'hidden' });
      else if (b.dataset.act === 'publish') r = await Api.put(`admin/questions/${id}`, { status: 'published' });
      else if (b.dataset.act === 'delete') { if (!confirm('حذف هذا السؤال نهائياً؟')) return; r = await Api.del(`admin/questions/${id}`); }
      msg('✓ ' + r.message, 'ok'); load(true);
    } catch (err) { msg(err.message, 'err'); }
  });
  $('pqRows').addEventListener('submit', async e => {
    const f = e.target.closest('[data-aform]'); if (!f) return;
    e.preventDefault();
    const answer = f.querySelector('textarea').value.trim();
    if (!answer) { msg('اكتب الجواب أولاً.', 'err'); return; }
    const btn = f.querySelector('[type="submit"]'); btn.disabled = true;
    try { const r = await Api.put(`admin/questions/${f.dataset.aform}`, { answer }); msg('✓ ' + r.message, 'ok'); load(true); }
    catch (err) { msg(err.message, 'err'); btn.disabled = false; }
  });
  let qt;
  $('pqQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.q = $('pqQ').value.trim(); state.page = 1; load(); }, 300); });
  $('pqTabs').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    $('pqTabs').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    state.status = b.dataset.st; state.page = 1; load();
  });
  $('pqPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.page = Number(b.dataset.page); load(); window.scrollTo(0, 0); } });
  $('pqRefresh').addEventListener('click', () => load());

  document.addEventListener('admin:ready', () => {
    Api.get('admin/questions?status=pending').then(r => badge(r.counts.pending)).catch(() => {});
    if (location.hash.replace('#', '').split('/')[0] === 'questions') load();
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'questions') load(loaded); });
})();
