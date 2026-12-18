/* «منتج الأسبوع» في رئيسية المتجر: العدّاد حتى نهاية العرض + التقليب بالأسهم والنقاط والسحب (مثل التطبيق) */
(() => {
  const box = document.getElementById('productWeek');
  if (!box) return;

  // العدّاد: «3 يوم 04:59:54» — ينتهي الوقت ← تختفي البطاقة
  const ends = Date.parse(box.dataset.ends || '');
  const cd = box.querySelector('.pw-cd');
  if (cd && ends) {
    const two = n => String(n).padStart(2, '0');
    const days = cd.querySelector('.pw-days'), t = cd.querySelector('.pw-t');
    const tick = () => {
      const left = Math.floor((ends - Date.now()) / 1000);
      if (left <= 0) { box.remove(); clearInterval(timer); return; }
      const d = Math.floor(left / 86400);
      days.textContent = d > 0 ? d + ' يوم' : '';
      days.hidden = d === 0;
      t.textContent = `${two(Math.floor(left / 3600) % 24)}:${two(Math.floor(left / 60) % 60)}:${two(left % 60)}`;
      cd.hidden = false;
    };
    const timer = setInterval(tick, 1000);
    tick();
  }

  const track = box.querySelector('.pw-track');
  const items = [...box.querySelectorAll('.pw-item')];
  if (items.length < 2) return;
  const prev = box.querySelector('.pw-prev'), next = box.querySelector('.pw-next');
  const dots = [...box.querySelectorAll('.pw-dots button')];
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let index = 0;

  const current = () => {
    const mid = track.getBoundingClientRect().left + track.clientWidth / 2;
    let best = 0, dist = Infinity;
    items.forEach((it, i) => { const r = it.getBoundingClientRect(); const d = Math.abs(r.left + r.width / 2 - mid); if (d < dist) { dist = d; best = i; } });
    return best;
  };
  const paint = () => {
    index = current();
    prev.disabled = index === 0;
    next.disabled = index === items.length - 1;
    dots.forEach((b, i) => b.setAttribute('aria-current', i === index ? 'true' : 'false'));
  };
  const go = i => {
    i = Math.max(0, Math.min(items.length - 1, i));
    const delta = items[i].getBoundingClientRect().left - track.getBoundingClientRect().left;
    track.scrollBy({ left: delta, behavior: reduce ? 'auto' : 'smooth' });
  };

  let raf = 0;
  track.addEventListener('scroll', () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(paint); }, { passive: true });
  prev.addEventListener('click', () => go(index - 1));
  next.addEventListener('click', () => go(index + 1));
  dots.forEach((b, i) => b.addEventListener('click', () => go(i)));
  box.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(index + 1); }   // بالعربي: اليسار = التالي
    if (e.key === 'ArrowRight') { e.preventDefault(); go(index - 1); }
  });
  addEventListener('resize', () => { if (track.clientWidth) go(index); });
  paint();
})();
