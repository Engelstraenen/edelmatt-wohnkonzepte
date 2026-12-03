/* pex-backend: setzt vom Kunden ersetzte Bilder (data-pex-src) nach dem Start der Seite ein.
   Die Seiten-Skripte bleiben unverändert. */
(function () {
  'use strict';
  var mq = window.matchMedia ? window.matchMedia('(max-width: 899px)') : { matches: false };
  function pick(el) {
    var m = el.getAttribute('data-pex-src-m');
    var d = el.getAttribute('data-pex-src');
    return (mq.matches && m) ? m : d;
  }
  function apply(el) {
    var want = pick(el);
    if (!want) return;
    if (el.getAttribute('src') !== want) el.setAttribute('src', want);
    if (el.hasAttribute('srcset')) el.removeAttribute('srcset');
    el.classList.remove('ph');
  }
  function run() {
    var list = document.querySelectorAll('img[data-pex-src]');
    for (var i = 0; i < list.length; i++) {
      (function (el) {
        apply(el);
        if (window.MutationObserver) {
          new MutationObserver(function () { apply(el); }).observe(el, { attributes: true, attributeFilter: ['src', 'srcset'] });
        }
      })(list[i]);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  window.addEventListener('load', run);
  if (mq.addEventListener) mq.addEventListener('change', run);
})();
