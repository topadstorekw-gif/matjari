// «المنتج الخارق»: يرسم بلوكات العرض الفخمة تحت معلومات المنتج (ومعاينة المحرر في لوحة التحكم)
// SuperProduct.render(el, {animate, sticky, blocks}, {product, sticky, preview})
(function () {
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const en = () => document.documentElement.lang === 'en';
  const tx = (o, k) => (en() && o && o[k + '_en']) || (o && o[k]) || '';
  const src = u => (u && /^uploads\//.test(u) ? '/' + u : u || '');
  const reduce = () => window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  // أيقونات بلوك «المميزات» (نفس الأسماء في App\Services\SuperProduct::ICONS)
  const ICONS = {
    shield: '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
    truck: '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>',
    check: '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
    battery: '<rect x="2" y="7" width="17" height="10" rx="2"/><path d="M22 11v2M6 10v4M10 10v4M14 10v4"/>',
    bolt: '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
    star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
    gift: '<rect x="3" y="8" width="18" height="5" rx="1"/><path d="M5 13v8h14v-8M12 8v13M12 8S10.5 3 8 3.5 7 8 12 8zm0 0s1.5-5 4-4.5S17 8 12 8z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    refresh: '<path d="M20 11A8 8 0 0 0 6 6.3L4 8M4 4v4h4M4 13a8 8 0 0 0 14 4.7l2-1.7M20 20v-4h-4"/>',
    headset: '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/>',
    cpu: '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9.5" y="9.5" width="5" height="5"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',
    screen: '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
    fan: '<circle cx="12" cy="12" r="2"/><path d="M12 10c0-4 1-7 4-7 2 0 3 2 2 4-1 1.5-3 3-6 3zM14 12c4 0 7 1 7 4 0 2-2 3-4 2-1.5-1-3-3-3-6zM12 14c0 4-1 7-4 7-2 0-3-2-2-4 1-1.5 3-3 6-3zM10 12c-4 0-7-1-7-4 0-2 2-3 4-2 1.5 1 3 3 3 6z"/>',
    wifi: '<path d="M2 9a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r="1"/>',
    bluetooth: '<path d="m7 7 10 10-5 4V3l5 4L7 17"/>',
    camera: '<path d="M3 8h4l2-3h6l2 3h4v12H3z"/><circle cx="12" cy="13.5" r="3.5"/>',
    speaker: '<path d="M4 9h4l5-4v14l-5-4H4z"/><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/>',
    game: '<path d="M6 8h12a4 4 0 0 1 4 4l-1 4a2.5 2.5 0 0 1-4.3 1.2L15 15H9l-1.7 2.2A2.5 2.5 0 0 1 3 16l-1-4a4 4 0 0 1 4-4z"/><path d="M7 11v3M5.5 12.5h3"/><circle cx="16" cy="11.5" r=".8"/><circle cx="18" cy="13.5" r=".8"/>',
    drop: '<path d="M12 3s7 7.5 7 12a7 7 0 0 1-14 0c0-4.5 7-12 7-12z"/>',
    lock: '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
    medal: '<circle cx="12" cy="15" r="6"/><path d="M8.5 10 6 2h4l2 4 2-4h4l-2.5 8M12 12.5l.9 1.8 2 .3-1.5 1.4.4 2-1.8-1-1.8 1 .4-2-1.5-1.4 2-.3z"/>',
    leaf: '<path d="M5 19C5 9 11 4 20 4c0 9-5 15-15 15zM5 19l8-8"/>',
    heart: '<path d="M12 20s-8-4.6-8-10.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 8 2.5C20 15.4 12 20 12 20z"/>',
    box: '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="m3 7.5 9 4.5 9-4.5M12 12v9"/>',
  };
  const icon = n => `<svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[n] || ICONS.check}</svg>`;

  // لون الخلفية → لون نص مقروء تلقائياً
  function light(hex) {
    const m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
    if (!m) return true;
    const n = parseInt(m[1], 16), c = [n >> 16, (n >> 8) & 255, n & 255].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2] > 0.4;
  }

  const img = (u, alt, cls = '') => u ? `<img class="${cls}" src="${esc(src(u))}" alt="${esc(alt || '')}" loading="lazy" decoding="async">` : '';
  const head = (b, cls = '') => {
    const t = tx(b, 'title'), d = tx(b, 'text');
    return t || d ? `<header class="sp-h sp-r ${cls}">${t ? `<h2>${esc(t)}</h2>` : ''}${d ? `<p>${esc(d)}</p>` : ''}</header>` : '';
  };
  const cardHtml = (it, i, cls = '') => {
    const t = tx(it, 'title'), d = tx(it, 'text');
    return `<figure class="sp-card sp-r ${cls}" style="--d:${i}">${it.image ? `<div class="sp-ci">${img(it.image, t)}</div>` : ''}${t || d ? `<figcaption>${t ? `<h3>${esc(t)}</h3>` : ''}${d ? `<p>${esc(d)}</p>` : ''}</figcaption>` : ''}</figure>`;
  };
  const filled = it => it && (it.image || tx(it, 'title') || tx(it, 'text'));
  const ytId = u => (/[?&]v=([A-Za-z0-9_-]{11})/.exec(u || '') || [])[1];

  // ===== كل نوع بلوك =====
  const R = {
    hero(b) {
      const t = tx(b, 'title'), d = tx(b, 'text'), lay = b.image ? (b.layout || 'over') : 'below';
      const cap = t || d ? `<div class="sp-hero-cap sp-r">${t ? `<h2>${esc(t)}</h2>` : ''}${d ? `<p>${esc(d)}</p>` : ''}</div>` : '';
      const pic = b.image ? `<div class="sp-hero-img sp-zoom">${img(b.image, t)}</div>` : '';
      return `<div class="sp-hero ${lay}">${lay === 'above' ? cap + pic : pic + cap}</div>`;
    },
    duo(b) {
      const items = (b.items || []).filter(filled);
      return head(b) + `<div class="sp-duo">${items.map((it, i) => cardHtml(it, i)).join('')}</div>`;
    },
    grid(b) {
      const items = (b.items || []).filter(filled);
      return head(b) + `<div class="sp-grid c${b.cols || 3}">${items.map((it, i) => cardHtml(it, i)).join('')}</div>`;
    },
    split(b, ctx) {
      const side = b.side && b.side !== 'auto' ? b.side : (ctx.split++ % 2 ? 'left' : 'right');
      const t = tx(b, 'title'), d = tx(b, 'text');
      const pts = (b.points || []).filter(Boolean);
      return `<div class="sp-split img-${side}${b.image ? '' : ' no-img'}">
        ${b.image ? `<div class="sp-split-img sp-r sp-zoom">${img(b.image, t)}</div>` : ''}
        <div class="sp-split-tx sp-r" style="--d:1">${t ? `<h2>${esc(t)}</h2>` : ''}${d ? `<p>${esc(d)}</p>` : ''}
          ${pts.length ? `<ul class="sp-points">${pts.map(p => `<li>${icon('check')}<span>${esc(p)}</span></li>`).join('')}</ul>` : ''}</div></div>`;
    },
    icons(b) {
      const items = (b.items || []).filter(it => tx(it, 'title') || tx(it, 'text'));
      return head(b) + `<div class="sp-icons n${Math.min(items.length, 6)}">${items.map((it, i) =>
        `<div class="sp-ic sp-r" style="--d:${i}"><span class="sp-ic-i">${icon(it.icon)}</span>${tx(it, 'title') ? `<h3>${esc(tx(it, 'title'))}</h3>` : ''}${tx(it, 'text') ? `<p>${esc(tx(it, 'text'))}</p>` : ''}</div>`).join('')}</div>`;
    },
    specs(b) {
      const rows = b.rows || [];
      return head(b) + `<dl class="sp-specs sp-r">${rows.map(r => `<div><dt>${esc(r.k)}</dt><dd>${esc(r.v)}</dd></div>`).join('')}</dl>`;
    },
    video(b) {
      const id = ytId(b.url), t = tx(b, 'title');
      const body = id
        ? `<button type="button" class="sp-yt" data-yt="${id}" aria-label="تشغيل الفيديو${t ? ': ' + esc(t) : ''}"><img src="https://i.ytimg.com/vi/${id}/hqdefault.jpg" alt="" loading="lazy"><span class="sp-play"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span></button>`
        : b.url ? `<video src="${esc(src(b.url))}" controls playsinline preload="metadata"></video>` : '';
      return head(b) + (body ? `<div class="sp-video sp-r">${body}</div>` : '');
    },
    stats(b) {
      const items = (b.items || []).filter(it => it.value);
      return head(b) + `<div class="sp-stats n${Math.min(items.length, 4)}">${items.map((it, i) =>
        `<div class="sp-stat sp-r" style="--d:${i}"><b><span class="sp-num" data-v="${esc(it.value)}">${esc(it.value)}</span>${it.unit ? `<small>${esc(it.unit)}</small>` : ''}</b>${tx(it, 'label') ? `<span>${esc(tx(it, 'label'))}</span>` : ''}</div>`).join('')}</div>`;
    },
    compare(b) {
      const bl = b.before_label || (en() ? 'Before' : 'قبل'), al = b.after_label || (en() ? 'After' : 'بعد');
      return head(b) + `<div class="sp-cmp sp-r" style="--p:50%">
        <img src="${esc(src(b.after))}" alt="${esc(al)}" loading="lazy" draggable="false">
        <div class="sp-cmp-b"><img src="${esc(src(b.before))}" alt="${esc(bl)}" loading="lazy" draggable="false"></div>
        <span class="sp-cmp-l b">${esc(bl)}</span><span class="sp-cmp-l a">${esc(al)}</span>
        <span class="sp-cmp-h" aria-hidden="true"><i><svg viewBox="0 0 24 24"><path d="m9 6-6 6 6 6M15 6l6 6-6 6"/></svg></i></span>
        <input type="range" min="0" max="100" value="50" aria-label="${esc(bl)} / ${esc(al)}"></div>`;
    },
    slider(b) {
      const items = (b.items || []).filter(filled);
      return head(b) + `<div class="sp-sl sp-r"><div class="sp-sl-track" tabindex="0">${items.map((it, i) => cardHtml(it, 0, 'sp-sl-c').replace('sp-r ', '')).join('')}</div>
        ${items.length > 1 ? `<button type="button" class="sp-sl-a prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button><button type="button" class="sp-sl-a next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
        <div class="sp-sl-dots">${items.map((_, i) => `<i class="${i ? '' : 'on'}"></i>`).join('')}</div>` : ''}</div>`;
    },
    hotspots(b) {
      const pts = b.points || [];
      return head(b) + `<div class="sp-hs sp-r"><div class="sp-hs-img">${img(b.image, tx(b, 'title'))}
        ${pts.map((p, i) => `<button type="button" class="sp-dot${i ? '' : ' on'}" style="left:${+p.x}%;top:${+p.y}%" data-i="${i}" aria-label="${esc(tx(p, 'title') || i + 1)}"><span>${i + 1}</span></button>`).join('')}</div>
        ${pts.length ? `<div class="sp-hs-cap" aria-live="polite">${pts.map((p, i) => `<div class="sp-hs-t${i ? '' : ' on'}" data-i="${i}"><b><i>${i + 1}</i>${esc(tx(p, 'title'))}</b>${tx(p, 'text') ? `<p>${esc(tx(p, 'text'))}</p>` : ''}</div>`).join('')}</div>` : ''}</div>`;
    },
    faq(b) {
      const items = (b.items || []).filter(it => tx(it, 'q'));
      return head(b) + `<div class="sp-faq">${items.map((it, i) =>
        `<details class="sp-r" style="--d:${Math.min(i, 6)}"><summary>${esc(tx(it, 'q'))}<i aria-hidden="true"></i></summary><p>${esc(tx(it, 'a'))}</p></details>`).join('')}</div>`;
    },
    box(b) {
      const items = (b.items || []).filter(it => it.image || tx(it, 'label'));
      return head(b) + `<ul class="sp-box">${items.map((it, i) =>
        `<li class="sp-r" style="--d:${i}"><span class="sp-box-i">${it.image ? img(it.image, tx(it, 'label')) : icon('box')}</span><b>${esc(tx(it, 'label'))}</b></li>`).join('')}</ul>`;
    },
  };

  // ===== تفاعل كل بلوك بعد الرسم =====
  function wire(root, ctrl) {
    // الفيديو: صورة + زر تشغيل، ويوتيوب يُحمّل فقط عند الضغط
    root.querySelectorAll('.sp-yt').forEach(btn => btn.addEventListener('click', () => {
      const f = document.createElement('iframe');
      f.src = `https://www.youtube-nocookie.com/embed/${btn.dataset.yt}?autoplay=1&rel=0&playsinline=1`;
      f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
      f.allowFullscreen = true;
      f.title = btn.getAttribute('aria-label') || 'video';
      btn.replaceWith(f);
    }, { signal: ctrl.signal }));

    // قبل/بعد
    root.querySelectorAll('.sp-cmp').forEach(c => {
      const r = c.querySelector('input');
      const set = v => { c.style.setProperty('--p', v + '%'); r.value = v; };
      r.addEventListener('input', () => set(r.value), { signal: ctrl.signal });
      // تلميح بسيط للحركة أول ما يظهر
      c._hint = () => { if (reduce() || c._done) return; c._done = 1; c.classList.add('hint'); setTimeout(() => c.classList.remove('hint'), 1600); };
    });

    // السلايدر
    root.querySelectorAll('.sp-sl').forEach(s => {
      const tr = s.querySelector('.sp-sl-track'), dots = [...s.querySelectorAll('.sp-sl-dots i')];
      const cards = [...tr.children];
      const step = dir => {
        const w = cards[0] ? cards[0].getBoundingClientRect().width + 16 : tr.clientWidth;
        const rtl = getComputedStyle(tr).direction === 'rtl';
        tr.scrollBy({ left: (rtl ? -dir : dir) * w, behavior: reduce() ? 'auto' : 'smooth' });
      };
      s.querySelector('.prev')?.addEventListener('click', () => step(-1), { signal: ctrl.signal });
      s.querySelector('.next')?.addEventListener('click', () => step(1), { signal: ctrl.signal });
      if (dots.length && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver(es => es.forEach(e => {
          if (e.isIntersecting) dots.forEach((d, i) => d.classList.toggle('on', cards[i] === e.target));
        }), { root: tr, threshold: 0.6 });
        cards.forEach(c => io.observe(c));
        ctrl.signal.addEventListener('abort', () => io.disconnect());
      }
    });

    // نقاط الصورة
    root.querySelectorAll('.sp-hs').forEach(h => {
      const pick = i => h.querySelectorAll('[data-i]').forEach(el => el.classList.toggle('on', el.dataset.i === String(i)));
      h.querySelectorAll('.sp-dot').forEach(d => {
        d.addEventListener('click', () => pick(d.dataset.i), { signal: ctrl.signal });
        d.addEventListener('mouseenter', () => pick(d.dataset.i), { signal: ctrl.signal });
      });
    });

    // الأسئلة: سؤال واحد مفتوح بالمرة
    root.querySelectorAll('.sp-faq').forEach(f => f.addEventListener('toggle', e => {
      if (e.target.open) f.querySelectorAll('details[open]').forEach(d => { if (d !== e.target) d.open = false; });
    }, { capture: true, signal: ctrl.signal }));
  }

  // العدّاد: من 0 للرقم (يحفظ الفواصل والكسور، والنص بدون رقم يبقى كما هو)
  function countUp(el) {
    const v = el.dataset.v, m = /^([^\d]*)(\d[\d,]*(?:\.\d+)?)(.*)$/.exec(v);
    if (!m || reduce()) return;
    const num = parseFloat(m[2].replace(/,/g, '')), dec = (m[2].split('.')[1] || '').length, comma = m[2].includes(',');
    const fmt = n => m[1] + (comma ? n.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec }) : n.toFixed(dec)) + m[3];
    const t0 = performance.now(), dur = 1600;
    const tick = t => {
      const k = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - k, 3);
      el.textContent = fmt(num * e);
      if (k < 1) requestAnimationFrame(tick); else el.textContent = v;
    };
    el.textContent = fmt(0);
    requestAnimationFrame(tick);
  }

  // الظهور عند التمرير
  function reveal(root, animate, ctrl) {
    const els = [...root.querySelectorAll('.sp-r, .sp-zoom, .sp-num, .sp-cmp')];
    const show = el => {
      el.classList.add('in');
      if (el.classList.contains('sp-num') && animate) countUp(el);
      if (el._hint) setTimeout(el._hint, 500);
    };
    if (!animate || reduce() || !('IntersectionObserver' in window)) { els.forEach(el => el.classList.add('in')); return; }
    root.classList.add('sp-anim');
    const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { show(e.target); io.unobserve(e.target); } }), { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });
    els.forEach(el => io.observe(el));
    ctrl.signal.addEventListener('abort', () => io.disconnect());
  }

  // ===== الشريط العلوي الثابت: الاسم + السعر + روابط الأقسام + زر السلة =====
  function sticky(root, product, ctrl) {
    const bar = document.createElement('div');
    bar.className = 'sp-bar';
    bar.setAttribute('aria-label', 'تنقّل في صفحة المنتج');
    const blocks = [...root.querySelectorAll('.sp-b')];
    const first = t => blocks.find(b => t.includes(b.dataset.type));
    const links = [
      ['نظرة عامة', blocks[0]],
      ['المميزات', first(['icons', 'split', 'duo', 'grid', 'slider', 'hotspots', 'stats', 'compare'])],
      ['المواصفات', first(['specs']) || (document.querySelector('.pd-tabs [data-tab="specs"]:not([hidden])') && document.querySelector('.pd-card'))],
      ['الأسئلة', first(['faq']) || document.getElementById('questions')],
    ].filter(l => l[1]);
    links.forEach(l => { if (!l[1].id) l[1].id = 'sp-' + Math.random().toString(36).slice(2, 8); });
    const add = document.getElementById('pdAdd');
    bar.innerHTML = `<div class="sp-bar-in">
      <div class="sp-bar-p">${product.img ? `<img src="${esc(product.img)}" alt="">` : ''}<div><b>${esc(product.name)}</b><span>${esc(product.price || '')}</span></div></div>
      <nav class="sp-bar-n">${links.map(([t, el]) => `<a href="#${el.id}">${t}</a>`).join('')}</nav>
      ${add ? '<button type="button" class="sp-bar-add"></button>' : ''}</div>`;
    document.body.appendChild(bar);
    const btn = bar.querySelector('.sp-bar-add');
    const label = () => {
      if (!btn) return;
      btn.disabled = add.disabled;
      btn.textContent = add.disabled ? 'غير متوفر' : /✓/.test(add.textContent) ? '✓ تمت الإضافة' : /احجز/.test(add.textContent) ? 'احجز الآن' : 'أضف للسلة';
    };
    btn?.addEventListener('click', () => { add.click(); label(); setTimeout(label, 800); setTimeout(label, 2100); }, { signal: ctrl.signal });
    label();
    // تغيّر خيار المنتج (اللون…): نفس الاسم والسعر والصورة في الشريط
    document.addEventListener('product:option', e => {
      const o = e.detail, im = bar.querySelector('.sp-bar-p img');
      bar.querySelector('.sp-bar-p b').textContent = o.name;
      bar.querySelector('.sp-bar-p span').textContent = o.price;
      if (im && o.img) im.src = o.img;
      label();
    }, { signal: ctrl.signal });
    // زر الشراء يرجع لحالته بعد «تمت الإضافة» متأخراً: الشريط يتبعه
    const mo = new MutationObserver(label);
    mo.observe(add, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
    ctrl.signal.addEventListener('abort', () => mo.disconnect());
    // الروابط: تمرير ناعم بحساب ارتفاع الهيدر والشريط
    bar.querySelectorAll('.sp-bar-n a').forEach(a => a.addEventListener('click', e => {
      const el = document.getElementById(a.getAttribute('href').slice(1));
      if (!el || el.hidden) return;
      e.preventDefault();
      // الصور اللي تتحمّل أثناء النزول تغيّر الطول، فنصحّح المكان بعد ما يوقف التمرير
      const go = (n, smooth) => {
        const off = (document.querySelector('.site-header')?.offsetHeight || 0) + bar.offsetHeight;
        const top = el.getBoundingClientRect().top + scrollY - off + 1;
        if (Math.abs(top - scrollY) < 3) return;
        window.scrollTo({ top, behavior: smooth && !reduce() ? 'smooth' : 'auto' });
        if (n) setTimeout(() => go(n - 1, false), smooth ? 900 : 250);
      };
      go(3, true);
    }, { signal: ctrl.signal }));
    const place = () => bar.style.setProperty('--sp-top', (document.querySelector('.site-header')?.getBoundingClientRect().bottom || 0) + 'px');
    // يظهر لما يختفي صندوق الشراء من الشاشة
    const buy = document.querySelector('.pd-buy-row') || document.getElementById('pd');
    const toggle = () => {
      place();
      const gone = buy ? buy.getBoundingClientRect().bottom < (document.querySelector('.site-header')?.offsetHeight || 0) : true;
      bar.classList.toggle('on', gone);
      document.body.classList.toggle('sp-bar-on', gone);
      label();
      // الرابط النشط
      const y = (document.querySelector('.site-header')?.offsetHeight || 0) + bar.offsetHeight + 40;
      let act = null;
      links.forEach(([, el], i) => { if (!el.hidden && el.getBoundingClientRect().top <= y) act = i; });
      bar.querySelectorAll('.sp-bar-n a').forEach((a, i) => a.classList.toggle('on', i === act));
      links.forEach(([, el], i) => { bar.querySelectorAll('.sp-bar-n a')[i].hidden = !!el.hidden; });
    };
    let raf = 0;
    const onScroll = () => { if (!raf) raf = requestAnimationFrame(() => { raf = 0; toggle(); }); };
    addEventListener('scroll', onScroll, { passive: true, signal: ctrl.signal });
    addEventListener('resize', onScroll, { signal: ctrl.signal });
    toggle();
    ctrl.signal.addEventListener('abort', () => { bar.remove(); document.body.classList.remove('sp-bar-on'); });
  }

  let current = null;
  function render(el, data, opts = {}) {
    current?.abort();
    current = new AbortController();
    const blocks = (data && data.blocks || []).filter(b => b && !b.hidden && R[b.type]);
    el.hidden = !blocks.length;
    if (!blocks.length) { el.innerHTML = ''; return; }
    const ctx = { split: 0 };
    el.innerHTML = blocks.map(b => {
      let style = '';
      if (b.theme === 'brand') {
        const c = b.color || '#ff9900';
        style = ` style="--sp-bg:${c};--sp-fg:${light(c) ? '#0f1111' : '#fff'};--sp-mu:${light(c) ? 'rgba(15,17,17,.72)' : 'rgba(255,255,255,.8)'}"`;
      }
      const note = tx(b, 'note') ? `<p class="sp-note sp-r">${esc(tx(b, 'note'))}</p>` : '';
      return `<section class="sp-b sp-k-${b.type} sp-t-${b.theme || 'light'}" data-type="${b.type}"${b.id ? ` id="sp-${esc(b.id)}"` : ''}${style}><div class="sp-in">${R[b.type](b, ctx)}${note}</div></section>`;
    }).join('');
    wire(el, current);
    reveal(el, opts.still ? false : opts.preview ? data.animate !== false : !!data.animate, current);   // still: المعاينة بعد أول رسم بدون إعادة الحركة
    if (opts.sticky && data.sticky && opts.product) sticky(el, opts.product, current);
  }

  window.SuperProduct = { render, ICONS: Object.keys(ICONS), icon };
})();
