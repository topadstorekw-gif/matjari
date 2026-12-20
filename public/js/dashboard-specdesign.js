// محرر المنتج ← بطاقة «تصميم المواصفات» (لتصميم صفحة المنتج «عصري»): window.SpecDesignEditor.set(spec_design) / get()
// الحقول كما في App\Services\SpecDesign::clean (الأيقونات نفس SpecDesign::ICONS)
(function () {
  const card = document.getElementById('sdeCard');
  if (!card) return;
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ICONS = [['bolt', 'برق ⚡'], ['chip', 'شريحة'], ['usb', 'منفذ USB'], ['shield', 'حماية'], ['battery', 'بطارية'], ['truck', 'توصيل'], ['star', 'نجمة'], ['check', 'صح ✓'],
    ['wifi', 'واي فاي'], ['bluetooth', 'بلوتوث'], ['screen', 'شاشة'], ['sound', 'صوت'], ['camera', 'كاميرا'], ['clock', 'ساعة'], ['heart', 'قلب'], ['box', 'علبة']];
  const imgs = { image: null, side: null };
  const row = (r, tn, xn, tp, xp) => `<div class="sde-row">
      <select class="fi" aria-label="الأيقونة">${ICONS.map(([v, t]) => `<option value="${v}"${(r.icon || 'check') === v ? ' selected' : ''}>${t}</option>`).join('')}</select>
      <input class="fi" maxlength="${tn}" value="${esc(r.title)}" placeholder="${tp}" aria-label="العنوان">
      <input class="fi" maxlength="${xn}" value="${esc(r.text)}" placeholder="${xp}" aria-label="النص"></div>`;
  const CH = [['80W', 'قوة الشحن'], ['تقنية GaN', ''], ['USB-C', 'منفذ واحد']];
  const CD = [['شحن سريع وفعال', 'تقنية GaN لأداء أعلى بحجم أصغر وحرارة أقل'], ['حماية متكاملة', 'حماية من الحرارة الزائدة والقصر والتيار الزائد']];
  function pic(k) {
    const box = card.querySelector(`[data-sde-img="${k}"] .sde-pic`);
    box.innerHTML = imgs[k]
      ? `<img src="${esc(imgs[k])}" alt=""><button type="button" class="btn o sde-b" data-sde-pick="${k}">تغيير</button><button type="button" class="btn o danger-o sde-b" data-sde-rm="${k}">حذف</button>`
      : `<button type="button" class="btn o sde-b" data-sde-pick="${k}">+ اختر صورة</button>`;
  }
  card.addEventListener('click', async e => {
    const p = e.target.closest('[data-sde-pick]'), r = e.target.closest('[data-sde-rm]');
    if (p) {
      const f = await MediaLibrary.pick({ title: 'اختر صورة' });
      if (f && f.url) { imgs[p.dataset.sdePick] = f.url; pic(p.dataset.sdePick); changed(); }
    } else if (r) { imgs[r.dataset.sdeRm] = null; pic(r.dataset.sdeRm); changed(); }
  });
  // الحفظ يحتاج «حفظ التعديلات»: نبلّغ المحرر بوجود تغيير (نفس حدث input في dashboard-products.js)
  const changed = () => card.dispatchEvent(new Event('input', { bubbles: true }));
  const rows = (id, list) => [...$(id).children].map(d => { const [s, t, x] = d.querySelectorAll('select, input'); return { icon: s.value, title: t.value.trim(), text: x.value.trim() }; }).filter(r => r.title || r.text).slice(0, list);
  window.SpecDesignEditor = {
    set(d) {
      d = d || {};
      $('sdeTitle').value = d.title || '';
      $('sdeSub').value = d.subtitle || '';
      imgs.image = d.image || null;
      imgs.side = (d.side && d.side.image) || null;
      $('sdeChips').innerHTML = [0, 1, 2].map(i => row((d.chips || [])[i] || { icon: ['bolt', 'chip', 'usb'][i] }, 24, 30, 'مثال: ' + CH[i][0], CH[i][1] ? 'مثال: ' + CH[i][1] : 'نص صغير (اختياري)')).join('');
      $('sdeCards').innerHTML = [0, 1].map(i => row((d.cards || [])[i] || { icon: ['bolt', 'shield'][i] }, 40, 120, 'مثال: ' + CD[i][0], 'مثال: ' + CD[i][1])).join('');
      $('sdeSideT').value = (d.side && d.side.title) || '';
      $('sdeSideX').value = (d.side && d.side.text) || '';
      pic('image'); pic('side');
    },
    get() {
      return {
        title: $('sdeTitle').value.trim(), subtitle: $('sdeSub').value.trim(), image: imgs.image,
        chips: rows('sdeChips', 3), cards: rows('sdeCards', 2),
        side: { image: imgs.side, title: $('sdeSideT').value.trim(), text: $('sdeSideX').value.trim() }
      };
    }
  };
  window.SpecDesignEditor.set(null);
})();
