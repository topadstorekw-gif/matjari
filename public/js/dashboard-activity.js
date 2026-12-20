// لوحة التحكم ← تتبع نشاط العملاء: القسم المباشر في الرئيسية + صفحة التتبع (السجل، عناوين IP، الحظر، التفاصيل، التصدير)
(function () {
  // فك ترميز الرابط بأمان (رابط قديم فيه % وحدها كان يوقف الصفحة كلها)
  const dec = s => { try { return decodeURIComponent(s); } catch (e) { return s; } };
  const $ = id => document.getElementById(id);
  if (!$('tracking')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const num = n => Number(n || 0).toLocaleString('ar-KW');
  const time = d => new Date(d).toLocaleTimeString('ar-KW', { hour: 'numeric', minute: '2-digit' });
  const dt = d => d ? new Date(d).toLocaleString('ar-KW', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
  const day = d => new Date(d).toLocaleDateString('ar-KW', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
  const dayKey = d => new Date(d).toLocaleDateString('en-CA');
  const ago = d => {
    const s = Math.max(0, (Date.now() - new Date(d)) / 1000);
    if (s < 60) return 'الآن';
    if (s < 3600) { const m = Math.floor(s / 60); return m === 1 ? 'قبل دقيقة' : m === 2 ? 'قبل دقيقتين' : `قبل ${num(m)} دقيقة`; }
    if (s < 86400) { const h = Math.floor(s / 3600); return h === 1 ? 'قبل ساعة' : h === 2 ? 'قبل ساعتين' : `قبل ${num(h)} ساعات`; }
    return dt(d);
  };
  const ICON = {
    visit: '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
    browse: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    cart: '<path d="M3 4h2.5l2.2 10.5h9.6L19.5 8H7"/><circle cx="9.5" cy="19" r="1.4"/><circle cx="16.5" cy="19" r="1.4"/>',
    order: '<path d="M6 3h12l2 4v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7z"/><path d="m9 13 2 2 4-4"/>',
    auth: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    account: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
    security: '<path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Z"/><path d="M12 8v4M12 16h.01"/>'
  };
  const REASON = { wrong_password: 'كلمة مرور خاطئة', no_account: 'حساب غير موجود', locked: 'إيقاف مؤقت بعد محاولات كثيرة', account_blocked: 'الحساب موقوف' };
  const ico = g => `<span class="tr-ico g-${esc(g)}" aria-hidden="true"><svg viewBox="0 0 24 24">${ICON[g] || ICON.browse}</svg></span>`;
  const bad = t => ['login_failed', 'admin_login_failed', 'blocked_attempt'].includes(t);

  // نص النشاط: «شاهد منتج: ريد ماجيك 10 برو» + تفاصيل صغيرة
  function what(a, withLink = true) {
    const m = a.meta || {};
    const extra = [];
    if (m.qty && a.type === 'cart_qty') extra.push(`من ${num(m.from)} إلى ${num(m.qty)}`);
    else if (m.qty && a.type !== 'cart_qty') extra.push(`× ${num(m.qty)}`);
    if (m.results !== undefined) extra.push(m.results ? `${num(m.results)} نتيجة` : 'بدون نتائج');
    if (m.pages && a.type === 'visit_end') extra.push(`${num(m.pages)} صفحة`);
    if (m.reason) extra.push(REASON[m.reason] || m.reason);
    if (m.rating) extra.push('★'.repeat(m.rating));
    if (m.range) extra.push('نطاق ' + m.range);
    const label = a.label ? (withLink && a.link ? `<a href="${esc(a.link)}" target="_blank" rel="noopener">${esc(a.label)}</a>` : `<b>${esc(a.label)}</b>`) : '';
    return `<span class="tr-what${bad(a.type) ? ' bad' : ''}">${esc(a.type_ar)}${label ? ': ' + label : ''}${extra.length ? ` <small>· ${esc(extra.join(' · '))}</small>` : ''}</span>`;
  }
  const who = a => a.customer
    ? `<a href="#tracking/c-${a.customer.id}" class="tr-who" title="${esc(a.customer.email)}">${esc(a.customer.name)}</a>`
    : `<a href="#tracking/v-${esc(a.visitor || '')}" class="tr-who guest">زائر</a>`;
  const ipLink = (ip, blocked) => `<a href="#tracking/ip-${esc(ip)}" class="tr-ip" dir="ltr">${esc(ip)}</a>${blocked ? ' <span class="pill p-x">محظور</span>' : ''}`;

  // ===================== القسم المباشر في الرئيسية =====================
  let canSee = false, lastId = 0, timer = null, inflight = false;
  function feedItem(a, fresh) {
    return `<li class="${fresh ? 'fresh' : ''}${bad(a.type) ? ' warn' : ''}">${ico(a.group)}<div class="tr-fbody">${what(a)}
      <small>${who(a)} · ${ipLink(a.ip, a.blocked)}${a.device ? ' · ' + esc(a.device) : ''} · <time datetime="${esc(a.at)}" title="${esc(dt(a.at))}">${ago(a.at)}</time></small></div></li>`;
  }
  const mini = a => `<li><div>${what(a)}<small>${who(a)} · <time datetime="${esc(a.at)}">${ago(a.at)}</time></small></div></li>`;
  function bars(rows, kind) {
    if (!rows.length) return '<p class="mut tr-none">لا توجد زيارات بعد.</p>';
    const max = Math.max(...rows.map(r => r.n));
    return rows.map(r => `<div class="bar"><div class="t"><a href="/${kind}/${encodeURIComponent(r.slug)}" target="_blank" rel="noopener">${esc(r.name)}</a><b>${num(r.n)} <small class="mut">مشاهدة · ${num(r.visitors)} زائر</small></b></div><div class="tr"><i style="width:${Math.round(r.n / max * 100)}%"></i></div></div>`).join('');
  }
  function kpiCards(list) {
    return list.map(([label, val, cls]) => `<div class="trk-kpi${cls ? ' ' + cls : ''}"><span>${label}</span><b>${num(val)}</b></div>`).join('');
  }
  function alertsHtml(al) {
    return al.map(x => `<div class="trk-alert ${x.level}">
      <span class="trk-al-ico" aria-hidden="true">⚠️</span>
      <div><b>${esc(x.text)}</b><small>${ipLink(x.ip, x.blocked)} · ${num(x.count)} مرة خلال الساعة الأخيرة · ${ago(x.last)}</small></div>
      ${x.blocked ? '' : `<button type="button" class="btn o danger-o" data-block-ip="${esc(x.ip)}" data-reason="${esc(x.text)}">حظر</button>`}</div>`).join('');
  }
  async function live() {
    if (inflight || !canSee) return;
    inflight = true;
    try {
      const r = await Api.get('admin/activity/live' + (lastId ? '?after=' + lastId : ''));
      $('trkLive').hidden = false;
      const k = r.kpis;
      $('trkKpis').innerHTML = kpiCards([
        ['زوار نشطون الآن', k.active_visitors, 'live'], ['عملاء مسجّلون نشطون', k.active_customers], ['زيارات اليوم', k.visits_today],
        ['مشاهدات اليوم', k.views_today], ['إضافات للسلة اليوم', k.cart_today], ['محاولات محظورة اليوم', k.blocked_today, k.blocked_today ? 'warn' : '']
      ]);
      const al = r.alerts || [];
      $('trkAlerts').hidden = !al.length;
      $('trkAlerts').innerHTML = alertsHtml(al);
      $('trkBadge').hidden = !al.length; $('trkBadge').textContent = al.length;
      if (!lastId) $('trkFeed').innerHTML = r.feed.length ? r.feed.map(a => feedItem(a)).join('') : '<li class="mut tr-none">لا توجد أنشطة بعد. أي زيارة للمتجر ستظهر هنا مباشرة.</li>';
      else if (r.feed.length) {
        $('trkFeed').querySelector('.tr-none')?.remove();
        $('trkFeed').insertAdjacentHTML('afterbegin', r.feed.map(a => feedItem(a, true)).join(''));
        while ($('trkFeed').children.length > 40) $('trkFeed').lastElementChild.remove();
      }
      if (r.feed.length) lastId = Math.max(lastId, ...r.feed.map(a => a.id));
      $('trkIps').innerHTML = r.recent_ips.length ? r.recent_ips.map(x => `<li><div><span>${x.active ? '<i class="trk-on" title="نشط الآن"></i>' : ''}${ipLink(x.ip, x.blocked)}</span>
        <small>${x.customer ? `<a href="#tracking/c-${x.customer.id}">${esc(x.customer.name || 'عميل')}</a> · ` : ''}${esc(x.device || '')} · ${num(x.visits)} زيارة · ${ago(x.last)}</small></div>
        ${x.blocked ? '' : `<button type="button" class="cbtn danger" data-block-ip="${esc(x.ip)}" title="حظر هذا العنوان" aria-label="حظر"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/></svg></button>`}</li>`).join('') : '<li class="mut tr-none">لا يوجد بعد.</li>';
      $('trkCart').innerHTML = r.recent_cart.length ? r.recent_cart.map(mini).join('') : '<li class="mut tr-none">لا يوجد بعد.</li>';
      $('trkAuth').innerHTML = r.recent_auth.length ? r.recent_auth.map(mini).join('') : '<li class="mut tr-none">لا يوجد بعد.</li>';
      $('trkTopP').innerHTML = bars(r.top_products, 'p');
      $('trkTopC').innerHTML = bars(r.top_categories, 'c');
      $('trkUpd').textContent = r.enabled ? 'يتحدث تلقائياً كل 10 ثوانٍ · آخر تحديث ' + time(new Date()) : 'التتبع متوقف من الإعدادات';
    } catch (e) { /* نحاول في الدورة القادمة */ } finally { inflight = false; }
  }
  // التحديث التلقائي: فقط والرئيسية ظاهرة والتبويب مفتوح (لا يُثقل السيرفر)
  function poll() {
    clearInterval(timer);
    timer = setInterval(() => { if (!document.hidden && !$('home').hidden) live(); }, 10000);
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !$('home').hidden && canSee) live(); });
  document.addEventListener('dash:view', e => { if (e.detail === 'home' && canSee) live(); });

  // ===================== صفحة التتبع =====================
  const state = { tab: 'log', page: 1, ipPage: 1 };
  let typesLoaded = false, blocksCache = null;
  function typeOptions(sel, r) {
    if (sel.dataset.filled) return;
    sel.dataset.filled = '1';
    sel.insertAdjacentHTML('beforeend', Object.entries(r.groups).map(([g, gname]) =>
      `<optgroup label="${esc(gname)}"><option value="group:${g}">كل «${esc(gname)}»</option>${r.types.filter(t => t.group === g).map(t => `<option value="${t.key}">${esc(t.name)}</option>`).join('')}</optgroup>`).join(''));
  }
  function msg(id, t, type) { $(id).textContent = t || ''; $(id).className = 'save-msg ' + (type || ''); }
  function pager(r, attr) {
    return r.pages > 1 ? `<button type="button" class="btn o" ${attr}="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${num(r.page)} / ${num(r.pages)}</span><button type="button" class="btn o" ${attr}="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
  }
  function logParams() {
    const p = new URLSearchParams();
    const add = (k, v) => { if (v) p.set(k, v); };
    add('q', $('trQ').value.trim()); add('type', $('trType').value); add('who', $('trWho').value);
    add('ip_status', $('trIpSt').value); add('from', $('trFrom').value); add('to', $('trTo').value);
    return p;
  }
  let logToken = 0;
  async function loadLog() {
    const my = ++logToken;
    const p = logParams(); p.set('page', state.page);
    try {
      const r = await Api.get('admin/activity?' + p);
      if (my !== logToken) return;
      if (!typesLoaded) { typeOptions($('trType'), r); typeOptions($('trDType'), r); typesLoaded = true; }
      $('trCount').textContent = r.total ? `${num(r.total)} نشاط` : '';
      $('trRows').innerHTML = r.activities.map(a => `<tr class="${bad(a.type) ? 'warn' : ''}">
        <td class="tr-time"><time datetime="${esc(a.at)}">${dt(a.at)}</time></td>
        <td><div class="tr-act">${ico(a.group)}${what(a)}</div>${a.order ? `<small class="mut">طلب <a href="#orders/${a.order.id}" dir="ltr">#${esc(a.order.number)}</a></small>` : ''}</td>
        <td>${who(a)}${a.device ? `<small class="mut d-block">${esc(a.device)}</small>` : ''}</td>
        <td>${ipLink(a.ip, a.blocked)}</td>
        <td>${a.path ? `<a href="${esc(a.path)}" target="_blank" rel="noopener" class="tr-path" dir="ltr">${esc(dec(a.path))}</a>` : '<span class="mut">—</span>'}</td></tr>`).join('');
      $('trEmpty').hidden = r.activities.length > 0;
      $('trEmpty').innerHTML = logParams().toString() ? '<b>لا توجد أنشطة مطابقة</b><p>غيّر البحث أو الفلاتر.</p>' : '<b>لا توجد أنشطة بعد</b><p>أي زيارة للمتجر ستُسجَّل هنا تلقائياً.</p>';
      $('trPager').innerHTML = pager(r, 'data-page');
      msg('trMsg');
    } catch (e) { msg('trMsg', e.message, 'err'); }
  }
  async function loadIps() {
    const p = new URLSearchParams({ page: state.ipPage, status: $('trIpStatus').value });
    if ($('trIpQ').value.trim()) p.set('q', $('trIpQ').value.trim());
    try {
      const r = await Api.get('admin/activity/ips?' + p);
      $('trIpRows').innerHTML = r.ips.map(x => `<tr>
        <td>${x.active ? '<i class="trk-on" title="نشط الآن"></i>' : ''}${ipLink(x.ip, x.blocked)}${x.device ? `<small class="mut d-block">${esc(x.device)}</small>` : ''}${x.failed_logins ? `<small class="tr-bad d-block">${num(x.failed_logins)} محاولة دخول فاشلة (7 أيام)</small>` : ''}</td>
        <td class="tr-n" data-l="الزيارات">${num(x.visits)}</td><td class="tr-n" data-l="الصفحات">${num(x.pages)}</td><td class="tr-n" data-l="الأنشطة">${num(x.activities)}</td>
        <td>${x.customers.map(c => `<a href="#tracking/c-${c.id}">${esc(c.name)}</a>`).join('، ') || '<span class="mut">زائر</span>'}${x.customers_count > 3 ? ` <small class="mut">+${num(x.customers_count - 3)}</small>` : ''}</td>
        <td><span title="${esc(dt(x.last))}">${ago(x.last)}</span><small class="mut d-block">أول زيارة ${dt(x.first)}</small></td>
        <td class="tr-btns">${x.blocked ? `<button type="button" class="btn o" data-unblock-ip="${esc(x.ip)}">إلغاء الحظر</button>` : `<button type="button" class="btn o danger-o" data-block-ip="${esc(x.ip)}">حظر</button>`}</td></tr>`).join('');
      $('trIpEmpty').hidden = r.ips.length > 0;
      $('trIpPager').innerHTML = pager(r, 'data-ippage');
    } catch (e) { msg('trMsg', e.message, 'err'); }
  }
  async function loadBlocks() {
    try {
      const r = await Api.get('admin/ip-blocks');
      blocksCache = r.blocks;
      $('trMyIp').textContent = r.my_ip;
      $('trBlockN').textContent = r.blocks.length || '';
      $('trBlocks').innerHTML = r.blocks.map(b => `<li data-bid="${b.id}">
        <div class="tr-bmain">
          <div class="tr-btop">${ipLink(b.ip, false)}<span class="pill p-x">محظور</span>${b.attempts ? `<span class="tr-bad">${num(b.attempts)} محاولة وصول بعد الحظر${b.last_attempt_at ? ' · آخرها ' + ago(b.last_attempt_at) : ''}</span>` : ''}</div>
          <small class="mut">حُظر ${dt(b.created_at)}${b.admin ? ' بواسطة ' + esc(b.admin) : ''}</small>
          <div class="tr-bedit">
            <input class="fi" data-f="reason" maxlength="190" placeholder="سبب الحظر" value="${esc(b.reason || '')}" aria-label="سبب الحظر">
            <input class="fi" data-f="notes" maxlength="2000" placeholder="ملاحظات إدارية" value="${esc(b.notes || '')}" aria-label="ملاحظات">
            <button type="button" class="btn o" data-bsave>حفظ</button>
          </div>
        </div>
        <button type="button" class="btn o" data-unblock-id="${b.id}" data-ip="${esc(b.ip)}">إلغاء الحظر</button></li>`).join('');
      $('trBlocksEmpty').hidden = r.blocks.length > 0;
    } catch (e) { msg('trBMsg', e.message, 'err'); }
  }
  async function loadSettings() {
    try {
      const r = await Api.get('admin/activity/settings');
      $('trOn').classList.toggle('on', r.enabled); $('trOn').setAttribute('aria-checked', r.enabled);
      $('trDays').value = r.retention_days;
      $('trStats').textContent = `عدد السجلات المحفوظة: ${num(r.rows)}${r.oldest ? ' · أقدم سجل: ' + dt(r.oldest) : ''}`;
      const sel = $('trPruneDays');
      [...sel.options].forEach(o => {
        const n = o.value === '0' ? r.rows : (r.older?.[o.value] ?? 0);
        o.textContent = o.textContent.replace(/ \(.*\)$/, '') + ` (${num(n)} سجل)`;
      });
      $('trOff').hidden = r.enabled;
    } catch (e) { msg('trSMsg', e.message, 'err'); }
  }
  function tab(t) {
    state.tab = t;
    $('trTabs').querySelectorAll('[data-trt]').forEach(b => b.classList.toggle('on', b.dataset.trt === t));
    document.querySelectorAll('[data-trp]').forEach(p => { p.hidden = p.dataset.trp !== t; });
    $('trMain').hidden = false; $('trDetail').hidden = true;
    ({ log: loadLog, ips: loadIps, blocks: loadBlocks, settings: loadSettings })[t]();
    if (!$('tracking').hidden) history.replaceState(null, '', '#tracking' + (t === 'log' ? '' : '/' + t));
  }
  $('trTabs').addEventListener('click', e => { const b = e.target.closest('[data-trt]'); if (b) tab(b.dataset.trt); });
  let qt;
  ['trQ'].forEach(id => $(id).addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.page = 1; loadLog(); }, 350); }));
  ['trType', 'trWho', 'trIpSt', 'trFrom', 'trTo'].forEach(id => $(id).addEventListener('change', () => { state.page = 1; loadLog(); }));
  $('trIpQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.ipPage = 1; loadIps(); }, 350); });
  $('trIpStatus').addEventListener('change', () => { state.ipPage = 1; loadIps(); });
  $('trPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.page = Number(b.dataset.page); loadLog(); window.scrollTo(0, 0); } });
  $('trIpPager').addEventListener('click', e => { const b = e.target.closest('[data-ippage]'); if (b && !b.disabled) { state.ipPage = Number(b.dataset.ippage); loadIps(); window.scrollTo(0, 0); } });
  $('trRefresh').addEventListener('click', () => tab(state.tab));
  $('trExport').addEventListener('click', () => { location.href = '/api/admin/activity/export?' + logParams(); });

  // ===== الإعدادات =====
  // الإيقاف/التشغيل يُحفظ فوراً
  $('trOn').addEventListener('click', async () => {
    const b = $('trOn'), on = !b.classList.contains('on');
    b.classList.toggle('on', on); b.setAttribute('aria-checked', on); b.disabled = true;
    try {
      const r = await Api.put('admin/activity/settings', { enabled: on, retention_days: Number($('trDays').value) || 90 });
      msg('trSMsg', r.enabled ? '✓ تم تشغيل التتبع.' : '✓ تم إيقاف التتبع: لن يُسجَّل أي نشاط حتى تشغّله من جديد.', 'ok');
      $('trOff').hidden = r.enabled;
    } catch (err) { b.classList.toggle('on', !on); b.setAttribute('aria-checked', !on); msg('trSMsg', err.message, 'err'); }
    finally { b.disabled = false; }
  });
  $('trSettings').addEventListener('submit', async e => {
    e.preventDefault();
    try {
      const r = await Api.put('admin/activity/settings', { enabled: $('trOn').classList.contains('on'), retention_days: Number($('trDays').value) });
      msg('trSMsg', '✓ ' + r.message, 'ok'); $('trOff').hidden = r.enabled;
    } catch (err) { msg('trSMsg', err.message, 'err'); }
  });
  $('trPrune').addEventListener('click', async () => {
    const days = Number($('trPruneDays').value);
    if (!confirm(days === 0 ? 'حذف كل سجلات التتبع نهائياً؟ لا يمكن التراجع.' : `حذف السجلات الأقدم من ${days} ${days === 1 ? 'يوم' : 'يوماً'} نهائياً؟`)) return;
    const b = $('trPrune'); b.disabled = true; msg('trSMsg', 'جارٍ الحذف…');
    try { const r = await Api.post('admin/activity/prune', { days }); msg('trSMsg', '✓ ' + r.message, 'ok'); loadSettings(); } catch (err) { msg('trSMsg', err.message, 'err'); }
    finally { b.disabled = false; }
  });

  // ===== الحظر =====
  const dlg = $('trBlockDlg');
  dlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
  function openBlock(ip, reason) {
    $('trDlgIp').textContent = ip; $('trDlgReason').value = reason || ''; $('trDlgNotes').value = ''; msg('trDlgMsg');
    dlg.dataset.ip = ip; dlg.showModal(); $('trDlgReason').focus();
  }
  async function afterBlockChange() {
    blocksCache = null;
    if (!$('trDetail').hidden && cur) loadDetail(false);
    else if (!$('tracking').hidden) tab(state.tab);
    if (!$('home').hidden) { lastId = 0; live(); }
  }
  $('trBlockForm').addEventListener('submit', async e => {
    e.preventDefault();
    $('trDlgSave').disabled = true;
    try {
      const r = await Api.post('admin/ip-blocks', { ip: dlg.dataset.ip, reason: $('trDlgReason').value.trim(), notes: $('trDlgNotes').value.trim() });
      dlg.close(); toast('✓ ' + r.message); afterBlockChange();
    } catch (err) { msg('trDlgMsg', err.message, 'err'); } finally { $('trDlgSave').disabled = false; }
  });
  $('trAddBlock').addEventListener('submit', async e => {
    e.preventDefault();
    $('trAddBlock').querySelectorAll('.fld').forEach(f => f.classList.remove('invalid'));
    try {
      const r = await Api.post('admin/ip-blocks', { ip: $('trBIp').value.trim(), reason: $('trBReason').value.trim(), notes: $('trBNotes').value.trim() });
      ['trBIp', 'trBReason', 'trBNotes'].forEach(id => { $(id).value = ''; });
      msg('trBMsg', '✓ ' + r.message, 'ok'); loadBlocks();
    } catch (err) {
      if (err.fields?.ip) { const f = $('trBIp').closest('.fld'); f.classList.add('invalid'); f.querySelector('[data-err]').textContent = [].concat(err.fields.ip)[0]; }
      msg('trBMsg', err.message, 'err');
    }
  });
  $('trBlocks').addEventListener('click', async e => {
    const li = e.target.closest('[data-bid]'); if (!li) return;
    if (e.target.closest('[data-bsave]')) {
      try {
        const r = await Api.put('admin/ip-blocks/' + li.dataset.bid, { reason: li.querySelector('[data-f=reason]').value, notes: li.querySelector('[data-f=notes]').value });
        msg('trBMsg', '✓ ' + r.message, 'ok');
      } catch (err) { msg('trBMsg', err.message, 'err'); }
    }
  });
  async function unblock(id, ip) {
    if (!confirm(`إلغاء حظر ${ip}؟ سيستطيع الوصول للمتجر مرة أخرى.`)) return;
    try { const r = await Api.del('admin/ip-blocks/' + id); toast('✓ ' + r.message); afterBlockChange(); } catch (err) { alert(err.message); }
  }
  // أزرار الحظر وإلغاء الحظر في كل مكان (الرئيسية، السجل، العناوين، التفاصيل)
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-block-ip]');
    if (b) { openBlock(b.dataset.blockIp, b.dataset.reason); return; }
    const u = e.target.closest('[data-unblock-id]');
    if (u) { unblock(u.dataset.unblockId, u.dataset.ip); return; }
    const x = e.target.closest('[data-unblock-ip]');
    if (x) {
      const list = blocksCache || (await Api.get('admin/ip-blocks')).blocks;
      blocksCache = list;
      const hit = list.find(k => k.ip === x.dataset.unblockIp);
      if (hit) unblock(hit.id, hit.ip);
      else alert('هذا العنوان محظور ضمن نطاق. ألغِ حظر النطاق من تبويب «المحظورة».');
    }
  });
  function toast(t) { msg('trMsg', t, 'ok'); msg('trBMsg', t, 'ok'); }

  // ===================== التفاصيل: عميل / IP / زائر =====================
  let cur = null, dPage = 1;
  function detailParams() {
    const p = new URLSearchParams({ kind: cur.kind, id: cur.id, page: dPage, order: $('trDOrder').value });
    if ($('trDType').value) p.set('type', $('trDType').value);
    if ($('trDFrom').value) p.set('from', $('trDFrom').value);
    if ($('trDTo').value) p.set('to', $('trDTo').value);
    return p;
  }
  function timeline(list, append) {
    let lastDay = append ? $('trDTimeline').dataset.lastDay : '';
    let html = '';
    list.forEach(a => {
      const k = dayKey(a.at);
      if (k !== lastDay) { html += `<h4 class="tr-day">${esc(day(a.at))}</h4>`; lastDay = k; }
      html += `<div class="tr-ev${bad(a.type) ? ' warn' : ''}"><time datetime="${esc(a.at)}">${time(a.at)}</time>${ico(a.group)}<div class="tr-evb">${what(a)}
        <small>${cur.kind !== 'customer' ? who(a) + ' · ' : ''}${cur.kind !== 'ip' ? ipLink(a.ip, a.blocked) + ' · ' : ''}${a.path ? `<a href="${esc(a.path)}" target="_blank" rel="noopener" dir="ltr">${esc(dec(a.path))}</a>` : ''}${a.device ? ' · ' + esc(a.device) : ''}${a.order ? ` · طلب <a href="#orders/${a.order.id}" dir="ltr">#${esc(a.order.number)}</a>` : ''}</small></div></div>`;
    });
    $('trDTimeline').dataset.lastDay = lastDay;
    if (append) $('trDTimeline').insertAdjacentHTML('beforeend', html); else $('trDTimeline').innerHTML = html || '<p class="mut tr-none">لا توجد أنشطة مطابقة.</p>';
  }
  function sideBox(title, items) { return items ? `<div class="card"><h3>${title}</h3><ul class="trk-list">${items}</ul></div>` : ''; }
  async function loadDetail(append) {
    if (!append) dPage = 1;
    try {
      const r = await Api.get('admin/activity/subject?' + detailParams());
      if (!typesLoaded) { const t = await Api.get('admin/activity?page=1'); typeOptions($('trType'), t); typeOptions($('trDType'), t); typesLoaded = true; }
      const s = r.summary, c = s.counts || {};
      if (!append) {
        const blocked = s.block;
        if (r.kind === 'customer') {
          $('trDTitle').textContent = s.customer ? s.customer.name : 'عميل محذوف';
          $('trDSub').innerHTML = s.customer ? `<bdi dir="ltr">${esc(s.customer.email)}</bdi> · <bdi dir="ltr">${esc(s.customer.phone)}</bdi> · مسجّل منذ ${dt(s.customer.created_at)} · ${num(s.customer.orders)} طلب${s.customer.status === 'blocked' ? ' · <span class="pill p-x">حساب موقوف</span>' : ''}` : '';
          $('trDActions').innerHTML = s.customer ? `<a class="btn o" href="#customers/${s.customer.id}">ملف العميل ›</a>` : '';
        } else if (r.kind === 'ip') {
          $('trDTitle').innerHTML = `<bdi dir="ltr">${esc(r.id)}</bdi>${blocked ? ' <span class="pill p-x">محظور</span>' : ''}`;
          $('trDSub').innerHTML = blocked ? `حُظر ${dt(blocked.created_at)}${blocked.admin ? ' بواسطة ' + esc(blocked.admin) : ''}${blocked.reason ? ' · السبب: ' + esc(blocked.reason) : ''}${blocked.ip !== r.id ? ' · ضمن النطاق <bdi dir="ltr">' + esc(blocked.ip) + '</bdi>' : ''}${blocked.attempts ? ' · ' + num(blocked.attempts) + ' محاولة بعد الحظر' : ''}` : `${num(s.visitors)} جهاز/متصفح من هذا العنوان`;
          $('trDActions').innerHTML = blocked
            ? (blocked.ip === r.id ? `<button type="button" class="btn o" data-unblock-id="${blocked.id}" data-ip="${esc(blocked.ip)}">إلغاء الحظر</button>` : '')
            : `<button type="button" class="btn danger" data-block-ip="${esc(r.id)}">حظر هذا العنوان</button>`;
        } else {
          $('trDTitle').textContent = 'زائر' + (s.customers?.length ? ' (' + s.customers[0].name + ')' : '');
          $('trDSub').innerHTML = `معرّف الزائر <bdi dir="ltr">${esc(String(r.id).slice(0, 10))}…</bdi> — رقم عشوائي في متصفحه (ليس بيانات شخصية)`;
          $('trDActions').innerHTML = '';
        }
        $('trDKpis').innerHTML = kpiCards([
          [s.active ? '● نشط الآن' : 'آخر نشاط', null, s.active ? 'live txt' : 'txt'],
          ['الزيارات', s.visits], ['الأنشطة', r.total], ['مشاهدة منتجات', c.view_product], ['إضافات للسلة', c.cart_add],
          ['طلبات مكتملة', c.order_placed], ['دخول فاشل', (c.login_failed || 0) + (c.admin_login_failed || 0), (c.login_failed || c.admin_login_failed) ? 'warn' : '']
        ]);
        $('trDKpis').firstElementChild.querySelector('b').textContent = s.last ? ago(s.last) : '—';
        const side = [];
        if (s.ips?.length) side.push(sideBox('عناوين IP المستخدمة', s.ips.map(x => `<li><div>${ipLink(x.ip, x.blocked)}<small>${num(x.n)} نشاط · آخرها ${ago(x.last)}</small></div>${x.blocked ? '' : `<button type="button" class="cbtn danger" data-block-ip="${esc(x.ip)}" title="حظر" aria-label="حظر"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/></svg></button>`}</li>`).join('')));
        if (s.customers?.length) side.push(sideBox('العملاء من هذا ' + (r.kind === 'ip' ? 'العنوان' : 'الجهاز'), s.customers.map(x => `<li><div><a href="#tracking/c-${x.id}">${esc(x.name)}</a><small dir="ltr">${esc(x.email)}</small></div></li>`).join('')));
        if (s.devices?.length) side.push(sideBox('الأجهزة', s.devices.map(d => `<li><div>${esc(d)}</div></li>`).join('')));
        if (s.top_products?.length) side.push(sideBox('أكثر المنتجات مشاهدة', s.top_products.map(p => `<li><div><a href="/p/${encodeURIComponent(p.slug)}" target="_blank" rel="noopener">${esc(p.name)}</a><small>${num(p.n)} مشاهدة</small></div></li>`).join('')));
        side.push(`<div class="card"><h3>الفترة</h3><p class="s">أول ظهور: ${dt(s.first)}<br>آخر نشاط: ${dt(s.last)}</p></div>`);
        $('trDSide').innerHTML = side.join('');
      }
      $('trDCount').textContent = `${num(r.total)} نشاط`;
      timeline(r.activities, append);
      $('trDMore').hidden = r.page >= r.pages;
      dPage = r.page;
    } catch (e) { $('trDTimeline').innerHTML = `<p class="tr-bad">${esc(e.message)}</p>`; }
  }
  function openDetail(sub) {
    const m = String(sub).match(/^(c|ip|v)-(.+)$/);
    if (!m) { tab(['ips', 'blocks', 'settings'].includes(sub) ? sub : 'log'); return; }
    cur = { kind: { c: 'customer', ip: 'ip', v: 'visitor' }[m[1]], id: dec(m[2]) };
    $('trMain').hidden = true; $('trDetail').hidden = false;
    $('trDTitle').textContent = '…'; $('trDSub').textContent = ''; $('trDActions').innerHTML = ''; $('trDKpis').innerHTML = ''; $('trDSide').innerHTML = '';
    $('trDTimeline').innerHTML = '<p class="mut">جارٍ التحميل…</p>';
    ['trDType', 'trDFrom', 'trDTo'].forEach(id => { $(id).value = ''; }); $('trDOrder').value = 'desc';
    window.scrollTo(0, 0);
    loadDetail(false);
  }
  ['trDType', 'trDFrom', 'trDTo', 'trDOrder'].forEach(id => $(id).addEventListener('change', () => loadDetail(false)));
  $('trDMore').addEventListener('click', () => { dPage++; loadDetail(true); });
  $('trBack').addEventListener('click', () => { history.replaceState(null, '', '#tracking'); tab(state.tab); });

  document.addEventListener('dash:open', e => { if (e.detail.view === 'tracking' && canSee) openDetail(e.detail.id); });
  document.addEventListener('dash:view', e => {
    if (e.detail !== 'tracking' || !canSee) return;
    const sub = location.hash.slice(1).split('/')[1];
    if (!sub) tab(state.tab);
  });

  document.addEventListener('admin:ready', e => {
    canSee = ['owner', 'manager'].includes(e.detail.role);
    $('navTracking').hidden = !canSee;
    if (!canSee) return;
    if (!$('home').hidden) live();
    poll();
    const [v, sub] = location.hash.slice(1).split('/');
    if (v === 'tracking') { if (sub) openDetail(sub); else tab('log'); }
  });
})();
