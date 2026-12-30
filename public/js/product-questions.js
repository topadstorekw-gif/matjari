// صفحة المنتج: أسئلة وأجوبة — العميل المسجّل يسأل، والمتجر يجيب من لوحة التحكم ← أسئلة المنتجات
(function () {
  const $ = id => document.getElementById(id);
  const x = window.__PRODUCT__;
  if (!x || !$('questions') || typeof Api === 'undefined') return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // «قبل يومين» لآخر شهر، وبعده التاريخ
  const date = d => {
    const n = Math.floor((Date.now() - new Date(d)) / 864e5);
    if (n < 1) return 'اليوم';
    if (n < 30) return new Intl.RelativeTimeFormat('ar-KW-u-nu-latn', { numeric: 'auto' }).format(n < 7 ? -n : -Math.floor(n / 7), n < 7 ? 'day' : 'week');
    return new Date(d).toLocaleDateString('ar-KW-u-nu-latn', { year: 'numeric', month: 'short', day: 'numeric' });
  };
  const store = x.questions || {};   // {count, name, logo} من الخادم (StoreProductController::page)
  let page = 1, pages = 1, items = [], open = false;   // أول 3 أسئلة، والباقي بزر «عرض كل الأسئلة»

  // محادثة: سؤال العميل يميناً ورد المتجر يساراً بشعاره
  const tick = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 1.500 2.800 2.200 3.500-.2 1 3.400 3 1.900-1.200 3.300 1.200 3.300-3 1.900-1 3.400-3.500-.2L12 22.700l-2.800-2.200-3.500.2-1-3.400-3-1.900 1.200-3.300-1.200-3.300 3-1.900 1-3.400 3.500.2z"/><path d="m8 12.200 2.800 2.700 5.200-5.400"/></svg>';
  const logo = store.logo ? `<img class="pq-logo" src="${esc(store.logo)}" alt="" width="36" height="36" loading="lazy" decoding="async">` : '';
  const item = (q, pending) => `<li class="pq-item">
    <div class="pq-me"><span class="pq-ava" aria-hidden="true">${esc((q.name || '؟').trim().charAt(0))}</span><div><p class="pq-q">${esc(q.question)}</p><small>${esc(q.name)} · ${date(q.created_at)}${pending ? ' · بانتظار رد المتجر' : ''}</small></div></div>
    ${q.answer ? `<div class="pq-re">${logo}<div><b>${esc(store.name || 'رد المتجر')}${tick}</b><p>${esc(q.answer)}</p></div></div>` : ''}</li>`;

  function head(n, mine) {
    $('pqHead').textContent = n === 0 ? (mine ? 'وصلنا سؤالك' : 'لا توجد أسئلة بعد') : n === 1 ? 'سؤال واحد' : n === 2 ? 'سؤالان' : `${n.toLocaleString('en')} ${n % 100 >= 3 && n % 100 <= 10 ? 'أسئلة' : 'سؤالاً'}`;
    $('pqSub').textContent = n === 0 ? (mine ? 'يظهر هنا مع رد المتجر' : 'كن أول من يسأل!') : n === 1 ? 'أجاب عليه المتجر' : 'أجاب عليها المتجر';
  }
  let total = 0;
  function drawMore() {
    const b = $('pqMore');
    $('pqList').classList.toggle('pq-short', !open);
    b.hidden = open ? page >= pages : $('pqList').children.length <= 3;
    b.textContent = open ? 'عرض المزيد من الأسئلة' : `عرض كل الأسئلة (${Math.max(total, $('pqList').children.length).toLocaleString('en')})`;
  }

  async function load(more) {
    try {
      const r = await Api.get(`products/${x.id}/questions?page=${page}`);
      if (!r.enabled) { $('questions').hidden = true; return; }
      const mine = r.mine || [];
      items = more ? items.concat(r.questions) : r.questions;
      pages = r.pages; total = r.total;
      $('pqList').innerHTML = mine.map(q => item(q, true)).join('') + items.map(q => item(q)).join('');
      head(total, mine.length);
      drawMore();
      $('questions').hidden = false;
    } catch (e) { /* يبقى سطر «اسأل سؤالاً» كما هو */ }
  }
  $('pqMore').addEventListener('click', () => {
    if (!open) { open = true; drawMore(); return; }
    page++; load(true);
  });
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
  // الصف يظهر مباشرة بعدد الأسئلة من الخادم، فلا يقفز الإطار بعد وصول القائمة
  if (x.questions) { head(store.count || 0); $('questions').hidden = false; }
  load();
})();
