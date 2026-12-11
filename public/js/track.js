// صفحة «تتبع طلبك» (/track): برقم الطلب + الجوال أو البريد، أو برمز تحقق على الجوال (واتساب) أو البريد
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const money = (n, cur) => `${Number(n || 0).toFixed(3)} ${cur === 'KWD' || !cur ? 'د.ك' : esc(cur)}`;
  const date = d => new Date(d).toLocaleDateString('ar-KW', { year: 'numeric', month: 'long', day: 'numeric' });
  const say = (form, text, type) => { const m = form.querySelector('.form-msg'); m.textContent = text || ''; m.className = 'form-msg' + (text ? ' show ' + (type || 'bad') : ''); };
  const busy = (form, on) => { const b = form.querySelector('button[type=submit]'); b.disabled = on; };
  if (typeof Api === 'undefined') return;

  // الجوال (مع رمز الدولة) أو البريد، حسب الخيار الظاهر في النموذج
  function contactOf(form) {
    const phoneField = form.querySelector('[data-method-field="phone"]');
    if (phoneField && !phoneField.hidden) {
      const w = phoneField.querySelector('.phone-field'), c = w.country(), v = w.querySelector('input').value.trim();
      if (!v) return { error: 'اكتب رقم الجوال.', el: w.querySelector('input') };
      if (!w.isValid()) return { error: `رقم الجوال في ${c.name} يتكون من ${c.len} أرقام ويبدأ بـ ${c.starts}.`, el: w.querySelector('input') };
      return { value: w.fullNumber() };
    }
    const input = form.querySelector('[data-method-field="email"] input'), v = input.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return { error: v ? 'البريد الإلكتروني غير صحيح.' : 'اكتب البريد الإلكتروني.', el: input };
    return { value: v };
  }

  // التبويبات
  function show(name) {
    document.querySelectorAll('.tk-tab').forEach(t => { const on = t.dataset.tk === (name === 'code' ? 'contact' : name); t.classList.toggle('active', on); t.setAttribute('aria-selected', on); });
    document.querySelectorAll('.tk-form').forEach(f => f.classList.toggle('active', f.dataset.tkForm === name));
  }
  document.querySelectorAll('.tk-tab').forEach(t => t.addEventListener('click', () => show(t.dataset.tk === 'contact' && sentTo ? 'code' : t.dataset.tk)));

  // رقم الطلب من الرابط (/track?n=482915) — من صفحة الطلب عند انتهاء الرابط
  const qs = new URLSearchParams(location.search);
  if (qs.get('n')) { $('tkOrder').value = qs.get('n').replace(/[^\d\-A-Za-z]/g, '').slice(0, 30); }

  function results(list) {
    $('tkList').innerHTML = list.map(o => `<li class="tk-item">
      <div class="tk-item-h"><b dir="ltr">#${esc(o.number)}</b><span class="od-pill st-${esc(o.status)}">${esc(o.status_ar)}</span></div>
      <div class="tk-item-m"><span>${date(o.created_at)}</span><span>${o.items} ${o.items === 1 ? 'منتج' : o.items === 2 ? 'منتجان' : o.items <= 10 ? 'منتجات' : 'منتجاً'}</span><b>${money(o.total, o.currency)}</b></div>
      ${o.shipment ? `<div class="tk-ship">🚚 <span>${o.shipment.is_courier ? 'مع مندوب المتجر' : esc(o.shipment.carrier_name)}${o.shipment.tracking_number ? ` · رقم التتبع <bdi dir="ltr">${esc(o.shipment.tracking_number)}</bdi>` : ''}</span>${o.shipment.tracking_url ? `<a href="${esc(o.shipment.tracking_url)}" target="_blank" rel="noopener">تتبع الشحنة ↗</a>` : ''}</div>` : ''}
      <a class="btn-yellow tk-open" href="${esc(o.url)}">عرض الطلب والفاتورة</a>
    </li>`).join('');
    $('tkResults').hidden = false;
    $('tkResults').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // 1) رقم الطلب + الجوال أو البريد ← نفتح صفحة الطلب مباشرة
  $('tkOrderForm').addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.currentTarget, order = $('tkOrder').value.trim(), ct = contactOf(f);
    if (!order) { say(f, 'اكتب رقم الطلب.'); $('tkOrder').focus(); return; }
    if (ct.error) { say(f, ct.error); ct.el.focus(); return; }
    const contact = ct.value;
    say(f, ''); busy(f, true);
    try {
      const r = await Api.post('track-order/lookup', { order, contact });
      say(f, 'تم العثور على طلبك… جارٍ فتحه.', 'ok');
      location.href = r.orders[0].url;
    } catch (err) { say(f, err.message); busy(f, false); }
  });

  // 2) الجوال أو البريد ← رمز تحقق
  let sentTo = '', timer = null;
  function countdown(sec) {
    clearInterval(timer);
    const b = $('tkResend');
    b.disabled = true;
    const tick = () => {
      if (sec <= 0) { b.textContent = 'إعادة إرسال الرمز'; b.disabled = false; clearInterval(timer); return; }
      b.textContent = `إعادة إرسال الرمز (${sec--})`;
    };
    tick(); timer = setInterval(tick, 1000);
  }
  async function send(form) {
    let contact = sentTo;
    if (!contact) {
      const ct = contactOf(form);
      if (ct.error) { say(form, ct.error); ct.el.focus(); return; }
      contact = ct.value;
    }
    say(form, ''); busy(form, true);
    try {
      const r = await Api.post('track-order/send', { contact });
      sentTo = contact;
      $('tkSent').textContent = r.message;
      $('tkCode').value = '';
      say($('tkCodeForm'), '');
      show('code');
      countdown(60);
      setTimeout(() => $('tkCode').focus(), 50);
    } catch (err) { say(form, err.message); }
    busy(form, false);
  }
  $('tkSendForm').addEventListener('submit', e => { e.preventDefault(); sentTo = ''; send(e.currentTarget); });
  $('tkResend').addEventListener('click', () => send($('tkCodeForm')));
  $('tkChange').addEventListener('click', () => { sentTo = ''; clearInterval(timer); show('contact'); $('tkSendForm').querySelector('.field:not([hidden]) input').focus(); });
  // نص التلميح حسب الخيار (واتساب للجوال، البريد للبريد)
  $('tkSendForm').querySelectorAll('.method-link').forEach(l => l.addEventListener('click', () => {
    $('tkHint').textContent = l.dataset.methodTo === 'email' ? 'سنرسل لك رمز تحقق من 6 أرقام على بريدك الإلكتروني.' : 'سنرسل لك رمز تحقق من 6 أرقام على واتساب.';
  }));
  $('tkCode').addEventListener('input', e => {
    e.target.value = e.target.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, '').slice(0, 6);
    if (e.target.value.length === 6) $('tkCodeForm').requestSubmit();
  });
  $('tkCodeForm').addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.currentTarget, code = $('tkCode').value.trim();
    if (code.length !== 6) { say(f, 'اكتب الرمز المكوّن من 6 أرقام.'); return; }
    say(f, ''); busy(f, true);
    try {
      const r = await Api.post('track-order/verify', { contact: sentTo, code });
      say(f, r.orders.length ? 'تم التحقق ✓' : 'لا توجد طلبات.', 'ok');
      results(r.orders);
    } catch (err) { say(f, err.message); }
    busy(f, false);
  });

  // العميل المسجّل: رابط مباشر لطلباته
  document.addEventListener('customer:ready', e => {
    if (e.detail) $('tkLogin').innerHTML = 'أنت مسجّل الدخول — <a href="/account#orders" class="link">اعرض كل طلباتك</a>.';
  });
  document.addEventListener('customer:login', () => {
    $('tkLogin').innerHTML = 'تم تسجيل الدخول — <a href="/account#orders" class="link">اعرض كل طلباتك</a>.';
  });
})();
