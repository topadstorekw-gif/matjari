// لوحة التحكم ← الإشعارات: إشعارات الجوال للتاجر (Web Push) + إعدادات واتساب للتاجر وللعميل
(function () {
  const $ = id => document.getElementById(id);
  const form = $('ntForm');
  if (!form) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const toggles = [...form.querySelectorAll('.tg[data-n]')];
  const isOn = b => b.getAttribute('aria-checked') === 'true';
  const setT = (b, on) => { b.classList.toggle('on', on); b.setAttribute('aria-checked', on); };
  let cfg = null, canEdit = true, loaded = false, dirty = false, pushKey = '';

  function msg(el, t, type) { el.textContent = t || ''; el.className = 'save-msg ' + (type || ''); }
  const changed = () => { dirty = true; msg($('ntMsg'), 'لديك تغييرات غير محفوظة.'); };
  const prov = () => form.querySelector('input[name=ntProv]:checked')?.value || 'ultramsg';
  function provView() {
    const meta = prov() === 'meta', evo = prov() === 'evolution';
    $('ntUltra').hidden = meta || evo; $('ntMeta').hidden = !meta; $('ntEvo').hidden = !evo;
    if (evo) evoStatus(); else evoStop();
    form.querySelectorAll('[data-ultra]').forEach(el => { el.hidden = meta; });
  }

  function fill(r) {
    cfg = r.notifications; pushKey = r.push_key;
    toggles.forEach(b => setT(b, !!cfg[b.dataset.n]));
    form.querySelector(`input[name=ntProv][value=${['meta', 'evolution'].includes(cfg.provider) ? cfg.provider : 'ultramsg'}]`).checked = true;
    $('ntEUrl').value = cfg.evo_url || ''; $('ntEKey').value = ''; $('ntEInst').value = cfg.evo_instance || 'topad';
    $('ntEKeyHint').textContent = cfg.has_evo_key ? 'محفوظ ✓ — اتركه فارغاً لعدم التغيير' : 'نفس قيمة AUTHENTICATION_API_KEY عند التركيب';
    $('ntUInst').value = cfg.ultramsg_instance || ''; $('ntUTok').value = '';
    $('ntUTokHint').textContent = cfg.has_ultramsg_token ? 'محفوظ ✓ — اتركه فارغاً لعدم التغيير' : '';
    $('ntMPhone').value = cfg.meta_phone_id || ''; $('ntMTok').value = ''; $('ntMLang').value = cfg.meta_lang || 'ar';
    $('ntMTokHint').textContent = cfg.has_meta_token ? 'محفوظ ✓ — اتركه فارغاً لعدم التغيير' : '';
    $('ntTplM').value = cfg.meta_tpl_merchant || ''; $('ntTplP').value = cfg.meta_tpl_placed || ''; $('ntTplS').value = cfg.meta_tpl_status || ''; $('ntTplO').value = cfg.meta_tpl_otp || '';
    $('ntNums').value = (cfg.merchant_numbers || []).join('\n');
    $('ntEmails').value = (cfg.merchant_emails || []).join('\n');
    $('ntEmailsHint').textContent = r.store_email ? `إذا تركته فارغاً يُرسل إلى بريد المتجر: ${r.store_email}` : 'إذا تركته فارغاً يُرسل إلى بريد المتجر في الإعدادات العامة (غير مكتوب حالياً).';
    $('ntTMerchant').value = cfg.tpl_merchant || ''; $('ntTPlaced').value = cfg.tpl_placed || ''; $('ntTStatus').value = cfg.tpl_status || '';
    $('ntWaState').innerHTML = r.whatsapp_ready ? '<span class="pill p-ok">يعمل</span> الرسائل تُرسل تلقائياً' : (cfg.whatsapp_enabled ? '<span class="pill p-pr">غير مكتمل</span> أكمل بيانات المزود' : 'متوقف');
    devices(r.devices);
    provView();
    dirty = false;
    applyRole();
  }

  async function load() {
    if (loaded && dirty) return;
    try { fill(await Api.get('admin/notifications')); loaded = true; msg($('ntMsg'), ''); pushState(); }
    catch (e) { msg($('ntMsg'), e.message, 'err'); }
  }

  form.addEventListener('click', e => {
    const b = e.target.closest('.tg[data-n]');
    if (!b || !canEdit) return;
    setT(b, !isOn(b)); changed();
  });
  form.addEventListener('input', e => { if (!e.target.closest('.nt-test')) changed(); });
  form.addEventListener('change', e => { if (e.target.name === 'ntProv') { provView(); changed(); } });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    form.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    const body = {
      ...Object.fromEntries(toggles.map(b => [b.dataset.n, isOn(b)])),
      provider: prov(),
      ultramsg_instance: $('ntUInst').value.trim(), ultramsg_token: $('ntUTok').value.trim(),
      evo_url: $('ntEUrl').value.trim(), evo_key: $('ntEKey').value.trim(), evo_instance: $('ntEInst').value.trim(),
      meta_phone_id: $('ntMPhone').value.trim(), meta_token: $('ntMTok').value.trim(), meta_lang: $('ntMLang').value.trim() || 'ar',
      meta_tpl_merchant: $('ntTplM').value.trim(), meta_tpl_placed: $('ntTplP').value.trim(), meta_tpl_status: $('ntTplS').value.trim(), meta_tpl_otp: $('ntTplO').value.trim(),
      merchant_numbers: $('ntNums').value.split(/[\n,]+/).map(x => x.replace(/[^\d+]/g, '')).filter(Boolean),
      merchant_emails: $('ntEmails').value.split(/[\n,;]+/).map(x => x.trim()).filter(Boolean),
      tpl_merchant: $('ntTMerchant').value, tpl_placed: $('ntTPlaced').value, tpl_status: $('ntTStatus').value
    };
    const btn = $('ntSave'); btn.disabled = true; msg($('ntMsg'), 'جارٍ الحفظ…');
    try {
      const r = await AskOwnerPass(p => Api.put('admin/notifications', { ...body, ...p }), 'تغيير ربط واتساب');
      if (r) { fill(r); msg($('ntMsg'), '✓ ' + r.message, 'ok'); }
      else msg($('ntMsg'), 'لم يُحفظ شيء: تغيير ربط واتساب يحتاج كلمة مرورك.', 'err');
    }
    catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => {
        const el = form.querySelector(`[data-err="${k.split('.')[0]}"]`); if (el) el.textContent = [].concat(v)[0];
      });
      msg($('ntMsg'), err.fields ? 'راجع الحقول المعلّمة.' : err.message, 'err');
      if (err.fields?.whatsapp) load();
    } finally { btn.disabled = false; }
  });

  $('ntTestBtn').addEventListener('click', async () => {
    const to = $('ntTestTo').value.trim();
    if (dirty) { msg($('ntTestMsg'), 'احفظ الإعدادات أولاً ثم جرّب.', 'err'); return; }
    const b = $('ntTestBtn'); b.disabled = true; msg($('ntTestMsg'), 'جارٍ الإرسال…');
    try { const r = await Api.post('admin/notifications/test-whatsapp', { to }); msg($('ntTestMsg'), '✓ ' + r.message, 'ok'); }
    catch (err) { msg($('ntTestMsg'), err.fields?.to ? [].concat(err.fields.to)[0] : err.message, 'err'); }
    finally { b.disabled = false; }
  });

  // ===== Evolution API: ربط رقم واتساب بمسح QR =====
  let evoTimer = null, evoQrAt = 0, evoPass = {};   // evoPass: كلمة المرور لتجديد الرمز أثناء الربط فقط (تُمسح بعده)
  const EVO_ST = {
    open: '<span class="pill p-ok">مربوط ✓</span> الرسائل تُرسل من رقم المتجر',
    connecting: '<span class="pill p-pr">بانتظار مسح الرمز</span>',
    close: '<span class="pill p-x">غير مربوط</span>',
    missing: '<span class="pill p-x">غير مربوط</span>',
    unset: '<span class="mut">احفظ الرابط والمفتاح أولاً</span>'
  };
  function evoStop() { clearTimeout(evoTimer); evoTimer = null; }
  const evoPost = (path, title) => AskOwnerPass(async p => { const use = p.current_password ? p : evoPass; const r = await Api.post(path, use); evoPass = use; return r; }, title);
  function evoShow(st, message) {
    $('ntEvoState').innerHTML = EVO_ST[st] || `<span class="pill p-x">خطأ</span> ${esc(message || '')}`;
    const open = st === 'open';
    $('ntEvoLogout').hidden = !open || !canEdit;
    $('ntEvoConnect').hidden = open || st === 'unset';
    $('ntEvoConnect').textContent = st === 'connecting' ? 'تحديث الرمز' : 'ربط رقم واتساب';
    if (open || st !== 'connecting') $('ntEvoQr').hidden = true;
    if (open) evoPass = {};
    if (open && evoQrAt) { msg($('ntEvoMsg'), '✓ تم ربط رقم واتساب بنجاح.', 'ok'); evoQrAt = 0; }
  }
  async function evoStatus() {
    evoStop();
    if (prov() !== 'evolution' || location.hash.split('/')[0] !== '#notifications') return;
    try {
      const r = await Api.get('admin/notifications/evolution');
      evoShow(r.state, r.message);
      // أثناء الربط: نتابع الحالة، ونجدد الرمز كل 40 ثانية لأنه ينتهي
      if (r.state === 'connecting' && evoQrAt) {
        if (Date.now() - evoQrAt > 40000) await evoConnect(true);
        evoTimer = setTimeout(evoStatus, 3000);
      }
    } catch (e) { evoShow('error', e.message); }
  }
  async function evoConnect(silent) {
    if (dirty) { msg($('ntEvoMsg'), 'احفظ الإعدادات أولاً ثم اربط الرقم.', 'err'); return; }
    const b = $('ntEvoConnect'); b.disabled = true; if (!silent) msg($('ntEvoMsg'), 'جارٍ تجهيز الرمز…');
    try {
      const r = await evoPost('admin/notifications/evolution/connect', 'ربط رقم واتساب');
      if (!r) { evoQrAt = 0; msg($('ntEvoMsg'), 'ربط رقم واتساب يحتاج كلمة مرورك.', 'err'); return; }
      if (r.state === 'open') { evoShow('open'); msg($('ntEvoMsg'), '✓ الرقم مربوط بالفعل.', 'ok'); return; }
      if (r.qr) {
        $('ntEvoImg').src = r.qr.startsWith('data:') ? r.qr : 'data:image/png;base64,' + r.qr;
        $('ntEvoQr').hidden = false; evoQrAt = Date.now(); msg($('ntEvoMsg'), '');
        evoShow('connecting'); evoStop(); evoTimer = setTimeout(evoStatus, 3000);
      } else msg($('ntEvoMsg'), 'لم يصل الرمز بعد، اضغط «تحديث الرمز» بعد ثوانٍ.', 'err');
    } catch (e) { msg($('ntEvoMsg'), e.message, 'err'); }
    finally { b.disabled = false; }
  }
  $('ntEvoConnect').addEventListener('click', () => evoConnect(false));
  $('ntEvoLogout').addEventListener('click', async () => {
    if (!confirm('فصل رقم واتساب عن المتجر؟ ستتوقف الرسائل التلقائية حتى تربطه من جديد.')) return;
    try {
      const r = await evoPost('admin/notifications/evolution/logout', 'فصل رقم واتساب');
      evoPass = {};
      if (r) { evoShow('close'); msg($('ntEvoMsg'), r.message, 'ok'); }
    }
    catch (e) { msg($('ntEvoMsg'), e.message, 'err'); }
  });
  document.addEventListener('dash:view', e => { if (e.detail !== 'notifications') { evoStop(); evoPass = {}; } });

  // ===== إشعارات الجوال (Web Push) على هذا الجهاز =====
  const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const keyBytes = b64 => { const p = '='.repeat((4 - b64.length % 4) % 4); const raw = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...raw].map(c => c.charCodeAt(0))); };
  const deviceName = () => {
    const ua = navigator.userAgent;
    const os = /iPhone/.test(ua) ? 'آيفون' : /iPad/.test(ua) ? 'آيباد' : /Android/.test(ua) ? 'أندرويد' : /Mac/.test(ua) ? 'ماك' : /Windows/.test(ua) ? 'ويندوز' : 'جهاز';
    const br = /Edg\//.test(ua) ? 'Edge' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : /Firefox\//.test(ua) ? 'Firefox' : '';
    return `${os}${br ? ' · ' + br : ''}`;
  };
  async function reg() { return navigator.serviceWorker.register('/admin-sw.js', { scope: '/' }); }
  async function currentSub() { if (!supported) return null; const r = await navigator.serviceWorker.getRegistration('/'); return r ? r.pushManager.getSubscription() : null; }

  async function pushState() {
    const st = $('ntPushState');
    $('ntIos').hidden = !(ios && !standalone);
    if (!supported) {
      st.innerHTML = ios && !standalone ? '⚠ على الآيفون تعمل الإشعارات بعد إضافة اللوحة للشاشة الرئيسية (الخطوات بالأسفل).' : '⚠ هذا المتصفح لا يدعم الإشعارات. جرّب Chrome أو Safari الحديث.';
      $('ntPushOn').hidden = true; $('ntPushTest').hidden = $('ntPushOff').hidden = true;
      return;
    }
    const sub = await currentSub();
    const perm = Notification.permission;
    if (perm === 'denied') {
      st.innerHTML = '⛔ الإشعارات محظورة في إعدادات المتصفح لهذا الموقع. اسمح بها من إعدادات المتصفح ثم حدّث الصفحة.';
      $('ntPushOn').hidden = true; $('ntPushTest').hidden = $('ntPushOff').hidden = true;
      return;
    }
    const on = !!sub && perm === 'granted';
    st.innerHTML = on ? '<span class="pill p-ok">مفعّل</span> هذا الجهاز يستقبل إشعارات الطلبات الجديدة' : '<span class="pill p-pr">غير مفعّل</span> هذا الجهاز لا يستقبل الإشعارات بعد';
    $('ntPushOn').hidden = on; $('ntPushTest').hidden = !on; $('ntPushOff').hidden = !on;
  }

  $('ntPushOn').addEventListener('click', async () => {
    const b = $('ntPushOn'); b.disabled = true; msg($('ntPushMsg'), 'اسمح بالإشعارات عندما يطلب المتصفح…');
    try {
      const perm = await Notification.requestPermission();
      if (perm !== 'granted') { msg($('ntPushMsg'), 'لم تُمنح صلاحية الإشعارات.', 'err'); pushState(); return; }
      const r = await reg();
      await navigator.serviceWorker.ready;
      let sub = await r.pushManager.getSubscription();
      if (!sub) sub = await r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(pushKey) });
      const res = await Api.post('admin/push/subscribe', { ...sub.toJSON(), device: deviceName() });
      devices(res.devices);
      msg($('ntPushMsg'), '✓ ' + res.message + ' جرّب «إرسال إشعار تجريبي».', 'ok');
    } catch (err) { msg($('ntPushMsg'), 'تعذّر التفعيل: ' + (err.message || err), 'err'); }
    finally { b.disabled = false; pushState(); }
  });
  $('ntPushTest').addEventListener('click', async () => {
    try { const r = await Api.post('admin/push/test'); msg($('ntPushMsg'), '✓ ' + r.message, 'ok'); } catch (err) { msg($('ntPushMsg'), err.message, 'err'); }
  });
  $('ntPushOff').addEventListener('click', async () => {
    try {
      const sub = await currentSub();
      if (sub) { const r = await Api.del('admin/push/subscribe', { endpoint: sub.endpoint }); await sub.unsubscribe(); devices(r.devices); }
      msg($('ntPushMsg'), 'تم إيقاف الإشعارات على هذا الجهاز.', 'ok');
    } catch (err) { msg($('ntPushMsg'), err.message, 'err'); }
    pushState();
  });

  function devices(list) {
    const dt = d => d ? new Date(String(d).replace(' ', 'T') + 'Z').toLocaleDateString('ar-KW', { day: 'numeric', month: 'short' }) : '';
    $('ntDevices').innerHTML = list && list.length ? list.map(d => `<li>
      <span><b>${esc(d.device || 'جهاز')}</b><small>${esc(d.admin || '')} · فُعّل ${dt(d.created_at)}${d.last_used_at ? ' · آخر إشعار ' + dt(d.last_used_at) : ''}</small></span>
      ${canEdit || d.mine ? `<button type="button" class="cbtn danger" data-dev="${d.id}" aria-label="إزالة الجهاز" title="إزالة">✕</button>` : ''}</li>`).join('')
      : '<li class="mut">لا توجد أجهزة مفعّلة بعد.</li>';
  }
  $('ntDevices').addEventListener('click', async e => {
    const b = e.target.closest('[data-dev]'); if (!b || !confirm('إزالة هذا الجهاز من الإشعارات؟')) return;
    try { const r = await Api.del('admin/push/subscribe', { id: +b.dataset.dev }); devices(r.devices); pushState(); } catch (err) { msg($('ntPushMsg'), err.message, 'err'); }
  });

  function applyRole() {
    $('ntReadonly').hidden = canEdit;
    form.querySelectorAll('input:not(#ntTestTo), textarea, select, .tg, #ntSave, #ntTestBtn').forEach(el => { el.disabled = !canEdit; });
  }
  function setRole(admin) { canEdit = admin.role !== 'staff'; if (loaded) applyRole(); }
  if (window.AdminMe) setRole(window.AdminMe);
  document.addEventListener('admin:ready', e => setRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'notifications') load(); });
  if (location.hash === '#notifications') load();
})();
