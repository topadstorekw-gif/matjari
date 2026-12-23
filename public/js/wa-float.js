/* زر واتساب العائم (Seo::waFloat): يقفل الفقاعة لنفس الجلسة، وعلى الجوال يضبط المكان فوق الشريط السفلي (.nbar) وشريط السلة (.cart-sticky) وزر السلة الثابت في تصميم «عصري» (.ppm-bar) أياً كان شكلهما */
(function () {
  var box = document.getElementById('waFloat');
  if (!box) return;
  var x = box.querySelector('.wf-x');
  if (x) x.addEventListener('click', function () { box.classList.add('wf-nob'); try { sessionStorage.setItem('wf-x', '1'); } catch (e) {} });
  var bars = function () { return document.querySelectorAll('.nbar, .cart-sticky, .ppm-bar'); };
  var place = function () {
    var y = 0, up = null;   // up: ارتفاع زر السلة الثابت عن أسفل الشاشة
    bars().forEach(function (b) {
      var cs = getComputedStyle(b);
      if (cs.display === 'none' || cs.position !== 'fixed' || b.hidden) return;
      var bottom = parseFloat(cs.bottom) || 0, h = b.getBoundingClientRect().height;
      y = Math.max(y, h + bottom);
      if (!b.classList.contains('nbar')) up = bottom + (parseFloat(b.style.getPropertyValue('--ppm-lift')) || 0);
    });
    box.style.setProperty('--wf-y', y + 'px');
    box.style.setProperty('--nb-drop', (up === null ? y : up) + 'px');   // كم ينزل إذا اختفى الشريط السفلي (js/nbar-hide.js)، ويبقى فوق زر السلة الثابت
  };
  place();
  addEventListener('resize', place);
  addEventListener('load', place);
  if (window.ResizeObserver) { var ro = new ResizeObserver(place); bars().forEach(function (b) { ro.observe(b); }); }
  var mo = new MutationObserver(place);
  bars().forEach(function (b) { mo.observe(b, { attributes: true, attributeFilter: ['hidden', 'class', 'style'] }); });
})();
