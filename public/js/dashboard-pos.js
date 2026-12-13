// نقطة البيع والمخزون داخل لوحة التحكم — ملف صغير يُحمَّل دائماً:
// يفتح/يغلق مجموعة «نقطة البيع والمخزون» في القائمة، ويوجّه روابط #pos/<الصفحة>/<id>،
// ويحمّل ملفات نقطة البيع (css/pos.css + js/pos/*.js) عند أول فتح فقط حتى لا تثقل اللوحة.
(function () {
  'use strict';
  const $ = id => document.getElementById(id);
  const sec = $('pos'), grp = $('posGrp'), sub = $('posSub');
  if (!sec) return;
  const FILES = ['barcode', 'scanner', 'core', 'money', 'reports', 'sell', 'sales', 'stock', 'used', 'extras'];
  // نفس رقم الإصدار الذي يضيفه build.sh لهذا الملف (?v=…) حتى يحمّل المتصفح النسخة الجديدة بعد كل تحديث
  const ver = document.currentScript && document.currentScript.src.split('?')[1];
  const V = ver ? '?' + ver : '';

  // ===== مجموعة القائمة =====
  const openGroup = on => { sub.hidden = !on; grp.setAttribute('aria-expanded', on ? 'true' : 'false'); grp.classList.toggle('open', on); };
  try { openGroup(localStorage.getItem('pos-grp') === '1'); } catch (e) {}
  grp.addEventListener('click', () => { const on = sub.hidden; openGroup(on); try { localStorage.setItem('pos-grp', on ? '1' : '0'); } catch (e) {} });
  sub.addEventListener('click', e => {
    const b = e.target.closest('[data-pos]');
    if (!b) return;
    const path = 'pos/' + b.dataset.pos;
    if (location.hash.slice(1) === path) show(); else location.hash = path;
  });

  // ===== التحميل عند الحاجة =====
  let loading = null, cssOn = false;
  const loaded = {};
  function addCss() {
    if (cssOn) return; cssOn = true;
    const css = document.createElement('link');
    css.rel = 'stylesheet'; css.href = 'css/pos.css' + V;
    document.head.appendChild(css);
  }
  // قارئ الباركود وحده (للتحرير السريع في صفحة المنتجات) بدون تحميل نقطة البيع كاملة
  let scanLoading = null;
  window.PosLoadScanner = function () {
    if (window.PosScanner || loaded.scanner) return Promise.resolve(window.PosScanner);
    addCss();
    scanLoading = scanLoading || new Promise((ok, fail) => {
      const s = document.createElement('script');
      s.src = 'js/pos/scanner.js' + V;
      s.onload = () => { loaded.scanner = true; ok(window.PosScanner); };
      s.onerror = () => { scanLoading = null; fail(new Error('تعذّر تحميل قارئ الباركود.')); };
      document.body.appendChild(s);
    });
    return scanLoading;
  };
  function load() {
    if (loading) return loading;
    loading = (scanLoading || Promise.resolve()).catch(() => {}).then(() => new Promise((ok, fail) => {
      addCss();
      const files = FILES.filter(f => !loaded[f]);
      let left = files.length;
      files.forEach(f => {
        const s = document.createElement('script');
        s.src = 'js/pos/' + f + '.js' + V; s.async = false;   // بالترتيب
        s.onload = () => { loaded[f] = true; if (!--left) ok(); };
        s.onerror = () => { loading = null; fail(new Error('تعذّر تحميل نقطة البيع. تحقق من الإنترنت.')); };
        document.body.appendChild(s);
      });
    })).then(() => window.POS.start());
    return loading;
  }

  // ===== التوجيه =====
  const current = () => { const h = decodeURIComponent(location.hash.slice(1)); return h === 'pos' || h.startsWith('pos/') ? h.slice(4) : null; };
  let last = 'sales';
  async function show() {
    const path = current();
    if (path === null) return;
    if (sec.hidden) {
      window.DashView('pos');   // يخفي باقي الصفحات ويضع #pos
      history.replaceState(null, '', '#pos' + (path ? '/' + path : ''));
    }
    openGroup(true);
    const name = (path || 'sell').split('/')[0];
    sub.querySelectorAll('[data-pos]').forEach(b => b.classList.toggle('on', b.dataset.pos === name));
    if (name !== 'sell') last = path || 'sales';
    try {
      await load();
      window.POS.route(path || 'sell');
    } catch (e) {
      $('pzView').innerHTML = `<div class="empty">${String(e.message).replace(/</g, '&lt;')}</div>`;
    }
  }
  window.addEventListener('hashchange', show);
  // عند الانتقال لصفحة أخرى في اللوحة: إغلاق وضع ملء الشاشة
  document.addEventListener('dash:view', e => {
    if (e.detail === 'pos') return;
    sec.classList.remove('full');
    document.documentElement.classList.remove('pz-full');
    sub.querySelectorAll('.on').forEach(b => b.classList.remove('on'));
  });
  // زر الإغلاق في شاشة البيع يرجع للصفحة السابقة في نقطة البيع
  $('pzClose').addEventListener('click', () => { location.hash = 'pos/' + (last === 'sell' ? 'sales' : last); });
  if (current() !== null) show();
})();
