/* إخفاء الشريط السفلي (.nbar) عند النزول وإظهاره عند الصعود — يُحمَّل فقط إذا appearance.nbar_hide مفعّل (Seo::nbarHide).
   الحركة في style.css (body.nb-away)، ومعه ينزل زر السلة الثابت (.ppm-bar) وزر واتساب (.wf) حتى لا يبقى مكانه فراغ */
(function () {
  var body = document.body;
  if (!document.querySelector('.nbar')) return;
  // نحصره بين أول الصفحة وآخرها: ارتداد سفاري عند الطرف لا يُحسب صعوداً أو نزولاً
  var pos = function () { return Math.max(0, Math.min(scrollY, document.documentElement.scrollHeight - innerHeight)); };
  var last = pos(), run = 0, raf = 0, away = false, timer = 0;
  body.classList.add('nb-auto');
  function set(v) {
    if (v === away) return;
    away = v;
    body.classList.toggle('nb-away', v);
    clearTimeout(timer);
    if (!v) timer = setTimeout(function () { dispatchEvent(new Event('nbar:shown')); }, 320);   // Seo::waFloat يعيد حساب مسافة الفوتر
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
  addEventListener('scroll', function () { if (!raf) raf = requestAnimationFrame(step); }, { passive: true });
})();
