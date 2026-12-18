// صفحة «معلومات العميل» (#custinfo/c-<عميل> | o-<طلب> | d-<حساب محذوف>):
// من أين سجّل (الموقع / تطبيق أندرويد / تطبيق آيفون) + IP والدولة والمتصفح، وسجل الدخول كاملاً (كل دخول ومن أين).
// الأزرار في صفحة الطلب وصفحة العميل والحسابات المحذوفة تستدعي window.CustInfo.go(kind, id)
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ICON = { web: '🌐', android: '🤖', ios: '🍎' };
  const flag = c => /^[A-Z]{2}$/.test(c || '') ? String.fromCodePoint(...[...c].map(x => 0x1F1E6 + x.charCodeAt(0) - 65)) : '';
  const dt = v => v ? new Date(v).toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
  const PARENT = { c: 'customers', o: 'orders', d: 'deleted' };
  const URL = { c: id => `admin/customers/${id}/info`, o: id => `admin/orders/${id}/customer-info`, d: id => `admin/deleted-customers/${id}` };
  let cur = null, came = false, token = 0;

  // الانتقال للصفحة: رجوع المتصفح يرجع لنفس العميل/الطلب
  function go(kind, id) {
    history.replaceState(null, '', `#${PARENT[kind]}/${id}`);
    came = true;
    location.hash = `custinfo/${kind}-${id}`;
  }
  function back() {
    if (came) { came = false; history.back(); return; }
    location.hash = cur ? `${PARENT[cur.kind]}/${cur.id}` : 'customers';
  }
  $('ciBack').addEventListener('click', back);

  const row = (k, v) => `<div><dt>${k}</dt><dd>${v}</dd></div>`;
  const mut = t => `<span class="mut">${t}</span>`;
  const country = i => i.country ? `${flag(i.country)} ${esc(i.country_name || i.country)}` : mut('غير معروفة');

  function kv(i, atLabel) {
    const note = i.approx === 'none' ? '<p class="ci-note">لا توجد بيانات تسجيل لهذا الحساب (سجّل قبل إضافة هذه الميزة).</p>'
      : i.approx ? `<p class="ci-note">حساب قديم سجّل قبل إضافة هذه الميزة — البيانات تقريبية من «${esc(i.approx)}».</p>` : '';
    return `${note}<dl class="ci-kv">
      ${row('من أين', i.source ? `<b>${ICON[i.source] || ''} ${esc(i.source_label || i.source)}</b>` : mut('غير معروف'))}
      ${row(atLabel, esc(dt(i.registered_at ?? i.at)))}
      ${'ip' in i ? row('عنوان IP', i.ip ? `<bdi dir="ltr">${esc(i.ip)}</bdi>` : mut('—')) : ''}
      ${'ip' in i ? row('الدولة', country(i)) : ''}
      ${'ip' in i ? row('المتصفح / الجهاز', i.device ? esc(i.device) : mut('—')) : ''}
    </dl>${i.ua ? `<details class="ci-ua"><summary>معلومات تقنية</summary><code dir="ltr">${esc(i.ua)}</code></details>` : ''}`;
  }
  const card = (title, body) => `<div class="card ci-card"><h3>${title}</h3>${body}</div>`;

  function timeline(list) {
    if (!list || !list.length) return '<p class="ci-empty">لا يوجد دخول مسجّل بعد. السجل يبدأ من هذا التحديث: كل مرة يفتح حسابه أو يدخل من الموقع أو التطبيق تظهر هنا.</p>';
    return `<ol class="ci-tl">${list.map(e => `<li class="ci-ev s-${esc(e.source)}">
      <span class="ci-ev-ic" aria-hidden="true">${ICON[e.source] || '•'}</span>
      <div class="ci-ev-b">
        <div class="ci-ev-t"><b>${esc(e.event_label)}</b> من <b>${esc(e.source_label)}</b>${e.via_label ? ` <small>${esc(e.via_label)}</small>` : ''}
          ${e.changed_from ? `<span class="ci-tag chg">تغيّر: من ${esc(e.changed_from)} ← ${esc(e.source_label)}</span>` : ''}
          ${e.new_ip ? '<span class="ci-tag ip">IP جديد</span>' : ''}</div>
        <div class="ci-ev-m"><span>${esc(dt(e.at))}</span>
          ${'ip' in e ? `<span>${e.ip ? `<bdi dir="ltr">${esc(e.ip)}</bdi>` : '—'}</span><span>${country(e)}</span>${e.device ? `<span>${esc(e.device)}</span>` : ''}` : ''}</div>
        ${e.ua ? `<details class="ci-ua"><summary>معلومات تقنية</summary><code dir="ltr">${esc(e.ua)}</code></details>` : ''}
      </div></li>`).join('')}</ol>`;
  }

  function render(kind, r) {
    let sub = '', left = '', logins = r.logins || [];
    if (kind === 'o') {
      const i = r.info;
      sub = `الطلب #${esc(i.number || cur.id)}` + (i.account ? ` · ${esc(i.account.name)}` : ' · زائر بدون حساب');
      left = (i.account ? card('👤 تسجيل الحساب', kv(i.account, 'تاريخ التسجيل')) : '<p class="ci-guest">طلب زائر (بدون حساب) — تظهر معلومات الطلب نفسه فقط.</p>')
        + card('🧾 هذا الطلب', kv(i.order, 'وقت الطلب'));
    } else if (kind === 'd') {
      const a = r.account;
      sub = `${esc(a.name)} · حساب محذوف`;
      left = card('👤 تسجيل الحساب', kv(a.signup || {}, 'تاريخ التسجيل'));
      logins = a.logins || [];
    } else {
      sub = esc(r.info.name || '');
      left = card('👤 تسجيل الحساب', kv(r.info, 'تاريخ التسجيل'));
    }
    $('ciSub').innerHTML = sub;
    const staff = kind !== 'd' && !('ip' in (kind === 'o' ? r.info.order : r.info));
    const showLog = !(kind === 'o' && !r.info.account);
    $('ciBody').innerHTML = `<div class="ci-col">${left}${staff ? '<p class="ci-note">عنوان IP والمتصفح والدولة للمالك والمدير فقط.</p>' : ''}</div>`
      + (showLog ? `<div class="ci-col">${card(`🕑 سجل الدخول <small class="mut">(${logins.length})</small>`, timeline(logins))}</div>` : '');
  }

  async function open(sub) {
    const m = /^([cod])-(\d+)$/.exec(sub || ''); if (!m) return;
    const kind = m[1], id = +m[2], my = ++token;
    cur = { kind, id };
    // القائمة الجانبية: الصفحة التي جاء منها (الطلبات / العملاء / المحذوفة)
    document.querySelectorAll('.nav').forEach(n => n.classList.toggle('on', n.dataset.v === PARENT[kind] && !n.dataset.go));
    $('ciSub').textContent = ''; $('ciBody').innerHTML = '<p class="mut">جاري التحميل…</p>';
    try {
      const r = await Api.get(URL[kind](id));
      if (my === token) render(kind, r);
    } catch (e) { if (my === token) $('ciBody').innerHTML = `<p class="save-msg err">${esc(e.message)}</p>`; }
  }

  document.addEventListener('dash:open', e => { if (e.detail.view === 'custinfo') open(e.detail.id); });
  document.addEventListener('dash:view', e => { if (e.detail !== 'custinfo') came = false; });

  { const h = location.hash.slice(1).split('/'); if (h[0] === 'custinfo') open(h[1]); }   // فتح الرابط مباشرة (تحديث الصفحة)

  window.CustInfo = { go };
})();
