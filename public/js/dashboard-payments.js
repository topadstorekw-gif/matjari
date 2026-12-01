// لوحة التحكم: بوابات الدفع — الدفع عند الاستلام (تشغيل/إيقاف، والدول التي يعمل بها)
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const form = $('payCod');
  if (!form) return;
  let canEdit = true, loaded = false, names = {}, shipOn = [], dirty = false;

  const isOn = () => $('payCodOn').classList.contains('on');
  const mode = () => form.querySelector('input[name=codMode]:checked')?.value || 'all';
  const picked = () => [...$('payCountries').querySelectorAll('input:checked')].map(i => i.value);
  function msg(t, type) { $('payMsg').textContent = t; $('payMsg').className = 'save-msg ' + (type || ''); }
  function clearErrs() { form.querySelectorAll('.ferr').forEach(e => { e.textContent = ''; }); }

  // سطر الحالة تحت العنوان + المعاينة
  function refresh() {
    const on = isOn();
    $('payCodOn').setAttribute('aria-checked', on);
    $('payCodBody').classList.toggle('off', !on);
    $('payCountries').hidden = mode() !== 'some';
    const list = mode() === 'all' ? 'كل دول الشحن' : (picked().map(c => names[c] || c).join('، ') || 'لم تختر أي دولة');
    $('payCodState').innerHTML = on ? `<span class="pill p-ok">مفعّل</span> ${esc(list)}` : '<span class="pill p-x">متوقف</span> لا يظهر للعملاء';
    $('payPrevT').textContent = $('payCodTitle').value.trim() || 'الدفع عند الاستلام';
    $('payPrevD').textContent = $('payCodDesc').value.trim();
  }
  function changed() { dirty = true; msg('لديك تغييرات غير محفوظة.'); refresh(); }

  function fill(p) {
    const cod = p.cod || {};
    $('payCodOn').classList.toggle('on', !!cod.enabled);
    form.querySelector(`input[name=codMode][value=${cod.all_countries === false ? 'some' : 'all'}]`).checked = true;
    const sel = cod.countries || [];
    $('payCountries').innerHTML = Object.keys(names).map(c => `
      <label class="pay-c">
        <input type="checkbox" value="${c}"${sel.includes(c) ? ' checked' : ''}>
        <span class="flag">${typeof flagSVG === 'function' ? flagSVG(c) : ''}</span>
        <b>${esc(names[c])}</b>
        ${shipOn.includes(c) ? '' : '<small class="pay-warn">الشحن متوقف لهذه الدولة</small>'}
      </label>`).join('');
    $('payCodTitle').value = cod.title || '';
    $('payCodDesc').value = cod.description || '';
    dirty = false;
    refresh(); applyReadonly();
  }

  async function load() {
    if (loaded && dirty) return;
    msg('جارٍ التحميل…');
    try {
      const r = await Api.get('admin/payments');
      names = r.country_names || {}; shipOn = r.shipping_countries || [];
      fill(r.payments || {}); loaded = true; msg('');
    } catch (e) { msg(e.message || 'تعذّر تحميل الإعدادات.', 'err'); }
  }

  $('payCodOn').addEventListener('click', () => { if (!canEdit) return; $('payCodOn').classList.toggle('on'); changed(); });
  form.addEventListener('change', e => { if (e.target.matches('input[type=radio], input[type=checkbox]')) changed(); });
  form.addEventListener('input', e => { if (e.target.matches('.fi')) changed(); });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    clearErrs();
    if (isOn() && mode() === 'some' && !picked().length) {
      form.querySelector('[data-err="cod.countries"]').textContent = 'اختر دولة واحدة على الأقل، أو اختر «كل دول الشحن».';
      return;
    }
    const btn = $('paySave'); btn.disabled = true; msg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/payments', { cod: {
        enabled: isOn(), all_countries: mode() === 'all', countries: picked(),
        title: $('payCodTitle').value.trim(), description: $('payCodDesc').value.trim()
      } });
      fill(r.payments); msg('✓ ' + r.message, 'ok');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => { const el = form.querySelector(`[data-err="${k}"]`); if (el) el.textContent = [].concat(v)[0]; });
      msg(err.message || 'تعذّر الحفظ.', 'err');
    } finally { btn.disabled = !canEdit; }
  });

  function applyReadonly() {
    $('payReadonly').hidden = canEdit;
    form.querySelectorAll('input, button').forEach(el => { el.disabled = !canEdit; });
  }
  function applyRole(admin) { canEdit = admin.role !== 'staff'; applyReadonly(); }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'payments') load(); });
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
