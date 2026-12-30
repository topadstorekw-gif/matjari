// لوحة التحكم: الطلبات — القائمة (تتحدث تلقائياً)، التفاصيل، تغيير الحالة مع إشعار العميل بالبريد،
// إضافة طلب، تعديل الطلب ومنتجاته، الحذف، وإعادة إرسال البريد. المخزون يتعدّل في الخادم مع كل تغيير.
(function () {
  const $ = id => document.getElementById(id);
  if (!$('orList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = n => `${Number(n || 0).toLocaleString('en', { minimumFractionDigits: 3, maximumFractionDigits: 3 })} د.ك`;
  const num = v => { const n = parseFloat(v); return isNaN(n) ? 0 : n; };
  const cname = code => (typeof COUNTRIES !== 'undefined' && COUNTRIES.find(c => c.code === code)?.name) || code;
  const flag = code => typeof flagSVG === 'function' && code ? `<span class="flag" title="${esc(cname(code))}">${flagSVG(code)}</span>` : '';
  const dt = d => { if (!d) return ''; const x = new Date(String(d).replace(' ', 'T') + (/[zZ+]/.test(d) || String(d).includes('T') ? '' : 'Z')); return x.toLocaleString('ar-KW', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }); };
  const ago = d => {
    if (!d) return '';
    const t = new Date(String(d).replace(' ', 'T') + (String(d).includes('T') ? '' : 'Z')).getTime();
    const m = Math.round((Date.now() - t) / 60000);
    if (m < 1) return 'الآن'; if (m < 60) return `قبل ${m} د`; const h = Math.round(m / 60);
    if (h < 24) return `قبل ${h} س`; return dt(d);
  };
  const FB_EMOJI = { 3: '😊', 2: '😐', 1: '😞' };
  const PILL = { new: 'p-new', processing: 'p-pr', on_hold: 'p-hold', shipped: 'p-sh', completed: 'p-ok', cancelled: 'p-x', refunded: 'p-x' };
  // لون خط الطلب على الجوال: ملغي/مسترجع أحمر، مدفوع أخضر، وإلا حسب الحالة (المكتمل غير المدفوع كاملاً = برتقالي مستحق)
  const tone = o => PILL[o.status] === 'p-x' || o.status === 'void' ? 'x' : o.payment_status === 'paid' ? 'paid' : o.status === 'completed' ? 'due' : (o.status || '');
  const ORDER = ['new', 'processing', 'on_hold', 'shipped', 'completed', 'cancelled', 'refunded'];
  let STATUS = { new: 'تم الطلب', processing: 'جاري التجهيز', on_hold: 'معلّق', shipped: 'تم الشحن', completed: 'مكتمل', cancelled: 'ملغي', refunded: 'مسترجع' };
  const PAY = { pending: 'لم يُدفع بعد', paid: 'مدفوع', failed: 'فشل الدفع', refunded: 'مسترجع' };
  const EMAIL_KIND = { courier_out: '🛵 المندوب طالع لك (التطبيق)', delivery_bad: '😞 تنبيه تقييم توصيل سيئ', placed: 'تأكيد الطلب والفاتورة', status: 'تحديث الحالة', updated: 'تعديل الطلب', admin_new: 'إشعار المتجر (طلب جديد)', merchant: 'إشعار المتجر (طلب جديد)', invoice: 'الفاتورة PDF' };
  let canEdit = true, state = { status: '', page: 1 }, current = null, token = 0, poll = null, qt = null;

  function msg(el, t, type) { el.textContent = t || ''; el.className = 'save-msg ' + (el.id === 'orVMsg' ? 'cu-vmsg ' : '') + (type || ''); }
  const show = which => { $('orList').hidden = which !== 'list'; $('orView').hidden = which !== 'view'; $('orEdit').hidden = which !== 'edit'; window.scrollTo(0, 0); };
  const setHash = h => history.replaceState(null, '', '#' + h);

  // ===== القائمة =====
  $('orCountry').innerHTML += (typeof COUNTRIES !== 'undefined' ? COUNTRIES : []).filter(c => ['KW', 'SA', 'AE', 'QA', 'OM'].includes(c.code)).map(c => `<option value="${c.code}">${c.name}</option>`).join('');
  async function load(quiet) {
    const my = ++token;
    const qs = new URLSearchParams({ page: state.page, with_pos: 1 });
    if (state.status) qs.set('status', state.status);
    const q = $('orQ').value.trim(); if (q) qs.set('q', q);
    if ($('orCountry').value) qs.set('country', $('orCountry').value);
    if ($('orChannel').value) qs.set('channel', $('orChannel').value);
    if (!quiet) msg($('orMsg'), 'جارٍ التحميل…');
    try {
      const r = await Api.get('admin/orders?' + qs);
      if (my !== token) return;
      STATUS = r.statuses || STATUS;
      if (!quiet) msg($('orMsg'), '');
      // قنوات آخر 30 يوماً في فلتر «المصدر»
      const chSel = $('orChannel'), chVal = chSel.value;
      chSel.innerHTML = '<option value="">كل المصادر</option>' + (r.with_pos ? '<option value="store">🛒 المتجر والتطبيق</option><option value="pos">🧾 نقطة البيع</option>' : '') + '<option value="android">📱 تطبيق أندرويد</option><option value="ios">📱 تطبيق آيفون</option>' +
        (r.channels || []).filter(c => c.code !== 'app').map(c => `<option value="${esc(c.code)}">${esc(c.label)} (${c.count})</option>`).join('');
      chSel.value = chVal;
      $('orTabs').innerHTML = [['', 'الكل', r.counts.all], ...ORDER.map(s => [s, STATUS[s], r.counts[s]])]
        .map(([k, t, n]) => `<button type="button" role="tab" data-st="${k}" class="${state.status === k ? 'on' : ''}" aria-selected="${state.status === k}">${t}<b>${n}</b></button>`).join('');
      $('orRows').innerHTML = r.orders.map(o => `
        <button type="button" class="or-row or-t-${esc(tone(o))}${o.status === 'new' ? ' is-new' : ''}${o.kind === 'pos' ? ' is-pos' : ''}" data-id="${o.id}"${o.kind === 'pos' ? ' data-pos="1"' : ''}>
          <span class="or-img">${o.image ? `<img src="${esc(o.image)}" alt="" loading="lazy">` : ''}</span>
          <span class="or-main-c"><b dir="ltr">#${esc(o.number)}</b><small>${esc(o.first)}${o.more ? ` + ${o.more}` : ''} · ${o.count} قطعة</small>${o.source === 'android' || o.source === 'ios' ? `<small class="or-src">📱 ${o.source === 'ios' ? 'آيفون' : 'أندرويد'}</small>` : o.kind === 'pos' ? `<small class="or-src">🧾 نقطة البيع${o.pos_kind_label ? ' · ' + esc(o.pos_kind_label) : ''}</small>` : o.channel_label ? `<small class="or-src">🧭 ${esc(o.channel_label)}</small>` : ''}</span>
          <span class="or-cust"><b>${esc(o.customer)}</b><small dir="ltr">${esc(o.phone)}</small></span>
          <span class="or-cty">${flag(o.country)}</span>
          <span class="pill ${PILL[o.status] || ''}">${esc(o.status_ar)}${o.delivery_rating ? ` <span class="or-fbe" title="تقييم التوصيل">${FB_EMOJI[o.delivery_rating] || ''}</span>` : ''}</span>
          <span class="or-total"><b>${kwd(o.total)}</b><small>${o.payment_status === 'paid' ? 'مدفوع' : o.kind === 'pos' ? `متبقي ${kwd(o.left)}` : 'عند الاستلام'}</small></span>
          <span class="or-time">${ago(o.created_at)}</span>
        </button>`).join('');
      $('orEmpty').hidden = r.orders.length > 0;
      // «كيف كانت تجربة التوصيل؟» آخر 30 يوماً (من تطبيق الجوال)
      const fb = r.delivery_feedback;
      $('orFbSum').hidden = !fb || !fb.total;
      if (fb && fb.total) {
        const pct = n => Math.round(n * 100 / fb.total);
        $('orFbSum').innerHTML = `<b>تجربة التوصيل (آخر ${fb.days} يوماً · ${fb.total} تقييم):</b>` +
          `<span class="fb-3">😊 ممتازة ${fb[3]} <small>${pct(fb[3])}%</small></span>` +
          `<span class="fb-2">😐 عادية ${fb[2]} <small>${pct(fb[2])}%</small></span>` +
          `<span class="fb-1">😞 سيئة ${fb[1]} <small>${pct(fb[1])}%</small></span>`;
      }
      $('orEmpty').textContent = r.counts.all ? 'لا توجد طلبات مطابقة.' : 'لا توجد طلبات بعد. ستظهر هنا مباشرة أول ما يطلب عميل من المتجر.';
      $('orPager').innerHTML = r.pages > 1 ? `<button type="button" class="btn o" data-page="${r.page - 1}"${r.page <= 1 ? ' disabled' : ''}>‹ السابق</button><span>${r.page} / ${r.pages}</span><button type="button" class="btn o" data-page="${r.page + 1}"${r.page >= r.pages ? ' disabled' : ''}>التالي ›</button>` : '';
      newCount(r.counts.new);
    } catch (e) { if (!quiet) msg($('orMsg'), e.message, 'err'); }
  }
  // «المندوب طالع لك» — إشعار لتطبيق العميل بضغطة
  function drawCourier() {
    const c = current.courier_out, box = $('orCourier'), btn = $('orCourierBtn');
    box.hidden = !c || c.pickup || ['cancelled', 'refunded', 'completed'].includes(current.status);
    if (box.hidden) return;
    const can = canEdit && c.ready && c.devices > 0;
    btn.disabled = !can;
    $('orCourierHint').innerHTML = !c.ready ? 'إشعارات التطبيق غير مفعّلة — فعّلها من «إشعارات التطبيق».'
      : !c.devices ? 'العميل لا يستخدم تطبيق المتجر، فلا يمكن إرسال الإشعار له.'
      : (c.sent_at ? `<b class="ok">✓ أُرسل ${esc(dt(c.sent_at))}</b><br>` : '') + 'اضغط عند خروج المندوب ليصل العميل إشعار على جواله: «طلبك في الطريق إليك الآن».';
    btn.textContent = c.sent_at ? 'إرسال مرة ثانية' : 'إرسال «المندوب طالع لك»';
  }
  $('orCourierBtn').addEventListener('click', async () => {
    const b = $('orCourierBtn'); b.disabled = true;
    try { const r = await Api.post(`admin/orders/${current.id}/courier-out`, {}); current = r.order; draw(); msg($('orVMsg'), (r.ok ? '✓ ' : '⚠ ') + r.message, r.ok ? 'ok' : 'err'); }
    catch (err) { msg($('orVMsg'), err.message, 'err'); drawCourier(); }
  });
  function newCount(n) { const b = $('newCount'); if (!b) return; b.textContent = n; b.hidden = !n; }
  document.addEventListener('orders:newcount', e => newCount(e.detail));
  $('orTabs').addEventListener('click', e => { const b = e.target.closest('[data-st]'); if (!b) return; state.status = b.dataset.st; state.page = 1; load(); });
  $('orPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (!b || b.disabled) return; state.page = +b.dataset.page; load(); });
  $('orQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { state.page = 1; load(); }, 300); });
  $('orCountry').addEventListener('change', () => { state.page = 1; load(); });
  $('orChannel').addEventListener('change', () => { state.page = 1; load(); });
  $('orRefresh').addEventListener('click', () => load());
  // فاتورة نقطة البيع تُفتح في نقطة البيع (الدفعات، الاستلام، التوصيل، الإرجاع)
  $('orRows').addEventListener('click', e => { const b = e.target.closest('[data-id]'); if (!b) return; if (b.dataset.pos) location.hash = 'pos/sale/' + b.dataset.id; else open(+b.dataset.id); });
  document.addEventListener('orders:search', e => { $('orQ').value = e.detail; state.page = 1; state.status = ''; show('list'); load(); });

  // ===== تفاصيل الطلب =====
  async function open(id) {
    show('view');
    msg($('orVMsg'), 'جارٍ تحميل الطلب…');
    setHash('orders/' + id);
    try { const r = await Api.get('admin/orders/' + id); current = r.order; draw(); msg($('orVMsg'), ''); }
    catch (e) { msg($('orVMsg'), e.message, 'err'); }
  }
  function addressHtml(a) {
    return [
      [a.country_name, a.governorate, a.city, a.area].filter(Boolean).map(esc).join('، '),
      [a.block && 'قطعة ' + a.block, a.street && 'شارع ' + a.street, a.avenue && 'جادة ' + a.avenue, a.building && 'منزل ' + a.building].filter(Boolean).map(esc).join('، ')
    ].filter(Boolean).join('<br>') || '—';
  }
  function draw() {
    const o = current, a = o.address || {}, dl = o.delivery || {};
    $('orTitle').textContent = '#' + o.number;
    $('orPill').textContent = o.status_ar; $('orPill').className = 'pill ' + (PILL[o.status] || '');
    const SRC = { android: '📱 من تطبيق أندرويد', ios: '📱 من تطبيق آيفون' };
    $('orSub').textContent = `${new Date(o.created_at).toLocaleString('ar-KW', { year: 'numeric', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' })} · ${o.payment_label} · ${o.payment_status_ar}${SRC[o.source] ? ' · ' + SRC[o.source] : ''}`;
    $('orInvoice').href = o.view_url;
    $('orPdf').href = `/api/admin/orders/${o.id}/invoice.pdf?download=1`;
    const iw = o.invoice_warnings || [];
    $('orInvWarn').hidden = !iw.length;
    $('orInvWarn').textContent = iw.length ? '⚠️ الفاتورة PDF: ' + iw.join(' ') : '';
    $('orEditBtn').hidden = $('orDelete').hidden = !canEdit;
    // المنتجات
    const pre = new Set((o.items || []).filter(i => i.preorder).map(i => i.id));
    const info = Object.fromEntries((o.items || []).map(i => [i.id, i]));
    // IMEI / السيريال والضمان لكل منتج (تظهر للعميل في صفحة الطلب والفاتورة PDF)
    const snLine = x => (x?.serials?.length ? `<small class="or-sn">🔢 IMEI / سيريال: <b dir="ltr">${x.serials.map(esc).join('، ')}</b></small>` : '')
      + (x?.warranty_months ? `<small class="or-wr">🛡 الضمان ${x.warranty_months} شهر · من <bdi dir="ltr">${esc(x.warranty_start)}</bdi> إلى <bdi dir="ltr">${esc(x.warranty_until)}</bdi></small>` : '');
    $('orItems').innerHTML = o.edit_items.map(i => `
      <div class="or-item">
        <span class="or-img">${i.image ? `<img src="${esc(i.image)}" alt="">` : ''}</span>
        <span class="or-iname"><b>${esc(i.name)}</b>${pre.has(i.id) ? '<small class="pill p-pr">حجز مسبق — يُشحن عند التوفر</small>' : ''}<small dir="ltr">${esc(i.sku)}</small>${i.external ? '<small>منتج خارجي</small>' : i.stock !== null ? `<small>المخزون الآن: ${i.stock}</small>` : '<small>منتج يدوي</small>'}${snLine(info[i.id])}</span>
        <span class="or-iqty">${i.qty} × ${kwd(i.price)}</span>
        <b class="or-itotal">${kwd(i.total)}</b>
      </div>`).join('') + `<div class="or-sn-bar"><button type="button" class="btn o" data-sn-edit>🔢 ${(o.items || []).some(i => i.serials?.length) ? 'تعديل' : 'إضافة'} IMEI / السيريال</button></div>
      <form class="or-sn-ed" data-sn-form hidden novalidate>
        <p class="hint">اكتب رقم كل جهاز في سطر. يظهر للعميل في صفحة الطلب والفاتورة مع الضمان.</p>
        ${(o.items || []).map(i => `<label class="fld"><span>${esc(i.name)} <small class="mut">× ${i.qty}</small></span>
          <textarea class="fi" rows="${Math.min(Math.max(i.qty, 1), 4)}" dir="ltr" data-sn="${i.id}" placeholder="IMEI / سيريال">${esc((i.serials || []).join('\n'))}</textarea>
          <small class="ferr" data-err="sn${i.id}"></small></label>`).join('')}
        <div class="or-ship-acts"><button type="submit" class="btn">حفظ</button><button type="button" class="link" data-sn-cancel>إلغاء</button></div>
      </form>`;
    $('orTotals').innerHTML = sumHtml(o.subtotal, o.discount, o.shipping_fee, o.total, o.coupon);
    // أجرة التوصيل على المتجر (المالك والمدير فقط)
    const dc = o.delivery_cost;
    $('orDCost').hidden = !dc;
    if (dc) {
      $('odcVal').value = dc.value === null ? '' : dc.value;
      $('odcVal').disabled = $('odcSave').disabled = !canEdit;
      $('odcSum').innerHTML = `<div><dt>رسوم التوصيل من العميل</dt><dd>${kwd(dc.fee)}</dd></div>` + (dc.value === null
        ? '<div><dt>الأجرة</dt><dd class="mut">غير محسوبة (لا تدخل الأرباح)</dd></div>'
        : `<div><dt>أجرة المندوب/الشحن</dt><dd>− ${kwd(dc.value)}</dd></div><div class="t"><dt>صافي التوصيل</dt><dd style="color:${dc.net < 0 ? '#dc2626' : '#16a34a'}">${kwd(dc.net)}</dd></div>`);
      const def = $('odcDef');
      def.hidden = !canEdit || dc.default === null || dc.default === undefined || dc.default === dc.value;
      def.textContent = `استخدم الأجرة من الإعدادات (${kwd(dc.default ?? 0)})`;
    }
    // العميل والعنوان
    $('orCustomer').innerHTML = `<b>${esc(o.customer.name)}</b><br><a href="tel:${esc(o.customer.phone)}" dir="ltr">${esc(o.customer.phone)}</a>` +
      (o.customer.email ? `<br><a href="mailto:${esc(o.customer.email)}">${esc(o.customer.email)}</a>` : '<br><small class="or-warn">لا يوجد بريد — لن تصل الإشعارات</small>') +
      (o.account ? `<br><button type="button" class="link" data-customer="${o.account.id}">حساب العميل ›</button>` : '<br><small class="mut">طلب زائر (بدون حساب)</small>') +
      '<br><button type="button" class="btn o sm ci-btn" data-cinfo>ℹ️ معلومات العميل</button>';
    $('orAddress').innerHTML = a.pickup ? `<b>🏬 استلام من المحل</b>${dl.address ? `<br>${esc(dl.address)}` : ''}` : addressHtml(a);
    const eta = dl.date_to ? (dl.date_from && dl.date_from !== dl.date_to ? `بين ${new Date(dl.date_from + 'T12:00').toLocaleDateString('ar-KW', { weekday: 'short', day: 'numeric', month: 'short' })} و${new Date(dl.date_to + 'T12:00').toLocaleDateString('ar-KW', { weekday: 'short', day: 'numeric', month: 'short' })}` : new Date(dl.date_to + 'T12:00').toLocaleDateString('ar-KW', { weekday: 'long', day: 'numeric', month: 'long' })) : '';
    $('orDelivery').innerHTML = `<b>${esc(dl.label || 'توصيل')}</b>${dl.eta ? ` · ${esc(dl.eta)}` : ''}${eta ? `<br>المتوقع: ${esc(eta)}` : ''}<br>${esc(o.payment_label)} · <span class="pill ${o.payment_status === 'paid' ? 'p-ok' : 'p-pr'}">${esc(o.payment_status_ar)}</span>`;
    const rets = o.returns || [];
    $('orNotesBox').hidden = !o.notes && !o.admin_notes && !o.cancel_reason && !rets.length;
    $('orNotes').innerHTML = (o.notes ? `<p><b>العميل:</b> ${esc(o.notes)}</p>` : '') + (o.admin_notes ? `<p class="or-admin-note"><b>داخلية:</b> ${esc(o.admin_notes)}</p>` : '') +
      (o.cancel_reason ? `<p class="or-warn"><b>ألغاه العميل:</b> ${esc(o.cancel_reason)}</p>` : '') +
      rets.map(r => `<p><b>طلب ${esc(r.type_ar)}:</b> ${esc(r.reason_ar)} · <span class="pill">${esc(r.status_ar)}</span> <a href="#returns">مراجعة ›</a></p>`).join('');
    // الحالة
    $('orStatus').innerHTML = ORDER.map(s => `<option value="${s}"${s === o.status ? ' selected' : ''}>${STATUS[s]}${s === o.status ? ' (الحالية)' : ''}</option>`).join('');
    $('orNote').value = '';
    const ch = o.channels || {}, via = [o.customer.email && 'البريد ' + o.customer.email, ch.whatsapp && o.customer.phone && 'واتساب ' + o.customer.phone].filter(Boolean);
    $('orNotify').checked = via.length > 0;
    $('orNotify').disabled = !via.length;
    $('orNotifyHint').textContent = via.length ? `يصل الإشعار عبر: ${via.join(' و')}` : 'لا يمكن الإرسال: الطلب بدون بريد. أضف البريد من «تعديل الطلب» أو فعّل واتساب من «الإشعارات».';
    stockHint();
    drawShip();
    drawOrigin();
    drawFeedback();
    drawCourier();
    $('orFraud').innerHTML = window.FraudBox ? FraudBox(o.fraud) : '';
    // السجل
    $('orTimeline').innerHTML = o.timeline.slice().reverse().map(h => `<li>
      <span class="pill ${PILL[h.to] || ''}">${esc(h.to_ar)}</span>
      <small>${dt(h.at)}${h.admin ? ` · ${esc(h.admin)}` : h.from ? '' : ' · العميل'}</small>
      ${h.note ? `<p>${esc(h.note)}</p>` : ''}</li>`).join('');
    $('orEmails').innerHTML = o.emails.length ? o.emails.map(m => `<li class="${m.ok ? 'ok' : 'bad'} ch-${esc(m.channel || 'email')}">
      <b>${m.ok ? '✓' : '✗'} ${esc(EMAIL_KIND[m.kind] || m.kind)}${m.kind === 'status' && m.status ? ` (${esc(STATUS[m.status] || m.status)})` : ''}</b>
      <small>${dt(m.at)} · ${esc(m.to || (m.devices ? m.devices + ' جهاز' : '—'))}</small>${m.ok ? '' : `<small class="or-warn">${esc(m.error || '')}</small>`}</li>`).join('') : '<li class="mut">لم تُرسل رسائل بعد.</li>';
  }
  function sumHtml(sub, disc, fee, total, coupon) {
    return `<div><dt>المجموع الفرعي</dt><dd>${kwd(sub)}</dd></div>` +
      (disc ? `<div><dt>الخصم${coupon ? ` (${esc(coupon)})` : ''}</dt><dd class="g">− ${kwd(disc)}</dd></div>` : '') +
      `<div><dt>التوصيل</dt><dd>${fee ? kwd(fee) : 'مجاني'}</dd></div><div class="t"><dt>الإجمالي</dt><dd>${kwd(total)}</dd></div>`;
  }
  function stockHint() {
    const from = current.status, to = $('orStatus').value;
    const inactive = s => s === 'cancelled' || s === 'refunded';
    const el = $('orStatusForm').querySelector('[data-err=status]');
    el.className = 'hint';
    el.textContent = to === from ? '' : !inactive(from) && inactive(to) ? 'ستُرجع كميات المنتجات إلى المخزون.' : inactive(from) && !inactive(to) ? 'ستُخصم كميات المنتجات من المخزون من جديد.' : to === 'completed' && current.payment_status === 'pending' ? 'سيُسجّل الطلب «مدفوع» (تم استلام المبلغ).' : '';
  }
  $('orStatus').addEventListener('change', stockHint);

  // «كيف كانت تجربة التوصيل؟» — تقييم العميل من تطبيق الجوال بعد اكتمال الطلب
  function drawFeedback() {
    const f = current.delivery_feedback;
    $('orFb').hidden = !f || !f.rating;
    if (!f || !f.rating) return;
    $('orFbBody').innerHTML = `<p class="or-fbv fb-${f.rating}"><span>${esc(f.emoji || '')}</span> <b>${esc(f.label || '')}</b>` +
      `${f.at ? ` <small class="mut">${new Date(f.at).toLocaleString('ar-KW', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}</small>` : ''}</p>` +
      (f.note ? `<p class="or-fbn">«${esc(f.note)}»</p>` : '');
  }
  // مصدر الطلب وجهاز العميل (IP، الجهاز، المتصفح، من أين جاء)
  function drawOrigin() {
    const g = current.origin;
    $('orOrigin').hidden = !g;
    if (!g) return;
    const row = (k, v) => v ? `<div><dt>${k}</dt><dd>${v}</dd></div>` : '';
    const when = s => new Date(s).toLocaleString('ar-KW', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    const PIC = { web: '🌐', android: '🤖', ios: '🍏', admin: '🛠️' };
    const utm = g.utm ? [g.utm.source && 'المصدر: ' + g.utm.source, g.utm.medium && 'النوع: ' + g.utm.medium, g.utm.campaign && 'الحملة: ' + g.utm.campaign, g.utm.content && 'الإعلان: ' + g.utm.content].filter(Boolean).map(esc).join(' · ') : '';
    const ip = g.ip ? `<span dir="ltr" class="oo-ip">${esc(g.ip)}</span>${g.ip_country ? ` ${flag(g.ip_country)}` : ''}` +
      (g.ip_blocked ? ' <span class="pill p-x">محظور</span>' : '') +
      `<span class="oo-acts"><button type="button" class="link" data-copy="${esc(g.ip)}">نسخ</button>` +
      `<a class="link" href="#tracking/ip-${encodeURIComponent(g.ip)}">نشاطه</a>` +
      (g.other_orders_same_ip ? `<button type="button" class="link" data-ip-orders="${esc(g.ip)}">طلبات أخرى من نفس IP (${g.other_orders_same_ip})</button>` : '') + '</span>' : '';
    const app = g.app ? [g.app.version && 'إصدار التطبيق ' + g.app.version, g.app.model, g.app.os_version && (g.platform === 'ios' ? 'iOS ' : 'Android ') + g.app.os_version].filter(Boolean).map(esc).join(' · ') : '';
    const v = g.visits;
    $('orOriginList').innerHTML =
      row('جاء الطلب من', `${PIC[g.platform] || ''} <b>${esc(g.platform_label)}</b>`) +
      (g.platform === 'web' ? row('دخل المتجر من', `<b>${esc(g.channel_label || 'دخول مباشر')}</b>${g.click ? ` <small class="mut">(${esc(g.click)})</small>` : ''}${g.referrer ? ` <small class="mut" dir="ltr">${esc(g.referrer)}</small>` : ''}${g.first_channel_label ? `<br><small class="mut">أول مرة دخل من: ${esc(g.first_channel_label)}</small>` : ''}${g.channel === 'direct' || !g.channel ? '<br><small class="mut">كتب الرابط بنفسه أو فتحه من تطبيق لا يرسل المصدر (مثل واتساب أحياناً)</small>' : ''}`) : '') +
      row('الحملة الإعلانية', utm) +
      row('أول صفحة فتحها', g.landing ? `<span dir="ltr">${esc(g.landing)}</span>${g.source_at ? ` <small class="mut">${when(g.source_at)}</small>` : ''}` : '') +
      row('الزيارات قبل الطلب', v ? `${v.count === 1 ? 'أول زيارة' : v.count + ' زيارات'}${v.count > 1 ? ` · أول زيارة ${when(v.first_at)}` : ''}<br><small class="mut">في زيارة الطلب: ${v.pages} صفحة خلال ${v.minutes < 1 ? 'أقل من دقيقة' : v.minutes + ' دقيقة'}</small> <a class="link" href="#tracking/v-${encodeURIComponent(v.visitor)}">رحلة العميل</a>` : '') +
      row('عنوان IP', ip) +
      row('الجهاز', g.device ? esc(g.device) + (g.model && g.model !== 'iPhone' ? ` <small class="mut">(${esc(g.model)})</small>` : '') + (g.bot ? ' <span class="pill p-x">متصفح آلي</span>' : '') : '') +
      row('التطبيق', app) +
      row('لغة المتصفح', g.lang ? `<span dir="ltr">${esc(g.lang.split(',')[0])}</span>` : '');
    $('orOriginUa').textContent = g.ua || '';
    $('orOrigin').querySelector('.oo-ua').hidden = !g.ua;
    if (!$('orOriginList').innerHTML.trim()) $('orOrigin').hidden = true;
  }
  $('orOriginList').addEventListener('click', async e => {
    const c = e.target.closest('[data-copy]');
    if (c) { try { await navigator.clipboard.writeText(c.dataset.copy); c.textContent = '✓ نُسخ'; setTimeout(() => { c.textContent = 'نسخ'; }, 1500); } catch (err) { /* */ } return; }
    const o = e.target.closest('[data-ip-orders]');
    if (o) { current = null; show('list'); setHash('orders'); $('orQ').value = o.dataset.ipOrders; state.page = 1; state.status = ''; load(); }
  });

  // الشحن ورقم التتبع
  const shipInfo = () => (current.carriers || []).find(c => c.code === $('osCarrier').value);
  function drawShip() {
    const s = current.shipment, f = $('orShipForm');
    f.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    $('osCarrier').innerHTML = '<option value="">— لم يُشحن بعد —</option>' + (current.carriers || []).map(c => `<option value="${c.code}">${esc(c.name)}</option>`).join('');
    $('osCarrier').value = s ? s.carrier : '';
    $('osName').value = s && s.carrier === 'other' ? s.carrier_name : '';
    $('osNum').value = s ? (s.tracking_number || '') : '';
    $('osUrl').value = s ? (s.tracking_url_manual || '') : '';
    $('osClear').hidden = !s || !canEdit;
    [...f.elements].forEach(x => { if (x.id !== 'osClear') x.disabled = !canEdit && x.type !== 'button'; });
    shipFields();
  }
  function shipFields() {
    const c = shipInfo(), code = c ? c.code : '';
    $('osNameF').hidden = code !== 'other';
    $('osNumF').hidden = $('osUrlF').hidden = !code;
    $('osNumOpt').textContent = code === 'courier' ? '(اختياري)' : '';
    $('osUrlOpt').textContent = c && c.auto_url ? '(اختياري — يُنشأ تلقائياً)' : '(اختياري)';
    const n = $('osNum').value.trim();
    $('osUrlHint').innerHTML = c && c.url && n && !$('osUrl').value.trim()
      ? `الرابط التلقائي: <a href="${esc(c.url.replace('{n}', encodeURIComponent(n)))}" target="_blank" rel="noopener" dir="ltr">تجربة الرابط ↗</a>`
      : c && !c.url && code !== 'courier' ? 'الصق رابط صفحة التتبع من موقع شركة الشحن ليظهر زر «تتبع الشحنة» للعميل.' : '';
    const via = (current.customer.email || (current.channels && current.channels.whatsapp));
    $('osNotifyRow').hidden = !code;
    $('osNotify').disabled = !via;
    $('orShipNote').hidden = !(code && $('orStatus').value === 'shipped' && current.status !== 'shipped');
  }
  function shipPayload() {
    const code = $('osCarrier').value;
    return code ? { carrier: code, name: $('osName').value.trim() || null, number: $('osNum').value.trim() || null, url: $('osUrl').value.trim() || null } : null;
  }
  function shipErrors(err) {
    const f = $('orShipForm'); let shown = false;
    f.querySelectorAll('.ferr').forEach(x => { const m = err.fields && err.fields[x.dataset.err]; x.textContent = m ? [].concat(m)[0] : ''; if (m) shown = true; });
    return shown;
  }
  ['osCarrier', 'osNum', 'osUrl'].forEach(id => $(id).addEventListener('input', shipFields));
  $('osCarrier').addEventListener('change', () => { shipFields(); if ($('osCarrier').value && $('osCarrier').value !== 'courier') $('osNum').focus(); });
  $('orStatus').addEventListener('change', shipFields);
  $('orShipForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    const shipment = shipPayload(), btn = $('osSave');
    btn.disabled = true; btn.textContent = 'جارٍ الحفظ…';
    try {
      const r = await Api.put(`admin/orders/${current.id}/shipment`, { shipment, notify: !!shipment && $('osNotify').checked && !$('osNotify').disabled });
      current = r.order; draw();
      msg($('orVMsg'), (/لم يُرسل/.test(r.message) ? '⚠ ' : '✓ ') + r.message, /لم يُرسل/.test(r.message) ? 'err' : 'ok');
    } catch (err) { if (!shipErrors(err)) msg($('orVMsg'), err.message, 'err'); }
    finally { btn.disabled = false; btn.textContent = 'حفظ معلومات الشحن'; }
  });
  $('osClear').addEventListener('click', async () => {
    if (!confirm('حذف معلومات الشحن ورقم التتبع من هذا الطلب؟')) return;
    try { const r = await Api.put(`admin/orders/${current.id}/shipment`, { shipment: null }); current = r.order; draw(); msg($('orVMsg'), '✓ ' + r.message, 'ok'); }
    catch (err) { msg($('orVMsg'), err.message, 'err'); }
  });
  async function saveDCost(v) {
    const btn = $('odcSave'), el = $('orDCost').querySelector('[data-err=delivery_cost]');
    el.textContent = ''; btn.disabled = true;
    try {
      const r = await Api.put(`admin/orders/${current.id}/delivery-cost`, { delivery_cost: v });
      current.delivery_cost = { ...current.delivery_cost, ...r.delivery_cost }; draw();
      msg($('orVMsg'), '✓ ' + r.message, 'ok');
    } catch (err) { el.textContent = err.fields?.delivery_cost?.[0] || err.message; }
    finally { btn.disabled = !canEdit; }
  }
  $('orDCost').addEventListener('submit', e => { e.preventDefault(); if (canEdit) saveDCost($('odcVal').value === '' ? null : Number($('odcVal').value)); });
  $('odcDef').addEventListener('click', () => saveDCost(current.delivery_cost.default));
  $('orBack').addEventListener('click', () => { current = null; show('list'); setHash('orders'); load(true); });
  // IMEI / السيريال لمنتجات الطلب — PUT admin/orders/{id}/serials
  $('orItems').addEventListener('click', e => {
    const f = $('orItems').querySelector('[data-sn-form]'), bar = $('orItems').querySelector('.or-sn-bar');
    if (e.target.closest('[data-sn-edit]')) { f.hidden = false; bar.hidden = true; f.querySelector('textarea')?.focus(); }
    if (e.target.closest('[data-sn-cancel]')) { f.hidden = true; bar.hidden = false; }
  });
  $('orItems').addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target, btn = f.querySelector('[type=submit]');
    f.querySelectorAll('.ferr').forEach(x => x.textContent = '');
    const ta = [...f.querySelectorAll('[data-sn]')];
    btn.disabled = true;
    try {
      const r = await Api.put(`admin/orders/${current.id}/serials`, { items: ta.map(x => ({ id: +x.dataset.sn, serials: x.value })) });
      current = r.order; draw(); msg($('orVMsg'), '✓ ' + r.message, 'ok');
    } catch (err) {
      let shown = false;
      Object.entries(err.fields || {}).forEach(([k, v]) => { const n = k.split('.')[1], el = ta[+n] && f.querySelector(`[data-err=sn${ta[+n].dataset.sn}]`); if (el) { el.textContent = v[0]; shown = true; } });
      if (!shown) msg($('orVMsg'), err.message, 'err');
    } finally { btn.disabled = false; }
  });
  $('orCustomer').addEventListener('click', e => {
    if (e.target.closest('[data-cinfo]') && current && window.CustInfo) { CustInfo.go('o', current.id); return; }
    const b = e.target.closest('[data-customer]'); if (b) location.hash = 'customers/' + b.dataset.customer;
  });

  $('orStatusForm').addEventListener('submit', async e => {
    e.preventDefault();
    const to = $('orStatus').value, el = $('orStatusForm').querySelector('[data-err=status]');
    if (to === current.status) { el.className = 'ferr'; el.textContent = 'اختر حالة مختلفة عن الحالية.'; return; }
    if ((to === 'cancelled' || to === 'refunded') && !confirm(`تغيير حالة الطلب ${current.number} إلى «${STATUS[to]}»؟`)) return;
    const btn = $('orStatusSave'); btn.disabled = true; btn.textContent = 'جارٍ التحديث…';
    try {
      const body = { status: to, note: $('orNote').value.trim() || null, notify: $('orNotify').checked && !$('orNotify').disabled };
      if (to === 'shipped' && shipPayload()) body.shipment = shipPayload();
      const r = await Api.post(`admin/orders/${current.id}/status`, body);
      current = r.order; draw();
      msg($('orVMsg'), (/لم يُرسل/.test(r.message) ? '⚠ ' : '✓ ') + r.message, /لم يُرسل/.test(r.message) ? 'err' : 'ok');
      load(true);
    } catch (err) {
      if (shipErrors(err)) { el.className = 'ferr'; el.textContent = 'راجع معلومات الشحن في البطاقة أعلاه.'; }
      else { el.className = 'ferr'; el.textContent = err.fields?.status ? [].concat(err.fields.status)[0] : err.message; }
    }
    finally { btn.disabled = false; btn.textContent = 'تحديث الحالة'; }
  });

  $('orResend').addEventListener('click', async () => {
    if (!current.customer.email && !(current.channels && current.channels.whatsapp)) { msg($('orVMsg'), 'لا يوجد بريد لهذا الطلب. أضفه من «تعديل الطلب».', 'err'); return; }
    const kind = current.status === 'new' ? 'placed' : (confirm('إرسال «تحديث الحالة الحالية»؟\nاضغط «إلغاء» لإرسال «تأكيد الطلب والفاتورة» بدلاً منه.') ? 'status' : 'placed');
    const b = $('orResend'); b.disabled = true;
    try { const r = await Api.post(`admin/orders/${current.id}/email`, { kind }); current = r.order; draw(); msg($('orVMsg'), (r.email_ok ? '✓ ' : '⚠ ') + r.message, r.email_ok ? 'ok' : 'err'); }
    catch (err) { msg($('orVMsg'), err.message, 'err'); }
    finally { b.disabled = false; }
  });

  $('orDelete').addEventListener('click', async () => {
    if (!confirm(`حذف الطلب ${current.number} نهائياً؟ لا يمكن التراجع.`)) return;
    const restock = (current.status === 'cancelled' || current.status === 'refunded') ? false : confirm('إرجاع كميات منتجات هذا الطلب إلى المخزون؟\n«موافق» = نعم، «إلغاء» = لا');
    try {
      const r = await Api.del('admin/orders/' + current.id, { restock });
      current = null; show('list'); setHash('orders'); msg($('orMsg'), '✓ ' + r.message, 'ok'); load(true);
    } catch (err) { msg($('orVMsg'), err.message, 'err'); }
  });

  // ===== إضافة / تعديل طلب =====
  let edit = null;   // { id|null, items: [...] }
  $('oeCountry').innerHTML = ['KW', 'SA', 'AE', 'QA', 'OM'].map(c => `<option value="${c}">${esc(cname(c))}</option>`).join('');
  $('oeStatus').innerHTML = ORDER.filter(s => s !== 'refunded').map(s => `<option value="${s}">${STATUS[s]}</option>`).join('');
  const kwBox = () => { const kw = $('oeCountry').value === 'KW'; $('oeBlockBox').hidden = !kw; $('oeCityBox').hidden = kw; };
  $('oeCountry').addEventListener('change', kwBox);

  function startEdit(o) {
    const a = o ? o.address || {} : {}, dl = o ? o.delivery || {} : {};
    edit = { id: o ? o.id : null, customer_id: o ? o.customer_id : null, items: o ? o.edit_items.map(i => ({ ...i })) : [] };
    $('oeTitle').textContent = o ? `تعديل الطلب #${o.number}` : 'طلب جديد';
    $('oeSub').textContent = o ? 'عدّل المنتجات والكميات والأسعار والعنوان. المخزون يتعدّل تلقائياً حسب الفرق.' : 'أضف طلباً يدوياً (مثلاً طلب عبر الهاتف أو واتساب). الكميات تُخصم من المخزون.';
    $('oeName').value = o ? o.customer.name : ''; $('oePhone').value = o ? o.customer.phone : ''; $('oeEmail').value = o ? o.customer.email || '' : '';
    $('oeCountry').value = o ? o.country : 'KW';
    $('oeGov').value = a.governorate || ''; $('oeCity').value = a.city || ''; $('oeArea').value = a.area || ''; $('oeBlock').value = a.block || '';
    $('oeStreet').value = a.street || ''; $('oeAvenue').value = a.avenue || ''; $('oeBuilding').value = a.building || '';
    $('oeFee').value = o ? o.shipping_fee : 0; $('oeDisc').value = o ? o.discount : 0;
    $('oeDelLabel').value = dl.label || ''; $('oeDelEta').value = dl.eta || '';
    $('oePay').value = o ? o.payment_status : 'pending';
    $('oeStatusBox').hidden = !!o; $('oeStatus').value = 'new';
    $('oeCNotes').value = o ? o.notes || '' : ''; $('oeANotes').value = o ? o.admin_notes || '' : '';
    $('oeNotify').checked = true;
    $('oeNotifyLbl').textContent = o ? 'إرسال الفاتورة المعدّلة إلى بريد العميل' : 'إرسال تأكيد الطلب والفاتورة إلى بريد العميل';
    $('oeMsgBox').hidden = !o; $('oeMsgCust').value = '';
    $('oeCustQ').value = ''; $('oeProdQ').value = '';
    linked();
    $('orEdit').querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    msg($('oeMsg'), '');
    kwBox(); drawItems();
    show('edit');
    setHash(o ? `orders/${o.id}/edit` : 'orders/new');
  }
  function linked() { $('oeLinked').hidden = !edit.customer_id; $('oeLinked').innerHTML = edit.customer_id ? `مرتبط بحساب عميل · <button type="button" class="link" id="oeUnlink">إلغاء الربط</button>` : ''; }
  $('oeLinked').addEventListener('click', e => { if (e.target.id === 'oeUnlink') { edit.customer_id = null; linked(); } });

  function drawItems() {
    $('oeItems').innerHTML = edit.items.length ? edit.items.map((i, n) => `
      <div class="oe-item" data-n="${n}">
        <span class="or-img">${i.image ? `<img src="${esc(i.image)}" alt="">` : ''}</span>
        <span class="oe-iname">${i.variant_id ? `<b>${esc(i.name)}</b>${i.variant ? `<small>${esc(i.variant)}</small>` : ''}<small dir="ltr">${esc(i.sku || '')}</small>${i.external ? '<small>منتج خارجي</small>' : i.stock !== null && i.stock !== undefined ? `<small>المخزون: ${i.stock}</small>` : ''}` : `<input class="fi" data-f="name" value="${esc(i.name)}" placeholder="اسم المنتج" aria-label="اسم المنتج">`}</span>
        <label class="oe-num"><small>السعر</small><input class="fi ltr" data-f="price" type="number" min="0" step="0.001" value="${i.price}" inputmode="decimal"></label>
        <label class="oe-num oe-qty"><small>الكمية</small><input class="fi ltr" data-f="qty" type="number" min="1" max="999" step="1" value="${i.qty}" inputmode="numeric"></label>
        <b class="oe-itotal">${kwd(num(i.price) * (parseInt(i.qty, 10) || 0))}</b>
        <button type="button" class="cbtn danger" data-rm="${n}" aria-label="حذف المنتج">✕</button>
      </div>`).join('') : '<p class="note">لم تُضف منتجات بعد. ابحث عن منتج بالأعلى.</p>';
    totals();
  }
  function totals() {
    const sub = edit.items.reduce((s, i) => s + num(i.price) * (parseInt(i.qty, 10) || 0), 0);
    const disc = Math.min(num($('oeDisc').value), sub), fee = num($('oeFee').value);
    $('oeTotals').innerHTML = sumHtml(sub, disc, fee, sub - disc + fee);
  }
  $('oeItems').addEventListener('input', e => {
    const row = e.target.closest('[data-n]'); if (!row) return;
    const it = edit.items[+row.dataset.n], f = e.target.dataset.f;
    it[f] = e.target.value;
    row.querySelector('.oe-itotal').textContent = kwd(num(it.price) * (parseInt(it.qty, 10) || 0));
    totals();
  });
  $('oeItems').addEventListener('click', e => { const b = e.target.closest('[data-rm]'); if (b) { edit.items.splice(+b.dataset.rm, 1); drawItems(); } });
  ['oeFee', 'oeDisc'].forEach(id => $(id).addEventListener('input', totals));
  $('oeManual').addEventListener('click', () => { edit.items.push({ product_id: null, variant_id: null, name: '', price: 0, qty: 1, image: null }); drawItems(); $('oeItems').querySelector('.oe-item:last-child [data-f=name]')?.focus(); });

  // البحث عن منتج / عميل
  function searchBox(input, box, url, render, pick) {
    let t = null, list = [];
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 1) { box.hidden = true; return; }
      t = setTimeout(async () => {
        try {
          list = await url(q);
          box.innerHTML = list.length ? list.map((x, i) => `<button type="button" data-i="${i}">${render(x)}</button>`).join('') : '<p class="note">لا توجد نتائج</p>';
          box.hidden = false;
        } catch (e) { box.hidden = true; }
      }, 250);
    });
    box.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (!b) return; pick(list[+b.dataset.i]); box.hidden = true; input.value = ''; });
    document.addEventListener('click', e => { if (!box.contains(e.target) && e.target !== input) box.hidden = true; });
  }
  searchBox($('oeProdQ'), $('oeProdRes'), async q => (await Api.get('admin/orders/products?q=' + encodeURIComponent(q))).products,
    p => `<span class="or-img">${p.image ? `<img src="${esc(p.image)}" alt="">` : ''}</span><span><b>${esc(p.name)}</b>${p.variant ? `<small>${esc(p.variant)}</small>` : ''}<small dir="ltr">${esc(p.sku)}</small></span><span class="oe-r-meta">${kwd(p.price)}<small class="${p.stock ? '' : 'or-warn'}">${p.external ? (p.stock ? 'منتج خارجي' : 'غير متوفر') : p.stock ? 'المخزون ' + p.stock : 'نفد'}${p.visible ? '' : ' · مخفي'}</small></span>`,
    p => {
      const ex = edit.items.find(i => i.variant_id === p.variant_id);
      if (ex) ex.qty = (parseInt(ex.qty, 10) || 0) + 1;
      else edit.items.push({ product_id: p.product_id, variant_id: p.variant_id, name: p.name, variant: p.variant, sku: p.sku, price: p.price, qty: 1, image: p.image, stock: p.stock, external: p.external });
      drawItems();
    });
  searchBox($('oeCustQ'), $('oeCustRes'), async q => (await Api.get('admin/customers?q=' + encodeURIComponent(q))).customers,
    c => `<span><b>${esc(c.name)}</b><small>${esc(c.email)}</small></span><span class="oe-r-meta" dir="ltr">${esc(c.phone || '')}</span>`,
    c => {
      const dial = (typeof COUNTRIES !== 'undefined' && COUNTRIES.find(x => x.code === c.phone_country)?.dial) || '';
      edit.customer_id = c.id; $('oeName').value = c.name; $('oeEmail').value = c.email;
      if (c.phone) $('oePhone').value = '+' + String(dial).replace(/\D/g, '') + c.phone;
      linked();
    });

  $('orEdit').addEventListener('submit', async e => {
    e.preventDefault();
    $('orEdit').querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    if (!edit.items.length) { $('orEdit').querySelector('[data-err=items]').textContent = 'أضف منتجاً واحداً على الأقل.'; return; }
    const body = {
      customer_id: edit.customer_id || null,
      name: $('oeName').value.trim(), phone: $('oePhone').value.trim(), email: $('oeEmail').value.trim() || null,
      country: $('oeCountry').value, governorate: $('oeGov').value.trim() || null, city: $('oeCity').value.trim() || null,
      area: $('oeArea').value.trim(), block: $('oeBlock').value.trim() || null, street: $('oeStreet').value.trim() || null,
      avenue: $('oeAvenue').value.trim() || null, building: $('oeBuilding').value.trim() || null,
      items: edit.items.map(i => ({ id: edit.id ? i.id || null : null, product_id: i.product_id || null, variant_id: i.variant_id || null, name: String(i.name || '').trim() || 'منتج', price: num(i.price), qty: parseInt(i.qty, 10) || 1 })),
      shipping_fee: num($('oeFee').value), discount: num($('oeDisc').value),
      delivery_label: $('oeDelLabel').value.trim() || null, delivery_eta: $('oeDelEta').value.trim(),
      payment_status: $('oePay').value, status: edit.id ? null : $('oeStatus').value,
      customer_notes: $('oeCNotes').value.trim() || null, admin_notes: $('oeANotes').value.trim() || null,
      customer_message: $('oeMsgCust').value.trim() || null,
      notify: $('oeNotify').checked && (!!$('oeEmail').value.trim() || !!(current && current.channels && current.channels.whatsapp))
    };
    const btn = $('oeSave'); btn.disabled = true; msg($('oeMsg'), 'جارٍ الحفظ…');
    try {
      const r = await Api.post(edit.id ? 'admin/orders/' + edit.id : 'admin/orders', body);
      current = r.order; edit = null; show('view'); setHash('orders/' + current.id); draw();
      msg($('orVMsg'), (/لم يُرسل/.test(r.message) ? '⚠ ' : '✓ ') + r.message, /لم يُرسل/.test(r.message) ? 'err' : 'ok');
      load(true);
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => {
        const key = k.startsWith('items') ? 'items' : k;
        const el = $('orEdit').querySelector(`[data-err="${key}"]`); if (el) el.textContent = [].concat(v)[0];
      });
      msg($('oeMsg'), err.fields ? 'راجع الحقول المعلّمة.' : err.message, 'err');
    } finally { btn.disabled = false; }
  });
  const leaveEdit = () => { if (edit && edit.id && current) { show('view'); setHash('orders/' + current.id); } else { show('list'); setHash('orders'); } edit = null; };
  $('oeBack').addEventListener('click', leaveEdit);
  $('oeCancel').addEventListener('click', leaveEdit);
  $('orAdd').addEventListener('click', () => startEdit(null));
  $('orEditBtn').addEventListener('click', () => startEdit(current));
  // طباعة الفاتورة PDF: على الكمبيوتر تفتح نافذة الطباعة مباشرة، وعلى الجوال تُفتح الفاتورة (فيها زر الطباعة والمشاركة)
  $('orPrint').addEventListener('click', () => {
    if (!current) return;
    const url = `/api/admin/orders/${current.id}/invoice.pdf`;
    if (matchMedia('(pointer: coarse)').matches) { window.open(url, '_blank', 'noopener'); return; }
    const btn = $('orPrint'), old = btn.textContent;
    btn.disabled = true; btn.textContent = 'جارٍ تجهيز الفاتورة…';
    document.getElementById('orPrintFrame')?.remove();
    const f = Object.assign(document.createElement('iframe'), { id: 'orPrintFrame', src: url, title: 'الفاتورة' });
    f.style.cssText = 'position:fixed;width:1px;height:1px;opacity:0;border:0;bottom:0;left:0';
    const done = () => { btn.disabled = false; btn.textContent = old; };
    const timer = setTimeout(() => { done(); window.open(url, "_blank", "noopener"); }, 8000);
    f.onload = () => {
      clearTimeout(timer);
      setTimeout(() => {
        try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { window.open(url, '_blank', 'noopener'); }
        done();
      }, 400);
    };
    document.body.appendChild(f);
  });

  // ===== الصلاحيات، الروابط المباشرة، والتحديث التلقائي =====
  function applyRole(admin) { canEdit = admin.role !== 'staff'; $('orAdd').hidden = !canEdit; if (current) draw(); }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => { applyRole(e.detail); load(true); });
  function route(sub) {
    if (!sub) return;
    if (sub === 'new') { if (canEdit) startEdit(null); return; }
    const id = parseInt(sub, 10);
    if (id) open(id);
  }
  document.addEventListener('dash:open', e => { if (e.detail.view === 'orders') route(e.detail.id); });
  document.addEventListener('dash:view', e => {
    if (e.detail !== 'orders') return;
    const sub = location.hash.split('/')[1];
    if (!sub) { show('list'); }
    load();
  });
  // رابط مباشر عند فتح اللوحة: dashboard.html#orders/15
  const initial = location.hash.slice(1).split('/');
  if (initial[0] === 'orders' && initial[1]) route(initial[1]);
  clearInterval(poll);
  poll = setInterval(() => { if (!document.hidden && !$('orList').hidden && !$('orders').hidden) load(true); else if (!document.hidden) Api.get('admin/orders?status=new').then(r => newCount(r.counts.new)).catch(() => {}); }, 30000);
  if (window.AdminMe) load(true);
})();
