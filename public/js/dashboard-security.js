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
    if (!r.enabled) { w.hidden = false; w.textContent = '⚠️ رمز التحقق متوقف من ملف الإعدادات (ADMIN_OTP=false). احذف هذا السطر من ملف .env لتفعيله.'; }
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
