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

  async function load() {
    try { entries = (await Api.get('admin/changelog')).entries || []; draw(); }
    catch (e) { $('clList').innerHTML = `<p class="ferr">${esc(e.message)}</p>`; }
  }

  $('clFilter').addEventListener('click', ev => {
    const b = ev.target.closest('[data-cl]'); if (!b) return;
    filter = b.dataset.cl;
    $('clFilter').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    draw();
  });
  $('clList').addEventListener('click', async ev => {
    const b = ev.target.closest('[data-copy]'); if (!b) return;
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = '✓ تم النسخ'; }
    catch (_) { b.textContent = 'انسخه يدوياً'; }
    setTimeout(() => { b.textContent = 'نسخ'; }, 2000);
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'changelog' && !entries) load(); });
  if (location.hash.startsWith('#changelog')) load();
})();
