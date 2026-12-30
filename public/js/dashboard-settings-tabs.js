// لوحة التحكم ← الإعدادات: شريط تبويبات (إعلانات popup، عام، حسابات العملاء، الشحن، الدفع، البريد، صفحة Bio، الإشعارات، الأمان)
// تبويبات «الدفع» و«صفحة Bio» و«الإشعارات» صفحات مستقلة في اللوحة، والشريط يظهر أعلاها أيضاً لتبدو كلها صفحة إعدادات واحدة
(function () {
  const $ = id => document.getElementById(id);
  if (!$('settings')) return;
  const TABS = [
    ['popup', 'إعلانات popup', '<rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M3 8.5h18M8 13h8M10 16.5h4"/>', 'popup'],
    ['general', 'عام', '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9a1 1 0 0 0 1 1H10v-5h4v5h3.5a1 1 0 0 0 1-1v-9"/>'],
    ['accounts', 'حسابات العملاء', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6"/>'],
    ['shipping', 'الشحن', '<path d="M2 7h12v9H2zM14 10h4l3 3v3h-7z"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>'],
    ['payments', 'الدفع', '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19"/>', 'payments'],
    ['mail', 'البريد', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>'],
    ['bio', 'صفحة Bio', '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>', 'bio'],
    ['notifications', 'الإشعارات', '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>', 'notifications'],
    ['security', 'الأمان', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>']
  ];
  let current = 'general';

  // الشريط نفسه في الإعدادات والدفع والإشعارات
  const bar = active => `<nav class="set-tabs" role="tablist" aria-label="أقسام الإعدادات">${TABS.map(([k, t, ico, v]) =>
    `<button type="button" role="tab" data-stab="${k}"${v ? ` data-sview="${v}"` : ''} aria-selected="${k === active}" class="${k === active ? 'on' : ''}"><svg viewBox="0 0 24 24" aria-hidden="true">${ico}</svg>${t}</button>`).join('')}</nav>`;
  [['settings', 'general'], ['payments', 'payments'], ['bio', 'bio'], ['notifications', 'notifications'], ['popup', 'popup']].forEach(([id, k]) => {
    $(id)?.querySelector('.head')?.insertAdjacentHTML('afterend', bar(k));
  });
  // في الجوال: الشريط يتمرر، فنُظهر التبويب المفتوح
  const reveal = nav => { const on = nav && nav.querySelector('.on'); if (on && nav.scrollWidth > nav.clientWidth) nav.scrollLeft += on.getBoundingClientRect().left - nav.getBoundingClientRect().left - 40; };
  document.addEventListener('dash:view', e => setTimeout(() => reveal($(e.detail)?.querySelector('.set-tabs')), 50));
  const settingsBar = $('settings').querySelector('.set-tabs');

  // بطاقة واحدة أو العدد فردي: آخر بطاقة تأخذ العرض كاملاً (بدون فراغ على اليسار)
  function fit(box) {
    if (!box) return;
    const cards = [...box.children].filter(c => c.classList.contains('card') && !c.classList.contains('tab-off') && !c.hidden);
    box.querySelectorAll(':scope > .card').forEach(c => c.classList.remove('span'));
    if (cards.length % 2) cards[cards.length - 1].classList.add('span');
  }
  function fitAll() { fit($('settingsForm')); fit($('setSec')); fit($('ntForm')); }

  function show(k) {
    if (!TABS.some(t => t[0] === k && !t[3])) k = 'general';
    current = k;
    $('settings').querySelectorAll('[data-tab]').forEach(c => c.classList.toggle('tab-off', c.dataset.tab !== k));
    settingsBar.querySelectorAll('[data-stab]').forEach(b => { const on = b.dataset.stab === k; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); });
    $('settingsForm').hidden = k === 'security';
    $('setSec').hidden = k !== 'security';
    fitAll();
    reveal(settingsBar);
    if (!$('settings').hidden) history.replaceState(null, '', k === 'general' ? '#settings' : '#settings/' + k);
  }

  document.addEventListener('click', e => {
    const b = e.target.closest('[data-stab]');
    if (b) {
      if (b.dataset.sview) { document.querySelector(`.nav[data-v="${b.dataset.sview}"]`)?.click(); return; }
      if ($('settings').hidden) document.querySelector('.nav[data-v="settings"]:not([data-go])')?.click();
      show(b.dataset.stab);
      return;
    }
    // اختصارات القائمة الجانبية مثل «الشحن والدول» تفتح تبويبها
    const go = e.target.closest('[data-go]');
    const target = go && document.getElementById(go.dataset.go);
    const card = target && target.closest('#settings [data-tab]');
    if (card) show(card.dataset.tab);
    else if (e.target.closest('.nav[data-v="settings"]')) show('general');
  });
  // رابط مباشر مثل #settings/shipping
  document.addEventListener('dash:open', e => { if (e.detail.view === 'settings') show(e.detail.id); });
  document.addEventListener('dash:view', e => { if (e.detail === 'settings') setTimeout(() => show(current), 0); });
  // بطاقة «رابط الدخول السري» تظهر للمالك فقط بعد التحميل
  new MutationObserver(fitAll).observe($('gateCard'), { attributes: true, attributeFilter: ['hidden'] });

  // خطأ في حقل داخل تبويب آخر عند الحفظ: نفتح ذلك التبويب
  new MutationObserver(ms => {
    const bad = ms.map(m => m.target).find(t => t.classList && t.classList.contains('invalid') && t.closest('.tab-off'));
    if (bad) { show(bad.closest('[data-tab]').dataset.tab); bad.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  }).observe($('settingsForm'), { attributes: true, attributeFilter: ['class'], subtree: true });

  const [v, sub] = location.hash.slice(1).split('/');
  show(v === 'settings' && sub ? sub : 'general');
})();
