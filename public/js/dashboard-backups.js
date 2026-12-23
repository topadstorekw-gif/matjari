// لوحة التحكم ← النسخ الاحتياطي (المالك فقط): إنشاء، تنزيل، حذف، واستعادة
(function () {
  const $ = id => document.getElementById(id);
  if (!$('bkList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const size = b => b == null ? '—' : b >= 1 << 30 ? (b / (1 << 30)).toFixed(2) + ' GB' : b >= 1 << 20 ? (b / (1 << 20)).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  const dt = d => new Date(d).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  function msg(el, t, type) { el.textContent = t || ''; el.className = 'save-msg ' + (type || ''); }
  let list = [], limit = 0;

  // ===== النسخ التلقائي اليومي =====
  const hr = h => { const d = h % 12 || 12; return `${d}:00 ${h < 12 ? 'صباحاً' : 'مساءً'}`; };
  $('baHour').innerHTML = Array.from({ length: 24 }, (_, h) => `<option value="${h}">${hr(h)}</option>`).join('');
  const errBox = k => document.querySelector(`#bkAuto [data-err=${k}]`);
  const clearErr = () => document.querySelectorAll('#bkAuto [data-err]').forEach(e => { e.textContent = ''; });
  function emailBox() { $('baEmailBox').hidden = !$('baEmailOn').checked; }
  $('baEmailOn').addEventListener('change', emailBox);
  function drawAuto(a) {
    if (!a) return;
    $('baEnabled').checked = !!a.enabled; $('baHour').value = String(a.hour ?? 3); $('baKeep').value = String(a.keep_days ?? 7);
    $('baEmailOn').checked = !!a.email_enabled; $('baEmail').value = a.email || ''; $('baEmail').placeholder = a.default_email || 'you@example.com';
    emailBox();
    const st = [];
    if (a.last_run) {
      st.push(`<div><span>آخر نسخة</span><b>${dt(a.last_run)}</b></div>`);
      st.push(a.last_error ? `<div class="bad"><span>السيرفر</span><b>${esc(a.last_error)}</b></div>` : `<div class="good"><span>السيرفر</span><b>✓ تمت${a.last_size ? ' · ' + size(a.last_size) : ''}</b></div>`);
      if (a.last_email) st.push(a.last_email === 'ok' ? `<div class="good"><span>البريد</span><b>✓ أُرسل الرابط</b></div>` : `<div class="bad"><span>البريد</span><b>${esc(a.last_email_error || 'لم تُرسل')}</b></div>`);
    } else st.push('<div><span>آخر نسخة</span><b>لم تعمل بعد</b></div>');
    st.push(`<div><span>النسخة الجاية</span><b>${a.enabled && a.next_run ? dt(a.next_run) : 'متوقف'}</b></div>`);
    if (a.email_enabled && !a.mail_ready) st.push('<div class="bad"><span>تنبيه</span><b>إعدادات البريد (SMTP) غير مضبوطة: الإعدادات ← البريد</b></div>');
    $('bkAutoStatus').innerHTML = st.join('');
    drawR2(a);
  }

  // ===== حفظ خارج السيرفر: Cloudflare R2 (المفتاح السري وكلمة المرور لا يرجعان من السيرفر) =====
  let r2Timer = 0, r2Filled = false;
  const r2Err = k => document.querySelector(`#bkR2 [data-err=${k}]`);
  function r2Box() { $('r2Box').hidden = !$('r2On').checked; }
  $('r2On').addEventListener('change', r2Box);
  function fillR2(r) {
    $('r2On').checked = !!r.enabled; $('r2Endpoint').value = r.host ? 'https://' + r.host : ''; $('r2Bucket').value = r.bucket || ''; $('r2Key').value = r.access_key || '';
    $('r2Keep').value = String(r.keep_days ?? 7); $('r2Secret').value = $('r2Pass').value = $('r2Pass2').value = '';
    $('r2Secret').placeholder = r.has_secret ? 'محفوظ — اتركه فارغاً' : ''; $('r2Pass').placeholder = r.has_password ? 'محفوظة — اتركها فارغة' : '8 أحرف على الأقل';
    r2Box(); r2Filled = true;
  }
  function drawR2(a) {
    const r = a.r2;
    if (!r) return;
    if (!r2Filled) fillR2(r);   // التحديث التلقائي للحالة لا يمسح ما يكتبه المالك
    const st = [];
    if (r.last_status === 'running') st.push('<div><span>R2</span><b><span class="pc-spin" aria-hidden="true"></span> جارٍ الرفع…</b></div>');
    else if (r.last_status === 'error') st.push(`<div class="bad"><span>آخر رفع · ${dt(r.last_run)}</span><b>${esc(r.last_error)}</b></div>`);
    if (r.last_ok) st.push(`<div class="good"><span>آخر نسخة وصلت R2</span><b>✓ ${dt(r.last_ok)} · ${size(r.last_size)}</b></div>`);
    if (r.total_count) st.push(`<div><span>المحفوظ في R2</span><b>${r.total_count} نسخة · ${size(r.total_size)}</b></div>`);
    if (r.enabled && !a.mail_ready) st.push('<div class="bad"><span>تنبيه الفشل ما يوصلك</span><b>إعدادات البريد (SMTP) غير مضبوطة: الإعدادات ← البريد</b></div>');
    if (r.enabled && !a.enabled) st.push('<div class="bad"><span>تنبيه</span><b>فعّل النسخة اليومية فوق، الرفع يشتغل بعدها</b></div>');
    if (!st.length) st.push(`<div><span>R2</span><b>${r.enabled ? 'أول رفع مع النسخة الجاية، أو اضغط «شغّل النسخ الآن»' : 'غير مفعّل'}</b></div>`);
    $('r2Status').innerHTML = st.join('');
    clearTimeout(r2Timer);
    if (r.last_status === 'running') r2Timer = setTimeout(async () => {
      if ($('backups').hidden) return;   // يكمل عند فتح القسم من جديد
      try { drawR2((await Api.get('admin/backups')).auto); } catch { drawR2(a); }
    }, 5000);
  }
  $('r2Save').addEventListener('click', async () => {
    document.querySelectorAll('#bkR2 [data-err]').forEach(e => { e.textContent = ''; });
    const b = $('r2Save'), on = $('r2On').checked; b.disabled = true; msg($('r2Msg'), on ? 'نجرّب الاتصال بـ R2…' : '');
    try {
      const r = await Api.put('admin/backups/r2', !on ? { enabled: false } : { enabled: true, endpoint: $('r2Endpoint').value.trim() || null, bucket: $('r2Bucket').value.trim() || null, access_key: $('r2Key').value.trim() || null,
        secret: $('r2Secret').value.trim() || null, password: $('r2Pass').value || null, password_confirmation: $('r2Pass2').value || null, keep_days: +$('r2Keep').value });
      r2Filled = false; drawR2(r.auto); msg($('r2Msg'), '✓ ' + r.message, 'ok');
    } catch (e) {
      if (e.fields) Object.entries(e.fields).forEach(([k, v]) => { (r2Err(k) || r2Err('r2')).textContent = [].concat(v)[0]; });
      msg($('r2Msg'), e.fields ? '' : e.message, 'err');
    } finally { b.disabled = false; }
  });
  $('baSave').addEventListener('click', async () => {
    clearErr(); const b = $('baSave'); b.disabled = true;
    try {
      const r = await Api.put('admin/backups/auto', { enabled: $('baEnabled').checked, hour: +$('baHour').value, keep_days: +$('baKeep').value,
        email_enabled: $('baEmailOn').checked, email: $('baEmail').value.trim() || null });
      drawAuto(r.auto); msg($('baMsg'), '✓ ' + r.message, 'ok');
    } catch (e) {
      if (e.fields) Object.entries(e.fields).forEach(([k, v]) => { const el = errBox(k) || errBox('auto'); el.textContent = [].concat(v)[0]; });
      msg($('baMsg'), e.fields ? '' : e.message, 'err');
    } finally { b.disabled = false; }
  });
  $('baRun').addEventListener('click', async () => {
    clearErr(); const b = $('baRun'); b.disabled = true; b.innerHTML = '<span class="pc-spin" aria-hidden="true"></span> جارٍ النسخ…';
    msg($('baMsg'), 'قد يستغرق ذلك دقيقة إذا كانت الصور كثيرة…');
    try { const r = await Api.post('admin/backups/auto/run', {}); draw(r); msg($('baMsg'), (r.ok ? '✓ ' : '') + r.message, r.ok ? 'ok' : 'err'); }
    catch (e) { msg($('baMsg'), e.fields ? Object.values(e.fields).map(v => [].concat(v)[0])[0] : e.message, 'err'); }
    finally { b.disabled = false; b.textContent = 'شغّل النسخ الآن'; }
  });

  function draw(r) {
    drawAuto(r.auto);
    list = r.backups; limit = r.upload_limit;
    $('bkFolder').textContent = r.folder;
    $('bkSizeHint').textContent = r.uploads_size ? `حجم الصور الحالي تقريباً ${size(r.uploads_size)}.` : '';
    $('bkLimit').textContent = `الحد الأقصى للرفع في سيرفرك: ${size(limit)}. للملفات الأكبر ارفعها لمجلد النسخ بمدير الملفات ثم اخترها من القائمة.`;
    $('bkList').innerHTML = list.length ? list.map(b => `<li>
      <span class="bk-ico" aria-hidden="true">${b.encrypted ? '🔒' : '🗄️'}</span>
      <span class="bk-info"><b dir="ltr">${esc(b.name)}</b>${b.auto ? '<span class="bk-tag">تلقائية</span>' : ''}
        <small>${dt(b.created_at)} · ${size(b.size)}${b.valid ? ` · ${b.rows ?? '?'} صف · ${b.files ?? 0} صورة${b.attachments ? ` · ${b.attachments} مرفق فاتورة` : ''}` : ' · <span class="or-warn">ملف غير صالح</span>'}${b.encrypted ? ' · محمية بكلمة مرور' : ''}${b.app_url ? ' · من ' + esc(b.app_url.replace(/^https?:\/\//, '')) : ''}</small></span>
      <a class="btn o" href="/api/admin/backups/${encodeURIComponent(b.name)}/download" download data-dl="${esc(b.name)}">تنزيل</a>
      <button type="button" class="cbtn danger" data-del="${esc(b.name)}" aria-label="حذف النسخة" title="حذف">✕</button></li>`).join('')
      : '<li class="mut">لا توجد نسخ بعد. أنشئ أول نسخة بالأعلى.</li>';
    const keep = $('bkSource').value;
    $('bkSource').innerHTML = '<option value="__upload">رفع ملف نسخة من جهازي…</option>' + list.filter(b => b.valid).map(b => `<option value="${esc(b.name)}">${esc(b.name)} (${dt(b.created_at)})</option>`).join('');
    if ([...$('bkSource').options].some(o => o.value === keep)) $('bkSource').value = keep;
    $('bkFileBox').hidden = $('bkSource').value !== '__upload';
  }
  async function load(want) {
    try { draw(await Api.get('admin/backups')); } catch (e) { msg($('bkMsg'), e.message, 'err'); return; }
    if (want) fromEmail(want);
  }
  // رابط «تحميل النسخة» من البريد: #backups/<اسم النسخة> ← نبرز النسخة ونبدأ تحميلها
  function fromEmail(name) {
    history.replaceState(null, '', '#backups');
    const a = [...$('bkList').querySelectorAll('[data-dl]')].find(x => x.dataset.dl === name);
    if (!a) { msg($('bkMsg'), `النسخة ${name} ما عادت موجودة على السيرفر (انحذفت لأنها أقدم من مدة الاحتفاظ).`, 'err'); $('bkList').scrollIntoView({ block: 'start', behavior: 'smooth' }); return; }
    const li = a.closest('li');
    li.classList.add('bk-hl');
    li.scrollIntoView({ block: 'center', behavior: 'smooth' });
    msg($('bkMsg'), `✓ بدأ تحميل النسخة ${name}. إذا ما بدأ، اضغط «تنزيل» جنبها.`, 'ok');
    a.click();
  }
  const wanted = () => { const [v, n] = location.hash.slice(1).split('/'); return v === 'backups' && n ? decodeURIComponent(n) : null; };
  $('bkSource').addEventListener('change', () => { $('bkFileBox').hidden = $('bkSource').value !== '__upload'; });

  $('bkCreate').addEventListener('click', async () => {
    const b = $('bkCreate'); b.disabled = true; b.innerHTML = '<span class="pc-spin" aria-hidden="true"></span> جارٍ إنشاء النسخة…';
    document.querySelector('#backups [data-err=password]').textContent = '';
    msg($('bkMsg'), 'قد يستغرق ذلك دقيقة إذا كانت الصور كثيرة…');
    try {
      const r = await Api.post('admin/backups', { password: $('bkPass').value || null });
      draw(r); $('bkPass').value = '';
      msg($('bkMsg'), '✓ ' + r.message, 'ok');
      // تنزيل تلقائي للنسخة الجديدة
      const a = document.createElement('a'); a.href = `/api/admin/backups/${encodeURIComponent(r.created)}/download`; a.download = r.created; document.body.appendChild(a); a.click(); a.remove();
    } catch (err) {
      if (err.fields?.password) document.querySelector('#backups [data-err=password]').textContent = [].concat(err.fields.password)[0];
      msg($('bkMsg'), err.fields?.backup ? [].concat(err.fields.backup)[0] : err.message, 'err');
    } finally { b.disabled = false; b.textContent = 'إنشاء نسخة احتياطية الآن'; }
  });

  $('bkList').addEventListener('click', async e => {
    const b = e.target.closest('[data-del]');
    if (!b || !confirm(`حذف النسخة ${b.dataset.del} من السيرفر؟`)) return;
    try { draw(await Api.del('admin/backups/' + encodeURIComponent(b.dataset.del))); } catch (err) { msg($('bkMsg'), err.message, 'err'); }
  });

  $('bkRestore').addEventListener('click', async () => {
    const err = document.querySelector('#backups [data-err=restore]'); err.textContent = '';
    if ($('bkConfirm').value.trim() !== 'استعادة') { err.textContent = 'اكتب كلمة «استعادة» للتأكيد.'; $('bkConfirm').focus(); return; }
    const up = $('bkSource').value === '__upload', file = $('bkFile').files[0];
    if (up && !file) { err.textContent = 'اختر ملف النسخة.'; return; }
    if (up && limit && file.size > limit) { err.textContent = `الملف (${size(file.size)}) أكبر من حد الرفع في سيرفرك (${size(limit)}). ارفعه لمجلد النسخ بمدير الملفات ثم اختره من القائمة.`; return; }
    if (!confirm('سيتم استبدال كل بيانات المتجر الحالية بمحتوى النسخة. متأكد؟')) return;
    const fd = new FormData();
    if (up) fd.append('file', file); else fd.append('name', $('bkSource').value);
    fd.append('password', $('bkRPass').value);
    fd.append('confirm', 'استعادة');
    const b = $('bkRestore'); b.disabled = true; b.innerHTML = '<span class="pc-spin" aria-hidden="true"></span> جارٍ الاستعادة…';
    msg($('bkRMsg'), 'لا تغلق الصفحة حتى تنتهي الاستعادة…');
    try {
      const r = await Api.upload('admin/backups/restore', fd);
      msg($('bkRMsg'), '✓ ' + r.message, 'ok');
      setTimeout(() => { location.href = (window.AdminLoginUrl ? AdminLoginUrl() : '/'); }, 3500);
    } catch (e2) {
      err.textContent = e2.fields ? Object.values(e2.fields).map(v => [].concat(v)[0])[0] : e2.message;
      msg($('bkRMsg'), '');
    } finally { b.disabled = false; b.textContent = 'استعادة النسخة'; }
  });

  function applyRole(admin) { $('navBackups').hidden = admin.role !== 'owner'; }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'backups' && !wanted()) load(); });
  document.addEventListener('dash:open', e => { if (e.detail.view === 'backups') load(decodeURIComponent(e.detail.id)); });
  if (location.hash.split('/')[0] === '#backups') load(wanted());
})();
