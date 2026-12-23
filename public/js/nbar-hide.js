/* إخفاء الشريط السفلي (.nbar) عند النزول وإظهاره عند الصعود — يُحمَّل فقط إذا appearance.nbar_hide مفعّل (Seo::nbarHide).
   الحركة في style.css (body.nb-away)، ومعه ينزل زر السلة الثابت (.ppm-bar) وزر واتساب (.wf) حتى لا يبقى مكانه فراغ */
(function () {
  var body = document.body, nav = document.querySelector('.nbar');
  if (!nav) return;
  // نحصره بين أول الصفحة وآخرها: ارتداد سفاري عند الطرف لا يُحسب صعوداً أو نزولاً
  var pos = function () { return Math.max(0, Math.min(scrollY, document.documentElement.scrollHeight - innerHeight)); };
  var last = pos(), run = 0, raf = 0, away = false, timer = 0;
  body.classList.add('nb-auto');
  // سفاري 26: لون ما تحت الشاشة يُقرأ فقط عند تغيّر شريط المتصفح أو إضافة عنصر fixed ← بعد رجوع الشريط نضيف عنصراً لا يُرى ونحذفه حتى يقرأ لون الشريط من جديد
  var ios = window.CSS && CSS.supports('-webkit-touch-callout', 'none');
  function recolor() {
    var k = document.createElement('i');
    k.style.cssText = 'position:fixed;left:0;bottom:0;width:1px;height:1px;opacity:0;pointer-events:none';
    body.appendChild(k);
    setTimeout(function () { k.remove(); }, 100);
  }
  function set(v) {
    if (v === away) return;
    away = v;
    body.classList.toggle('nb-away', v);
    clearTimeout(timer);
    if (!v && ios) timer = setTimeout(recolor, 320);
  }
  function step() {
    raf = 0;
    var y = pos(), d = y - last;
    last = y;
    if (!d) return;
    run = (d > 0) === (run > 0) ? run + d : d;
    if (y < 80 || run < -8) set(false);
    else if (run > 12) set(true);
  }
  nav.addEventListener('focusin', function () { set(false); });   // التنقل بلوحة المفاتيح: لا يقف التركيز على زر مخفي
  addEventListener('scroll', function () { if (!raf) raf = requestAnimationFrame(step); }, { passive: true });
})();
