// لوحة التحكم ← إعلانات popup: نافذة أول زيارة في المتجر (App\Services\StorePopup). الصور المصغرة images/pop/<الشكل>-m|d.webp
// «جرّب الشكل في المتجر» يفتح ‎/?popup=<الشكل> بالكلام المحفوظ حتى والنافذة مطفية
(function () {
  const $ = id => document.getElementById(id);
  const form = $('sppForm');
  if (!form) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const src = p => /^https?:\/\//.test(p) ? p : '/' + String(p).replace(/^\/+/, '');
  const STYLES = [['photo', 'صورة التطبيق'], ['chat', 'محادثة'], ['list', 'قائمة'], ['card', 'بطاقة صغيرة']];
  const FIELDS = { title: 'العنوان', text: 'الوصف', social: 'كلام الحسابات', close: 'زر الإغلاق' };
  [['sppStylesM', 'm'], ['sppStylesD', 'd']].forEach(([id, k]) => {
    $(id).innerHTML = STYLES.map(([v, t]) => `<label class="psx"><input type="radio" name="sppstyle${k}" value="${v}"><img src="images/pop/${v}-${k}.webp?v=1" alt="" loading="lazy" width="${k === 'm' ? 300 : 480}" height="${k === 'm' ? 600 : 300}"><span>${t}</span></label>`).join('');
  });

  let canEdit = true, loaded = false, dirty = false, edits = 0, meta = {}, texts = {}, shot = '', nets = [];
  const msg = (t, type) => { $('sppMsg').textContent = t; $('sppMsg').className = 'save-msg ' + (type || ''); };
  const tg = (el, on) => { if (on !== undefined) { el.classList.toggle('on', !!on); el.setAttribute('aria-checked', !!on); } return el.classList.contains('on'); };
  const style = k => form.querySelector(`input[name="sppstyle${k}"]:checked`)?.value || (k === 'm' ? 'card' : 'photo');

  function drawTexts() {
    const list = [...new Set([style('m'), style('d')])];
    $('sppTexts').innerHTML = list.map(s => {
      const where = style('m') === style('d') ? 'الجوال والكمبيوتر' : s === style('m') ? 'الجوال' : 'الكمبيوتر';
      return `<div class="spp-tx"><b class="spp-th">${STYLES.find(x => x[0] === s)[1]} <span class="opt">(${where})</span></b><div class="spp-tg">${Object.entries((meta.defaults || {})[s] || {}).map(([k, def]) =>
        `<div class="fld"><label for="sppT-${s}-${k}">${FIELDS[k]}</label><input class="fi" id="sppT-${s}-${k}" data-s="${s}" data-k="${k}" maxlength="${k === 'text' ? 160 : 60}" value="${esc((texts[s] || {})[k])}" placeholder="${esc(def.replace('{store}', meta.store || ''))}"><small class="ferr" data-err="texts.${s}.${k}"></small></div>`).join('')}</div></div>`;
    }).join('');
    lock();
  }
  function drawNets() {
    $('sppNets').innerHTML = (meta.accounts || []).map(a => `<label class="chk-row${a.url ? '' : ' spp-off'}"><input type="checkbox" value="${a.key}"${nets.includes(a.key) ? ' checked' : ''}${a.url ? '' : ' disabled'}> <span>${esc(a.label)}${a.url ? `<small dir="ltr">${esc(a.url.replace(/^https?:\/\/(www\.)?/, ''))}</small>` : '<small>ما له رابط</small>'}</span></label>`).join('');
    lock();
  }
  function drawShot() {
    $('sppShotPrev').innerHTML = `<img src="${esc(src(shot || meta.shot || ''))}" alt="صورة التطبيق في النافذة">`;
    $('sppShotReset').hidden = !shot;
  }
  function state() {
    const a = meta.apps || {}, on = tg($('sppApps')) && (a.ios || a.android), n = (meta.accounts || []).filter(x => x.url && nets.includes(x.key)).length;
    $('sppState').textContent = !tg($('sppOn')) ? 'مطفية: ما تظهر للعملاء.' : on || n ? 'شغالة: تظهر لكل عميل مرة واحدة.' : 'ما تظهر: أضف رابط التطبيق أو حساباً واحداً.';
    $('sppAppsState').textContent = a.ios && a.android ? 'الآيفون يفتح App Store، والأندرويد Google Play، والكمبيوتر يظهر له رمز يصوّره بجواله.'
      : a.ios ? 'رابط App Store فقط مضاف. الأندرويد تظهر له الحسابات بدون زر التحميل.' : a.android ? 'رابط Google Play فقط مضاف. الآيفون تظهر له الحسابات بدون زر التحميل.' : 'ما فيه رابط للتطبيق: أضفه من «الصفحات والفوتر».';
  }
  function fill(r) {
    meta = r;
    const p = r.popup || {};
    tg($('sppOn'), p.enabled); tg($('sppApps'), p.apps);
    [['m', p.style_m], ['d', p.style_d]].forEach(([k, v]) => { const i = form.querySelector(`input[name="sppstyle${k}"][value="${v}"]`); if (i) i.checked = true; });
    texts = {};
    STYLES.forEach(([s]) => { const t = (p.texts || {})[s]; texts[s] = t && !Array.isArray(t) ? { ...t } : {}; });
    nets = [...(p.nets || [])]; shot = p.shot || '';
    drawTexts(); drawNets(); drawShot(); state();
    dirty = false;
  }
  function lock() {
    $('sppReadonly').hidden = canEdit;
    if (!canEdit) form.querySelectorAll('input, button:not([data-v]):not(#sppTryM):not(#sppTryD)').forEach(e => { e.disabled = true; });
  }
  function changed() { dirty = true; edits++; msg('لديك تغييرات غير محفوظة.'); state(); }

  ['sppOn', 'sppApps'].forEach(id => $(id).addEventListener('click', () => { if (!canEdit || !loaded) return; tg($(id), !tg($(id))); changed(); }));
  form.addEventListener('input', e => {
    const { s, k } = e.target.dataset;
    if (!s) return;
    texts[s][k] = e.target.value;
    e.target.closest('.fld').classList.remove('invalid'); e.target.closest('.fld').querySelector('.ferr').textContent = '';
    changed();
  });
  form.addEventListener('change', e => {
    if (e.target.type === 'radio') { drawTexts(); changed(); }
    if (e.target.type === 'checkbox') { nets = e.target.checked ? [...nets, e.target.value] : nets.filter(n => n !== e.target.value); changed(); }
  });
  $('sppShotPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'صورة شاشة التطبيق' }); if (f) { shot = f.url; drawShot(); changed(); } });
  $('sppShotReset').addEventListener('click', () => { shot = ''; drawShot(); changed(); });
  [['sppTryM', 'm'], ['sppTryD', 'd']].forEach(([id, k]) => $(id).addEventListener('click', () => window.open('/?popup=' + style(k), '_blank', 'noopener')));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    if (!loaded) return load();   // لا نحفظ فوق إعدادات لم تصل
    const at = edits;
    form.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; }); form.querySelectorAll('.fld.invalid').forEach(x => x.classList.remove('invalid'));
    $('sppSave').disabled = true; msg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/popup', { enabled: tg($('sppOn')), apps: tg($('sppApps')), style_m: style('m'), style_d: style('d'), shot, nets, texts });
      if (at !== edits) { msg('تم الحفظ، ولديك تغييرات بعده غير محفوظة.'); return; }
      fill(r); msg((r.empty ? '⚠️ ' : '✓ ') + r.message, r.empty ? 'err' : 'ok');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => { const x = form.querySelector(`[data-err="${CSS.escape(k)}"]`); if (x) { x.textContent = [].concat(v)[0]; x.closest('.fld')?.classList.add('invalid'); } });
      msg(err.fields ? 'راجع الحقول المعلّمة.' : (err.message || 'تعذّر الحفظ.'), 'err');
    } finally { $('sppSave').disabled = !canEdit; }
  });

  async function load() {
    if (loaded && dirty) {   // رجع من تعديل الروابط: نحدّث الروابط فقط وتبقى تغييراته
      try { const r = await Api.get('admin/popup'); Object.assign(meta, { apps: r.apps, accounts: r.accounts, store: r.store, shot: r.shot }); drawNets(); drawShot(); state(); } catch (e) {}
      return;
    }
    msg('جارٍ التحميل…');
    const at = edits;
    try { const r = await Api.get('admin/popup'); if (loaded && at !== edits) { if (dirty) msg('لديك تغييرات غير محفوظة.'); return; } fill(r); loaded = true; msg(''); } catch (e) { msg(e.message || 'تعذّر تحميل الإعدادات.', 'err'); }
  }
  function role(a) { canEdit = a.role !== 'staff'; lock(); }
  if (window.AdminMe) role(window.AdminMe);
  document.addEventListener('admin:ready', e => role(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'popup') load(); });
  if (location.hash.slice(1).split('/')[0] === 'popup') load();   // فتح مباشر من الرابط: حدث dash:view سبق تحميل هذا الملف
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
