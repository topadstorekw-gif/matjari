// أدوات محرر النصوص (Quill) في لوحة التحكم — تُستخدم في وصف المنتج والصفحات:
// 1) إدراج عدة صور دفعة واحدة بنفس ترتيب الاختيار، وتحت كل صورة سطر فارغ
// 2) خصائص الصورة عند الضغط عليها: النص البديل alt والعنوان title والحجم (لمحركات البحث)
// 3) وضع ملء الشاشة للكتابة والترتيب (زر في شريط الأدوات، والخروج بـ Esc)
const EditorTools = (function () {
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ATTRS = ['alt', 'title'];
  let registered = false;

  // صورة تحفظ alt و title والحجم داخل المحتوى (Quill الأصلي يحفظ alt والأبعاد فقط)
  function register() {
    if (registered || !window.Quill) return;
    registered = true;
    const Base = window.Quill.import('formats/image');
    class StoreImage extends Base {
      static formats(node) {
        const f = {};
        ATTRS.forEach(a => { if (node.hasAttribute(a)) f[a] = node.getAttribute(a); });
        if (node.style.width) f.width = node.style.width;
        return f;
      }
      format(name, value) {
        if (ATTRS.includes(name)) {
          if (value) this.domNode.setAttribute(name, value); else this.domNode.removeAttribute(name);
        } else if (name === 'width') {
          this.domNode.style.width = value || '';
          if (!this.domNode.getAttribute('style')) this.domNode.removeAttribute('style');
        } else super.format(name, value);
      }
    }
    StoreImage.blotName = 'image';
    StoreImage.tagName = 'IMG';
    window.Quill.register(StoreImage, true);
  }

  /** يدرج الصور بالترتيب عند المؤشر: صورة ثم سطر فارغ تحتها */
  function insertImages(quill, files) {
    if (!files || !files.length) return;
    const Q = window.Quill;
    let i = (quill.getSelection(true) || { index: quill.getLength() - 1 }).index;
    // نبدأ في سطر جديد إذا كان المؤشر وسط نص
    const [line, offset] = quill.getLine(i);
    if (line && offset > 0) { quill.insertText(i, '\n', Q.sources.USER); i++; }
    files.forEach(f => {
      quill.insertEmbed(i, 'image', f.url, Q.sources.USER);
      const fmt = {};
      if (f.alt) fmt.alt = f.alt;
      if (f.title) fmt.title = f.title;
      if (Object.keys(fmt).length) quill.formatText(i, 1, fmt, Q.sources.USER);
      quill.insertText(i + 1, '\n\n', Q.sources.USER);   // نهاية سطر الصورة + سطر فارغ تحتها
      i += 3;
    });
    quill.setSelection(i - 1, 0, Q.sources.SILENT);
  }

  // ===== نافذة خصائص الصورة =====
  let dlg = null;
  function imageDialog() {
    if (dlg) return dlg;
    dlg = document.createElement('dialog');
    dlg.className = 'dlg ed-img-dlg';
    dlg.setAttribute('aria-labelledby', 'edImgT');
    dlg.innerHTML = `<form method="dialog" novalidate>
      <div class="dlg-head"><h3 id="edImgT">خصائص الصورة</h3><button type="button" class="ic dlg-x" data-x aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
      <div class="dlg-body">
        <div class="ed-img-prev"><img alt=""></div>
        <div class="fld"><label for="edImgAlt">النص البديل (Alt) <span class="opt">مهم لمحركات البحث</span></label><input class="fi" id="edImgAlt" maxlength="160" placeholder="صف الصورة: مثال «سماعة HyperX حمراء مع مايك»"><small class="hint">يقرؤه جوجل وقارئات الشاشة، ويظهر إذا لم تُحمّل الصورة.</small></div>
        <div class="fld"><label for="edImgTitle">العنوان (Title) <span class="opt">(اختياري)</span></label><input class="fi" id="edImgTitle" maxlength="160" placeholder="يظهر عند مرور الماوس على الصورة"></div>
        <div class="fld"><label>الحجم</label><div class="ed-img-sizes" role="radiogroup" aria-label="حجم الصورة">
          <label><input type="radio" name="edImgW" value=""> كامل العرض</label>
          <label><input type="radio" name="edImgW" value="75%"> 75%</label>
          <label><input type="radio" name="edImgW" value="50%"> 50%</label>
          <label><input type="radio" name="edImgW" value="33%"> 33%</label>
        </div></div>
      </div>
      <div class="dlg-foot"><button type="button" class="btn o danger-text" data-del>حذف الصورة</button><span style="flex:1"></span><button type="button" class="btn o" data-x>إلغاء</button><button type="submit" class="btn" value="ok">حفظ</button></div>
    </form>`;
    document.body.appendChild(dlg);
    dlg.querySelectorAll('[data-x]').forEach(b => b.addEventListener('click', () => dlg.close('cancel')));
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close('cancel'); });
    return dlg;
  }
  function editImage(quill, img, onChange) {
    const Q = window.Quill;
    const blot = Q.find(img);
    if (!blot) return;
    const d = imageDialog();
    d.querySelector('.ed-img-prev img').src = img.getAttribute('src');
    d.querySelector('#edImgAlt').value = img.getAttribute('alt') || '';
    d.querySelector('#edImgTitle').value = img.getAttribute('title') || '';
    const w = img.style.width || '';
    (d.querySelector(`input[name=edImgW][value="${w}"]`) || d.querySelector('input[name=edImgW][value=""]')).checked = true;
    d.querySelector('[data-del]').onclick = () => {
      const idx = quill.getIndex(blot);
      quill.deleteText(idx, 1, Q.sources.USER);
      d.close('cancel'); onChange?.();
    };
    d.onclose = () => {
      if (d.returnValue !== 'ok') return;
      const idx = quill.getIndex(blot);
      quill.formatText(idx, 1, {
        alt: d.querySelector('#edImgAlt').value.trim() || false,
        title: d.querySelector('#edImgTitle').value.trim() || false,
        width: d.querySelector('input[name=edImgW]:checked')?.value || false
      }, Q.sources.USER);
      onChange?.();
    };
    d.returnValue = '';
    d.showModal();
    setTimeout(() => d.querySelector('#edImgAlt').focus(), 50);
  }

  /**
   * يربط الأدوات بمحرر: زر ملء الشاشة، والضغط على الصورة لتعديل خصائصها
   * يحتاج زر 'fullscreen' في شريط أدوات المحرر
   */
  function attach(quill, { onChange } = {}) {
    const container = quill.container;
    const toolbar = quill.getModule('toolbar')?.container;
    // نجمع الشريط والمحرر في إطار واحد ليكبران معاً في وضع ملء الشاشة
    const wrap = document.createElement('div');
    wrap.className = 'ed-wrap';
    container.parentNode.insertBefore(wrap, toolbar || container);
    if (toolbar) wrap.appendChild(toolbar);
    wrap.appendChild(container);

    const btn = toolbar?.querySelector('.ql-fullscreen');
    const ICON_FS = '<svg viewBox="0 0 18 18"><path class="ql-stroke" d="M3 7V3h4M15 7V3h-4M3 11v4h4M15 11v4h-4"/></svg>';
    const ICON_EXIT = '<svg viewBox="0 0 18 18"><path class="ql-stroke" d="M7 3v4H3M11 3v4h4M7 15v-4H3M11 15v-4h4"/></svg>';
    const setFs = on => {
      wrap.classList.toggle('ed-full', on);
      document.documentElement.classList.toggle('ed-full-open', on);
      if (btn) { btn.innerHTML = on ? ICON_EXIT : ICON_FS; btn.title = on ? 'تصغير (Esc)' : 'ملء الشاشة'; btn.setAttribute('aria-label', btn.title); btn.setAttribute('aria-pressed', on); }
      setTimeout(() => quill.focus(), 30);
    };
    if (btn) {
      btn.type = 'button';
      setFs(false);
      quill.blur();
      btn.addEventListener('click', () => setFs(!wrap.classList.contains('ed-full')));
    }
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && wrap.classList.contains('ed-full') && !document.querySelector('dialog[open]')) { e.preventDefault(); setFs(false); }
    });

    // الضغط على صورة داخل المحرر يفتح خصائصها
    quill.root.addEventListener('click', e => {
      const img = e.target.closest('img');
      if (img && quill.root.contains(img)) { e.preventDefault(); editImage(quill, img, onChange); }
    });
    return { setFullscreen: setFs, isFullscreen: () => wrap.classList.contains('ed-full') };
  }

  return { register, insertImages, attach, editImage };
})();
