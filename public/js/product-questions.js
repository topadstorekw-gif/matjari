// صفحة المنتج: أسئلة وأجوبة — العميل المسجّل يسأل، والمتجر يجيب من لوحة التحكم ← أسئلة المنتجات
(function () {
  const $ = id => document.getElementById(id);
  const x = window.__PRODUCT__;
  if (!x || !$('questions') || typeof Api === 'undefined') return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const date = d => new Date(d).toLocaleDateString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric' });
  let page = 1, items = [];

  const item = (q, pending) => `<li class="pq-item${pending ? ' pq-pending' : ''}">
    <p class="pq-q">س: ${esc(q.question)}</p>
    ${q.answer ? `<p class="pq-a"><b>ج:</b> ${esc(q.answer)}</p>` : ''}
    <div class="pq-meta">${esc(q.name)} · ${date(q.created_at)}${pending ? ' · بانتظار رد المتجر' : ''}</div></li>`;

  async function load(more) {
    try {
      const r = await Api.get(`products/${x.id}/questions?page=${page}`);
      if (!r.enabled) return;
      $('questions').hidden = false;
      items = more ? items.concat(r.questions) : r.questions;
      $('pqList').innerHTML = (more ? '' : (r.mine || []).map(q => item(q, true)).join('')) + items.map(q => item(q)).join('');
      $('pqEmpty').hidden = items.length > 0 || (r.mine || []).length > 0;
      $('pqMore').hidden = r.page >= r.pages;
      $('pqTitle').textContent = r.total ? `أسئلة عن المنتج (${r.total})` : 'أسئلة عن المنتج';
    } catch (e) { /* القسم يبقى مخفياً */ }
  }
  $('pqMore').addEventListener('click', () => { page++; load(true); });
  $('pqAsk').addEventListener('click', () => {
    if (!window.Customer) { if (typeof openAuth === 'function') openAuth('login'); else location.href = '/account'; return; }
    $('pqForm').hidden = false; $('pqText').focus();
  });
  $('pqForm').addEventListener('submit', async e => {
    e.preventDefault();
    const q = $('pqText').value.trim(), m = $('pqMsg');
    if (q.length < 5) { m.textContent = 'اكتب سؤالك (5 أحرف على الأقل).'; m.className = 'pq-msg bad'; return; }
    const btn = $('pqForm').querySelector('[type=submit]'); btn.disabled = true;
    try {
      const r = await Api.post(`products/${x.id}/questions`, { question: q });
      m.textContent = '✓ ' + r.message; m.className = 'pq-msg ok'; $('pqText').value = '';
      page = 1; load();
    } catch (err) { m.textContent = err.fields?.question ? [].concat(err.fields.question)[0] : err.message; m.className = 'pq-msg bad'; }
    finally { btn.disabled = false; }
  });
  // طلب واحد عند فتح الصفحة (بنفس جلسة الدخول)، ويُعاد فقط إذا تغيّرت حالة الدخول بعدها (دخول/خروج) لأن «أسئلتي» تتبعها
  let logged;
  document.addEventListener('customer:login', () => { logged = true; page = 1; load(); });
  document.addEventListener('customer:ready', e => {
    const now = !!e.detail;
    if (logged !== undefined && now !== logged) { page = 1; load(); }
    logged = now;
  });
  load();
})();
