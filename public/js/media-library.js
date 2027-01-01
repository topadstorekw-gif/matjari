// مكتبة الوسائط: مجلدات + رفع صور + بيانات SEO
// تعمل بطريقتين: صفحة كاملة في لوحة التحكم، أو نافذة اختيار صورة (MediaLibrary.pick)
const MediaLibrary = (function () {
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const num = (n, one, two, few, many) => n === 1 ? one : n === 2 ? two : (n % 100 >= 3 && n % 100 <= 10) ? `${n} ${few}` : `${n} ${many}`;
  const imgs = n => num(n, 'صورة واحدة', 'صورتين', 'صور', 'صورة');
  const size = b => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  const ICON = {
    folder: '<svg viewBox="0 0 24 24"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5h4.6l2 2.2h8.4A1.5 1.5 0 0 1 21 8.7v9.8a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/></svg>',
    newFolder: '<svg viewBox="0 0 24 24"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5h4.6l2 2.2h8.4A1.5 1.5 0 0 1 21 8.7v9.8a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/><path d="M12 10.5v6M9 13.5h6"/></svg>',
    upload: '<svg viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>',
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    check: '<svg viewBox="0 0 24 24"><path d="m5 12 5 5 9-10"/></svg>',
    x: '<svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    home: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/></svg>',
    clean: '<svg viewBox="0 0 24 24"><path d="M7 3v11a3 3 0 0 0 3 3h11M3 7h11a3 3 0 0 1 3 3v11"/></svg>',
    link: '<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg>'
  };
  let canEdit = true;
  document.addEventListener('admin:ready', e => { canEdit = e.detail.role !== 'staff'; instances.forEach(i => i.refreshRole()); });
  if (window.AdminMe) canEdit = window.AdminMe.role !== 'staff';
  const instances = [];

  // ===== نوافذ صغيرة مشتركة: إدخال اسم، وتأكيد =====
  const small = document.createElement('dialog');
  small.className = 'dlg dlg-sm';
  small.innerHTML = `<form method="dialog" class="ml-small">
      <div class="dlg-head"><h3></h3></div>
      <div class="dlg-body"><div class="fld" hidden><label for="mlName">الاسم</label><input class="fi" id="mlName" maxlength="80" autocomplete="off"><small class="ferr"></small></div><p class="ml-small-text"></p></div>
      <div class="dlg-foot"><button type="button" class="btn o" value="cancel">إلغاء</button><button type="submit" class="btn" value="ok">حفظ</button></div>
    </form>`;
  document.body.appendChild(small);
  small.querySelector('[value="cancel"]').addEventListener('click', () => small.close('cancel'));
  small.addEventListener('click', e => { if (e.target === small) small.close('cancel'); });
  function ask({ title, text = '', value = null, ok = 'حفظ', danger = false, validate }) {
    return new Promise(resolve => {
      const fld = small.querySelector('.fld'), input = small.querySelector('input'), okBtn = small.querySelector('[value="ok"]');
      small.querySelector('h3').textContent = title;
      small.querySelector('.ml-small-text').textContent = text;
      fld.hidden = value === null;
      fld.classList.remove('invalid');
      input.value = value ?? '';
      okBtn.textContent = ok;
      okBtn.classList.toggle('danger', danger);
      const form = small.querySelector('form');
      const submit = async e => {
        e.preventDefault();
        if (value !== null && validate) {
          const err = await validate(input.value.trim());
          if (err) { fld.classList.add('invalid'); fld.querySelector('.ferr').textContent = err; input.focus(); return; }
        }
        form.removeEventListener('submit', submit);
        small.close('ok');
        resolve(value === null ? true : input.value.trim());
      };
      form.addEventListener('submit', submit);
      small.addEventListener('close', () => { form.removeEventListener('submit', submit); if (small.returnValue !== 'ok') resolve(null); }, { once: true });
      small.returnValue = '';
      small.showModal();
      (value !== null ? input : small.querySelector('[value="cancel"]')).focus();
      if (value !== null) input.select();
    });
  }

  // ===== الرفع مع شريط التقدم =====
  const cookie = n => { const m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : ''; };
  async function xhrUpload(fd, onProgress, retried) {
    if (!cookie('XSRF-TOKEN')) await fetch('/api/csrf', { credentials: 'same-origin' });
    const res = await new Promise((resolve, reject) => {
      const x = new XMLHttpRequest();
      x.open('POST', '/api/admin/media');
      x.setRequestHeader('Accept', 'application/json');
      x.setRequestHeader('X-XSRF-TOKEN', cookie('XSRF-TOKEN'));
      x.withCredentials = true;
      x.upload.onprogress = e => e.lengthComputable && onProgress(e.loaded / e.total);
      x.onload = () => { let d = {}; try { d = JSON.parse(x.responseText); } catch (e) { /* */ } resolve({ status: x.status, data: d }); };
      x.onerror = () => reject(new Error('تعذّر الاتصال بالخادم.'));
      x.send(fd);
    });
    if (res.status === 419 && !retried) { await fetch('/api/csrf', { credentials: 'same-origin' }); return xhrUpload(fd, onProgress, true); }
    if (res.status === 413) throw new Error('حجم الصورة أكبر من المسموح في السيرفر.');
    if (res.status >= 400) throw new Error(res.data.error?.message || 'تعذّر رفع الصورة.');
    return res.data;
  }
  // تصغير الصور الكبيرة جداً في المتصفح قبل الرفع، مع الحفاظ على اسمها
  async function shrink(file) {
    if (file.size < 2.5e6) return file;
    try {
      const bmp = await createImageBitmap(file);
      const s = Math.min(1, 2000 / Math.max(bmp.width, bmp.height));
      const cv = document.createElement('canvas');
      cv.width = Math.round(bmp.width * s); cv.height = Math.round(bmp.height * s);
      cv.getContext('2d').drawImage(bmp, 0, 0, cv.width, cv.height);
      const blob = await new Promise(r => cv.toBlob(r, 'image/webp', 0.9));
      if (!blob || blob.type !== 'image/webp') return file;
      return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', { type: 'image/webp' });
    } catch (e) { return file; }
  }

  // «تبييض وقص» لصورة أو أكثر: ترجع ما انحفظ [{ im, file }]
  const NOTE = 'الجديدة تاخذ مكان القديمة، والقديمة تنحذف من الوسائط. إذا منتج أو قسم يستخدم القديمة تبقى.';
  const clean = (ims, note) => ImageClean.open(ims, { upload: fd => xhrUpload(fd, () => {}), note });
  // يحذف القديمة إذا لا يستخدمها شيء. يرجع المحذوف، أو null إذا تعذّر الحذف
  async function dropOld(ids) {
    const gone = [];
    try { for (let i = 0; i < ids.length; i += 200) gone.push(...(await Api.post('admin/media/drop-old', { ids: ids.slice(i, i + 200) })).deleted); }
    catch (e) { return null; }
    return gone;
  }
  const left = (ids, gone) => {
    if (!gone) return ' تعذّر حذف القديمة، بقت في الوسائط.';
    const n = ids.filter(i => !gone.includes(i)).length;
    return n ? ` ${n === 1 ? 'القديمة بقت' : `${imgs(n)} قديمة بقت`} لأن فيه منتج أو قسم يستخدمها.` : '';
  };

  // ===== إنشاء مكتبة داخل عنصر =====
  function create(root, opts = {}) {
    const pick = !!opts.pick;
    const multi = () => pick && !!opts.multi?.();
    const picked = new Map();   // الصور المختارة في وضع الاختيار المتعدد (بترتيب الاختيار)
    const isSel = id => pick ? picked.has(id) : selected.has(id);
    root.classList.add('ml');
    root.innerHTML = `
      <div class="ml-top">
        <nav class="ml-crumbs" aria-label="المجلد الحالي"></nav>
        <div class="ml-tools">
          <input type="search" class="fi ml-q" placeholder="ابحث في الصور والمجلدات" aria-label="بحث في الصور والمجلدات">
          <button type="button" class="btn o ml-newf">${ICON.newFolder}<span>مجلد جديد</span></button>
          <label class="btn ml-up">${ICON.upload}<span>رفع صور</span><input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden></label>
        </div>
      </div>
      <div class="ml-bulk" hidden>
        <b class="ml-bulk-n"></b>
        <select class="fi ml-bulk-to" aria-label="نقل إلى مجلد"></select>
        <button type="button" class="btn o ml-bulk-move">نقل</button>
        <button type="button" class="btn o ml-bulk-clean">${ICON.clean}تبييض وقص</button>
        <button type="button" class="btn danger ml-bulk-del">حذف</button>
        <button type="button" class="link ml-bulk-clear">إلغاء التحديد</button>
      </div>
      <ul class="ml-queue" hidden></ul>
      <div class="ml-main">
        <div class="ml-area">
          <div class="ml-grid" role="list"></div>
          <div class="ml-empty" hidden></div>
          <div class="ml-drop" hidden>${ICON.upload}<b>أفلت الصور هنا</b><span class="ml-drop-to"></span></div>
        </div>
        <aside class="ml-side" aria-label="تفاصيل الصورة" hidden></aside>
      </div>
      <p class="save-msg ml-msg" role="status"></p>`;
    const $ = sel => root.querySelector(sel);
    const grid = $('.ml-grid'), side = $('.ml-side'), area = $('.ml-area');
    let folder = null, crumbs = [], folders = [], files = [], allFolders = [], active = null, q = '';
    const selected = new Set();
    let loadToken = 0;

    function msg(t, type) { const m = $('.ml-msg'); m.textContent = t; m.className = 'save-msg ml-msg ' + (type || ''); }
    const folderName = id => id ? (allFolders.find(f => f.id === id)?.name || '') : 'الوسائط';
    function folderOptions(sel) {
      const kids = {};
      allFolders.forEach(f => { (kids[f.parent_id || 0] = kids[f.parent_id || 0] || []).push(f); });
      const out = [`<option value=""${!sel ? ' selected' : ''}>الوسائط (الرئيسية)</option>`];
      const walk = (pid, d) => (kids[pid] || []).forEach(f => {
        out.push(`<option value="${f.id}"${f.id === sel ? ' selected' : ''}>${'   '.repeat(d)}${d ? '↳ ' : ''}${esc(f.name)}</option>`);
        walk(f.id, d + 1);
      });
      walk(0, 0);
      return out.join('');
    }

    async function load(id = folder) {
      const token = ++loadToken;
      grid.setAttribute('aria-busy', 'true');
      try {
        const r = await Api.get(`admin/media?${q ? 'q=' + encodeURIComponent(q) : id ? 'folder=' + id : ''}`);
        if (token !== loadToken) return;
        folder = r.folder; crumbs = r.breadcrumbs; folders = r.folders; files = r.files; allFolders = r.all_folders;
        if (active && !files.find(f => f.id === active.id)) active = null;
        [...selected].forEach(i => { if (!files.find(f => f.id === i)) selected.delete(i); });
        render();
        msg('');
      } catch (e) { msg(e.message, 'err'); }
      finally { grid.removeAttribute('aria-busy'); }
    }

    function render() {
      $('.ml-crumbs').innerHTML = q
        ? `<span class="ml-crumb cur">نتائج البحث عن «${esc(q)}»</span>`
        : [`<button type="button" class="ml-crumb${crumbs.length ? '' : ' cur'}" data-folder="">${ICON.home}الوسائط</button>`,
          ...crumbs.map((c, i) => `<span aria-hidden="true">‹</span><button type="button" class="ml-crumb${i === crumbs.length - 1 ? ' cur' : ''}" data-folder="${c.id}"${i === crumbs.length - 1 ? ' aria-current="page"' : ''}>${esc(c.name)}</button>`)].join('');
      grid.innerHTML =
        folders.map(f => `<div class="ml-folder" role="listitem">
          <button type="button" class="ml-open" data-folder="${f.id}" aria-label="فتح مجلد ${esc(f.name)}">${ICON.folder}<b>${esc(f.name)}</b>${f.path ? `<small class="ml-fpath">في: ${f.path.length ? f.path.map(esc).join(' ‹ ') : 'الوسائط'}</small>` : ''}<small>${f.files ? imgs(f.files) : 'فارغ'}${f.folders ? ` · ${num(f.folders, 'مجلد', 'مجلدين', 'مجلدات', 'مجلداً')}` : ''}</small></button>
          ${canEdit ? `<div class="ml-fact"><button type="button" class="cbtn" data-rename="${f.id}" aria-label="إعادة تسمية ${esc(f.name)}">${ICON.edit}</button><button type="button" class="cbtn danger" data-delf="${f.id}" aria-label="حذف مجلد ${esc(f.name)}">${ICON.del}</button></div>` : ''}
        </div>`).join('') +
        files.map(f => `<div class="ml-file${active?.id === f.id ? ' on' : ''}${isSel(f.id) ? ' sel' : ''}" role="listitem" data-id="${f.id}">
          <button type="button" class="ml-thumb" data-pick="${f.id}" aria-label="${esc(f.alt || f.name)}" aria-pressed="${active?.id === f.id}"><img src="${esc(f.thumb)}" alt="" loading="lazy"></button>
          ${(canEdit && !pick) || multi() ? `<label class="ml-check"><input type="checkbox" data-sel="${f.id}"${isSel(f.id) ? ' checked' : ''} aria-label="تحديد ${esc(f.alt || f.name)}"><span>${ICON.check}</span></label>` : ''}
          ${multi() && picked.has(f.id) ? `<span class="ml-order">${[...picked.keys()].indexOf(f.id) + 1}</span>` : ''}
          <span class="ml-cap">${f.alt ? esc(f.alt) : `<em>بدون نص بديل</em>`}</span>
          ${f.used ? `<span class="ml-used" title="مستخدمة في ${f.used}">مستخدمة</span>` : ''}
        </div>`).join('');
      const empty = !folders.length && !files.length;
      $('.ml-empty').hidden = !empty;
      $('.ml-empty').innerHTML = q ? `لا توجد صور أو مجلدات مطابقة لـ «${esc(q)}».`
        : `<b>${crumbs.length ? 'المجلد فارغ' : 'لا توجد صور بعد'}</b><p>${canEdit ? 'اضغط «رفع صور» أو اسحب الصور وأفلتها هنا.' : ''}</p>`;
      renderBulk();
      renderSide();
      opts.onChange?.(active, [...picked.values()]);
    }

    function renderBulk() {
      if (pick) { $('.ml-bulk').hidden = true; return; }
      const n = selected.size;
      $('.ml-bulk').hidden = !n;
      if (!n) return;
      $('.ml-bulk-n').textContent = `تم تحديد ${imgs(n)}`;
      $('.ml-bulk-to').innerHTML = folderOptions(folder);
    }

    function renderSide() {
      side.hidden = !active;
      if (!active) { side.innerHTML = ''; return; }
      const f = active;
      const ro = canEdit ? '' : ' disabled';
      side.innerHTML = `
        <div class="ml-side-head"><b>تفاصيل الصورة</b><button type="button" class="cbtn ml-side-x" aria-label="إغلاق التفاصيل">${ICON.x}</button></div>
        <div class="ml-prev"><img src="${esc(f.url)}" alt="${esc(f.alt || '')}"></div>
        <dl class="ml-meta">
          <div><dt>الملف</dt><dd dir="ltr">${esc(f.url.split('/').pop())}</dd></div>
          <div><dt>الأبعاد</dt><dd dir="ltr">${f.width && f.height ? `${f.width} × ${f.height}` : '—'}</dd></div>
          <div><dt>الحجم</dt><dd dir="ltr">${size(f.size)}</dd></div>
          <div><dt>الاستخدام</dt><dd>${f.used ? `في ${num(f.used, 'مكان واحد', 'مكانين', 'أماكن', 'مكاناً')}` : 'غير مستخدمة'}</dd></div>
        </dl>
        <form class="ml-form" novalidate>
          <div class="fld">
            <label for="mlAlt${f.id}">النص البديل (Alt) <span class="ml-count" data-for="alt"></span></label>
            <input class="fi" id="mlAlt${f.id}" name="alt" maxlength="160" value="${esc(f.alt)}" placeholder="مثال: سماعة جيمنج لاسلكية حمراء"${ro}>
            <small class="hint">وصف قصير لما في الصورة. تقرؤه محركات البحث وقارئات الشاشة. يفضّل أقل من 125 حرفاً.</small>
            <small class="ferr"></small>
          </div>
          <div class="fld">
            <label for="mlTitle${f.id}">عنوان الصورة</label>
            <input class="fi" id="mlTitle${f.id}" name="title" maxlength="160" value="${esc(f.title)}" placeholder="مثال: سماعة HyperX Cloud II"${ro}>
            <small class="ferr"></small>
          </div>
          <div class="fld">
            <label for="mlDesc${f.id}">الوصف</label>
            <textarea class="fi" id="mlDesc${f.id}" name="description" rows="3" maxlength="2000" placeholder="وصف أطول للصورة (اختياري)"${ro}>${esc(f.description)}</textarea>
            <small class="ferr"></small>
          </div>
          <div class="fld">
            <label for="mlFolder${f.id}">المجلد</label>
            <select class="fi" id="mlFolder${f.id}" name="folder_id"${ro}>${folderOptions(f.folder_id)}</select>
          </div>
          ${!f.alt ? '<p class="ml-warn">⚠ أضف نصاً بديلاً حتى تظهر الصورة في نتائج البحث.</p>' : ''}
          <div class="ml-side-btns">
            ${canEdit ? '<button type="submit" class="btn">حفظ</button>' : ''}
            ${canEdit ? `<button type="button" class="btn o ml-clean">${ICON.clean}تبييض وقص</button>` : ''}
            <button type="button" class="btn o ml-copy">${ICON.link}نسخ الرابط</button>
            ${canEdit ? `<button type="button" class="btn o danger-o ml-del">${ICON.del}حذف</button>` : ''}
          </div>
          <p class="save-msg ml-side-msg" role="status"></p>
        </form>`;
      const alt = side.querySelector('[name="alt"]');
      const counter = () => { const c = side.querySelector('[data-for="alt"]'); c.textContent = `${alt.value.length}/125`; c.classList.toggle('over', alt.value.length > 125); };
      alt.addEventListener('input', counter);
      counter();
    }

    // ===== الأحداث =====
    root.addEventListener('click', async e => {
      const t = e.target;
      const fb = t.closest('[data-folder]');
      if (fb && !fb.closest('.ml-fact')) {
        q = ''; $('.ml-q').value = '';
        active = null; selected.clear();
        load(fb.dataset.folder ? Number(fb.dataset.folder) : null);
        return;
      }
      const pb = t.closest('[data-pick]');
      if (pb) {
        const f = files.find(x => x.id === Number(pb.dataset.pick));
        active = active?.id === f.id && !pick ? null : f;
        if (multi()) { picked.has(f.id) && active === f && pb.getAttribute('aria-pressed') === 'true' ? picked.delete(f.id) : picked.set(f.id, f); }
        render();
        if (active && matchMedia('(max-width: 900px)').matches) side.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }
      if (t.closest('.ml-side-x')) { active = null; render(); return; }
      if (t.closest('.ml-copy')) {
        const url = new URL(active.url, location.origin + '/').href;
        try { await navigator.clipboard.writeText(url); side.querySelector('.ml-side-msg').textContent = '✓ تم نسخ الرابط'; }
        catch (err) { side.querySelector('.ml-side-msg').textContent = url; }
        return;
      }
      if (t.closest('.ml-clean')) {
        const f = active;
        const typed = ['alt', 'title', 'description'].map(k => [k, side.querySelector(`[name="${k}"]`).value]).filter(([k, v]) => v !== (f[k] || ''));   // كتابة لم تُحفظ بعد
        const n = (await clean([{ id: f.id, url: f.url, name: f.name }], pick ? 'الجديدة تنحفظ في الوسائط وتتحدد بدل القديمة.' : NOTE))[0]?.file;
        if (!n) return;
        // في نافذة الاختيار القديمة تنتظر حفظ المنتج (was)
        const rest = pick ? '' : left([f.id], await dropOld([f.id]));
        n.was = [...(f.was || []), f.id];
        if (picked.has(f.id)) {   // الجديدة تأخذ مكان الأصلية في ترتيب الاختيار
          const list = [...picked.values()].map(x => x.id === f.id ? n : x);
          picked.clear(); list.forEach(x => picked.set(x.id, x));
        }
        await load();
        active = files.find(x => x.id === n.id) || active;
        if (active?.id === n.id) active.was = n.was;
        render();
        if (active?.id === n.id) typed.forEach(([k, v]) => { const i = side.querySelector(`[name="${k}"]`); i.value = v; i.dispatchEvent(new Event('input')); });
        msg('✓ تم حفظ الصورة الجديدة.' + rest + (typed.length ? ' اضغط «حفظ» حتى تنحفظ النصوص اللي كتبتها.' : ''), 'ok');
        return;
      }
      if (t.closest('.ml-del')) {
        const f = active;
        const ok = await ask({ title: 'حذف الصورة؟', text: f.used ? `الصورة مستخدمة في ${num(f.used, 'مكان واحد', 'مكانين', 'أماكن', 'مكاناً')} (قسم أو علامة تجارية) وستُزال منها. لا يمكن التراجع.` : 'سيتم حذف الصورة من السيرفر نهائياً.', ok: 'حذف', danger: true });
        if (!ok) return;
        try { const r = await Api.del(`admin/media/${f.id}`); active = null; await load(); msg('✓ ' + r.message, 'ok'); } catch (err) { msg(err.message, 'err'); }
        return;
      }
      const rn = t.closest('[data-rename]');
      if (rn) {
        const f = folders.find(x => x.id === Number(rn.dataset.rename));
        const name = await ask({ title: 'إعادة تسمية المجلد', value: f.name, validate: async v => {
          if (!v) return 'اكتب اسم المجلد.';
          try { await Api.post(`admin/media/folders/${f.id}`, { name: v }); return null; } catch (err) { return err.message; }
        } });
        if (name) { await load(); msg('✓ تم حفظ المجلد.', 'ok'); }
        return;
      }
      const df = t.closest('[data-delf]');
      if (df) {
        const f = folders.find(x => x.id === Number(df.dataset.delf));
        const what = [f.files ? imgs(f.files) : '', f.folders ? num(f.folders, 'مجلد', 'مجلدين', 'مجلدات', 'مجلداً') : ''].filter(Boolean).join(' و');
        const ok = await ask({ title: `حذف مجلد «${f.name}»؟`, text: what ? `محتواه (${what}) لن يُحذف، سينتقل إلى «${folderName(folder)}».` : 'المجلد فارغ.', ok: 'حذف المجلد', danger: true });
        if (!ok) return;
        try { const r = await Api.del(`admin/media/folders/${f.id}`); await load(); msg('✓ ' + r.message, 'ok'); } catch (err) { msg(err.message, 'err'); }
      }
    });
    root.addEventListener('dblclick', e => {
      const pb = e.target.closest('[data-pick]');
      if (pb && pick) opts.onPick?.(files.find(x => x.id === Number(pb.dataset.pick)));
    });
    root.addEventListener('change', e => {
      const c = e.target.closest('[data-sel]');
      if (!c) return;
      const id = Number(c.dataset.sel);
      if (pick) { c.checked ? picked.set(id, files.find(x => x.id === id)) : picked.delete(id); render(); return; }
      c.checked ? selected.add(id) : selected.delete(id);
      c.closest('.ml-file').classList.toggle('sel', c.checked);
      renderBulk();
    });
    side.addEventListener('submit', async e => {
      e.preventDefault();
      const form = e.target, f = active, m = form.querySelector('.ml-side-msg');
      const data = Object.fromEntries(new FormData(form));
      data.folder_id = data.folder_id ? Number(data.folder_id) : null;
      m.textContent = 'جارٍ الحفظ…'; m.className = 'save-msg ml-side-msg';
      try {
        const r = await Api.post(`admin/media/${f.id}`, data);
        const moved = r.file.folder_id !== folder && !q;
        Object.assign(f, r.file);
        if (moved) { active = null; await load(); msg('✓ تم نقل الصورة إلى «' + folderName(r.file.folder_id) + '».', 'ok'); return; }
        render();
        const m2 = side.querySelector('.ml-side-msg'); m2.textContent = '✓ ' + r.message; m2.className = 'save-msg ml-side-msg ok';
      } catch (err) {
        Object.entries(err.fields || {}).forEach(([k, v]) => { const fl = form.querySelector(`[name="${k}"]`)?.closest('.fld'); if (fl) { fl.classList.add('invalid'); fl.querySelector('.ferr').textContent = v[0]; } });
        m.textContent = err.message; m.className = 'save-msg ml-side-msg err';
      }
    });
    side.addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));

    let qt;
    $('.ml-q').addEventListener('input', e => {
      clearTimeout(qt);
      qt = setTimeout(() => { q = e.target.value.trim(); active = null; selected.clear(); load(); }, 250);
    });
    $('.ml-newf').addEventListener('click', async () => {
      const name = await ask({ title: `مجلد جديد داخل «${folderName(folder)}»`, value: '', ok: 'إنشاء', validate: async v => {
        if (!v) return 'اكتب اسم المجلد.';
        try { await Api.post('admin/media/folders', { name: v, parent_id: folder }); return null; } catch (err) { return err.message; }
      } });
      if (name) { await load(); msg(`✓ تم إنشاء مجلد «${name}».`, 'ok'); }
    });
    $('.ml-bulk-clear').addEventListener('click', () => { selected.clear(); render(); });
    $('.ml-bulk-move').addEventListener('click', async () => {
      const to = $('.ml-bulk-to').value ? Number($('.ml-bulk-to').value) : null;
      try { const r = await Api.post('admin/media/bulk', { action: 'move', ids: [...selected], folder_id: to }); selected.clear(); await load(); msg('✓ ' + r.message, 'ok'); } catch (err) { msg(err.message, 'err'); }
    });
    $('.ml-bulk-clean').addEventListener('click', async () => {
      const list = files.filter(f => selected.has(f.id)).map(f => ({ id: f.id, url: f.url, name: f.name }));
      const done = await clean(list, NOTE);
      if (!done.length) return;
      const ids = done.map(d => d.im.id), rest = left(ids, await dropOld(ids));
      done.forEach(d => selected.delete(d.im.id));
      await load();
      msg(`✓ تم حفظ ${imgs(done.length)}.` + rest, 'ok');
    });
    $('.ml-bulk-del').addEventListener('click', async () => {
      const list = files.filter(f => selected.has(f.id)), used = list.filter(f => f.used).length;
      const ok = await ask({ title: `حذف ${imgs(list.length)}؟`, text: (used ? `${imgs(used)} مستخدمة في أقسام أو علامات تجارية وستُزال منها. ` : '') + 'لا يمكن التراجع.', ok: 'حذف', danger: true });
      if (!ok) return;
      try { const r = await Api.post('admin/media/bulk', { action: 'delete', ids: [...selected] }); selected.clear(); active = null; await load(); msg('✓ ' + r.message, 'ok'); } catch (err) { msg(err.message, 'err'); }
    });

    // الرفع: زر أو سحب وإفلات
    async function upload(list) {
      list = [...list].filter(f => f.type.startsWith('image/'));
      if (!list.length || !canEdit) return;
      const queue = $('.ml-queue');
      queue.hidden = false;
      const target = q ? null : folder;
      let ok = 0, lastFile = null;
      for (const file of list) {
        const li = document.createElement('li');
        li.innerHTML = `<span class="ml-qn">${esc(file.name)}</span><span class="ml-bar"><i></i></span><span class="ml-qs">جارٍ التجهيز…</span>`;
        queue.appendChild(li);
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { li.classList.add('err'); li.querySelector('.ml-qs').textContent = 'نوع غير مدعوم (JPG أو PNG أو WebP)'; continue; }
        try {
          const ready = await shrink(file);
          const fd = new FormData();
          fd.append('file', ready, ready.name);
          if (target) fd.append('folder_id', target);
          li.querySelector('.ml-qs').textContent = '0%';
          const r = await xhrUpload(fd, p => { li.querySelector('i').style.width = (p * 100) + '%'; li.querySelector('.ml-qs').textContent = Math.round(p * 100) + '%'; });
          li.classList.add('ok'); li.querySelector('i').style.width = '100%'; li.querySelector('.ml-qs').textContent = '✓ تم';
          ok++; lastFile = r.file;
          if (multi()) picked.set(r.file.id, r.file);
        } catch (err) { li.classList.add('err'); li.querySelector('.ml-qs').textContent = err.message; }
      }
      if (q) { q = ''; $('.ml-q').value = ''; }
      await load(target);
      if (ok) {
        msg(`✓ تم رفع ${imgs(ok)}.`, 'ok');
        // في وضع الاختيار: الصورة المرفوعة تصبح هي المحددة
        if (list.length === 1 && lastFile) { active = files.find(f => f.id === lastFile.id) || null; render(); }
      }
      setTimeout(() => { queue.querySelectorAll('li.ok').forEach(li => li.remove()); if (!queue.children.length) queue.hidden = true; }, 2500);
    }
    $('.ml-up input').addEventListener('change', e => { upload(e.target.files); e.target.value = ''; });
    let dragDepth = 0;
    root.addEventListener('dragenter', e => {
      if (!canEdit || !e.dataTransfer.types.includes('Files')) return;
      e.preventDefault(); dragDepth++;
      $('.ml-drop').hidden = false;
      $('.ml-drop-to').textContent = `سيتم رفعها في «${q ? 'الوسائط' : folderName(folder)}»`;
    });
    root.addEventListener('dragover', e => { if (e.dataTransfer.types.includes('Files')) e.preventDefault(); });
    root.addEventListener('dragleave', () => { if (--dragDepth <= 0) { dragDepth = 0; $('.ml-drop').hidden = true; } });
    root.addEventListener('drop', e => {
      if (!e.dataTransfer.files.length) return;
      e.preventDefault(); dragDepth = 0; $('.ml-drop').hidden = true;
      upload(e.dataTransfer.files);
    });

    const api = {
      load,
      selected: () => active,
      reset() { active = null; selected.clear(); picked.clear(); },
      picked: () => [...picked.values()],
      refreshRole() {
        $('.ml-newf').hidden = !canEdit;
        $('.ml-up').hidden = !canEdit;
        if (files.length || folders.length) render();
      }
    };
    api.refreshRole();
    instances.push(api);
    return api;
  }

  // ===== نافذة اختيار صورة =====
  let pickDlg, pickLib, pickResolve, pickMulti = false;
  function pick({ title = 'اختر صورة', current = null, multiple = false } = {}) {
    pickMulti = multiple;
    if (!pickDlg) {
      pickDlg = document.createElement('dialog');
      pickDlg.className = 'dlg dlg-lg';
      pickDlg.setAttribute('aria-label', 'مكتبة الوسائط');
      pickDlg.innerHTML = `<div class="dlg-head"><h3></h3><button type="button" class="ic dlg-x" aria-label="إغلاق">${ICON.x}</button></div>
        <div class="dlg-body ml-pick-body"></div>
        <div class="dlg-foot"><span class="ml-pick-info"></span><button type="button" class="btn o ml-pick-cancel">إلغاء</button><button type="button" class="btn ml-pick-ok" disabled>استخدام الصورة</button></div>`;
      document.body.appendChild(pickDlg);
      const done = f => { pickResolve?.(f || null); pickResolve = null; pickDlg.close(); };
      pickLib = create(pickDlg.querySelector('.ml-pick-body'), {
        pick: true,
        multi: () => pickMulti,
        onPick: f => done(pickMulti ? [f] : f),
        onChange: (f, list) => {
          const ok = pickDlg.querySelector('.ml-pick-ok'), info = pickDlg.querySelector('.ml-pick-info');
          if (pickMulti) {
            ok.disabled = !list.length;
            ok.textContent = list.length ? `إضافة ${list.length === 1 ? 'صورة واحدة' : list.length === 2 ? 'صورتين' : list.length + ' صور'}` : 'إضافة الصور';
            info.textContent = list.length ? 'الرقم على الصورة هو ترتيبها' : 'حدد صورة أو أكثر، أو ارفع صوراً جديدة';
            return;
          }
          ok.disabled = !f;
          ok.textContent = 'استخدام الصورة';
          info.textContent = f ? (f.alt || f.name) : 'اختر صورة أو ارفع صورة جديدة';
        }
      });
      pickDlg.querySelector('.dlg-x').addEventListener('click', () => done(null));
      pickDlg.querySelector('.ml-pick-cancel').addEventListener('click', () => done(null));
      pickDlg.querySelector('.ml-pick-ok').addEventListener('click', () => done(pickMulti ? pickLib.picked() : pickLib.selected()));
      pickDlg.addEventListener('close', () => { pickResolve?.(null); pickResolve = null; });
      pickDlg.addEventListener('click', e => { if (e.target === pickDlg) done(null); });
    }
    pickDlg.querySelector('h3').textContent = title;
    pickLib.reset();
    pickLib.load(current?.folder_id ?? null);
    pickDlg.showModal();
    return new Promise(r => { pickResolve = r; });
  }

  return { create, pick, clean, dropOld };
})();

// صفحة «الوسائط» في لوحة التحكم
(function () {
  const root = document.getElementById('mediaRoot');
  if (!root) return;
  let lib = null;
  const show = () => { if (!lib) lib = MediaLibrary.create(root); lib.load(); };
  document.addEventListener('dash:view', e => { if (e.detail === 'media') show(); });
  if (!document.getElementById('media').hidden) show();
})();
