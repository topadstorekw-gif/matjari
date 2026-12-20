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

  async function request(method, path, body, retried) {
    const headers = { Accept: 'application/json' };
    const isForm = body instanceof FormData;   // رفع ملفات (صور)
    if (method !== 'GET') {
      await ensureCsrf();
      if (!isForm) headers['Content-Type'] = 'application/json';
      headers['X-XSRF-TOKEN'] = readCookie('XSRF-TOKEN') || '';
    }
    let res;
    try {
      res = await fetch('/api/' + path, {
        method, headers, credentials: 'same-origin',
        body: method === 'GET' ? undefined : isForm ? body : JSON.stringify(body || {})
      });
    } catch (e) {
      throw new Error('تعذّر الاتصال بالخادم. تحقق من الإنترنت وحاول مرة أخرى.');
    }
    const data = await res.json().catch(() => ({}));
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
      throw Object.assign(new Error(data.error?.message || data.message || 'حدث خطأ. حاول مرة أخرى.'), { status: res.status, fields: data.error?.fields, code: data.error?.code, email: data.error?.email, issues: data.error?.issues });
    }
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
