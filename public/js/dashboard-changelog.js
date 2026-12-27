// لوحة التحكم ← سجل التحديثات: ما أُضيف للمتجر وتطبيق الجوال (GET admin/changelog من resources/changelog.json)
(function () {
  const $ = id => document.getElementById(id);
  if (!$('clList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const day = d => { const t = new Date(d + 'T12:00:00'); return isNaN(t) ? d : t.toLocaleDateString('ar-KW', { year: 'numeric', month: 'long', day: 'numeric' }); };
  let entries = null, show = 5, filter = 'all';   // show: كم تحديث يظهر (السجل الكامل في GitHub)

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
    const list = entries.filter(e => filter === 'all' || e.type === filter).slice(0, show);
    $('clList').innerHTML = list.length ? list.map(e => card(e, latestApp)).join('') : '<p class="mut">لا توجد تحديثات.</p>';
  }

  // زر «حدّث المتجر» (للمالك): مفتاح GitHub + فحص + تحديث بضغطة
  const box = () => $('clDeploy');
  const fmt = d => d ? new Date(d).toLocaleString('ar-KW-u-nu-latn', { dateStyle: 'medium', timeStyle: 'short' }) : '';
  async function updater() {
    let s;
    try { s = await Api.get('admin/updater'); } catch (e) { box().hidden = true; return; }
    box().hidden = false;
    if (!s.token_set) {
      box().innerHTML = `<h3>🔄 تحديث المتجر</h3>
        <p class="mut">ضع مفتاح GitHub مرة وحدة، وبعدها كل تحديث جديد يطلع لك هني وتحدّث المتجر بضغطة زر.</p>
        <form class="upd-tok" style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap"><input type="password" name="token" dir="ltr" placeholder="github_pat_..." autocomplete="off" style="flex:1;min-width:220px" required><button class="btn">حفظ المفتاح</button></form>
        <p class="upd-msg mut" style="margin-top:6px"></p>`;
      box().querySelector('form').onsubmit = async e => {
        e.preventDefault();
        const msg = box().querySelector('.upd-msg'); msg.textContent = 'جارٍ الحفظ والفحص…';
        try { const r = await Api.put('admin/updater/token', { token: e.target.token.value.trim() }); msg.textContent = r.message; setTimeout(updater, 1200); } catch (er) { msg.textContent = er.message; }
      };
      return;
    }
    box().innerHTML = `<h3>🔄 تحديث المتجر</h3><p class="mut">النسخة الحالية <b dir="ltr">${esc(s.version || '—')}</b>${s.last_at ? ` · آخر تحديث ${esc(fmt(s.last_at))}` : ''}</p><div class="upd-st"><p class="mut">جارٍ البحث عن تحديث…</p></div>
      <p style="margin-top:8px"><button type="button" class="btn o sm" data-recheck>بحث عن تحديث</button> <button type="button" class="btn o sm" data-tok>تغيير مفتاح GitHub</button></p>`;
    box().querySelector('[data-tok]').onclick = async () => { if (!confirm('حذف المفتاح الحالي وإدخال مفتاح جديد؟')) return; await Api.put('admin/updater/token', { token: '' }).catch(() => {}); updater(); };
    box().querySelector('[data-recheck]').onclick = () => check(true);
    check(false);
  }
  async function check(fresh) {
    const st = box().querySelector('.upd-st');
    st.innerHTML = '<p class="mut">جارٍ البحث عن تحديث…</p>';
    let c;
    try { c = await Api.get('admin/updater/check' + (fresh ? '?fresh=1' : '')); } catch (e) { st.innerHTML = `<p style="color:var(--r)">⚠️ ${esc(e.message)}</p>`; return; }
    const nav = document.querySelector('.nav[data-v="changelog"]');
    if (nav) nav.classList.toggle('has-upd', !!c.available);
    if (!c.available) { st.innerHTML = '<p>✓ المتجر محدّث — ما فيه تحديث جديد.</p>'; return; }
    st.innerHTML = `<div class="upd-new"><b>🎉 يوجد تحديث جديد</b> <span class="mut" dir="ltr">${esc(c.latest)}</span>
        ${c.new?.length ? `<ul style="margin:8px 0">${c.new.map(e => `<li>${esc(e.title)}</li>`).join('')}</ul>` : ''}
        <button type="button" class="btn" data-run>حدّث المتجر الآن</button><p class="upd-msg mut" style="margin-top:6px"></p></div>`;
    st.querySelector('[data-run]').onclick = run;
  }
  async function run(e) {
    const btn = e.currentTarget, msg = box().querySelector('.upd-msg');
    if (!confirm('تحديث المتجر الآن؟ ياخذ أقل من دقيقة، ولا تسكّر الصفحة.')) return;
    btn.disabled = true;
    const say = t => { msg.textContent = t; };
    try {
      say('⏳ جارٍ تنزيل التحديث وتركيبه…');
      const r = await Api.post('admin/updater/install', {});
      say(`⏳ تم تركيب ${r.changed + r.created} ملف — جارٍ تحديث قاعدة البيانات…`);
      try {
        await Api.post('admin/updater/finish', {});
        const h = await fetch('/api/health', { cache: 'no-store' });
        if (!h.ok) throw new Error('المتجر ما يستجيب بعد التحديث');
      } catch (er) {
        say('⚠️ صار خطأ: ' + er.message + ' — جارٍ الرجوع للنسخة السابقة…');
        // الرجوع للملفات القديمة فقط إذا قاعدة البيانات ما تحدّثت (وإلا تبقى النسخة الجديدة)
        const rb = await Api.post('admin/updater/rollback', {}).catch(() => null);
        say(rb && rb.migrated
          ? '⚠️ صار خطأ بعد تحديث قاعدة البيانات، فبقيت النسخة الجديدة (الرجوع يعطّل صفحات). أرسل هالرسالة لـ Claude: ' + er.message
          : '⚠️ ما تم التحديث ورجع المتجر للنسخة السابقة. أرسل هالرسالة لـ Claude: ' + er.message);
        btn.disabled = false;
        return;
      }
      say('✅ تم تحديث المتجر! جارٍ إعادة تحميل الصفحة…');
      setTimeout(() => location.reload(), 1500);
    } catch (er) { say('⚠️ ' + er.message); btn.disabled = false; }
  }

  async function load() {
    updater();
    try { const r = await Api.get('admin/changelog'); show = r.show || show; entries = r.entries || []; draw(); }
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
  setTimeout(() => { if (typeof Api !== 'undefined') Api.get('admin/updater/check').then(c => { if (c.available) document.querySelector('.nav[data-v="changelog"]')?.classList.add('has-upd'); }).catch(() => {}); }, 4000);
  document.addEventListener('dash:view', e => { if (e.detail === 'changelog' && !entries) load(); });
  if (location.hash.startsWith('#changelog')) load();
})();
