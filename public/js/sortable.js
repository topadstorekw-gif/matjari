// ترتيب العناصر بالسحب (ماوس ولمس) — مشترك في لوحة التحكم
// Sortable(list, { handle: '.grip', onDrop(order) }) — order: العناصر بالترتيب الجديد
// لوحة المفاتيح: على مقبض السحب، سهم أعلى/أسفل يحرّك العنصر
const Sortable = (function () {
  function attach(list, opts) {
    const handleSel = opts.handle;
    const itemOf = el => [...list.children].find(c => c.contains(el));
    let drag = null;

    // تحريك بقية العناصر بنعومة (FLIP)
    function flip(move) {
      const items = [...list.children].filter(c => c !== drag?.el);
      const before = new Map(items.map(c => [c, c.getBoundingClientRect().top]));
      move();
      items.forEach(c => {
        const d = before.get(c) - c.getBoundingClientRect().top;
        if (!d) return;
        c.style.transition = 'none';
        c.style.transform = `translateY(${d}px)`;
        requestAnimationFrame(() => { c.style.transition = 'transform .18s ease'; c.style.transform = ''; });
      });
    }
    function place(y) {
      const el = drag.el;
      const others = [...list.children].filter(c => c !== el);
      let target = null;
      for (const c of others) {
        const r = c.getBoundingClientRect();
        if (y < r.top + r.height / 2) { target = c; break; }
      }
      if ((target && el.nextElementSibling === target) || (!target && !el.nextElementSibling)) return;
      flip(() => (target ? list.insertBefore(el, target) : list.appendChild(el)));
    }
    function follow(y) {
      const el = drag.el;
      el.style.transform = '';
      const top = el.getBoundingClientRect().top;
      el.style.transform = `translateY(${y - drag.grab - top}px)`;
    }
    // تمرير تلقائي عند الاقتراب من الحافة: داخل النافذة المنبثقة إن كانت القائمة فيها، وإلا الصفحة
    function scroller() {
      for (let el = list.parentElement; el && el !== document.body; el = el.parentElement) {
        const oy = getComputedStyle(el).overflowY;
        if ((oy === 'auto' || oy === 'scroll') && el.scrollHeight > el.clientHeight) return el;
      }
      return null;
    }
    function autoScroll() {
      if (!drag) return;
      const box = drag.box, edge = 70, y = drag.y;
      const top = box ? box.getBoundingClientRect().top : 0, bottom = box ? box.getBoundingClientRect().bottom : innerHeight;
      const speed = y < top + edge ? -Math.ceil((top + edge - y) / 6) : y > bottom - edge ? Math.ceil((y - bottom + edge) / 6) : 0;
      if (speed) { box ? box.scrollBy(0, speed) : scrollBy(0, speed); place(drag.y); follow(drag.y); }
      drag.raf = requestAnimationFrame(autoScroll);
    }

    // نتابع المؤشر على مستوى الصفحة (نقل العنصر داخل القائمة يُلغي التقاط المؤشر في المتصفح)
    function move(e) {
      if (!drag || e.pointerId !== drag.id) return;
      e.preventDefault();
      drag.y = e.clientY;
      place(e.clientY);
      follow(e.clientY);
    }
    function end(e) {
      if (!drag || e.pointerId !== drag.id) return;
      document.removeEventListener('pointermove', move);
      document.removeEventListener('pointerup', end);
      document.removeEventListener('pointercancel', end);
      cancelAnimationFrame(drag.raf);
      const { el, start } = drag;
      el.style.transition = 'transform .15s ease';
      el.style.transform = '';
      setTimeout(() => { el.style.transition = ''; }, 160);
      el.classList.remove('dragging');
      list.classList.remove('sorting');
      const now = [...list.children];
      drag = null;
      if (now.some((c, i) => c !== start[i])) opts.onDrop?.(now, el);
    }
    list.addEventListener('pointerdown', e => {
      const h = e.target.closest(handleSel);
      if (!h || !list.contains(h) || h.disabled || drag || (e.pointerType === 'mouse' && e.button !== 0)) return;
      const el = itemOf(h);
      if (!el) return;
      e.preventDefault();
      const r = el.getBoundingClientRect();
      drag = { el, id: e.pointerId, grab: e.clientY - r.top, y: e.clientY, start: [...list.children], box: scroller() };
      el.classList.add('dragging');
      list.classList.add('sorting');
      document.addEventListener('pointermove', move, { passive: false });
      document.addEventListener('pointerup', end);
      document.addEventListener('pointercancel', end);
      drag.raf = requestAnimationFrame(autoScroll);
    });

    // لوحة المفاتيح
    list.addEventListener('keydown', e => {
      const h = e.target.closest(handleSel);
      if (!h || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
      e.preventDefault();
      const el = itemOf(h);
      const sib = e.key === 'ArrowUp' ? el.previousElementSibling : el.nextElementSibling;
      if (!sib) return;
      flip(() => (e.key === 'ArrowUp' ? list.insertBefore(el, sib) : list.insertBefore(sib, el)));
      opts.onDrop?.([...list.children], el, true);
    });
  }
  return { attach };
})();
