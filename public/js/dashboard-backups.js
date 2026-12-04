// لوحة التحكم ← النسخ الاحتياطي (المالك فقط): إنشاء، تنزيل، حذف، واستعادة
(function () {
  const $ = id => document.getElementById(id);
  if (!$('bkList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const size = b => b == null ? '—' : b >= 1 << 30 ? (b / (1 << 30)).toFixed(2) + ' GB' : b >= 1 << 20 ? (b / (1 << 20)).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  const dt = d => new Date(d).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  function msg(el, t, type) { el.textContent = t || ''; el.className = 'save-msg ' + (type || ''); }
  let list = [], limit = 0;

  function draw(r) {
    list = r.backups; limit = r.upload_limit;
    $('bkFolder').textContent = r.folder;
    $('bkSizeHint').textContent = r.uploads_size ? `حجم الصور الحالي تقريباً ${size(r.uploads_size)}.` : '';
    $('bkLimit').textContent = `الحد الأقصى للرفع في سيرفرك: ${size(limit)}. للملفات الأكبر ارفعها لمجلد النسخ بمدير الملفات ثم اخترها من القائمة.`;
    $('bkList').innerHTML = list.length ? list.map(b => `<li>
      <span class="bk-ico" aria-hidden="true">${b.encrypted ? '🔒' : '🗄️'}</span>
      <span class="bk-info"><b dir="ltr">${esc(b.name)}</b>
        <small>${dt(b.created_at)} · ${size(b.size)}${b.valid ? ` · ${b.rows ?? '?'} صف · ${b.files ?? 0} صورة` : ' · <span class="or-warn">ملف غير صالح</span>'}${b.encrypted ? ' · محمية بكلمة مرور' : ''}${b.app_url ? ' · من ' + esc(b.app_url.replace(/^https?:\/\//, '')) : ''}</small></span>
      <a class="btn o" href="/api/admin/backups/${encodeURIComponent(b.name)}/download" download>تنزيل</a>
      <button type="button" class="cbtn danger" data-del="${esc(b.name)}" aria-label="حذف النسخة" title="حذف">✕</button></li>`).join('')
      : '<li class="mut">لا توجد نسخ بعد. أنشئ أول نسخة بالأعلى.</li>';
    const keep = $('bkSource').value;
    $('bkSource').innerHTML = '<option value="__upload">رفع ملف نسخة من جهازي…</option>' + list.filter(b => b.valid).map(b => `<option value="${esc(b.name)}">${esc(b.name)} (${dt(b.created_at)})</option>`).join('');
    if ([...$('bkSource').options].some(o => o.value === keep)) $('bkSource').value = keep;
    $('bkFileBox').hidden = $('bkSource').value !== '__upload';
  }
  async function load() {
    try { draw(await Api.get('admin/backups')); } catch (e) { msg($('bkMsg'), e.message, 'err'); }
  }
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
  document.addEventListener('dash:view', e => { if (e.detail === 'backups') load(); });
  if (location.hash === '#backups') load();
})();
