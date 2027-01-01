// «تبييض وقص»: يبيّض خلفية صورة المنتج (لون واحد فاتح) ويقص الفراغ الزائد حولها، مع معاينة قبل الحفظ.
// العمل كله في المتصفح، والنتيجة ترتفع كصورة جديدة: الصورة الأصلية لا تُلمس.
const ImageClean = (function () {
  const PAD = .07;      // المساحة البيضاء حول المنتج من كل جهة
  const MIN = 800, MAX = 1600;
  const NEAR = 24;      // فرق اللون المقبول داخل الخلفية الواحدة (تدرّج خفيف)

  /** px = ImageData.data (يتعدل مكانه). يرجع { ok:false, why } أو { ok:true, white, box, touch } */
  function clean(px, w, h) {
    for (let i = 0; i < px.length; i += 4) {   // الشفاف يصير أبيض
      const a = px[i + 3];
      if (a < 255) { for (let c = 0; c < 3; c++) px[i + c] = Math.round((px[i + c] * a + 255 * (255 - a)) / 255); px[i + 3] = 255; }
    }
    // لون الخلفية من أطراف الصورة
    const band = Math.max(2, Math.round(Math.min(w, h) * .01)), edge = [];
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
      if (y >= band && y < h - band && x === band) x = Math.max(x, w - band);
      edge.push((y * w + x) * 4);
    }
    const at = (list, c, q) => { const v = list.map(i => px[i + c]).sort((a, b) => a - b); return v[Math.min(v.length - 1, Math.floor(v.length * q))]; };
    const mid = [0, 1, 2].map(c => at(edge, c, .5));
    const same = edge.filter(i => Math.max(Math.abs(px[i] - mid[0]), Math.abs(px[i + 1] - mid[1]), Math.abs(px[i + 2] - mid[2])) <= NEAR);
    if (same.length < edge.length * .75) return { ok: false, why: 'mixed' };
    if (Math.min(...mid) < 200) return { ok: false, why: 'dark' };
    const white = Math.min(...mid) >= 253;
    const wp = [0, 1, 2].map(c => Math.max(190, at(same, c, .03) - 1));   // ما فوقه = أبيض صافي
    const gain = wp.map(v => 255 / v);
    // القياس على نسخة مصغّرة ومنعّمة (حتى 500px): حبيبات الكاميرا لا تُحسب جزءاً من المنتج
    const k = Math.max(1, Math.ceil(Math.max(w, h) / 500)), sw = Math.max(1, Math.floor(w / k)), sh = Math.max(1, Math.floor(h / k));
    const small = () => [0, 1, 2].map(c => {
      const o = new Float32Array(sw * sh);
      for (let y = 0; y < sh; y++) for (let x = 0; x < sw; x++) {
        let v = 0;
        for (let j = 0; j < k; j++) for (let i = 0; i < k; i++) v += px[((y * k + j) * w + x * k + i) * 4 + c];
        o[y * sw + x] = v / (k * k);
      }
      return o;
    });
    // حواف واضحة في الأصل: تكشف المنتج الأبيض الذي يختفي حده بعد التبييض (التدرّج الناعم لا يُحسب)
    const before = small(), sm = before.map(o => blur(o, sw, sh, 1)), edges = new Uint8Array(sw * sh);
    const step = (p, q) => Math.max(Math.abs(sm[0][p] - sm[0][q]), Math.abs(sm[1][p] - sm[1][q]), Math.abs(sm[2][p] - sm[2][q]));
    const calm = [];   // حبيبات الخلفية نفسها ترفع الحد
    for (let x = 0; x < sw - 2; x++) calm.push(step(x, x + 2), step((sh - 1) * sw + x, (sh - 1) * sw + x + 2));
    calm.sort((p, q) => p - q);
    const T = Math.max(4, Math.min(12, (calm[Math.floor(calm.length * .9)] || 0) * 3));
    for (let y = 1; y < sh - 1; y++) for (let x = 1; x < sw - 1; x++) {
      const p = y * sw + x;
      if (step(p - 1, p + 1) >= T || step(p - sw, p + sw) >= T) edges[p] = 1;
    }
    let lost = 0;   // أجزاء من المنتج أفتح من الخلفية: التبييض يمسح تفاصيلها
    const lighter = (o, p) => Math.min(o[0][p] - mid[0], o[1][p] - mid[1], o[2][p] - mid[2]);

    if (Math.min(...wp) >= 232) {
      for (let p = 0; p < sw * sh; p++) if (lighter(before, p) > 10) lost++;
      if (lost < sw * sh * .02) lost = 0;
      // خلفية قريبة من الأبيض: تفتيح بسيط للصورة كلها (الحواف والظل الخفيف يبقيان ناعمين)
      for (let i = 0; i < px.length; i += 4) for (let c = 0; c < 3; c++) px[i + c] = Math.min(255, Math.round(px[i + c] * gain[c]));
    } else {
      // أغمق من ذلك: الخلفية المتصلة بالأطراف وظلها الناعم فقط، ولون المنتج لا يتغير
      const n = w * h, m = new Float32Array(n), stack = [];
      const bg = (p, q) => {
        const i = p * 4, j = q * 4;
        if (px[i] >= wp[0] - 10 && px[i + 1] >= wp[1] - 10 && px[i + 2] >= wp[2] - 10) return true;
        const t = [px[i] / wp[0], px[i + 1] / wp[1], px[i + 2] / wp[2]];   // ظل: نفس لون الخلفية أغمق، ويتغير بنعومة
        return Math.min(...t) > .5 && Math.max(...t) - Math.min(...t) < .035 && Math.abs(px[i + 1] - px[j + 1]) <= 4;
      };
      const add = (p, q) => { if (!m[p] && bg(p, q)) { m[p] = 1; stack.push(p); } };
      const rim = p => { if (!m[p] && px[p * 4] >= wp[0] - 10 && px[p * 4 + 1] >= wp[1] - 10 && px[p * 4 + 2] >= wp[2] - 10) { m[p] = 1; stack.push(p); } };
      for (let x = 0; x < w; x++) { rim(x); rim((h - 1) * w + x); }
      for (let y = 0; y < h; y++) { rim(y * w); rim(y * w + w - 1); }
      while (stack.length) {
        const p = stack.pop(), x = p % w;
        if (x) add(p - 1, p);
        if (x < w - 1) add(p + 1, p);
        if (p >= w) add(p - w, p);
        if (p < n - w) add(p + w, p);
      }
      for (let p = 0; p < n; p++) if (m[p] && Math.min(px[p * 4] - mid[0], px[p * 4 + 1] - mid[1], px[p * 4 + 2] - mid[2]) > 12) lost++;
      if (lost < n * .005) lost = 0;
      const soft = blur(grow(m, w, h, 2), w, h, 2);
      for (let p = 0; p < n; p++) if (soft[p]) for (let c = 0; c < 3; c++) {
        const i = p * 4 + c;
        px[i] = Math.min(255, Math.round(px[i] * (1 + (gain[c] - 1) * Math.max(m[p], soft[p]))));
      }
    }

    // حدود المنتج: كل ما ليس أبيض، ما عدا الغبار والنقاط الصغيرة (أقل من 1.5% من الصورة)
    const after = small(), ink = p => Math.min(after[0][p], after[1][p], after[2][p]) < 246;
    const bounds = has => {
      const n = sw * sh, todo = new Uint8Array(n), tiny = Math.max(3, Math.max(sw, sh) * .015);
      const box = { x0: sw, y0: sh, x1: -1, y1: -1 };
      for (let p = 0; p < n; p++) todo[p] = has(p) ? 1 : 0;
      for (let p = 0; p < n; p++) if (todo[p]) {
        const q = [p]; todo[p] = 0;
        let x0 = sw, x1 = 0, y0 = sh, y1 = 0;
        for (let i = 0; i < q.length; i++) {
          const x = q[i] % sw, y = (q[i] - x) / sw;
          x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y);
          for (let v = Math.max(0, y - 1); v <= Math.min(sh - 1, y + 1); v++) for (let u = Math.max(0, x - 1); u <= Math.min(sw - 1, x + 1); u++) {
            const t = v * sw + u;
            if (todo[t]) { todo[t] = 0; q.push(t); }
          }
        }
        if (Math.max(x1 - x0, y1 - y0) + 1 < tiny) continue;
        box.x0 = Math.min(box.x0, x0); box.y0 = Math.min(box.y0, y0); box.x1 = Math.max(box.x1, x1); box.y1 = Math.max(box.y1, y1);
      }
      return box;
    };
    const dark = bounds(ink), all = bounds(p => edges[p] || ink(p));
    if (all.x1 < 0) return { ok: false, why: 'empty' };
    const touch = all.x0 <= 1 || all.y0 <= 1 || all.x1 >= sw - 2 || all.y1 >= sh - 2;
    // جزء من المنتج بلون الخلفية (منتج أبيض): التبييض يخفيه، فيُقص فقط وتبقى خلفيته
    const far = Math.max(sw, sh) * .03;
    const pale = lost > 0 || dark.x1 < 0 || dark.x0 - all.x0 > far || dark.y0 - all.y0 > far || all.x1 - dark.x1 > far || all.y1 - dark.y1 > far;
    const box = { x0: all.x0 * k, y0: all.y0 * k, x1: Math.min(w, (all.x1 + 1) * k) - 1, y1: Math.min(h, (all.y1 + 1) * k) - 1 };
    return { ok: true, white, box, touch, pale, mid };
  }
  function pass(src, w, h, r, fn) {   // مرور أفقي ثم عمودي
    const run = (a, len, lines, step, jump) => {
      const out = new Float32Array(a.length);
      for (let l = 0; l < lines; l++) for (let k = 0; k < len; k++) {
        let v = 0, c = 0;
        for (let d = -r; d <= r; d++) if (k + d >= 0 && k + d < len) { const q = a[l * jump + (k + d) * step]; v = fn(v, q); c++; }
        out[l * jump + k * step] = fn === Math.max ? v : v / c;
      }
      return out;
    };
    return run(run(src, w, h, 1, w), h, w, w, 1);
  }
  const grow = (a, w, h, r) => pass(a, w, h, r, Math.max);
  const blur = (a, w, h, r) => pass(a, w, h, r, (s, v) => s + v);

  /** مربع القص حول المنتج. إذا كان المنتج واصلاً لطرف الصورة تبقى بدون قص */
  function frame(r, w, h) {
    if (r.touch) return { x: 0, y: 0, w, h };
    const bw = r.box.x1 - r.box.x0 + 1, bh = r.box.y1 - r.box.y0 + 1;
    const s = Math.round(Math.max(bw, bh) / (1 - PAD * 2));
    return { x: Math.round(r.box.x0 + bw / 2 - s / 2), y: Math.round(r.box.y0 + bh / 2 - s / 2), w: s, h: s };
  }

  const WHY = {
    mixed: 'خلفية هذه الصورة ليست لوناً واحداً، فما نقدر نبيّضها.',
    dark: 'خلفية هذه الصورة غامقة. الزر للخلفيات الفاتحة فقط.',
    pale: 'المنتج فاتح مثل خلفيته، ولو بيّضناها يختفي. خلّيناها كما هي.',
    empty: 'ما قدرنا نحدد المنتج في هذه الصورة.',
    load: 'تعذّر فتح الصورة. ارفعها من جهازك إلى الوسائط ثم جرّب.',
    done: 'الصورة جاهزة: خلفيتها بيضاء ومقصوصة. ما تحتاج تعديل.',
    doneTouch: 'خلفية الصورة بيضاء والمنتج واصل لطرفها. ما تحتاج تعديل.'
  };
  const fail = k => Object.assign(new Error(WHY[k]), { code: k });
  const canvas = (w, h) => Object.assign(document.createElement('canvas'), { width: w, height: h });

  async function process(url) {
    const src = new URL(url, location.origin + '/').href, img = new Image();
    if (new URL(src).origin !== location.origin) img.crossOrigin = 'anonymous';
    img.src = src;
    try { await img.decode(); } catch (e) { throw fail('load'); }
    const k = Math.min(1, MAX / Math.max(img.naturalWidth, img.naturalHeight));
    const w = Math.max(1, Math.round(img.naturalWidth * k)), h = Math.max(1, Math.round(img.naturalHeight * k));
    const cv = canvas(w, h), out = canvas(1, 1);
    try {
      const cx = cv.getContext('2d', { willReadFrequently: true });
      cx.drawImage(img, 0, 0, w, h);
      let d;
      try { d = cx.getImageData(0, 0, w, h); } catch (e) { throw fail('load'); }
      const r = clean(d.data, w, h);
      if (!r.ok) throw fail(r.why);
      const f = frame(r, w, h);
      if (r.touch && r.pale) throw fail('pale');
      if (r.white && r.touch) throw fail('doneTouch');
      if ((r.white || r.pale) && Math.abs(w - h) <= Math.max(w, h) * .03 && f.w >= Math.max(w, h) * .92) throw fail(r.white ? 'done' : 'pale');
      if (!r.pale) cx.putImageData(d, 0, 0);
      const big = Math.max(f.w, f.h), s = big < MIN ? MIN / big : Math.min(1, MAX / big);
      out.width = Math.round(f.w * s); out.height = Math.round(f.h * s);
      const ox = out.getContext('2d');
      ox.fillStyle = r.pale ? `rgb(${r.mid.join(',')})` : '#fff'; ox.fillRect(0, 0, out.width, out.height);
      ox.imageSmoothingEnabled = true; ox.imageSmoothingQuality = 'high';
      ox.drawImage(cv, -f.x * s, -f.y * s, w * s, h * s);
      const blob = await new Promise(y => out.toBlob(y, 'image/jpeg', .95));
      if (!blob) throw fail('load');
      return { blob, touch: r.touch, pale: r.pale };
    } finally { cv.width = cv.height = out.width = out.height = 0; }   // ذاكرة الآيفون محدودة
  }

  // ===== النافذة: صورة واحدة بحجم كبير، أو عدة صور كل واحدة بعلامة ✓ =====
  const esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const count = n => n === 1 ? 'صورة واحدة' : n === 2 ? 'صورتين' : n <= 10 ? `${n} صور` : `${n} صورة`;
  let dlg, cur = null;   // cur = { list, upload, resolve, saved, busy, ready }
  const $ = s => dlg.querySelector(s);
  function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'dlg dlg-md icl';
    dlg.setAttribute('aria-labelledby', 'iclT');
    dlg.innerHTML = `<div class="dlg-head"><h3 id="iclT">تبييض وقص</h3><button type="button" class="ic dlg-x" aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
      <div class="dlg-body"><ul class="icl-list"></ul><p class="hint icl-note"></p></div>
      <div class="dlg-foot"><span class="save-msg icl-msg" role="status"></span><button type="button" class="btn o icl-no">إلغاء</button><button type="button" class="btn icl-ok" disabled></button></div>`;
    document.body.appendChild(dlg);
    const close = () => { if (!cur?.busy) dlg.close(); };
    $('.dlg-x').addEventListener('click', close);
    $('.icl-no').addEventListener('click', close);
    dlg.addEventListener('click', e => { if (e.target === dlg) close(); });
    dlg.addEventListener('keydown', e => { if (e.key === 'Escape' && cur?.busy) e.preventDefault(); });
    dlg.addEventListener('cancel', e => { if (e.target === dlg && cur?.busy) e.preventDefault(); });
    dlg.addEventListener('close', () => {
      if (cur?.busy) { dlg.showModal(); return; }   // الحفظ ما خلص: لا تنغلق (Esc مرتين أو زر الرجوع)
      const c = cur; cur = null;
      if (!c) return;
      c.list.forEach(x => x.link && URL.revokeObjectURL(x.link));
      $('.icl-list').innerHTML = '';
      c.resolve(c.saved);
    });
    $('.icl-list').addEventListener('change', e => { const x = cur?.list[e.target.dataset.i]; if (x) { x.on = e.target.checked; foot(); } });
    $('.icl-ok').addEventListener('click', save);
  }
  const say = (t, type = '') => { $('.icl-msg').textContent = t; $('.icl-msg').className = 'save-msg icl-msg ' + type; };
  const row = x => $('.icl-list').children[x.i];
  function note(x, t, type = '') { const n = row(x).querySelector('.icl-st'); n.textContent = t; n.className = 'icl-st ' + type; }
  function foot() {
    const n = cur.list.filter(x => x.on && x.blob && !x.saved).length, many = cur.list.length > 1;
    $('.icl-ok').textContent = many ? (n ? `استخدم ${count(n)}` : 'استخدم الصور الجديدة') : 'استخدم الصورة الجديدة';
    $('.icl-ok').disabled = !n || !cur.ready || cur.busy;
    dlg.querySelectorAll('.icl-no, .dlg-x').forEach(b => { b.disabled = cur.busy; });
    dlg.querySelectorAll('.icl-list input').forEach(b => { const x = cur.list[b.dataset.i]; b.disabled = cur.busy || !x.blob || x.saved; b.checked = !!x.on; });
  }
  async function save() {
    const c = cur;
    if (!c || c.busy || !c.ready) return;
    const todo = c.list.filter(x => x.on && x.blob && !x.saved);
    c.busy = true; foot();
    let bad = 0;
    for (const [k, x] of todo.entries()) {
      say(todo.length > 1 ? `جارٍ الحفظ ${k + 1} من ${todo.length}…` : 'جارٍ الحفظ…');
      try {
        const fd = new FormData(), base = (x.im.name || 'image').split('/').pop().replace(/\.[^.]+$/, '').slice(0, 200) || 'image';
        fd.append('file', new File([x.blob], base + '.jpg', { type: 'image/jpeg' }));
        if (x.im.id) fd.append('copy_of', x.im.id);
        else if (x.im.alt) fd.append('alt', x.im.alt);
        const r = await c.upload(fd);
        x.saved = true;
        c.saved.push({ im: x.im, file: r.file });
        note(x, '✓ انحفظت', 'ok');
      } catch (e) { bad++; note(x, e.message, 'err'); }
    }
    c.busy = false;
    if (!bad) { dlg.close(); return; }
    foot();
    say(`ما انحفظت ${count(bad)}. جرّب مرة ثانية.`, 'err');
  }
  /** ims = [{ id (رقمها في الوسائط أو null), url, name, alt }]. يرجع ما انحفظ: [{ im, file }]، وفاضي عند الإلغاء */
  function open(ims, { upload, note: hint = '' }) {
    if (!dlg) build();
    return new Promise(resolve => {
      const c = cur = { list: ims.map((im, i) => ({ im, i })), upload, resolve, saved: [], busy: false, ready: false };
      const many = ims.length > 1;
      dlg.classList.toggle('icl-many', many);
      $('.icl-list').innerHTML = c.list.map(x => `<li>
        ${many ? `<label class="icl-ck"><input type="checkbox" data-i="${x.i}" disabled aria-label="استخدم الصورة ${x.i + 1}"></label>` : ''}
        <figure><div class="icl-pic"><img src="${esc(x.im.url)}" alt="الصورة قبل"></div><figcaption>قبل</figcaption></figure>
        <figure><div class="icl-pic"><img alt="الصورة بعد" data-b hidden></div><figcaption>بعد</figcaption></figure>
        <p class="icl-st">${many ? 'بالانتظار…' : 'جارٍ التجهيز…'}</p></li>`).join('');
      $('.icl-note').textContent = hint;
      say(''); foot();
      dlg.showModal();
      $('.dlg-body').scrollTop = 0;
      run(c);
    });
  }
  async function run(c) {
    const many = c.list.length > 1;
    for (const x of c.list) {   // وحدة وحدة حتى لا يثقل الجوال
      if (many) say(`جارٍ التجهيز ${x.i + 1} من ${c.list.length}…`);
      note(x, 'جارٍ التجهيز…');
      await new Promise(r => setTimeout(r, 30));
      if (cur !== c) return;
      try {
        const r = await process(x.im.url);
        if (cur !== c) return;
        x.blob = r.blob; x.link = URL.createObjectURL(r.blob); x.on = true;
        const b = row(x).querySelector('[data-b]');
        b.src = x.link; b.hidden = false;
        note(x, r.pale ? 'المنتج فاتح مثل خلفيته، فقصّينا الفراغ بدون تبييض حتى لا يختفي.' : r.touch ? 'المنتج واصل لطرف الصورة، فبيّضنا الخلفية بدون قص.' : '');
      } catch (e) {
        if (cur !== c) return;
        note(x, e.code ? e.message : WHY.load, /^(done|pale)/.test(e.code) ? '' : 'err');
      }
      foot();
    }
    c.ready = true; foot();
    const n = c.list.filter(x => x.blob).length;
    say(many ? (n === c.list.length ? `${count(n)} جاهزة. شيل ✓ عن اللي ما تبيها.` : n ? `${count(n)} جاهزة من ${c.list.length}.` : 'ما فيه صور تحتاج تعديل.') : '');
  }

  return { open, clean, frame, process };
})();
