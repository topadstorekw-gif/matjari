// نقطة البيع: مسح الباركود بكاميرا الجوال (180، 24) + قارئ الباركود الخارجي (USB/بلوتوث)
// الكاميرا: BarcodeDetector المدمج في المتصفح إن وُجد، وإلا مكتبة ZXing (تُحمَّل عند أول فتح فقط)
const PosScanner = (function () {
  const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'code_93', 'itf', 'qr_code'];
  let zxingLoading = null;

  function loadZxing() {
    if (window.ZXing) return Promise.resolve();
    zxingLoading = zxingLoading || new Promise((ok, fail) => {
      const s = document.createElement('script');
      s.src = '/vendor/zxing/zxing.min.js';
      s.onload = ok;
      s.onerror = () => { zxingLoading = null; fail(new Error('تعذّر تحميل قارئ الباركود.')); };
      document.head.appendChild(s);
    });
    return zxingLoading;
  }

  async function nativeDetector() {
    if (!('BarcodeDetector' in window)) return null;
    try {
      const supported = await window.BarcodeDetector.getSupportedFormats();
      const f = FORMATS.filter(x => supported.includes(x));
      return f.length ? new window.BarcodeDetector({ formats: f }) : null;
    } catch (e) { return null; }
  }

  function beep() {
    try {
      const ctx = beep.ctx || (beep.ctx = new (window.AudioContext || window.webkitAudioContext)());
      const o = ctx.createOscillator(), g = ctx.createGain();
      o.frequency.value = 1650; g.gain.value = 0.08;
      o.connect(g); g.connect(ctx.destination);
      o.start(); o.stop(ctx.currentTime + 0.09);
    } catch (e) {}
    try { navigator.vibrate && navigator.vibrate(40); } catch (e) {}
  }

  /**
   * يفتح شاشة المسح. opts: { title, continuous (يستمر بعد كل مسح، للجرد), onCode(code) → يرجع نصاً لعرضه أو Promise }
   * يرجع دالة الإغلاق.
   */
  function open(opts) {
    const ov = document.createElement('div');
    ov.className = 'scan';
    ov.innerHTML = `
      <div class="scan-top">
        <button class="scan-x" aria-label="إغلاق">✕</button>
        <b>${opts.title || 'مسح الباركود'}</b>
        <button class="scan-torch" hidden aria-label="الفلاش">⚡</button>
      </div>
      <div class="scan-cam"><video playsinline muted autoplay></video><div class="scan-frame"><i></i></div></div>
      <div class="scan-msg" aria-live="polite">وجّه الكاميرا على الباركود</div>
      <form class="scan-manual"><input inputmode="text" autocomplete="off" placeholder="أو اكتب الباركود هنا" dir="ltr"><button class="btn">إضافة</button></form>`;
    (opts.parent || document.getElementById('pzLayer') || document.body).appendChild(ov);
    document.documentElement.classList.add('scanning');
    const video = ov.querySelector('video'), msg = ov.querySelector('.scan-msg');
    let stream = null, stopped = false, last = '', lastAt = 0, busy = false, zxReader = null, raf = 0;

    async function handle(code) {
      code = String(code || '').trim();
      const now = Date.now();
      if (!code || busy || (code === last && now - lastAt < 1500)) return;
      last = code; lastAt = now; busy = true;
      beep();
      ov.classList.add('hit');
      setTimeout(() => ov.classList.remove('hit'), 250);
      try {
        const r = await opts.onCode(code);
        msg.textContent = r || code;
        msg.className = 'scan-msg ok';
        if (!opts.continuous) return close();
      } catch (e) {
        msg.textContent = e.message || 'لم يتم العثور على المنتج';
        msg.className = 'scan-msg err';
      } finally { busy = false; }
    }

    async function start() {
      if (!navigator.mediaDevices?.getUserMedia) {
        msg.textContent = 'الكاميرا غير متاحة في هذا المتصفح. اكتب الباركود يدوياً.';
        return;
      }
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 }, focusMode: { ideal: 'continuous' } }, audio: false });
      } catch (e) {
        msg.textContent = 'لم يُسمح بالكاميرا. اسمح بها من إعدادات المتصفح أو اكتب الباركود يدوياً.';
        msg.className = 'scan-msg err';
        return;
      }
      if (stopped) return stream.getTracks().forEach(t => t.stop());
      video.srcObject = stream;
      await video.play().catch(() => {});
      // الفلاش (أندرويد)
      const track = stream.getVideoTracks()[0];
      try { if (track.getCapabilities?.().focusMode?.includes('continuous')) track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {}); } catch (e) {}
      try {
        if (track.getCapabilities && track.getCapabilities().torch) {
          const tb = ov.querySelector('.scan-torch'); let on = false;
          tb.hidden = false;
          tb.onclick = () => { on = !on; track.applyConstraints({ advanced: [{ torch: on }] }).catch(() => {}); tb.classList.toggle('on', on); };
        }
      } catch (e) {}

      const det = await nativeDetector();
      if (det) {
        const loop = async () => {
          if (stopped) return;
          if (video.readyState >= 2 && !busy) {
            try { const r = await det.detect(video); if (r && r[0]) handle(r[0].rawValue); } catch (e) {}
          }
          raf = setTimeout(loop, 120);
        };
        return loop();
      }
      // بديل: ZXing (آيفون Safari وأي متصفح بدون BarcodeDetector).
      // نقرأ الإطارات بأنفسنا من الفيديو إلى canvas (دوال الفيديو في المكتبة تنتظر حدث «playing» الذي سبقها فلا تبدأ أبداً).
      try {
        await loadZxing();
        if (stopped) return;
        const Z = window.ZXing;
        const hints = new Map();
        hints.set(Z.DecodeHintType.POSSIBLE_FORMATS, [Z.BarcodeFormat.EAN_13, Z.BarcodeFormat.EAN_8, Z.BarcodeFormat.UPC_A, Z.BarcodeFormat.UPC_E,
          Z.BarcodeFormat.CODE_128, Z.BarcodeFormat.CODE_39, Z.BarcodeFormat.CODE_93, Z.BarcodeFormat.ITF, Z.BarcodeFormat.QR_CODE]);
        hints.set(Z.DecodeHintType.TRY_HARDER, true);
        const reader = new Z.MultiFormatReader();
        reader.setHints(hints);
        zxReader = { reset() {} };
        const cv = document.createElement('canvas');
        const cx = cv.getContext('2d', { willReadFrequently: true });
        let flip = false;
        const tick = () => {
          if (stopped) return;
          const w = video.videoWidth, h = video.videoHeight;
          if (w && h && !busy) {
            // منطقة الإطار في الوسط (أسرع وأدق)، وبالتناوب الصورة كاملة
            const full = (flip = !flip);
            const cw = full ? w : Math.round(w * 0.8), ch = full ? h : Math.round(h * 0.5);
            const scale = Math.min(1, 1280 / cw);
            cv.width = Math.round(cw * scale); cv.height = Math.round(ch * scale);
            cx.drawImage(video, (w - cw) / 2, (h - ch) / 2, cw, ch, 0, 0, cv.width, cv.height);
            try {
              const bmp = new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(cv)));
              const res = reader.decodeWithState(bmp);
              if (res) handle(res.getText());
            } catch (e) { /* لا يوجد باركود في هذا الإطار */ }
            reader.reset();
          }
          raf = setTimeout(tick, 140);
        };
        tick();
      } catch (e) {
        msg.textContent = e.message || 'تعذّر تشغيل قارئ الباركود. اكتب الباركود يدوياً.';
        msg.className = 'scan-msg err';
      }
    }

    function close() {
      if (stopped) return;
      stopped = true;
      clearTimeout(raf);
      try { zxReader && zxReader.reset(); } catch (e) {}
      if (stream) stream.getTracks().forEach(t => t.stop());
      ov.remove();
      document.documentElement.classList.remove('scanning');
      document.removeEventListener('keydown', esc);
      opts.onClose && opts.onClose();
    }
    const esc = e => { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', esc);
    ov.querySelector('.scan-x').onclick = close;
    ov.querySelector('.scan-manual').onsubmit = e => {
      e.preventDefault();
      const inp = e.target.querySelector('input');
      const v = inp.value; inp.value = '';
      last = ''; handle(v);
    };
    start();
    return close;
  }

  /**
   * قارئ باركود خارجي (يعمل كلوحة مفاتيح): أحرف سريعة متتالية ثم Enter
   * لا يتدخل عند الكتابة داخل حقل نص.
   */
  function listenWedge(cb) {
    let buf = '', t0 = 0;
    document.addEventListener('keydown', e => {
      const tag = (e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
      if (document.documentElement.classList.contains('scanning')) return;
      const now = Date.now();
      if (now - t0 > 80) buf = '';
      t0 = now;
      if (e.key === 'Enter') {
        if (buf.length >= 4) { e.preventDefault(); cb(buf); }
        buf = '';
      } else if (e.key.length === 1) buf += e.key;
    });
  }

  return { open, listenWedge, beep };
})();
window.PosScanner = PosScanner;
