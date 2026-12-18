// «معلومات العميل»: من أين سجّل (الموقع / تطبيق أندرويد / تطبيق آيفون) + IP والدولة والمتصفح —
// في صفحة الطلب (طلبات المتجر)، صفحة العميل، والحسابات المحذوفة. window.CustInfo.open(url) أو .show(info)
(function () {
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ICON = { web: '🌐', android: '🤖', ios: '🍎', admin: '🧑‍💼' };
  const flag = c => /^[A-Z]{2}$/.test(c || '') ? String.fromCodePoint(...[...c].map(x => 0x1F1E6 + x.charCodeAt(0) - 65)) : '';
  const dt = v => v ? new Date(v).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
  let dlg;

  function dialog() {
    if (dlg) return dlg;
    dlg = document.createElement('dialog');
    dlg.className = 'dlg dlg-sm ci-dlg'; dlg.id = 'ciDlg'; dlg.setAttribute('aria-labelledby', 'ciT');
    dlg.innerHTML = `<div class="dlg-head"><h3 id="ciT">ℹ️ معلومات العميل</h3><button type="button" class="ic dlg-x" data-close aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
      <div class="dlg-body" id="ciBody"></div>`;
    document.body.appendChild(dlg);
    dlg.querySelector('[data-close]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    return dlg;
  }

  const row = (k, v) => v === undefined ? '' : `<div><dt>${k}</dt><dd>${v}</dd></div>`;
  const country = i => i.country ? `${flag(i.country)} ${esc(i.country_name || i.country)}` : '<span class="mut">غير معروفة</span>';

  function block(i, title, atLabel) {
    const note = i.approx === 'none' ? '<p class="ci-note">لا توجد بيانات تسجيل لهذا الحساب (سجّل قبل إضافة هذه الميزة).</p>'
      : i.approx ? `<p class="ci-note">حساب قديم سجّل قبل إضافة هذه الميزة — البيانات تقريبية من «${esc(i.approx)}».</p>` : '';
    return `<section class="ci-sec">${title ? `<h4>${title}</h4>` : ''}${note}<dl class="ci-kv">
      ${row('من أين', i.source ? `<b>${ICON[i.source] || ''} ${esc(i.source_label || i.source)}</b>` : '<span class="mut">غير معروف</span>')}
      ${row(atLabel, esc(dt(i.registered_at ?? i.at)))}
      ${'ip' in i ? row('عنوان IP', i.ip ? `<bdi dir="ltr">${esc(i.ip)}</bdi>` : '<span class="mut">—</span>') : ''}
      ${'ip' in i ? row('الدولة', country(i)) : ''}
      ${'ip' in i ? row('المتصفح / الجهاز', i.device ? esc(i.device) : '<span class="mut">—</span>') : ''}
    </dl>${i.ua ? `<details class="ci-ua"><summary>معلومات تقنية</summary><code dir="ltr">${esc(i.ua)}</code></details>` : ''}</section>`;
  }

  function render(info) {
    // صفحة الطلب: {account, order} — صفحة العميل/المحذوف: معلومات الحساب مباشرة
    if (info && 'order' in info) {
      return (info.account ? block(info.account, `👤 حساب العميل: ${esc(info.account.name)}`, 'تاريخ التسجيل')
        : '<p class="ci-guest">طلب زائر (بدون حساب) — هذه معلومات الطلب نفسه.</p>') + block(info.order, '🧾 هذا الطلب', 'وقت الطلب');
    }
    return block(info || {}, '', 'تاريخ التسجيل') + ('ip' in (info || {}) ? '' : '<p class="ci-note">عنوان IP والمتصفح للمالك والمدير فقط.</p>');
  }

  function show(info) { const d = dialog(); d.querySelector('#ciBody').innerHTML = render(info); if (!d.open) d.showModal(); }

  async function open(url) {
    const d = dialog();
    d.querySelector('#ciBody').innerHTML = '<p class="mut">جاري التحميل…</p>';
    if (!d.open) d.showModal();
    try { const r = await Api.get(url); show(r.info); }
    catch (e) { d.querySelector('#ciBody').innerHTML = `<p class="save-msg err">${esc(e.message)}</p>`; }
  }

  window.CustInfo = { open, show };
})();
