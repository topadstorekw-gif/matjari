// لوحة التحكم: الصفحة الرئيسية — المبيعات والطلبات والعملاء من قاعدة البيانات
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = v => Number(v || 0).toLocaleString('en', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' د.ك';
  const name = code => (typeof COUNTRIES !== 'undefined' && COUNTRIES.find(c => c.code === code)?.name) || code;
  const flag = code => typeof flagSVG === 'function' ? `<span class="flag" title="${esc(name(code))}">${flagSVG(code)}</span>` : '';
  const PILL = { new: 'p-new', processing: 'p-pr', on_hold: 'p-pr', shipped: 'p-sh', completed: 'p-ok', cancelled: 'p-x', refunded: 'p-x' };
  let days = 14, token = 0;

  function delta(el, v) {
    if (v === null || v === undefined) { el.textContent = '—'; el.className = 'd'; return; }
    el.textContent = (v >= 0 ? '▲ ' : '▼ ') + Math.abs(v) + '%';
    el.className = 'd' + (v < 0 ? ' dn' : '');
  }

  function chart(cur, prev) {
    const n = cur.length;
    const W = 640, H = 250, l = 54, r = 12, t = 12, b = 26;
    const top = Math.max(...cur, ...prev, 0);
    const stepV = top <= 10 ? 2.5 : Math.pow(10, Math.floor(Math.log10(top))) / 2;
    const mx = Math.max(10, Math.ceil(top / stepV / 4) * stepV * 4);
    const iw = W - l - r, ih = H - t - b;
    const x = i => W - r - i * iw / (n - 1);   // اليوم على اليمين (RTL)
    const y = v => t + ih - v / mx * ih;
    let s = '';
    for (let g = 0; g <= 4; g++) {
      const gv = mx / 4 * g, gy = y(gv);
      s += `<line x1="${l}" x2="${W - r}" y1="${gy}" y2="${gy}" stroke="var(--grid)"/><text x="${l - 6}" y="${gy + 4}" text-anchor="end">${Math.round(gv).toLocaleString('en')}</text>`;
    }
    const pts = a => a.map((v, i) => `${x(i)},${y(v)}`).join(' ');
    s += `<path d="M${x(0)},${y(0)} L${pts(cur).split(' ').join(' L')} L${x(n - 1)},${y(0)}Z" fill="var(--c1)" opacity=".12" stroke="none"/>`;
    s += `<polyline points="${pts(prev)}" fill="none" stroke="var(--c2)" stroke-width="1.6" stroke-dasharray="4 4" opacity=".8"/>`;
    s += `<polyline points="${pts(cur)}" fill="none" stroke="var(--c1)" stroke-width="2.4"/>`;
    s += `<circle cx="${x(0)}" cy="${y(cur[0])}" r="4.5" fill="var(--c1)" stroke="var(--card)" stroke-width="2"><title>اليوم: ${kwd(cur[0])}</title></circle>`;
    const step = n > 14 ? 5 : n > 7 ? 3 : 1;
    for (let i = 0; i < n; i += step) s += `<text x="${x(i)}" y="${H - 8}" text-anchor="middle">${i === 0 ? 'اليوم' : 'قبل ' + i + ' ي'}</text>`;
    $('chart').innerHTML = s;
  }

  function draw(r) {
    $('k1').textContent = kwd(r.sales); delta($('d1'), r.sales_change);
    if (r.split) $('k1s').textContent = `🛒 المتجر ${kwd(r.split.online)} · 🏪 المحل ${kwd(r.split.pos)}`;
    $('k2').textContent = r.orders; delta($('d2'), r.orders_change);
    $('k3').textContent = kwd(r.avg); delta($('d3'), r.avg_change);
    $('k4').textContent = r.customers; delta($('d4'), r.customers_change);
    chart(r.series, r.previous);
    $('topLbl').textContent = `آخر ${r.days} يوم`;
    $('cty').innerHTML = r.countries.length ? r.countries.map(c =>
      `<div class="bar"><div class="t"><span>${flag(c.code)}${esc(name(c.code))}</span><b>${c.share}%</b></div><div class="tr"><i style="width:${c.share / r.countries[0].share * 100}%"></i></div></div>`
    ).join('') : '<p class="note">لا توجد مبيعات في هذه الفترة بعد.</p>';
    $('t1').innerHTML = '<thead><tr><th>الطلب</th><th>العميل</th><th>الدولة</th><th>الحالة</th><th class="num">الإجمالي</th></tr></thead><tbody>' +
      (r.latest.length ? r.latest.map(o => `<tr class="click" data-order="${o.src === 'pos' ? 'pos:' : ''}${o.id}" tabindex="0">
        <td><span class="id">${o.src === 'pos' ? '🏪 ' : '#'}${esc(o.number)}</span></td><td>${esc(o.customer)}</td><td><span class="cty-cell">${flag(o.country)}</span></td>
        <td><span class="pill ${PILL[o.status] || ''}">${esc(o.status_ar)}</span></td><td class="num">${kwd(o.total)}</td></tr>`).join('')
        : '<tr><td colspan="5" style="text-align:center;color:var(--mut)">لا توجد طلبات أو فواتير بعد.</td></tr>') + '</tbody>';
    $('al').innerHTML = r.low_stock.length ? r.low_stock.map(p =>
      `<div><span>${esc(p.name)}</span><span class="pill ${p.stock === 0 ? 'p-x' : 'p-pr'}">${p.stock === 0 ? 'نفد' : 'متبقي ' + p.stock}</span></div>`
    ).join('') : '<p class="note">المخزون جيد لكل المنتجات ✓</p>';
    $('top').innerHTML = r.top.length ? r.top.map(t =>
      `<div class="bar"><div class="t"><span>${esc(t.name)}</span><b>${t.qty}</b></div><div class="tr"><i style="width:${t.qty / r.top[0].qty * 100}%"></i></div></div>`
    ).join('') : '<p class="note">لا توجد مبيعات في هذه الفترة بعد.</p>';
    document.dispatchEvent(new CustomEvent('orders:newcount', { detail: r.new_orders }));
  }

  async function load() {
    if (window.HomeTiles && HomeTiles.on()) return HomeTiles.load();   // شكل «المربعات» (dashboard-tiles.js)
    const my = ++token;
    try {
      const r = await Api.get('admin/overview?days=' + days);
      if (my !== token) return;
      if (r.layout === 'tiles' && window.HomeTiles) { HomeTiles.set(true); HomeTiles.load(); return; }
      draw(r);
    } catch (e) { /* يبقى آخر عرض */ }
  }
  window.HomeList = load;
  $('range').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    $('range').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    days = +b.dataset.n; load();
  });
  // فتح الطلب من «أحدث الطلبات»
  // فاتورة المحل (pos:ID) تفتح في نقطة البيع، وطلب المتجر في الطلبات
  const open = tr => { const id = tr.dataset.order; location.hash = id.startsWith('pos:') ? 'pos/sale/' + id.slice(4) : 'orders/' + id; };
  $('t1').addEventListener('click', e => { const tr = e.target.closest('[data-order]'); if (tr) open(tr); });
  $('t1').addEventListener('keydown', e => { if (e.key === 'Enter') { const tr = e.target.closest('[data-order]'); if (tr) open(tr); } });
  document.addEventListener('dash:view', e => { if (e.detail === 'home') load(); });
  document.addEventListener('admin:ready', load);
  if (window.AdminMe) load();
})();
