// لوحة التحكم ← الإعدادات ← أمان الدخول: الأجهزة الموثوقة (رمز التحقق على البريد للأجهزة الجديدة)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('secList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dt = d => d ? new Date(String(d).replace(' ', 'T') + (String(d).includes('Z') || String(d).includes('+') ? '' : 'Z')).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
  function msg(t, type) { $('secMsg').textContent = t || ''; $('secMsg').className = 'save-msg ' + (type || ''); }
  let loaded = false;

  function draw(r) {
    $('secEmail').textContent = r.email || '';
    const w = $('secWarn');
    const t = $('otpOn');
    t.classList.toggle('on', !!(r.enabled && r.otp)); t.setAttribute('aria-checked', r.enabled && r.otp ? 'true' : 'false');
    t.disabled = !r.enabled || !r.can_toggle;
    $('otpConfirm').hidden = true;
    if (!r.enabled) { w.hidden = false; w.textContent = '⚠️ رمز التحقق متوقف من ملف الإعدادات (ADMIN_OTP=false). احذف هذا السطر من ملف .env لتفعيله.'; }
    else if (!r.otp) { w.hidden = false; w.textContent = '⚠️ رمز التحقق متوقف: الدخول للوحة التحكم بكلمة المرور فقط.' + (r.can_toggle ? ' شغّله من الزر بالأعلى.' : ''); }
    else if (!r.mail_ready) { w.hidden = false; w.textContent = '⚠️ إعدادات البريد (SMTP) غير مضبوطة، لذلك لا يُطلب رمز التحقق حالياً. اضبط البريد بالأعلى ليعمل.'; }
    else w.hidden = true;
    const others = r.devices.filter(d => !d.current).length;
    $('secAll').hidden = !others;
    $('secList').innerHTML = r.devices.length ? r.devices.map(d => `<li>
      <span class="bk-ico" aria-hidden="true">${/آيفون|أندرويد|آيباد/.test(d.name) ? '📱' : '💻'}</span>
      <span class="bk-info"><b>${esc(d.name)}${d.current ? ' <span class="or-badge" style="font-size:11px;padding:1px 8px;border-radius:10px;background:#e6f4ea;color:#137333">هذا الجهاز</span>' : ''}</b>
        <small>آخر استخدام ${dt(d.last_used_at)} · أول دخول ${dt(d.created_at)}${d.ip ? ' · <span dir="ltr">' + esc(d.ip) + '</span>' : ''}</small></span>
      ${d.current ? '' : `<button type="button" class="cbtn danger" data-del="${d.id}" aria-label="إزالة الجهاز" title="إزالة: سيُطلب رمز التحقق عند دخوله القادم">✕</button>`}</li>`).join('')
      : '<li class="mut">لا توجد أجهزة محفوظة بعد. أول دخول برمز التحقق يحفظ الجهاز هنا.</li>';
  }
  async function load() {
    try { draw(await Api.get('admin/devices')); loaded = true; } catch (e) { msg(e.message, 'err'); }
  }

  // تشغيل/إيقاف رمز التحقق (المالك): التشغيل مباشرة، والإيقاف بعد كلمة المرور الحالية
  async function setOtp(on) {
    $('otpErr').textContent = ''; msg();
    $('otpOn').disabled = true; $('otpOff').disabled = true;
    try {
      const r = await Api.put('admin/security/otp', { enabled: on, current_password: on ? null : $('otpCur').value });
      $('otpCur').value = '';
      msg('✓ ' + r.message, 'ok');
      await load();
    } catch (err) {
      if (err.fields && err.fields.current_password) $('otpErr').textContent = [].concat(err.fields.current_password)[0];
      else msg(err.message, 'err');
      $('otpOn').disabled = false;
    } finally { $('otpOff').disabled = false; }
  }
  $('otpOn').addEventListener('click', () => {
    if ($('otpOn').classList.contains('on')) { $('otpConfirm').hidden = false; $('otpCur').focus(); }
    else setOtp(true);
  });
  $('otpOff').addEventListener('click', () => setOtp(false));
  $('otpCancel').addEventListener('click', () => { $('otpConfirm').hidden = true; $('otpCur').value = ''; $('otpErr').textContent = ''; });
  $('otpCur').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); setOtp(false); } });

  $('secList').addEventListener('click', async e => {
    const b = e.target.closest('[data-del]');
    if (!b || !confirm('إزالة هذا الجهاز؟ سيُطلب رمز التحقق عند دخوله القادم.')) return;
    b.disabled = true;
    try { await Api.del('admin/devices/' + b.dataset.del); msg('✓ أُزيل الجهاز', 'ok'); load(); } catch (err) { b.disabled = false; msg(err.message, 'err'); }
  });
  $('secAll').addEventListener('click', async () => {
    if (!confirm('إزالة كل الأجهزة الأخرى؟ أي جهاز غير هذا سيحتاج رمز تحقق جديد على بريدك عند دخوله القادم.')) return;
    try { const r = await Api.del('admin/devices'); msg(`✓ أُزيل ${r.removed} جهاز`, 'ok'); load(); } catch (err) { msg(err.message, 'err'); }
  });

  document.addEventListener('dash:view', e => { if (e.detail === 'settings' && !loaded) load(); });
  if (location.hash.replace('#', '').split('/')[0] === 'settings') load();
})();

// حساب المدير (الاسم، اسم المستخدم، البريد، كلمة المرور) ورابط الدخول السري (للمالك)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('accCard')) return;
  const firstMsg = v => Array.isArray(v) ? v[0] : v;
  function errs(box, fields) {
    box.querySelectorAll('[data-err]').forEach(e => { e.textContent = fields && fields[e.dataset.err] ? firstMsg(fields[e.dataset.err]) : ''; });
  }
  function msg(id, t, type) { $(id).textContent = t || ''; $(id).className = 'save-msg ' + (type || ''); }
  function fillMe(a) { $('accName').value = a.name || ''; $('accUser').value = a.username || ''; $('accEmail').value = a.email || ''; }

  document.addEventListener('admin:ready', e => {
    fillMe(e.detail);
    if (e.detail.role === 'owner') loadGate();
  });

  $('accCard').addEventListener('submit', async e => {
    e.preventDefault();
    errs($('accCard')); msg('accMsg');
    const b = $('accSave'); b.disabled = true;
    try {
      const r = await Api.put('admin/account', {
        current_password: $('accCur').value, name: $('accName').value.trim(), username: $('accUser').value.trim(), email: $('accEmail').value.trim(),
        password: $('accPass').value || null, password_confirmation: $('accPass2').value || null
      });
      ['accCur', 'accPass', 'accPass2'].forEach(id => { $(id).value = ''; });
      fillMe(r.admin);
      $('meName').textContent = r.admin.name; $('helloName').textContent = r.admin.name;
      $('meSub').textContent = `${r.admin.role_ar} · ${r.admin.username || r.admin.email}`;
      msg('accMsg', '✓ ' + r.message, 'ok');
      if ($('secEmail')) $('secEmail').textContent = r.admin.email;
    } catch (err) { errs($('accCard'), err.fields); msg('accMsg', err.message, 'err'); }
    finally { b.disabled = false; }
  });

  // ===== رابط الدخول السري =====
  let gate = null;
  function drawGate(r) {
    gate = r;
    $('gateCard').hidden = false;
    $('gateUrl').textContent = r.url;
    $('gateBase').textContent = r.url.replace(/[^/]*$/, '');
    $('gateEnv').hidden = !r.from_env;
    $('gateForm').hidden = r.from_env;
    $('gatePath').value = r.secret ? r.path : r.suggest;
    $('gateSave').textContent = r.secret ? 'حفظ الرابط الجديد' : 'تفعيل الرابط السري';
    $('gateReset').hidden = !r.secret;
  }
  async function loadGate() { try { drawGate(await Api.get('admin/security')); } catch (e) { /* ليس المالك */ } }
  $('gateGen').addEventListener('click', () => { $('gatePath').value = 'manage-' + Array.from(crypto.getRandomValues(new Uint8Array(12)), x => 'abcdefghijklmnopqrstuvwxyz0123456789'[x % 36]).join(''); });
  $('gateCopy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText($('gateUrl').textContent); msg('gateMsg', '✓ نُسخ الرابط', 'ok'); } catch (e) { msg('gateMsg', 'انسخ الرابط يدوياً', 'err'); }
  });
  async function saveGate(mode) {
    errs($('gateCard')); msg('gateMsg');
    if (mode === 'default' && !confirm('الرجوع إلى الرابط المعروف /admin؟ أي شخص يستطيع الوصول لصفحة الدخول.')) return;
    try {
      const r = await Api.put('admin/security', { current_password: $('gateCur').value, mode, path: $('gatePath').value.trim().toLowerCase() });
      $('gateCur').value = '';
      drawGate(r);
      try { localStorage.setItem('mj-admin-gate', '/' + r.path); } catch (e) {}
      msg('gateMsg', '✓ ' + r.message, 'ok');
      if (r.secret) alert('احفظ رابط الدخول الجديد:\n\n' + r.url + '\n\nالرابط /admin لم يعد يعمل.');
    } catch (err) { errs($('gateCard'), err.fields); msg('gateMsg', err.message, 'err'); }
  }
  $('gateSave').addEventListener('click', () => saveGate('secret'));
  $('gateReset').addEventListener('click', () => saveGate('default'));
})();
