// سلايدر الصفحة الرئيسية: الخادم يرسم الشرائح، وهنا الأسهم والنقاط والتشغيل التلقائي وسحب الماوس.
// التمرير نفسه scroll-snap من المتصفح (سلس على الجوال واللمس ولوحة اللمس)، فلا مكتبات ولا حسابات ثقيلة.
(function () {
  const root = document.getElementById('homeSlider');
  if (!root) return;
  const track = root.querySelector('.hs-track');
  const slides = [...track.children];
  const dots = [...root.querySelectorAll('.hs-dots button')];
  const n = slides.length;
  if (n < 2) return;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let index = 0;

  // الانتقال لشريحة: الفرق بين موضعها وموضع الإطار يعمل في الاتجاهين (RTL و LTR)
  function go(i, smooth = true) {
    index = (i + n) % n;
    // وسط الشريحة إلى وسط الإطار (على الجوال تظهر أطراف الشرائح المجاورة)
    const r = slides[index].getBoundingClientRect(), t = track.getBoundingClientRect();
    const d = (r.left + r.width / 2) - (t.left + t.width / 2);
    track.scrollBy({ left: d, behavior: smooth && !reduce ? 'smooth' : 'auto' });
    mark(index);
  }
  function mark(i) {
    index = i;
    dots.forEach((d, k) => d.setAttribute('aria-current', k === i ? 'true' : 'false'));
    slides.forEach((s, k) => { if (k !== i) s.setAttribute('aria-hidden', 'true'); else s.removeAttribute('aria-hidden'); s.tabIndex = k === i ? 0 : -1; });
  }
  mark(0);

  // الشريحة الظاهرة بعد أي تمرير (لمس، لوحة لمس، أسهم)
  const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting && e.intersectionRatio > 0.6) mark(slides.indexOf(e.target)); }), { root: track, threshold: [0.6] });
  slides.forEach(s => io.observe(s));

  root.querySelector('.hs-prev')?.addEventListener('click', () => { go(index - 1); restart(); });
  root.querySelector('.hs-next')?.addEventListener('click', () => { go(index + 1); restart(); });
  dots.forEach((d, i) => d.addEventListener('click', () => { go(i); restart(); }));
  track.addEventListener('keydown', e => {
    // في العربية: السهم الأيسر = التالي
    const rtl = getComputedStyle(track).direction === 'rtl';
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(index + (rtl ? 1 : -1)); restart(); }
    if (e.key === 'ArrowRight') { e.preventDefault(); go(index + (rtl ? -1 : 1)); restart(); }
  });

  // السحب بالماوس على الكمبيوتر (اللمس يستخدم التمرير الأصلي)
  let drag = null, moved = false;
  track.addEventListener('pointerdown', e => {
    if (e.pointerType !== 'mouse' || e.button !== 0) return;
    drag = { x: e.clientX, left: track.scrollLeft, from: index };
    moved = false;
  });
  window.addEventListener('pointermove', e => {
    if (!drag) return;
    const dx = e.clientX - drag.x;
    if (!moved && Math.abs(dx) < 6) return;
    if (!moved) { moved = true; track.classList.add('dragging'); stop(); }
    track.scrollLeft = drag.left - dx;
  });
  window.addEventListener('pointerup', e => {
    if (!drag) return;
    const dx = e.clientX - drag.x, from = drag.from;
    drag = null;
    if (!moved) return;
    track.classList.remove('dragging');
    const rtl = getComputedStyle(track).direction === 'rtl';
    // سحب لمسافة قصيرة يكفي للانتقال (مثل الجوال)
    const step = Math.abs(dx) > track.clientWidth * 0.12 ? ((dx < 0) !== rtl ? 1 : -1) : 0;
    go(from + step);
    restart();
  });
  track.addEventListener('dragstart', e => e.preventDefault());
  window.addEventListener('pointercancel', () => { if (drag) { drag = null; track.classList.remove('dragging'); go(index); } });
  // لا نفتح رابط الشريحة بعد السحب
  track.addEventListener('click', e => { if (moved) { e.preventDefault(); moved = false; } }, true);

  // التشغيل التلقائي: يتوقف عند المرور بالماوس أو اللمس أو التركيز، وعند إخفاء الصفحة أو خروج السلايدر من الشاشة
  const every = (Number(root.dataset.autoplay) || 0) * 1000;
  let timer = null, hover = false, visible = true, paused = false;
  function stop() { clearInterval(timer); timer = null; }
  function restart() {
    stop();
    if (!every || reduce || hover || !visible || paused || document.hidden) return;
    timer = setInterval(() => go(index + 1), every);
  }
  root.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') { hover = true; stop(); } });
  root.addEventListener('pointerleave', e => { if (e.pointerType === 'mouse') { hover = false; restart(); } });
  track.addEventListener('touchstart', () => { stop(); }, { passive: true });
  track.addEventListener('touchend', () => { setTimeout(restart, 1500); }, { passive: true });
  root.addEventListener('focusin', () => { paused = true; stop(); });
  root.addEventListener('focusout', () => { paused = false; restart(); });
  document.addEventListener('visibilitychange', restart);
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; restart(); }).observe(root);

  // حركة الانتقال المختارة من لوحة التحكم: نحسب موضع كل شريحة بالنسبة لوسط الإطار (-1..1)
  // ونمرره كمتغير CSS؛ الحركة نفسها في style.css حسب data-effect (بدون أي مكتبة)
  const effect = reduce ? 'slide' : (root.dataset.effect || 'slide');
  root.dataset.effect = effect;
  if (effect !== 'slide') {
    let raf = 0;
    const paint = () => {
      raf = 0;
      const t = track.getBoundingClientRect(), cx = t.left + t.width / 2;
      for (const s of slides) {
        const r = s.getBoundingClientRect();
        const p = Math.max(-1, Math.min(1, ((r.left + r.width / 2) - cx) / (r.width || 1)));
        s.style.setProperty('--p', p.toFixed(4));
        s.style.setProperty('--a', Math.abs(p).toFixed(4));
        s.style.setProperty('--o', p > 0 ? '0%' : '100%');
        s.style.zIndex = String(100 - Math.round(Math.abs(p) * 50));
      }
    };
    track.addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(paint); }, { passive: true });
    let w = innerWidth;
    addEventListener('resize', () => { if (innerWidth === w) return; w = innerWidth; if (!raf) raf = requestAnimationFrame(paint); });
    paint();
  }

  // تغيّر عرض الشاشة (تدوير الجوال): نبقى على نفس الشريحة
  let rw = track.clientWidth;
  new ResizeObserver(() => { if (track.clientWidth !== rw) { rw = track.clientWidth; go(index, false); } }).observe(track);
})();
