(() => {
  document.documentElement.classList.add('js');
  const burger = document.querySelector('[data-burger]'), menu = document.querySelector('[data-menu]');
  burger.addEventListener('click', () => { const o = burger.getAttribute('aria-expanded') !== 'true'; burger.setAttribute('aria-expanded', o); burger.setAttribute('aria-label', o ? 'Menü schließen' : 'Menü öffnen'); menu.hidden = !o; });
  document.querySelectorAll('[data-ba]').forEach(ba => {
    const r = ba.querySelector('.ba-range');
    const looks = ba.getAttribute('data-ba-kind') === 'looks';
    const set = v => { ba.style.setProperty('--p', v + '%'); r.setAttribute('aria-valuetext', looks ? `${Math.round(v)} % Soft Stone` : `${Math.round(v)} % Vorher`); };
    r.addEventListener('input', () => set(r.value));
    set(r.value);
  });
  const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }), { threshold: 0.15 });
  document.querySelectorAll('[data-proj]').forEach(p => io.observe(p));
})();
