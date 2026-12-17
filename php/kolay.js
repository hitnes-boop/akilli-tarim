// Büyük yazı ve sesli okuma (yaşlı ve küçük yazıyı zor okuyan kullanıcılar için)
(function () {
  var kok = document.documentElement;
  if (localStorage.getItem('buyukyazi') === '1') kok.classList.add('buyuk');
  document.addEventListener('click', function (e) {
    var d = e.target.closest('[data-kolay]');
    if (!d) return;
    if (d.dataset.kolay === 'buyut') {
      localStorage.setItem('buyukyazi', kok.classList.toggle('buyuk') ? '1' : '0');
    } else if ('speechSynthesis' in window) {
      if (speechSynthesis.speaking) { speechSynthesis.cancel(); return; }
      var parcalar = document.querySelectorAll('.okunur');
      var metin = Array.prototype.map.call(parcalar.length ? parcalar : [document.querySelector('.body')], function (x) {
        var k = x.cloneNode(true);
        k.querySelectorAll('button, form, .sm, script').forEach(function (s) { s.remove(); });
        return k.textContent.replace(/\s+/g, ' ');
      }).join('. ');
      var ses = new SpeechSynthesisUtterance(metin);
      ses.lang = 'tr-TR'; ses.rate = 0.9;
      speechSynthesis.speak(ses);
    }
  });
})();
