// صفحة المنتج: تقييمات العملاء (المشترون فقط، وتُنشر بعد موافقة المتجر)
(function () {
  const x = window.__PRODUCT__;
  const $ = id => document.getElementById(id);
  if (!x || !x.rating || !$('reviews')) return;   // التقييمات متوقفة من لوحة التحكم

  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const num = n => Number(n).toLocaleString('ar-KW', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const date = d => new Date(d).toLocaleDateString('ar-KW-u-nu-latn', { year: 'numeric', month: 'long', day: 'numeric' });
  const word = n => n === 1 ? 'تقييم واحد' : n === 2 ? 'تقييمان' : n >= 3 && n <= 10 ? `${n} تقييمات` : `${n.toLocaleString('ar-KW')} تقييم`;
  // داخل القسم أرقام إنجليزية مثل نسب الأشرطة. وnum و word للنجوم بجانب الاسم (نفس ما يرسمه الخادم)
  const words = n => n > 10 ? `${n.toLocaleString('en')} تقييم` : word(n);
  const LABELS = { 1: 'سيئ', 2: 'مقبول', 3: 'جيد', 4: 'جيد جداً', 5: 'ممتاز' };
  // نجوم بنسبة دقيقة (مثلاً 4.3 = أربع نجوم وثلث)
  const stars = (v, label = true) => `<span class="rv-stars-in" style="--p:${Math.max(0, Math.min(5, v)) / 5 * 100}%"${label ? ` role="img" aria-label="${num(v)} من 5 نجوم"` : ' aria-hidden="true"'}></span>`;

  let sort = 'new', page = 1, pages = 1, total = 0, count = 0, me = null, editing = null;
  let open = false;    // القائمة: أول 3 تقييمات، والباقي بزر «عرض كل التقييمات»
  let want = false;    // ضغط «قيّم المنتج» وهو غير مسجّل: نفتح له النموذج بعد الدخول

  // ===== النجوم بجانب اسم المنتج =====
  function headerRating(s) {
    const r = $('pdRate');
    r.hidden = false;
    r.innerHTML = s.count
      ? `<span class="rv-stars">${stars(s.average)}</span><b>${num(s.average)}</b><span class="pd-rate-n">(${word(s.count)})</span>`
      : '<span class="rv-stars">' + stars(0, false) + '</span><span class="pd-rate-n">لا توجد تقييمات بعد</span>';
  }
  headerRating(x.rating);

  // ===== الملخص =====
  function drawSummary(s) {
    headerRating(s);
    count = s.count;
    $('rvSum').hidden = !count;   // بدون تقييمات: لا أرقام ولا أشرطة فاضية، سطر «كن أول من يقيّم» فقط (drawMe)
    $('rvAvgStars').innerHTML = stars(s.average);
    $('rvAvg').textContent = Number(s.average).toFixed(1);
    $('rvTotal').textContent = words(count);
    $('rvDist').innerHTML = [5, 4, 3, 2, 1].map(n => {
      const c = (s.distribution || {})[n] || 0, pct = count ? Math.round(c / count * 100) : 0;
      return `<li><span>${n}<span class="sr"> ${n === 1 ? 'نجمة' : n === 2 ? 'نجمتان' : 'نجوم'}</span></span><i aria-hidden="true"><b style="width:${pct}%"></b></i><span dir="ltr">${pct}%</span></li>`;
    }).join('');
    document.dispatchEvent(new CustomEvent('reviews:summary', { detail: s }));   // تصميم «عصري» (product-modern.js)
  }

  // ===== حالة العميل: يستطيع التقييم؟ =====
  function drawMe() {
    const box = $('rvMe');
    const m = me || { reason: 'login' };
    if (m.review) { box.innerHTML = mine(m.review); return; }
    const go = m.can_review ? 'write' : 'login';
    const btn = `<button type="button" class="rv-go" data-act="${go}">قيّم المنتج</button>`;
    // [العنوان، السطر تحته، الزر]. مع وجود تقييمات يكفي الزر (أو سطر واحد لمن لا يستطيع التقييم)
    const txt = {
      not_delivered: ['طلبك في الطريق', 'تستطيع تقييم المنتج بعد استلام طلبك.', ''],
      not_purchased: ['لا توجد تقييمات بعد', 'التقييم للعملاء الذين اشتروا هذا المنتج من متجرنا.', '']
    }[m.can_review ? '' : m.reason] || ['كن أول من يقيّم', 'من عملاء اشتروا المنتج فعلاً', btn];
    box.innerHTML = count
      ? (txt[2] || `<p class="rv-hint">${txt[1]}</p>`)
      : `<div class="rv-first"><i class="rv-ic" aria-hidden="true">★</i><div><b>${txt[0]}</b><span>${txt[1]}</span></div>${txt[2]}</div>`;
  }
  // بطاقة «تقييمك» مع حالته (قيد المراجعة / منشور / مرفوض) وأزرار التعديل والحذف
  function mine(r) {
    const st = { pending: ['wait', '⏳ قيد المراجعة'], approved: ['ok', '✓ منشور'], rejected: ['no', 'لم يُنشر'] }[r.status] || ['wait', ''];
    return `<h3>تقييمك</h3>
      <div class="rv-mine">
        <div class="rv-mine-top"><span class="rv-stars">${stars(r.rating)}</span><span class="rv-st rv-st-${st[0]}">${st[1]}</span></div>
        ${r.title ? `<b>${esc(r.title)}</b>` : ''}
        <p>${esc(r.body)}</p>
        ${r.status === 'pending' ? '<small>سيظهر للعملاء بعد مراجعته من المتجر.</small>' : ''}
        ${r.status === 'rejected' ? `<small class="rv-no">لم يُنشر تقييمك${r.reject_reason ? ': ' + esc(r.reject_reason) : ''}. تستطيع تعديله وإرساله مرة أخرى.</small>` : ''}
        ${r.reply ? `<div class="rv-reply"><b>رد المتجر</b><p>${esc(r.reply)}</p></div>` : ''}
        <div class="rv-mine-btns">
          <button type="button" class="rv-btn" data-act="edit">تعديل</button>
          <button type="button" class="rv-btn rv-del" data-act="delete">حذف</button>
        </div>
      </div>`;
  }

  // ===== قائمة التقييمات =====
  function item(r) {
    return `<li class="rv-item" id="review-${r.id}">
      <div class="rv-who"><span class="rv-ava" aria-hidden="true">${esc((r.author || '؟').trim().charAt(0))}</span><b>${esc(r.author)}</b>${r.verified ? '<span class="rv-ver"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>شراء موثّق</span></span>' : ''}<span class="rv-meta"><time datetime="${esc(r.date)}">${date(r.date)}</time>${r.edited ? ' · معدّل' : ''}</span></div>
      <div class="rv-line"><span class="rv-stars">${stars(r.rating)}</span>${r.title ? `<h4>${esc(r.title)}</h4>` : ''}</div>
      <p class="rv-body">${esc(r.body)}</p>
      ${r.reply ? `<div class="rv-reply"><b>رد المتجر</b>${r.reply_date ? ` <small>· ${date(r.reply_date)}</small>` : ''}<p>${esc(r.reply)}</p></div>` : ''}
    </li>`;
  }

  function drawMore() {
    const b = $('rvMore');
    $('rvList').classList.toggle('rv-short', !open);
    $('rvBar').hidden = !open || total < 2;
    b.hidden = open ? page >= pages : total <= 3;
    b.textContent = open ? 'عرض المزيد من التقييمات' : `عرض كل التقييمات (${total.toLocaleString('en')})`;
  }

  async function load(append) {
    const more = $('rvMore');
    more.disabled = true;
    try {
      const r = await Api.get(`products/${x.id}/reviews?sort=${sort}&page=${page}`);
      if (!r.enabled) { $('reviews').hidden = true; $('pdRate').hidden = true; return; }
      $('reviews').hidden = false;
      me = r.me; pages = r.pages; total = r.total;
      drawSummary(r.summary);
      drawMe();
      const html = r.reviews.map(item).join('');
      if (append) $('rvList').insertAdjacentHTML('beforeend', html); else $('rvList').innerHTML = html;
      $('rvListTitle').textContent = sort === 'new' ? 'أحدث التقييمات' : sort === 'top' ? 'الأعلى تقييماً' : 'الأقل تقييماً';
      drawMore();
      // قادم من «قيّم المنتج» في صفحة طلباتي
      if (!append && location.hash === '#write-review') {
        history.replaceState(null, '', location.pathname + location.search + '#reviews');
        if (me && me.can_review) openForm(null);
        else if (me && me.review) openForm(me.review);
        $('reviews').scrollIntoView({ behavior: 'smooth', block: 'start' });
      } else if (want && me && me.logged_in) {
        if (me.can_review) openForm(null);
        else $('rvMe').scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      if (me && me.logged_in) want = false;
    } catch (e) {
      $('reviews').hidden = false;
      $('rvMe').innerHTML = `<p class="rv-no">${esc(e.message)}</p>`;
    } finally { more.disabled = false; }
  }

  // ===== نموذج الكتابة والتعديل =====
  function setPick(v) {
    document.querySelectorAll('[name="rvRating"]').forEach(i => { i.checked = Number(i.value) === v; });
    $('rvPickTxt').textContent = LABELS[v] || '';
  }
  function errs(f) { document.querySelectorAll('#rvForm [data-err]').forEach(e => { const v = f && f[e.dataset.err]; e.textContent = v ? (Array.isArray(v) ? v[0] : v) : ''; }); }
  function counter() { $('rvBodyCount').textContent = `${$('rvBody').value.length} / 2000`; }
  function openForm(r) {
    editing = r;
    errs(); $('rvFormMsg').textContent = '';
    $('rvFormTitle').textContent = r ? 'تعديل تقييمك' : 'اكتب تقييمك';
    $('rvFormSub').textContent = r ? 'بعد التعديل يُراجع تقييمك من جديد قبل ظهوره.' : x.name;
    $('rvSubmit').textContent = r ? 'حفظ التعديل' : 'إرسال التقييم';
    $('rvAs').textContent = (r && r.author) || (me && me.name) || '';
    setPick(r ? r.rating : 0);
    $('rvTitleIn').value = r ? (r.title || '') : '';
    $('rvBody').value = r ? r.body : '';
    counter();
    $('rvForm').hidden = false;
    $('rvForm').scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(() => (r ? $('rvBody') : document.querySelector('#rvPick input')).focus({ preventScroll: true }), 300);
  }
  function closeForm() { $('rvForm').hidden = true; editing = null; }

  $('rvPick').addEventListener('change', e => { if (e.target.name === 'rvRating') { $('rvPickTxt').textContent = LABELS[e.target.value]; errs(); } });
  $('rvBody').addEventListener('input', counter);
  $('rvCancel').addEventListener('click', closeForm);
  $('rvForm').addEventListener('submit', async e => {
    e.preventDefault();
    errs(); $('rvFormMsg').textContent = '';
    const rating = Number(document.querySelector('[name="rvRating"]:checked')?.value || 0);
    const body = $('rvBody').value.trim();
    const local = {};
    if (!rating) local.rating = 'اختر عدد النجوم.';
    if (body.length < 10) local.body = body ? 'اكتب رأيك بتفصيل أكثر (10 أحرف على الأقل).' : 'اكتب رأيك في المنتج.';
    if (Object.keys(local).length) { errs(local); return; }
    const b = $('rvSubmit'); b.disabled = true;
    try {
      const data = { rating, title: $('rvTitleIn').value.trim(), body };
      const r = editing ? await Api.put(`reviews/${editing.id}`, data) : await Api.post(`products/${x.id}/reviews`, data);
      closeForm();
      page = 1;
      await load(false);
      $('rvMe').insertAdjacentHTML('afterbegin', `<p class="rv-ok" role="status">✓ ${esc(r.message)}</p>`);
      $('rvMe').scrollIntoView({ behavior: 'smooth', block: 'center' });
    } catch (err) {
      errs(err.fields);
      $('rvFormMsg').textContent = err.status === 401 ? 'انتهت جلستك، سجّل دخولك مرة أخرى.' : err.message;
    } finally { b.disabled = false; }
  });

  $('rvMe').addEventListener('click', async e => {
    const a = e.target.closest('[data-act]');
    if (!a) return;
    if (!me) return start();   // حالة العميل لم تصل بعد
    if (a.dataset.act === 'login') { want = true; if (typeof openAuth === 'function') openAuth('login'); else location.href = '/account'; }
    else if (a.dataset.act === 'write') openForm(null);
    else if (a.dataset.act === 'edit') openForm(me.review);
    else if (a.dataset.act === 'delete') {
      if (!confirm('حذف تقييمك لهذا المنتج نهائياً؟')) return;
      a.disabled = true;
      try { await Api.del(`reviews/${me.review.id}`); closeForm(); page = 1; await load(false); }
      catch (err) { a.disabled = false; alert(err.message); }
    }
  });

  $('rvSort').addEventListener('change', () => { sort = $('rvSort').value; page = 1; load(false); });
  $('rvMore').addEventListener('click', () => {
    if (!open) { open = true; drawMore(); return; }
    if (page < pages) { page++; load(true); }
  });
  $('pdRate').addEventListener('click', e => { e.preventDefault(); $('reviews').scrollIntoView({ behavior: 'smooth', block: 'start' }); });

  // دخل أو خرج من حسابه: نحدّث «هل يستطيع التقييم؟»
  let ready = false;
  document.addEventListener('customer:ready', e => { if (ready && me && !!e.detail !== !!me.logged_in) { closeForm(); page = 1; load(false); } });
  document.addEventListener('customer:login', () => { closeForm(); page = 1; load(false); });

  drawSummary({ ...x.rating, distribution: {} });
  drawMe();   // نفس الارتفاع قبل وصول حالة العميل وبعدها
  // نحمّل التقييمات عند الاقتراب من القسم (لا تؤثر على سرعة فتح الصفحة)
  function start() { if (ready) return; ready = true; load(false); }
  if (location.hash === '#reviews' || location.hash === '#write-review' || !('IntersectionObserver' in window)) start();
  else {
    $('reviews').hidden = false;
    const io = new IntersectionObserver(es => { if (es.some(i => i.isIntersecting)) { io.disconnect(); start(); } }, { rootMargin: '600px 0px' });
    io.observe($('reviews'));
  }
})();
