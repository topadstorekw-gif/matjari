/* شريط الشحن أعلى المتجر (App\Services\ShipBar): يبدّل البطاقات كل 3 ثوانٍ، ويتوقف والصفحة مخفية */
(function () {
  var box = document.getElementById('shipBar');
  if (!box) return;
  var bars = box.querySelectorAll('.snb');
  if (bars.length < 2) return;
  var i = 0;
  setInterval(function () {
    if (document.hidden) return;
    bars[i].classList.remove('on');
    bars[i].setAttribute('aria-hidden', 'true');
    i = (i + 1) % bars.length;
    bars[i].classList.add('on');
    bars[i].removeAttribute('aria-hidden');
  }, 3000);
})();
