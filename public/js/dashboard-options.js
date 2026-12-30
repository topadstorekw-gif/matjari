// محرر «خيارات المنتج» في لوحة التحكم (App\Services\ProductOptions): اللون، الرام، السعة… لكل خيار سعره وكميته، ولكل لون صوره
// OptionsEditor.set(product) عند فتح المحرر، و get() عند الحفظ (undefined = الخادم بدون الخيارات بعد، null = منتج عادي)
window.OptionsEditor = (function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const MAX_GROUPS = 3, MAX_VALUES = 20, MAX_COMBOS = 100;
  const HEX = { 'أسود': '#22252a', 'ابيض': '#f4f4f4', 'أبيض': '#f4f4f4', 'اسود': '#22252a', 'رمادي': '#8b9096', 'فضي': '#c9ccd1', 'ذهبي': '#d4af5a', 'أحمر': '#d3302f', 'احمر': '#d3302f',
    'أزرق': '#2f6fd6', 'ازرق': '#2f6fd6', 'كحلي': '#1d2f55', 'سماوي': '#7ec4ea', 'أخضر': '#2c9c63', 'اخضر': '#2c9c63', 'أصفر': '#f7ca2e', 'اصفر': '#f7ca2e', 'برتقالي': '#f58220',
    'وردي': '#ef8fb4', 'بنفسجي': '#7c4bc9', 'بني': '#7a5238', 'بيج': '#e2d3b8', 'تيتانيوم': '#9d978d', 'شفاف': '#e8edf1' };
  const NEW = ['#22252a', '#f58220', '#f7ca2e', '#2f6fd6', '#2c9c63', '#d3302f'];
  const QUICK = ['اللون', 'الرام', 'السعة', 'المقاس'];
  let on = false, ready = false, groups = [], rows = {}, prod = null, seq = 0, cb = {};
  const isExt = () => !!cb.external?.();
  const cost = () => !isExt() && !!cb.seesCost?.();
  const uid = () => 'v' + (++seq);
  const val = id => groups.flatMap(g => g.vals).find(v => v.id === id);

  function combos() {
    const gs = groups.filter(g => g.vals.length);
    return gs.length ? gs.reduce((out, g) => out.flatMap(c => g.vals.map(v => [...c, v])), [[]]).map(c => ({ key: c.map(v => v.id).join('-'), vals: c, name: c.map(v => v.t || '…').join(' / ') })) : [];
  }
  // تغيّرت المجموعات: كل خيار قديم ينتقل برقمه وكميته لأول خيار جديد يطابقه، والباقي بكمية صفر
  function remap() {
    const old = rows, list = combos(), used = new Set(), next = {};
    list.forEach(c => { if (old[c.key]) { next[c.key] = old[c.key]; used.add(c.key); } });
    list.forEach(c => {
      if (next[c.key]) return;
      const a = c.key.split('-');
      const k = Object.keys(old).find(o => { if (used.has(o)) return false; const b = o.split('-'); return b.length !== a.length && (b.every(x => a.includes(x)) || a.every(x => b.includes(x))); });
      if (k) { used.add(k); next[c.key] = old[k]; } else next[c.key] = { qty: isExt() ? 1 : 0 };
    });
    // أول تشغيل: كمية المنتج الحالية تنتقل لأول خيار
    if (!Object.keys(old).length && list.length && prod && !prod.option_set && !isExt()) next[list[0].key] = { qty: prod.stock_qty, seen: prod.stock_qty };
    rows = next;
  }
  const total = () => combos().reduce((n, c) => n + (Number(rows[c.key]?.qty) || 0), 0);
  const active = () => ready && on && combos().length > 0;

  function set(p) {
    prod = p;
    ready = p ? 'option_set' in p : !!cb.enabled?.();
    $('poxCard').hidden = !ready;
    const s = p?.option_set;
    on = !!s;
    groups = s ? s.groups.map(g => ({ ...g, vals: g.vals.map(v => ({ ...v })) })) : [];
    rows = {};
    (s?.rows || []).forEach(r => { rows[r.key] = { id: r.id, qty: r.qty, seen: r.qty, price: r.price, cost: r.cost }; });
    seq = Math.max(0, ...groups.flatMap(g => g.vals).map(v => Number(v.id.slice(1)) || 0));
    $('poxErr').textContent = '';
    draw();
  }
  // خيارات أُضيفت سابقاً من نقطة البيع (المقاسات والألوان): تُملأ هنا بكمياتها
  function fromGrid() {
    const g = prod?.option_grid || [];
    if (!g.length) return;
    const names = f => { const l = [...new Set(g.map(r => r[f] || ''))]; return l.length > 1 || l[0] ? l : []; };
    const make = (name, type, list) => ({ name, type, vals: list.map((t, i) => ({ id: uid(), t: t || 'أساسي', src: t, ...(type === 'c' ? { c: HEX[t] || NEW[i % 6] } : {}) })) });
    const sizes = names('size'), colors = names('color'), gc = colors.length ? make('اللون', 'c', colors) : null, gs = sizes.length ? make('المقاس', 't', sizes) : null;
    groups = [gc, gs].filter(Boolean);
    if (!groups.length) return;
    rows = {};
    const sell = prod.sale_price ?? prod.price;
    g.forEach(r => {
      const k = [gc?.vals.find(v => v.src === (r.color || '')), gs?.vals.find(v => v.src === (r.size || ''))].filter(Boolean).map(v => v.id).join('-');
      if (!rows[k]) rows[k] = { id: r.id, qty: r.qty, seen: r.qty, price: Math.abs(r.price - sell) < 0.0005 ? null : r.price, ...(r.cost != null && Math.abs(r.cost - Number(prod.cost ?? NaN)) >= 0.0005 || r.cost != null && prod.cost == null ? { cost: r.cost } : {}) };
    });
    combos().forEach(c => { rows[c.key] = rows[c.key] || { qty: isExt() ? 1 : 0 }; });
  }
  function get() {
    if (!ready) return undefined;
    if (!active()) return null;
    return {
      groups: groups.filter(g => g.vals.length).map(g => ({ name: g.name.trim(), type: g.type, vals: g.vals.map(v => ({ id: v.id, t: v.t.trim(), ...(g.type === 'c' ? { c: v.c } : {}) })) })),
      rows: combos().map(c => {
        const r = rows[c.key] || {};
        return { id: r.id ?? null, key: c.key, price: r.price === '' || r.price == null ? null : Number(r.price), qty: Number(r.qty) || 0, ...(r.seen != null ? { seen: r.seen } : {}),
          ...(cost() ? { cost: r.cost === '' || r.cost == null ? null : Number(r.cost) } : {}) };
      })
    };
  }
  /** تنبيه قبل الحفظ، أو '' */
  function check() {
    if (!ready || !on) return '';
    if (!combos().length) return 'أضف قيمة واحدة على الأقل (مثل: أسود) أو أطفئ «المنتج له خيارات».';
    for (const g of groups) {
      const t = g.vals.map(v => v.t.trim());
      if (t.includes('')) return `اكتب اسم كل قيمة في «${g.name || 'الخيار'}» أو احذفها.`;
      const d = t.find((x, i) => t.indexOf(x) !== i);
      if (d) return `«${d}» مكررة في «${g.name}».`;
    }
    return '';
  }

  // ===== الرسم =====
  const count = id => cb.images().filter(i => i.v === id).length;
  const thumb = c => { const im = c.vals.map(v => cb.images().find(i => i.v === v.id)).find(Boolean), col = c.vals.find(v => v.c); return im ? `<img src="${esc(im.thumb || im.url)}" alt="">` : `<i${col ? ` style="background:${esc(col.c)}"` : ''}></i>`; };
  function drawRows() {
    const box = $('poxRows');
    if (!box) return;
    const list = combos(), ext = isExt(), sell = cb.price?.(), withCost = cost(), base = cb.cost?.();
    $('poxN').textContent = list.length;
    $('poxSum').textContent = ext ? '' : `مجموع الكمية: ${total()}`;
    box.innerHTML = list.map(c => {
      const r = rows[c.key] || (rows[c.key] = { qty: 0 });
      const f = (k, label, ph, step) => `<div class="pox-f"><label>${label}</label><input class="fi ltr" type="number" min="0" step="${step}" inputmode="${step === '1' ? 'numeric' : 'decimal'}" data-f="${k}" aria-label="${label} ${esc(c.name)}" value="${r[k] ?? ''}" placeholder="${ph}"></div>`;
      return `<div class="pox-r${withCost ? ' pox-c4' : ''}" data-k="${c.key}">${thumb(c)}<b>${esc(c.name)}</b>${f('price', 'السعر', sell != null ? Number(sell).toFixed(3) : '', '0.001')}${withCost ? f('cost', 'التكلفة', base != null && base !== '' ? Number(base).toFixed(3) : '', '0.001') : ''}${
        ext ? `<div class="pox-f pox-av"><button type="button" class="tg${r.qty ? ' on' : ''}" role="switch" aria-checked="${!!r.qty}" data-av aria-label="${esc(c.name)} متوفر"></button><small>${r.qty ? 'متوفر' : 'غير متوفر'}</small></div>` : f('qty', 'الكمية', '0', '1')}</div>`;
    }).join('');
  }
  function draw() {
    const t = $('poxOn');
    t.classList.toggle('on', on); t.setAttribute('aria-checked', on);
    $('poxBody').hidden = !on;
    $('poxBody').innerHTML = !on ? '' : groups.map((g, i) => `<div class="pox-g" data-i="${i}">
        <div class="pox-h"><input class="fi" data-n value="${esc(g.name)}" maxlength="30" aria-label="اسم الخيار"><div class="pox-sg" role="group" aria-label="نوع الخيار"><button type="button" data-ty="c" aria-pressed="${g.type === 'c'}">ألوان</button><button type="button" data-ty="t" aria-pressed="${g.type !== 'c'}">نص</button></div><button type="button" class="pox-x" data-dg aria-label="حذف ${esc(g.name)}">×</button></div>
        <div class="pox-vs">${g.vals.map(v => `<div class="pox-v" data-oid="${v.id}">${g.type === 'c' ? `<input type="color" value="${esc(v.c || '#888888')}" aria-label="درجة لون ${esc(v.t)}">` : ''}<input type="text" value="${esc(v.t)}" maxlength="40" aria-label="القيمة"><button type="button" class="pox-pb" data-ph>الصور (${count(v.id)})</button><button type="button" class="pox-x" data-dv aria-label="حذف ${esc(v.t)}">×</button></div>`).join('')}<button type="button" class="pox-ab" data-add>+ ${g.type === 'c' ? 'لون' : 'قيمة'}</button></div>
      </div>`).join('')
      + (groups.length < MAX_GROUPS ? `<div class="pox-vs">${QUICK.filter(n => !groups.some(g => g.name === n)).map(n => `<button type="button" class="pox-ab" data-q="${n}">+ ${n}</button>`).join('')}</div>` : '')
      + (combos().length ? `<div class="pox-t"><h4>${isExt() ? 'السعر والتوفر' : 'السعر والكمية'} لكل خيار (<span id="poxN"></span>)</h4><small id="poxSum"></small></div><p class="hint">اترك السعر فارغاً إذا نفس سعر المنتج.${isExt() ? '' : ' الكمية 0 = نفد.'}</p><div class="pox-rows" id="poxRows"></div>` : '')
      + ((prod?.option_left || []).length ? `<p class="hint pox-left">كميات رجعت لخيارات محذوفة وما تنباع: ${prod.option_left.map(l => `${esc(l.name)} (${l.qty})`).join('، ')}. لبيعها أضف الخيار بنفس الاسم.</p>` : '');
    drawRows();
    cb.onToggle?.(active());
  }
  const change = () => { remap(); draw(); cb.dirty?.(); };
  // حذف خيار عنده كمية محفوظة: كميته تطلع من المخزون
  async function sure(id, what) {
    const n = isExt() ? 0 : Object.entries(rows).filter(([k, r]) => r.seen && k.split('-').some(x => id.includes(x))).reduce((s, [, r]) => s + r.seen, 0);
    return !n || cb.confirm(`حذف ${what}؟`, `عنده ${n} قطعة في المخزون. بعد الحفظ تطلع هذه الكمية من المخزون ورأس المال. طلباته القديمة تبقى كما هي.`, 'حذف');
  }

  function init(opts) {
    cb = opts;
    $('poxOn').addEventListener('click', async () => {
      if (!cb.canEdit()) return;
      if (on && prod?.option_set && !await cb.confirm('إيقاف خيارات المنتج؟', 'يرجع منتجاً عادياً بكمية واحدة تكتبها في «الكمية المتوفرة»، وتُحذف أسعار وكميات الخيارات بعد الحفظ.', 'إيقاف')) return;
      on = !on;
      if (on && !groups.length) fromGrid();
      draw(); cb.dirty();
    });
    const body = $('poxBody');
    body.addEventListener('input', e => {
      const t = e.target, r = t.closest('.pox-r'), v = t.closest('.pox-v'), g = t.closest('.pox-g');
      if (r) { rows[r.dataset.k][t.dataset.f] = t.value; if (t.dataset.f === 'qty') $('poxSum').textContent = `مجموع الكمية: ${total()}`; }
      else if (v) { const x = val(v.dataset.oid); if (t.type === 'color') { x.c = t.value; x.own = true; } else { x.t = t.value; if (x.c && !x.own && HEX[t.value.trim()]) { x.c = HEX[t.value.trim()]; v.querySelector('[type=color]').value = x.c; } } drawRows(); }
      else if (g) groups[g.dataset.i].name = t.value;
      $('poxErr').textContent = '';
      cb.dirty();
    });
    body.addEventListener('click', async e => {
      const b = e.target.closest('button');
      if (!b || !cb.canEdit()) return;
      const gi = b.closest('.pox-g')?.dataset.i, g = groups[gi], vid = b.closest('.pox-v')?.dataset.oid;
      let focus = null;
      $('poxErr').textContent = '';
      const room = n => { if (combos().length && n > MAX_COMBOS) { $('poxErr').textContent = `عدد الخيارات كبير (الحد ${MAX_COMBOS} لكل منتج).`; return false; } return true; };
      if ('av' in b.dataset) { const r = rows[b.closest('.pox-r').dataset.k]; r.qty = r.qty ? 0 : 1; drawRows(); cb.dirty(); return; }
      if ('ph' in b.dataset) return photos(vid);
      if (b.dataset.ty) { g.type = b.dataset.ty; g.vals.forEach((v, j) => { if (g.type === 'c') v.c = v.c || HEX[v.t.trim()] || NEW[j % 6]; }); }
      else if ('dg' in b.dataset) { if (g.vals.length > 1 && !await sure(g.vals.slice(1).map(v => v.id), `«${g.name}»`)) return; g.vals.forEach(v => untag(v.id)); groups.splice(gi, 1); }
      else if ('dv' in b.dataset) {
        const last = g.vals.length === 1 && groups.filter(x => x.vals.length).length > 1;
        if (!last && !await sure([vid], `«${val(vid).t}»`)) return;
        untag(vid); g.vals = g.vals.filter(v => v.id !== vid);
      } else if ('add' in b.dataset) {
        if (g.vals.length >= MAX_VALUES) { $('poxErr').textContent = `الحد الأقصى ${MAX_VALUES} قيمة لكل خيار.`; return; }
        if (!room(combos().length / Math.max(1, g.vals.length) * (g.vals.length + 1))) return;
        g.vals.push({ id: focus = uid(), t: '', ...(g.type === 'c' ? { c: NEW[g.vals.length % 6] } : {}) });
      } else if (b.dataset.q) {
        const c = b.dataset.q === 'اللون';
        groups.push({ name: b.dataset.q, type: c ? 'c' : 't', vals: [{ id: focus = uid(), t: '', ...(c ? { c: NEW[0] } : {}) }] });
      } else return;
      change();
      if (focus) body.querySelector(`[data-oid="${focus}"] input[type=text]`)?.focus();
    });
  }
  const untag = id => { cb.images().forEach(i => { if (i.v === id) i.v = null; }); cb.redrawImages(); };

  // ===== صور القيمة: من صور المنتج أو من مكتبة الوسائط =====
  function photos(id) {
    let dlg = $('poxDlg');
    if (!dlg) { dlg = document.createElement('dialog'); dlg.id = 'poxDlg'; dlg.className = 'dlg dlg-sm pox-dlg'; document.body.appendChild(dlg); }
    const v = val(id);
    const show = () => {
      const l = cb.images();
      dlg.innerHTML = `<div class="dlg-head"><h3>صور «${esc(v.t || 'الخيار')}»</h3><button type="button" class="cbtn dlg-x" data-x aria-label="إغلاق">×</button></div>
        <div class="dlg-body"><p class="hint">اضغط الصور التي تظهر عند اختيار «${esc(v.t || 'الخيار')}». الصورة غير المحددة لأي خيار تظهر مع كل الخيارات.</p>
        <div class="pox-ph">${l.map((im, i) => { const o = im.v && im.v !== id && val(im.v); return `<button type="button" data-im="${i}" aria-pressed="${im.v === id}" aria-label="الصورة ${i + 1}"><img src="${esc(im.thumb || im.url)}" alt="">${o ? `<small>${esc(o.t)}</small>` : ''}</button>`; }).join('')}</div>
        <button type="button" class="btn o" data-lib>+ إضافة صور من المكتبة</button></div>
        <div class="dlg-foot"><button type="button" class="btn" data-x>تم</button></div>`;
    };
    dlg.onclick = async e => {
      if (e.target.closest('[data-x]')) return dlg.close();
      const b = e.target.closest('[data-im]');
      if (b) { const im = cb.images()[b.dataset.im]; im.v = im.v === id ? null : id; show(); dlg.querySelector(`[data-im="${b.dataset.im}"]`).focus(); cb.dirty(); return; }
      if (e.target.closest('[data-lib]')) { dlg.close(); await cb.addImages(id); show(); dlg.showModal(); }
    };
    dlg.onclose = () => { cb.redrawImages(); draw(); };
    show();
    dlg.showModal();
  }

  return {
    init, set, get, check, active, total, redraw: draw,
    prices: () => { if (on) drawRows(); },
    label: id => (on && val(id)?.t) || '',
    /** المخزون تغيّر بعد فتح المحرر: الكمية الحالية في الخانة */
    stockChanged(key, n) { if (rows[key]) { rows[key].qty = rows[key].seen = n; drawRows(); } },
    /** تحويل لخارجي أو رجوعه: التوفر بدل الكمية */
    external() { if (!on) return; const e = isExt(); Object.values(rows).forEach(r => { if (e) { r.back = r.qty; r.qty = 1; } else r.qty = r.back ?? 0; }); draw(); },
    allOn() { if (on && Object.values(rows).every(r => !r.qty)) { Object.values(rows).forEach(r => { r.qty = 1; }); drawRows(); } },
    error(t) { $('poxErr').textContent = t; return $('poxErr'); }
  };
})();
