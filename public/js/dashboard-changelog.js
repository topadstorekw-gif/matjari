// لوحة التحكم ← سجل التحديثات: ما أُضيف للمتجر وتطبيق الجوال (GET admin/changelog من resources/changelog.json)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('clList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const day = d => { const t = new Date(d + 'T12:00:00'); return isNaN(t) ? d : t.toLocaleDateString('ar-KW', { year: 'numeric', month: 'long', day: 'numeric' }); };
  let entries = null, filter = 'all';

  function card(e, latestApp) {
    const app = e.type === 'app';
    const badge = app ? `<span class="pill cl-app">📱 التطبيق${e.version ? ' ' + esc(e.version) : ''}</span>` : '<span class="pill cl-store">🛒 المتجر</span>';
    let status = '';
    if (app && e.built === false) {
      status = e.id === latestApp
        ? '<span class="pill cl-wait">لم تُبنَ النسخة بعد</span>'
        : '<span class="pill cl-in">ضمن أحدث نسخة</span>';
    }
    const ask = app && e.id === latestApp && e.ask
      ? `<div class="cl-ask"><span>اطلب النسخة من Claude:</span><b class="cl-q">«${esc(e.ask)}»</b><button type="button" class="btn o" data-copy="${esc(e.ask)}">نسخ</button></div>` : '';
    return `<article class="card cl-card">
      <header><div class="cl-tags">${badge}${status}${e.migration ? '<span class="pill cl-mig">يحتاج «تحديث الآن»</span>' : ''}</div><time>${esc(day(e.date))}</time></header>
      <h3>${esc(e.title)}</h3>
      <ul>${e.items.map(i => `<li>${esc(i)}</li>`).join('')}</ul>
      ${e.needs ? `<p class="cl-needs">⚠️ ${esc(e.needs)}</p>` : ''}
      ${ask}
      ${e.commit ? `<small class="cl-ref" dir="ltr">${esc(e.commit)}</small>` : ''}
    </article>`;
  }

  function draw() {
    if (!entries) return;
    const latestApp = (entries.find(e => e.type === 'app') || {}).id;
    const list = entries.filter(e => filter === 'all' || e.type === filter);
    $('clList').innerHTML = list.length ? list.map(e => card(e, latestApp)).join('') : '<p class="mut">لا توجد تحديثات.</p>';
  }

  // الرفع التلقائي (للمالك): مفتاح DEPLOY_TOKEN لـ GitHub + آخر رفع
  async function deploy() {
    const box = $('clDeploy');
    let d;
    try { d = await Api.get('admin/deploy'); } catch (e) { box.hidden = true; return; }
    const when = d.last_at ? new Date(d.last_at).toLocaleString('ar-KW-u-nu-latn', { dateStyle: 'medium', timeStyle: 'short' }) : null;
    box.hidden = false;
    box.innerHTML = `<h3>🚀 الرفع التلقائي</h3>
      <p class="mut">آخر رفع تلقائي: <b>${when ? esc(when) : 'لم يتم بعد'}</b>${d.version ? ` · النسخة الحالية <span dir="ltr">${esc(d.version)}</span>` : ''}</p>
      ${d.token ? `<div class="cl-ask"><span>المفتاح (DEPLOY_TOKEN):</span><b class="cl-q" dir="ltr" style="word-break:break-all">${esc(d.token)}</b><button type="button" class="btn o" data-copy="${esc(d.token)}">نسخ</button></div>
        <p class="mut" style="margin-top:6px">ضعه في GitHub ← Settings ← Secrets and variables ← Actions باسم <b dir="ltr">DEPLOY_TOKEN</b>. لا ترسله في المحادثة.</p>
        <button type="button" class="btn o" data-newtok style="margin-top:8px">إنشاء مفتاح جديد</button>`
      : `<p>أنشئ مفتاحاً وضعه في GitHub حتى يشتغل «تحديث الآن» تلقائياً بعد كل رفع.</p><button type="button" class="btn" data-newtok style="margin-top:8px">إنشاء المفتاح</button>`}`;
    box.querySelector('[data-newtok]').onclick = async () => {
      if (d.token && !confirm('المفتاح القديم سيتوقف ولازم تحدّثه في GitHub. متأكد؟')) return;
      try { await Api.post('admin/deploy/token', {}); deploy(); } catch (e) { alert(e.message); }
    };
  }

  async function load() {
    deploy();
    try { entries = (await Api.get('admin/changelog')).entries || []; draw(); }
    catch (e) { $('clList').innerHTML = `<p class="ferr">${esc(e.message)}</p>`; }
  }

  $('clFilter').addEventListener('click', ev => {
    const b = ev.target.closest('[data-cl]'); if (!b) return;
    filter = b.dataset.cl;
    $('clFilter').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    draw();
  });
  const copy = async ev => {
    const b = ev.target.closest('[data-copy]'); if (!b) return;
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = '✓ تم النسخ'; }
    catch (_) { b.textContent = 'انسخه يدوياً'; }
    setTimeout(() => { b.textContent = 'نسخ'; }, 2000);
  };
  $('clList').addEventListener('click', copy);
  $('clDeploy').addEventListener('click', copy);
  document.addEventListener('dash:view', e => { if (e.detail === 'changelog' && !entries) load(); });
  if (location.hash.startsWith('#changelog')) load();
})();
