// الاتصال بالخادم (Laravel) - مشترك بين كل الصفحات
// يضيف تلقائياً رمز الحماية CSRF الذي يطلبه Laravel لكل طلب يغيّر بيانات
const Api = (function () {
  const readCookie = name => {
    const m = document.cookie.match('(?:^|; )' + name + '=([^;]*)');
    return m ? decodeURIComponent(m[1]) : null;
  };

  async function ensureCsrf() {
    if (!readCookie('XSRF-TOKEN')) await fetch('/api/csrf', { credentials: 'same-origin' });
  }

  // طلبات GET المتطابقة في نفس اللحظة (main.js + checkout.js مثلاً) تشترك في طلب واحد، وكل متصل يأخذ نسخته من البيانات
  const inflight = new Map();
  async function send(method, path, body, headers, isForm) {
    let res;
    try {
      res = await fetch('/api/' + path, {
        method, headers, credentials: 'same-origin',
        body: method === 'GET' ? undefined : isForm ? body : JSON.stringify(body || {})
      });
    } catch (e) {
      return { failed: true };
    }
    return { res, text: await res.text().catch(() => '') };
  }
  function shared(path, headers) {
    let p = inflight.get(path);
    if (!p) {
      p = send('GET', path, undefined, headers, false);
      inflight.set(path, p);
      const done = () => { if (inflight.get(path) === p) inflight.delete(path); };
      p.then(done, done);
    }
    return p;
  }

  // بيانات عامة يحفظها المتصفح 60 ثانية (SecurityHeaders::BROWSER_CACHE): بعد أي حفظ في لوحة التحكم نجلبها من جديد فيظهر التغيير فوراً
  const PUBLIC_CACHED = ['site', 'categories', 'brands'];
  let refreshTimer = 0;
  function refreshPublic() {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => PUBLIC_CACHED.forEach(p => fetch('/api/' + p, { cache: 'reload', credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => {})), 300);
  }

  async function request(method, path, body, retried) {
    const headers = { Accept: 'application/json' };
    const isForm = body instanceof FormData;   // رفع ملفات (صور)
    if (method !== 'GET') {
      await ensureCsrf();
      if (!isForm) headers['Content-Type'] = 'application/json';
      headers['X-XSRF-TOKEN'] = readCookie('XSRF-TOKEN') || '';
      inflight.clear();   // بعد أي حفظ: طلبات GET الجديدة لا تشترك مع طلب بدأ قبل الحفظ
    }
    const r = method === 'GET' ? await shared(path, headers) : await send(method, path, body, headers, isForm);
    if (r.failed) throw new Error('تعذّر الاتصال بالخادم. تحقق من الإنترنت وحاول مرة أخرى.');
    const res = r.res;
    let data;
    try { data = r.text ? JSON.parse(r.text) : {}; } catch (e) { data = {}; }
    // انتهت صلاحية رمز الحماية: نجلب رمزاً جديداً ونعيد المحاولة مرة واحدة
    if (res.status === 419 && !retried) {
      await fetch('/api/csrf', { credentials: 'same-origin' });
      return request(method, path, body, true);
    }
    if (res.status === 413) throw new Error('حجم الملف أكبر من المسموح في السيرفر.');
    if (!res.ok) {
      // لوحة التحكم مقفلة بعد عدم الاستخدام (dashboard-lock.js يعرض شاشة رمز PIN)
      if (res.status === 423 && data.error?.code === 'admin_locked') window.dispatchEvent(new CustomEvent('admin:locked'));
      // جهاز الكاشير: صفحات اللوحة خارج نقطة البيع مقفلة لهذه الجلسة
      if (res.status === 403 && data.error?.code === 'pos_device') { window.PosDevice = true; if (!location.hash.startsWith('#pos')) location.replace('#pos/sell'); }
      throw Object.assign(new Error(data.error?.message || data.message || 'حدث خطأ. حاول مرة أخرى.'), { status: res.status, fields: data.error?.fields, code: data.error?.code, email: data.error?.email, issues: data.error?.issues, key: data.error?.key, stock: data.error?.stock });
    }
    // حفظ في لوحة التحكم (عدا الدخول/الخروج ونبضة القفل كل 5 ثوانٍ، ونقطة البيع والطلبات: لا تغيّر هذه البيانات)
    if (method !== 'GET' && path.startsWith('admin/') && !/^admin\/(auth|systempos|orders)\//.test(path)) refreshPublic();
    return data;
  }

  return {
    get: path => request('GET', path),
    post: (path, body) => request('POST', path, body),
    put: (path, body) => request('PUT', path, body),
    patch: (path, body) => request('PATCH', path, body),
    del: (path, body) => request('DELETE', path, body),
    // body من نوع FormData لرفع الصور
    upload: (path, formData) => request('POST', path, formData)
  };
})();
