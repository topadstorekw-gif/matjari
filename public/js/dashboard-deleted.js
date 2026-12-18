// لوحة التحكم ← الحسابات المحذوفة (المالك والمدير): نسخة كاملة من كل حساب حذفه صاحبه + الحظر
// + window.FraudBox: تنبيه «مطابق لحساب محذوف» في صفحة العميل والطلب
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const dt = d => { if (!d) return '—'; const x = new Date(String(d).replace(' ', 'T') + (/[zZ+]/.test(d) || String(d).includes('T') ? '' : 'Z')); return isNaN(x) ? String(d) : x.toLocaleString('ar-KW', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); };
  const kwd = n => Number(n || 0).toFixed(3) + ' د.ك';
  const VIA = { web: 'الموقع', android: 'تطبيق أندرويد', ios: 'تطبيق آيفون' };

  // تنبيه في صفحة العميل/الطلب
  window.FraudBox = function (list) {
    if (!list || !list.length) return '';
    return `<div class="dc-fraud"><b>⚠️ مطابق لحساب محذوف</b>${list.map(m => `<p>
      <a href="#deleted/${m.id}">${esc(m.name)}</a> — حُذف ${esc(dt(m.deleted_at))} · تطابق: ${esc(m.by.join(' + '))}${m.orders ? ` · ${m.orders} طلب سابق` : ''}${m.blocked ? ' <span class="pill p-x">محظور</span>' : ''}</p>`).join('')}</div>`;
  };

  if (!$('dcRows')) return;
  const state = { filter: 'all', q: '', page: 1 };
  let canSee = false, isOwner = false, loaded = false, token = 0, current = null, qt = null;
  const msg = (t, type) => { $('dcMsg').textContent = t || ''; $('dcMsg').className = 'save-msg ' + (type || ''); };
  const vmsg = (t, type) => { $('dcVMsg').textContent = t || ''; $('dcVMsg').className = 'save-msg cu-vmsg ' + (type || ''); };
  const phone = a => a.phone_full || (a.phone ? a.phone_country + ' ' + a.phone : '');

  function row(a) {
    return `<li><button type="button" class="cu-row dc-row" data-id="${a.id}">
      <span class="cu-av">${esc((a.name || '؟').trim().charAt(0))}</span>
      <span class="cu-main"><b>${esc(a.name)}</b>${a.blocked ? ' <span class="pill p-x">محظور</span>' : ''}${a.open_orders ? ` <span class="pill p-pr">${a.open_orders} طلب مفتوح</span>` : ''}
        <small dir="ltr">${esc(a.email)}</small><small dir="ltr">${esc(phone(a))}</small></span>
      <span class="cu-side"><small>حُذف ${esc(dt(a.deleted_at))}</small><small>${a.orders} طلب · ${kwd(a.spent)}</small><small>${a.ip_count} IP · من ${esc(VIA[a.deleted_via] || a.deleted_via)}</small></span>
    </button></li>`;
  }

  async function load(quiet) {
    const my = ++token;
    const qs = new URLSearchParams({ filter: state.filter, page: state.page });
    if (state.q) qs.set('q', state.q);
    try {
      const r = await Api.get('admin/deleted-customers?' + qs);
      if (my !== token) return;
      loaded = true;
      $('dcTabs').querySelectorAll('button').forEach(b => { b.querySelector('b').textContent = r.counts[b.dataset.st] ?? ''; });
      $('dcRows').innerHTML = r.customers.map(row).join('');
      $('dcEmpty').hidden = r.customers.length > 0;
      $('dcEmpty').innerHTML = !r.ready ? '<b>يحتاج «تحديث الآن»</b><p>اضغط «تحديث الآن» من سجل التحديثات لتفعيل أرشيف الحسابات المحذوفة.</p>'
        : state.q ? '<b>لا توجد نتائج</b>' : '<b>لا توجد حسابات محذوفة</b><p>عندما يحذف عميل حسابه تُحفظ نسخته الكاملة هنا.</p>';
      $('dcPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
      if (!quiet) msg('');
    } catch (e) { if (!quiet) msg(e.message, 'err'); }
  }

  $('dcTabs').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    $('dcTabs').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    state.filter = b.dataset.st; state.page = 1; load();
  });
  $('dcQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.q = $('dcQ').value.trim(); state.page = 1; load(); }, 300); });
  $('dcPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.page = Number(b.dataset.page); load(); } });
  $('dcRefresh').addEventListener('click', () => load());
  $('dcRows').addEventListener('click', e => { const b = e.target.closest('[data-id]'); if (b) open(Number(b.dataset.id)); });

  // ===== التفاصيل =====
  async function open(id) {
    try {
      const r = await Api.get('admin/deleted-customers/' + id);
      current = r.account;
      $('dcList').hidden = true; $('dcView').hidden = false; vmsg('');
      history.replaceState(null, '', '#deleted/' + id);
      draw(); window.scrollTo(0, 0);
    } catch (e) { msg(e.message, 'err'); }
  }
  function back() { current = null; $('dcView').hidden = true; $('dcList').hidden = false; history.replaceState(null, '', '#deleted'); load(); }
  $('dcBack').addEventListener('click', back);

  const kv = (k, v) => `<div><dt>${k}</dt><dd>${v}</dd></div>`;
  const card = (title, body, extra = '') => `<div class="card dc-card"${extra}><h3>${title}</h3>${body}</div>`;
  const none = t => `<p class="mut">${t}</p>`;

  function draw() {
    const a = current;
    $('dcName').innerHTML = `${esc(a.name)} ${a.blocked ? '<span class="pill p-x">محظور</span>' : '<span class="pill">محذوف</span>'}`;
    $('dcSub').innerHTML = `حُذف ${esc(dt(a.deleted_at))} من ${esc(VIA[a.deleted_via] || a.deleted_via)} · رقم الحساب الأصلي ${a.customer_id}`;
    $('dcActions').innerHTML = (a.signup ? '<button type="button" class="btn o" data-act="cinfo">ℹ️ معلومات العميل</button>' : '') + (a.blocked ? '<button type="button" class="btn" data-act="unblock">إلغاء الحظر</button>' : '<button type="button" class="btn danger" data-act="block">حظر الجوال والبريد</button>') +
      (isOwner ? '<button type="button" class="btn o danger-o" data-act="purge">حذف النسخة نهائياً</button>' : '');
    const ips = a.ips || [];
    $('dcBody').innerHTML =
      (a.new_account ? `<div class="dc-fraud"><b>⚠️ فتح حساباً جديداً بنفس البيانات</b><p><a href="#customers/${a.new_account.id}">${esc(a.new_account.name)}</a> — ${esc(dt(a.new_account.created_at))}</p></div>` : '') +
      (a.blocked ? `<div class="dc-blocked">⛔ محظور ${esc(dt(a.blocked_at))}${a.blocked_by ? ' بواسطة ' + esc(a.blocked_by) : ''}: لا يستطيع فتح حساب جديد أو الطلب بنفس الجوال أو البريد.${a.block_note ? `<br><b>السبب:</b> ${esc(a.block_note)}` : ''}</div>` : '') +
      `<div class="kpis cu-kpis">${[['الطلبات', a.orders], ['إجمالي المشتريات', kwd(a.spent)], ['طلبات مفتوحة وقت الحذف', a.open_orders], ['عناوين IP', ips.length]]
        .map(([k, v]) => `<div class="card kpi"><span>${k}</span><b>${v}</b></div>`).join('')}</div>` +
      `<div class="cu-grid">` +
      card('بيانات الحساب', `<dl class="dc-kv">${kv('الاسم', esc(a.name))}${kv('البريد', `<bdi dir="ltr">${esc(a.email)}</bdi>`)}${kv('الجوال', `<bdi dir="ltr">${esc(phone(a))}</bdi>`)}
        ${kv('تاريخ التسجيل', esc(dt(a.registered_at)))}${kv('تفعيل البريد', esc(dt(a.email_verified_at)))}${kv('آخر دخول', esc(dt(a.last_login_at)))}
        ${kv('حالة الحساب قبل الحذف', a.status_before === 'blocked' ? 'موقوف' : 'نشط')}${kv('سبب الحذف', esc(a.reason || '—'))}</dl>`) +
      card('معلومات الحذف', `<dl class="dc-kv">${kv('الوقت', esc(dt(a.deleted_at)))}${kv('عنوان IP', `<bdi dir="ltr">${esc(a.deleted_ip || '—')}</bdi>`)}
        ${kv('الدولة', esc(a.deleted_country || '—'))}${kv('الجهاز', esc(a.deleted_device || '—'))}${kv('من', esc(VIA[a.deleted_via] || a.deleted_via))}</dl>
        ${a.user_agent ? `<small class="mut dc-ua" dir="ltr">${esc(a.user_agent)}</small>` : ''}`) +
      `</div>` +
      card('الطلبات السابقة', '', ' id="dcOrders"') +
      card('طرق الدفع', (a.payment_methods.length ? `<ul class="dc-list">${a.payment_methods.map(p => `<li><b>${esc(p.label)}</b> · ${p.orders} طلب · ${kwd(p.total)}</li>`).join('')}</ul>` : none('لا توجد طلبات.')) +
        (a.payments.length ? `<h4>عمليات الدفع الإلكتروني</h4><ul class="dc-list">${a.payments.map(p => `<li>${esc(p.method)} · ${esc(p.provider)} · ${kwd(p.amount)} · ${esc(p.status)}${p.provider_ref ? ` · <bdi dir="ltr">${esc(p.provider_ref)}</bdi>` : ''} <small class="mut">${esc(dt(p.created_at))}</small></li>`).join('')}</ul>` : '')) +
      card(`عناوين IP (${ips.length})`, ips.length ? `<ul class="dc-list dc-ips">${ips.map(i => `<li><label><input type="checkbox" value="${esc(i.ip)}"${i.blocked ? ' disabled' : ''}> <bdi dir="ltr">${esc(i.ip)}</bdi></label>
          <small class="mut">${i.n ? i.n + ' مرة · ' : ''}آخر مرة ${esc(dt(i.last))}</small>${i.blocked ? ' <span class="pill p-x">محظور</span>' : ''}</li>`).join('')}</ul>
          <p class="hint">⚠ شبكات الجوال قد تعطي نفس الـ IP لأكثر من شخص — احظر فقط عند التأكد.</p><button type="button" class="btn o" data-act="ips">حظر المحدد من دخول المتجر</button>` : none('لا توجد عناوين مسجّلة.')) +
      `<div class="cu-grid">` +
      card('العناوين', a.addresses.length ? `<ul class="dc-list">${a.addresses.map(x => `<li>${esc([x.label, x.recipient, x.phone, x.country_code, x.city, x.area, x.block && 'قطعة ' + x.block, x.street && 'شارع ' + x.street, x.building && 'منزل ' + x.building, x.floor && 'دور ' + x.floor, x.apartment && 'شقة ' + x.apartment].filter(Boolean).join(' · '))}</li>`).join('')}</ul>` : none('لا توجد عناوين.')) +
      card('الأجهزة', (a.devices.length ? `<ul class="dc-list">${a.devices.map(d => `<li>${d.platform === 'ios' ? 'آيفون' : 'أندرويد'} · نسخة ${esc(d.app_version || '—')} <small class="mut">آخر ظهور ${esc(dt(d.last_seen_at))}</small></li>`).join('')}</ul>` : '') +
        (a.visitors.length ? `<ul class="dc-list">${a.visitors.slice(0, 15).map(v => `<li>${esc(v.device || 'متصفح')} <small class="mut">${esc(dt(v.last))}</small></li>`).join('')}</ul>` : '') || none('لا توجد أجهزة مسجّلة.')) +
      `</div>` +
      (a.reviews.length ? card(`التقييمات (${a.reviews.length})`, `<ul class="dc-list">${a.reviews.map(r => `<li><b>${'★'.repeat(r.rating)}${'☆'.repeat(5 - r.rating)}</b> ${esc(r.product || '')} <small class="mut">${esc(dt(r.created_at))}</small><p>${esc(r.title ? r.title + ' — ' : '')}${esc(r.body)}</p></li>`).join('')}</ul>`) : '') +
      (a.questions.length ? card(`الأسئلة (${a.questions.length})`, `<ul class="dc-list">${a.questions.map(q => `<li>${esc(q.product || '')}: ${esc(q.question)}${q.answer ? `<p class="mut">ج: ${esc(q.answer)}</p>` : ''}</li>`).join('')}</ul>`) : '') +
      (a.returns.length ? card(`طلبات الإرجاع (${a.returns.length})`, `<ul class="dc-list">${a.returns.map(x => `<li>${esc(x.type)} · ${esc(x.reason)} · ${esc(x.status)} <small class="mut">${esc(dt(x.created_at))}</small>${x.note ? `<p>${esc(x.note)}</p>` : ''}</li>`).join('')}</ul>`) : '') +
      card(`سجل النشاط (${a.activity.length})`, a.activity.length ? `<ul class="dc-list dc-act">${a.activity.map(x => `<li><b>${esc(x.type_ar)}</b>${x.label ? ' · ' + esc(x.label) : ''} <small class="mut"><bdi dir="ltr">${esc(x.ip)}</bdi> · ${esc(dt(x.created_at))}</small></li>`).join('')}</ul>` : none('لا يوجد نشاط مسجّل.')) +
      card('ملاحظات المتجر', `<textarea class="fi" id="dcNotes" rows="3" maxlength="3000" placeholder="ملاحظات داخلية (شكوى، احتيال، تواصل…)">${esc(a.admin_notes || '')}</textarea>
        <div class="or-ship-acts"><button type="button" class="btn" data-act="notes">حفظ الملاحظات</button></div>`);
    // الطلبات
    const os = a.order_list || [];
    $('dcOrders').innerHTML = `<h3>الطلبات السابقة (${os.length})</h3>` + (os.length ? `<ul class="dc-list">${os.map(o => `<li>
      ${o.exists ? `<a href="#orders/${o.id}" dir="ltr">#${esc(o.number)}</a>` : `<b dir="ltr">#${esc(o.number)}</b> <small class="mut">(حُذف الطلب)</small>`}
      · ${esc(o.status_ar)} · ${kwd(o.total)} · ${esc(o.payment_label)} <small class="mut">${esc(dt(o.created_at))}${o.ip ? ` · <bdi dir="ltr">${esc(o.ip)}</bdi>` : ''}</small>
      <p class="mut">${(o.items || []).map(i => esc(i.name) + ' × ' + i.qty).join('، ')}</p></li>`).join('')}</ul>` : none('لا توجد طلبات.'));
  }

  $('dcView').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b || !current) return;
    const id = current.id, act = b.dataset.act;
    if (act === 'cinfo') { if (window.CustInfo) CustInfo.show(current.signup); return; }
    let r;
    try {
      if (act === 'block') {
        const note = prompt('سبب الحظر (اختياري):\nبعد الحظر لا يستطيع فتح حساب جديد أو الطلب بنفس الجوال أو البريد.', '');
        if (note === null) return;
        r = await Api.put('admin/deleted-customers/' + id, { blocked: true, block_note: note.trim() || null });
      } else if (act === 'unblock') {
        if (!confirm('إلغاء الحظر؟')) return;
        r = await Api.put('admin/deleted-customers/' + id, { blocked: false });
      } else if (act === 'notes') {
        r = await Api.put('admin/deleted-customers/' + id, { admin_notes: $('dcNotes').value.trim() || null });
      } else if (act === 'ips') {
        const ips = [...$('dcBody').querySelectorAll('.dc-ips input:checked')].map(x => x.value);
        if (!ips.length) { vmsg('اختر عنوان IP واحداً على الأقل.', 'err'); return; }
        if (!confirm(`حظر ${ips.length} عنوان IP من دخول المتجر؟`)) return;
        r = await Api.post(`admin/deleted-customers/${id}/block-ips`, { ips });
      } else if (act === 'purge') {
        if (!confirm('حذف هذه النسخة من الأرشيف نهائياً؟ لا يمكن التراجع.')) return;
        r = await Api.del('admin/deleted-customers/' + id);
        back(); msg('✓ ' + r.message, 'ok'); return;
      }
      if (r && r.account) { current = r.account; draw(); }
      vmsg('✓ ' + r.message, 'ok');
    } catch (err) { vmsg(err.message, 'err'); }
  });

  document.addEventListener('admin:ready', e => {
    canSee = ['owner', 'manager'].includes(e.detail.role);
    isOwner = e.detail.role === 'owner';
    $('navDeleted').hidden = !canSee;
  });
  document.addEventListener('dash:view', e => {
    if (e.detail !== 'deleted' || !canSee) return;
    if (!location.hash.slice(1).split('/')[1]) { $('dcView').hidden = true; $('dcList').hidden = false; load(loaded); }
  });
  document.addEventListener('dash:open', e => { if (e.detail.view === 'deleted' && canSee && parseInt(e.detail.id, 10)) open(parseInt(e.detail.id, 10)); });
})();
