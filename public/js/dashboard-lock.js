// قفل لوحة التحكم عند عدم الاستخدام (الإعدادات ← الأمان): بعد المدة المحددة بدون أي حركة تُقفل اللوحة
// ولا تُفتح إلا برمز PIN المدير (أو كلمة المرور إذا لم يضع رمزاً). الخادم يقفل الجلسة أيضاً (423 admin_locked)
// الحركة مشتركة بين كل تبويبات اللوحة (localStorage)، والقفل/الفتح في تبويب ينتقل للباقي.
(function () {
  const ACT = 'mj-admin-act', LCK = 'mj-admin-lock';
  const root = document.documentElement;
  let cfg = null, last = Date.now(), lastPing = 0, pending = false, locked = false, missed = false, ov = null, busy = false;
  const ls = (k, v) => { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { /* وضع التصفح الخاص */ } return null; };
  const on = () => !!(cfg && cfg.enabled);

  function ping() {
    if (!pending || locked || Date.now() - lastPing < 5000) return;
    pending = false; lastPing = Date.now();
    Api.post('admin/auth/ping').then(r => { if (r.locked) show(); }).catch(() => {});
  }
  function activity() {
    if (!on() || locked) return;
    const t = Date.now();
    if (t - last < 1000) { pending = true; return; }
    last = t; ls(ACT, String(t)); pending = true; ping();
  }
  ['pointerdown', 'keydown', 'wheel', 'touchstart', 'mousemove', 'scroll', 'input'].forEach(ev =>
    window.addEventListener(ev, activity, { passive: true, capture: true }));

  function tick() {
    if (!on() || locked) return;
    const shared = +ls(ACT) || 0;
    if (shared > last) last = shared;
    if (Date.now() - last >= cfg.seconds * 1000) lockNow();
    else ping();
  }
  setInterval(tick, 1000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });

  function lockNow() {
    show();
    ls(LCK, 'locked:' + Date.now());
    Api.post('admin/auth/lock').catch(() => {});
  }

  function build() {
    // <dialog> بـ showModal: يكون فوق أي نافذة مفتوحة (مثل محرر منتج) بدون إغلاقها، وكل ما تحته لا يُضغط
    ov = document.createElement('dialog');
    ov.id = 'lockOv';
    ov.setAttribute('aria-labelledby', 'lkTitle');
    ov.addEventListener('cancel', e => e.preventDefault());   // Esc لا يغلقها
    ov.innerHTML = `<form class="lk-box" novalidate>
      <div class="lk-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></div>
      <h2 id="lkTitle">لوحة التحكم مقفلة</h2>
      <p id="lkSub"></p>
      <input class="fi ltr" id="lkIn" type="password" autocomplete="off" maxlength="100" required>
      <small class="ferr" id="lkErr" role="alert"></small>
      <button type="submit" class="btn" id="lkGo">فتح</button>
      <button type="button" class="lk-out" id="lkOut">تسجيل الخروج</button>
    </form>`;
    document.body.appendChild(ov);
    ov.querySelector('form').addEventListener('submit', e => { e.preventDefault(); unlock(); });
    ov.querySelector('#lkOut').addEventListener('click', async () => {
      try { await Api.post('admin/auth/logout'); } catch (e) { /* */ }
      location.replace(window.AdminLoginUrl ? window.AdminLoginUrl() : '/');
    });
  }
  function show() {
    if (locked && ov && ov.open) return;
    locked = true;
    if (!ov) build();
    const pin = !!(cfg && cfg.has_pin);
    const inp = ov.querySelector('#lkIn');
    ov.querySelector('#lkSub').textContent = pin ? 'أدخل رمز PIN لفتحها.' : 'أدخل كلمة المرور لفتحها.';
    inp.setAttribute('aria-label', pin ? 'رمز PIN' : 'كلمة المرور');
    inp.inputMode = pin ? 'numeric' : 'text';
    inp.maxLength = pin ? 6 : 100;
    inp.value = ''; ov.querySelector('#lkErr').textContent = '';
    if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
    root.classList.add('dash-locked');
    if (!ov.open) { try { ov.showModal(); } catch (e) { ov.setAttribute('open', ''); } }
    setTimeout(() => inp.focus(), 50);
  }
  function hide(fromOther) {
    locked = false; pending = false;
    last = Date.now(); lastPing = Date.now();
    if (ov && ov.open) ov.close();
    root.classList.remove('dash-locked');
    if (!fromOther) { ls(LCK, 'open:' + Date.now()); ls(ACT, String(last)); }
    if (missed) location.reload();   // طلبات فشلت أثناء القفل: نعيد تحميل الصفحة ببيانات صحيحة
  }
  async function unlock() {
    if (busy) return;
    const inp = ov.querySelector('#lkIn'), err = ov.querySelector('#lkErr'), btn = ov.querySelector('#lkGo');
    const v = inp.value.trim();
    if (!v) { err.textContent = cfg && cfg.has_pin ? 'اكتب رمز PIN.' : 'اكتب كلمة المرور.'; inp.focus(); return; }
    busy = true; btn.disabled = true; err.textContent = '';
    try {
      await Api.post('admin/auth/unlock', cfg && cfg.has_pin ? { pin: v } : { password: v });
      hide(false);
    } catch (e) {
      if (e.status === 401) { location.replace(window.AdminLoginUrl ? window.AdminLoginUrl() : '/'); return; }
      err.textContent = e.message; inp.value = ''; inp.focus();
    } finally { busy = false; btn.disabled = false; }
  }

  // الخادم رفض طلباً لأن الجلسة مقفلة (مثلاً الجهاز كان نائماً)
  window.addEventListener('admin:locked', () => { missed = true; if (cfg) cfg.enabled = true; show(); });

  window.addEventListener('storage', e => {
    if (e.key === ACT && e.newValue && +e.newValue > last) last = +e.newValue;
    if (e.key !== LCK || !e.newValue || !on()) return;
    if (e.newValue.startsWith('locked:')) show();
    else if (e.newValue.startsWith('open:') && locked) hide(true);
  });

  // إعدادات القفل تغيّرت من صفحة الأمان
  window.AdminLock = {
    update(c) {
      cfg = Object.assign({}, cfg || {}, c);
      last = Date.now();
      if (!on() && locked) hide(true);
    }
  };

  document.addEventListener('admin:ready', () => {
    const s = window.AdminLockState;
    if (!s) return;
    cfg = { enabled: !!s.enabled, seconds: s.seconds || 60, has_pin: !!s.has_pin };
    if (s.locked) { missed = true; show(); }
  });
})();

// الإعدادات ← الأمان ← بطاقة «قفل لوحة التحكم»: التشغيل والمدة (المالك) + رمز PIN لكل مدير
(function () {
  const $ = id => document.getElementById(id);
  if (!$('lockCard')) return;
  let loaded = false, info = null;
  function msg(t, type) { $('lkMsg').textContent = t || ''; $('lkMsg').className = 'save-msg ' + (type || ''); }
  function ferr(id, t) { $(id).textContent = t || ''; $(id).closest('.fld').classList.toggle('invalid', !!t); }

  function draw(r) {
    info = r;
    const t = $('lkOn');
    t.classList.toggle('on', !!r.enabled); t.setAttribute('aria-checked', r.enabled ? 'true' : 'false');
    t.disabled = !r.can_toggle;
    $('lkSec').value = String(r.seconds); $('lkSec').disabled = !r.can_toggle;
    $('lkNote').textContent = r.can_toggle ? 'يشمل كل حسابات الإدارة على كل الأجهزة (لوحة التحكم في المتصفح).' : 'التشغيل والإيقاف وتغيير المدة للمالك فقط.';
    $('lkPinState').textContent = r.has_pin ? '✓ عندك رمز PIN محفوظ. تقدر تغيّره من هنا.'
      : (r.enabled ? '⚠️ ما عندك رمز PIN، لذلك تُفتح اللوحة المقفلة بكلمة المرور. احفظ رمزاً أسهل.' : 'ما عندك رمز PIN بعد. احفظه ثم شغّل القفل.');
    $('lkPinDel').hidden = !r.has_pin;
    $('lkPinSave').textContent = r.has_pin ? 'تغيير الرمز' : 'حفظ الرمز';
    if (window.AdminLock) window.AdminLock.update({ enabled: r.enabled, seconds: r.seconds, has_pin: r.has_pin });
  }
  async function load() {
    try { draw(await Api.get('admin/security/lock')); loaded = true; } catch (e) { msg(e.message, 'err'); }
  }
  async function save(enabled) {
    msg(); $('lkOn').disabled = true; $('lkSec').disabled = true;
    try {
      const r = await Api.put('admin/security/lock', { enabled, seconds: +$('lkSec').value });
      draw(Object.assign({}, info, r));
      msg('✓ ' + r.message, 'ok');
    } catch (e) {
      msg(e.message, 'err');
      if (e.code === 'pin_required') $('lkPin').focus();
      draw(info);
    }
  }
  $('lkOn').addEventListener('click', () => save(!$('lkOn').classList.contains('on')));
  $('lkSec').addEventListener('change', () => save($('lkOn').classList.contains('on')));

  async function savePin(remove) {
    msg(); ferr('lkPinErr'); ferr('lkCurErr');
    const pin = $('lkPin').value.trim();
    if (!remove && !/^\d{4,6}$/.test(pin)) { ferr('lkPinErr', 'رمز PIN من 4 إلى 6 أرقام.'); $('lkPin').focus(); return; }
    if (!$('lkCur').value) { ferr('lkCurErr', 'اكتب كلمة المرور الحالية للتأكيد.'); $('lkCur').focus(); return; }
    if (remove && !confirm('حذف رمز PIN؟ بعدها تُفتح اللوحة المقفلة بكلمة المرور.')) return;
    $('lkPinSave').disabled = $('lkPinDel').disabled = true;
    try {
      const r = await Api.put('admin/security/pin', { pin: remove ? null : pin, current_password: $('lkCur').value });
      $('lkPin').value = ''; $('lkCur').value = '';
      draw(Object.assign({}, info, { has_pin: r.has_pin }));
      msg('✓ ' + r.message, 'ok');
    } catch (e) {
      if (e.fields && e.fields.current_password) ferr('lkCurErr', [].concat(e.fields.current_password)[0]);
      else if (e.fields && e.fields.pin) ferr('lkPinErr', [].concat(e.fields.pin)[0]);
      else msg(e.message, 'err');
    } finally { $('lkPinSave').disabled = $('lkPinDel').disabled = false; }
  }
  $('lkPinSave').addEventListener('click', () => savePin(false));
  $('lkPinDel').addEventListener('click', () => savePin(true));
  [$('lkPin'), $('lkCur')].forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); savePin(false); } }));
  $('lkPin').addEventListener('input', () => { $('lkPin').value = $('lkPin').value.replace(/\D/g, '').slice(0, 6); });

  document.addEventListener('dash:view', e => { if (e.detail === 'settings' && !loaded) load(); });
  if (location.hash.replace('#', '').split('/')[0] === 'settings') load();
})();
