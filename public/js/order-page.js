// صفحة «تم الطلب بنجاح»: حالة الطلب، التوصيل المتوقع، عنوان الشحن، والفاتورة (قابلة للطباعة)
// الرابط: /order?n=482915&k=مفتاح الطلب (يصل للعميل بعد تأكيد الطلب)
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = n => `${Number(n || 0).toFixed(3)} د.ك`;
  const day = (d, opts) => new Date(d.length === 10 ? d + 'T12:00:00' : d).toLocaleDateString('ar-KW', opts || { weekday: 'long', day: 'numeric', month: 'long' });
  const dateTime = d => new Date(d).toLocaleString('ar-KW', { year: 'numeric', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  const STEPS = [['new', 'تم الطلب'], ['processing', 'جاري التجهيز'], ['shipped', 'تم الشحن'], ['completed', 'مكتمل']];
  const NOTES = {
    on_hold: 'طلبك معلّق مؤقتاً. سنتواصل معك لاستكمال الطلب.',
    cancelled: 'تم إلغاء هذا الطلب. للاستفسار تواصل معنا.',
    refunded: 'تم استرجاع مبلغ هذا الطلب.'
  };

  function addressLines(a) {
    return [
      a.recipient,
      a.phone && `<span dir="ltr">${esc(a.phone)}</span>`,
      [a.country_name, a.governorate, a.city, a.area].filter(Boolean).map(esc).join('، '),
      [a.block && `قطعة ${a.block}`, a.street && `شارع ${a.street}`, a.avenue && `جادة ${a.avenue}`, a.building && `منزل ${a.building}`].filter(Boolean).map(esc).join('، ')
    ].filter(Boolean).map((l, i) => i === 0 ? `<b>${esc(l)}</b>` : l).join('<br>');
  }

  function deliveryText(dl, status) {
    if (status === 'completed') return 'تم توصيل الطلب';
    if (status === 'cancelled' || status === 'refunded') return '—';
    if (!dl || !dl.date_to) return dl && dl.eta ? dl.eta : 'سنتواصل معك لتحديد موعد التوصيل';
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kuwait' });
    const tomorrow = new Date(Date.now() + 864e5).toLocaleDateString('en-CA', { timeZone: 'Asia/Kuwait' });
    const name = d => d === today ? 'اليوم' : d === tomorrow ? 'غداً' : day(d);
    if (dl.by && dl.date_to === today) return `اليوم قبل ${new Date(dl.by).toLocaleTimeString('ar-KW', { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Kuwait' })}`;
    return dl.date_from && dl.date_from !== dl.date_to ? `بين ${name(dl.date_from)} و${name(dl.date_to)}` : name(dl.date_to);
  }

  function draw(o) {
    const a = o.address || {}, dl = o.delivery || {};
    const fresh = Date.now() - new Date(o.created_at).getTime() < 864e5;
    document.title = `${fresh ? 'تم الطلب' : 'الطلب'} ${o.number} | ${o.store.name}`;
    if (!fresh) $('odTitle').textContent = 'تفاصيل طلبك';
    const first = (o.customer.name || '').trim().split(/\s+/)[0];
    $('odThanks').textContent = fresh ? `شكراً${first ? ' ' + first : ''}! استلمنا طلبك وسنتواصل معك على رقمك لتأكيد التوصيل.` : `مرحباً${first ? ' ' + first : ''}، هذه حالة طلبك وتفاصيله وفاتورته.`;
    $('odNumber').textContent = '#' + o.number;

    // حالة الطلب
    $('odPill').textContent = o.status_ar;
    $('odPill').className = 'od-pill st-' + o.status;
    const stopped = NOTES[o.status];
    const idx = STEPS.findIndex(s => s[0] === o.status);
    const at = st => o.history.find(h => h.status === st)?.at;
    $('odTrack').hidden = !!stopped && o.status !== 'on_hold';
    $('odTrack').innerHTML = STEPS.map(([k, t], i) => {
      const cls = i < idx || (i === idx && k === 'completed') ? 'done' : i === idx ? 'now' : (o.status === 'on_hold' && i === 0 ? 'done' : '');
      return `<li class="${cls}"><span class="od-dot"></span><b>${t}</b>${at(k) ? `<small>${dateTime(at(k))}</small>` : ''}</li>`;
    }).join('');
    $('odStatusNote').hidden = !stopped;
    $('odStatusNote').textContent = stopped || '';
    $('odStatusNote').className = 'od-note st-' + o.status;

    // الشحن ورقم التتبع
    const sh = o.shipment;
    $('odShip').hidden = !sh || o.status === 'cancelled' || o.status === 'refunded';
    if (sh) {
      $('odShip').innerHTML = `<span class="od-ship-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M2 7h12v9H2zM14 10h4l3 3v3h-7z"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/></svg></span>
        <div class="od-ship-b">
          <small>${sh.is_courier ? 'الشحن' : 'شركة الشحن'}</small>
          <b>${sh.is_courier ? 'مع مندوب المتجر' : esc(sh.carrier_name)}</b>
          ${sh.tracking_number ? `<span class="od-ship-n">رقم التتبع: <bdi dir="ltr">${esc(sh.tracking_number)}</bdi>
            <button type="button" class="od-copy" data-copy="${esc(sh.tracking_number)}" aria-label="نسخ رقم التتبع"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg></button></span>` : ''}
        </div>
        ${sh.tracking_url ? `<a class="btn-yellow od-ship-go" href="${esc(sh.tracking_url)}" target="_blank" rel="noopener">تتبع الشحنة ↗</a>` : ''}`;
    }
    $('invShipViaBox').hidden = !sh;
    $('invShipVia').innerHTML = sh ? `<b>${sh.is_courier ? 'مندوب المتجر' : esc(sh.carrier_name)}</b>${sh.tracking_number ? `<br>رقم التتبع: <bdi dir="ltr">${esc(sh.tracking_number)}</bdi>` : ''}` : '';

    // التوصيل والعنوان
    $('odDate').textContent = deliveryText(dl, o.status);
    $('odMethod').textContent = [dl.label, dl.eta].filter(Boolean).join(' · ');
    $('odAddress').innerHTML = addressLines(a);

    // الفاتورة
    const s = o.store;
    if (s.logo) { $('invLogo').innerHTML = `<img src="${esc(s.logo)}" alt="${esc(s.name)}">`; $('invLogo').classList.add('has-img'); }
    else $('invLogo').textContent = (s.name || 'م').trim().charAt(0);
    $('invStore').textContent = s.name;
    $('invStoreContact').innerHTML = [s.phone && `<span dir="ltr">${esc(s.phone)}</span>`, s.email && esc(s.email), esc(String(s.url).replace(/^https?:\/\//, '').replace(/\/$/, ''))].filter(Boolean).join(' · ');
    $('invFootContact').innerHTML = $('invStoreContact').innerHTML;
    $('invNumber').textContent = o.number;
    $('invDate').textContent = dateTime(o.created_at);
    $('invBill').innerHTML = [`<b>${esc(o.customer.name)}</b>`, `<span dir="ltr">${esc(o.customer.phone)}</span>`, o.customer.email && esc(o.customer.email)].filter(Boolean).join('<br>');
    $('invShip').innerHTML = addressLines({ ...a, recipient: null, phone: null });
    $('invPay').innerHTML = `<b>${esc(o.payment_label)}</b><br><span class="inv-paystate ${o.payment_status === 'paid' ? 'paid' : ''}">${esc(o.payment_status_ar)}</span>`;
    $('invItems').innerHTML = o.items.map(i => `<tr>
      <td class="inv-c-prod"><span class="inv-prod">${i.image ? `<img src="${esc(i.image)}" alt="">` : '<i></i>'}<span>${i.slug ? `<a href="/p/${encodeURIComponent(i.slug)}">${esc(i.name)}</a>` : esc(i.name)}${i.variant ? `<small>${esc(i.variant)}</small>` : ''}<small dir="ltr" class="inv-sku">${esc(i.sku)}</small></span></span></td>
      <td data-l="السعر">${kwd(i.price)}</td>
      <td data-l="الكمية">${i.qty}</td>
      <td class="inv-c-total" data-l="الإجمالي">${kwd(i.total)}</td>
    </tr>`).join('');
    $('invSubtotal').textContent = kwd(o.subtotal);
    $('invDiscRow').hidden = !o.discount;
    $('invCoupon').textContent = o.coupon ? `(${o.coupon})` : '';
    $('invDiscount').textContent = `− ${kwd(o.discount)}`;
    $('invShipFee').textContent = o.shipping_fee ? kwd(o.shipping_fee) : 'مجاني';
    $('invTotalLbl').textContent = o.payment_method === 'cod' && o.payment_status !== 'paid' ? 'المبلغ المطلوب عند الاستلام' : 'الإجمالي';
    $('invTotal').textContent = kwd(o.total);
    $('invNotes').hidden = !o.notes;
    $('invNotes').innerHTML = o.notes ? `<b>ملاحظات:</b> ${esc(o.notes)}` : '';

    if (window.Customer) $('odMine').hidden = false;
    $('odLoading').hidden = true;
    $('odBody').hidden = false;
    requestAnimationFrame(() => document.body.classList.add('od-in'));
  }

  function fail(msg) {
    $('odLoading').hidden = true;
    $('odError').hidden = false;
    if (msg) $('odErrorText').textContent = msg;
  }

  $('odPrint').addEventListener('click', () => window.print());
  $('odShip').addEventListener('click', async e => {
    const b = e.target.closest('[data-copy]'); if (!b) return;
    try { await navigator.clipboard.writeText(b.dataset.copy); b.classList.add('ok'); setTimeout(() => b.classList.remove('ok'), 1500); } catch (err) { /* */ }
  });
  $('odCopy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText($('odNumber').textContent.replace('#', '')); $('odCopy').classList.add('ok'); setTimeout(() => $('odCopy').classList.remove('ok'), 1500); } catch (e) { /* */ }
  });
  document.addEventListener('customer:ready', e => { if (e.detail) $('odMine').hidden = false; });

  const qs = new URLSearchParams(location.search);
  const n = qs.get('n'), k = qs.get('k');
  if (!n || !k || typeof Api === 'undefined') { fail(); return; }
  // تحميل خفيف قبل عرض الطلب
  const pdf = `/api/orders/invoice.pdf?n=${encodeURIComponent(n)}&k=${encodeURIComponent(k)}`;
  $('odPdf').href = $('invPdf').href = pdf + '&download=1';
  $('invPdfView').href = pdf;
  const minWait = new Promise(r => setTimeout(r, 700));
  let gateNumber = '';
  function load() {
    return Api.get(`orders/view?n=${encodeURIComponent(n)}&k=${encodeURIComponent(k)}`)
      .then(async r => { await minWait; $('odGate').hidden = true; draw(r.order); })
      .catch(async e => {
        await minWait;
        if (e.status === 403 && e.code === 'order_link_expired') return gate();
        fail(e.status === 404 ? 'الطلب غير موجود أو الرابط غير صحيح.' : 'تعذّر الاتصال. تحقق من الإنترنت ثم حدّث الصفحة.');
      });
  }

  // الجوال (مع رمز الدولة) أو البريد المستخدم في الطلب
  function gateContact(form) {
    const pf = form.querySelector('[data-method-field="phone"]');
    if (!pf.hidden) {
      const w = pf.querySelector('.phone-field'), c = w.country(), input = w.querySelector('input');
      if (!input.value.trim()) return { error: 'اكتب رقم الجوال المستخدم في الطلب.', el: input };
      if (!w.isValid()) return { error: `رقم الجوال في ${c.name} يتكون من ${c.len} أرقام ويبدأ بـ ${c.starts}.`, el: input };
      return { value: w.fullNumber() };
    }
    const input = form.querySelector('[data-method-field="email"] input'), v = input.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return { error: v ? 'البريد الإلكتروني غير صحيح.' : 'اكتب البريد الإلكتروني المستخدم في الطلب.', el: input };
    return { value: v };
  }

  // بعد 24 ساعة من الطلب: لا يفتح الرابط إلا بتسجيل الدخول أو التحقق بالجوال/البريد المستخدم في الطلب
  function gate() {
    gateNumber = n;
    $('odLoading').hidden = true;
    $('odGate').hidden = false;
    $('odGateNum').textContent = '#' + n;
    $('odGateTrack').href = '/track?n=' + encodeURIComponent(n);
    if (window.Customer) $('odGateLogin').hidden = true;   // مسجّل لكن الطلب ليس من حسابه
    setTimeout(() => $('odGatePhone').focus(), 50);
  }
  $('odGateForm').addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.currentTarget, msg = f.querySelector('.form-msg'), btn = f.querySelector('button[type=submit]');
    const say = (t, type) => { msg.textContent = t || ''; msg.className = 'form-msg' + (t ? ' show ' + (type || 'bad') : ''); };
    const ct = gateContact(f);
    if (ct.error) { say(ct.error); ct.el.focus(); return; }
    const contact = ct.value;
    btn.disabled = true; say('');
    try {
      await Api.post('track-order/lookup', { order: gateNumber, contact });
      say('تم التحقق ✓', 'ok');
      await load();
    } catch (err) { say(err.message); }
    btn.disabled = false;
  });
  // سجّل دخوله من النافذة المنبثقة: نحاول مرة أخرى (يفتح إذا كان الطلب من حسابه)
  document.addEventListener('customer:login', () => {
    if ($('odGate').hidden) return;
    load().then(() => {
      if (!$('odGate').hidden) { const m = $('odGateForm').querySelector('.form-msg'); m.textContent = 'هذا الطلب ليس مرتبطاً بحسابك. أدخل الجوال أو البريد المستخدم في الطلب.'; m.className = 'form-msg show bad'; $('odGateLogin').hidden = true; }
    });
  });
  load();
})();
