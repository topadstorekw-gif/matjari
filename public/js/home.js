// الصفحة الرئيسية: صفوف المنتجات بأسلوب أمازون
// بيانات تجريبية للتصميم، تُستبدل ببيانات لوحة التحكم عند ربط المنتجات بالخادم
(function () {
  const { SECTIONS, card } = Catalog;

  const root = document.getElementById('productRows');
  if (!root) return;
  root.innerHTML = SECTIONS.map(s => `
    <section class="prow" aria-labelledby="t-${s.id}">
      <div class="prow-head">
        <h2 id="t-${s.id}">${s.title}</h2>
        <a href="#" class="prow-all">عرض الكل<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></a>
      </div>
      ${s.layout === 'grid'
        ? `<div class="prow-grid">${s.products.map((p, i) => card(p, s.id, i)).join('')}</div>`
        : `<div class="prow-scroll">
        <button type="button" class="prow-arrow prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <div class="prow-track">${s.products.map((p, i) => card(p, s.id, i)).join('')}</div>
        <button type="button" class="prow-arrow next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
      </div>`}
    </section>`).join('');

  // أسهم التمرير (الديسكتوب)
  root.querySelectorAll('.prow-scroll').forEach(box => {
    const track = box.querySelector('.prow-track');
    const step = () => track.clientWidth * 0.8;
    // في الصفحات العربية: "التالي" يحرّك المحتوى لليسار (قيمة سالبة)
    box.querySelector('.next').addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
    box.querySelector('.prev').addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
    const update = () => {
      const max = track.scrollWidth - track.clientWidth;
      const pos = Math.abs(track.scrollLeft);
      box.querySelector('.prev').hidden = pos < 5;
      box.querySelector('.next').hidden = pos > max - 5;
    };
    track.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  });

  // زر «أضف إلى السلة» والنافذة في js/add-to-cart.js (مشترك)

})();
