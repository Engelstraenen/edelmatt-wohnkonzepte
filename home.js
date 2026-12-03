(() => {
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const nav = $('[data-nav]');

  /* ---------- Menü ---------- */
  const burger = $('[data-burger]'), menu = $('[data-menu]');
  const setMenu = (open) => {
    burger.setAttribute('aria-expanded', open); burger.setAttribute('aria-label', open ? 'Menü schließen' : 'Menü öffnen');
    menu.hidden = !open; document.documentElement.style.overflow = open ? 'hidden' : '';
  };
  burger.addEventListener('click', () => setMenu(burger.getAttribute('aria-expanded') !== 'true'));
  $$('a', menu).forEach(a => a.addEventListener('click', () => setMenu(false)));
  addEventListener('keydown', e => { if (e.key === 'Escape') setMenu(false); });

  /* ---------- Intro-Titel in Buchstaben ---------- */
  const title = $('[data-title]');
  if (title) title.innerHTML = [...title.textContent].map(c => `<span class="ch" aria-hidden="true">${c}</span>`).join('');

  const navTheme = () => {
    const y = innerHeight * 0.06;
    const sec = $$('.sec').find(s => { const r = s.getBoundingClientRect(); return r.top <= y && r.bottom > y; });
    if (!sec) return;
    nav.classList.toggle('is-light', sec.dataset.theme === 'light');
  };
  addEventListener('scroll', navTheme, { passive: true });

  if (reduce || !window.gsap) { document.body.classList.remove('is-loading'); navTheme(); return; }

  gsap.registerPlugin(ScrollTrigger);
  const lenis = new Lenis({ duration: 1.15, easing: t => Math.min(1, 1.001 - Math.pow(2, -10 * t)) });
  lenis.on('scroll', () => { ScrollTrigger.update(); navTheme(); });
  gsap.ticker.add(t => lenis.raf(t * 1000)); gsap.ticker.lagSmoothing(0);
  $$('a[href^="#"]').forEach(a => a.addEventListener('click', e => { const t = $(a.getAttribute('href')); if (t) { e.preventDefault(); lenis.scrollTo(t, { duration: 1.4 }); } }));

  if ($('#start')) {
  /* ---------- 1 Intro: Spachtelzug ---------- */
  const wall = $('[data-wall]'), edge = $('[data-edge]'), intro = $('#start');
  // Kante verläuft wie im Bild: unten bei p %, oben bei p + 40 %
  const st = { p: 112 };
  const draw = () => {
    const w = intro.clientWidth, h = intro.clientHeight, p = st.p;
    wall.style.clipPath = `polygon(${p + 40}% 0, 100% 0, 100% 100%, ${p}% 100%)`;
    const x0 = w * p / 100, x1 = w * (p + 40) / 100;
    const ang = Math.atan2(-h, x1 - x0); const len = Math.hypot(x1 - x0, h);
    edge.style.height = len + 'px';
    edge.style.transform = `translate(${x0}px, ${h}px) rotate(${ang * 180 / Math.PI - 90}deg)`;
  };
  draw(); addEventListener('resize', draw);
  gsap.set('.intro-title .ch', { opacity: 0, y: 18, filter: 'blur(8px)' });
  gsap.set('[data-sub]', { opacity: 0, y: 10 });
  gsap.set('.scroll-cue', { opacity: 0 });
  const tl = gsap.timeline({ delay: 0.35, onComplete: () => document.body.classList.remove('is-loading') });
  // Kein leuchtender Kanten-Overlay: der Spachtelzug sitzt im Bild, der Übergang bleibt der dunkle Beton.
  tl.to(st, { p: -62, duration: 2.1, ease: 'power2.inOut', onUpdate: draw })
    .to('.intro-title .ch', { opacity: 1, y: 0, filter: 'blur(0px)', duration: 1.1, ease: 'expo.out', stagger: 0.06 }, '-=0.9')
    .to('[data-sub]', { opacity: 1, y: 0, duration: 0.9, ease: 'expo.out' }, '-=0.7')
    .to('.scroll-cue', { opacity: 1, duration: 0.6 }, '-=0.4');
  window.__introTL = tl;
  gsap.to('.intro-type', { yPercent: -18, opacity: 0, ease: 'none', scrollTrigger: { trigger: intro, start: 'top top', end: 'bottom top', scrub: true } });
  gsap.to(wall, { scale: 1.06, ease: 'none', scrollTrigger: { trigger: intro, start: 'top top', end: 'bottom top', scrub: true } });

  }

  const up = (sec, start='top 55%') => gsap.from(`${sec} [data-up]`, { yPercent: 105, duration: 1.1, ease: 'expo.out', stagger: 0.08, scrollTrigger: { trigger: sec, start } });
  const fade = (sec) => gsap.from(`${sec} [data-fade]`, { y: 16, opacity: 0, duration: 1, ease: 'expo.out', stagger: 0.1, scrollTrigger: { trigger: sec, start: 'top 45%' } });

  /* 2 Textur */
  gsap.fromTo('[data-textur-img]', { scale: 1.12 }, { scale: 1, ease: 'none', scrollTrigger: { trigger: '#textur', start: 'top bottom', end: 'bottom top', scrub: true } });
  up('#textur');

  /* 3 Kollektionen */
  gsap.from('[data-koll-raum]', { clipPath: 'inset(100% 0 0 0)', duration: 1.3, ease: 'expo.out', scrollTrigger: { trigger: '#kollektionen', start: 'top 55%' } });
  gsap.from('[data-swatches] li', { y: 24, opacity: 0, duration: 0.9, ease: 'expo.out', stagger: 0.06, scrollTrigger: { trigger: '#kollektionen', start: 'top 45%' } });

  /* 4 Technik: Schichten fächern auf */
  up('#technik');
  $$('#technik [data-li]').forEach((li, i) => {
    gsap.fromTo(li, { '--s': 0 }, { '--s': 1, duration: 1, ease: 'expo.out', delay: 0.25 + i * 0.08, scrollTrigger: { trigger: '#technik', start: 'top 45%' } });
    gsap.from(li.firstElementChild, { x: 30, opacity: 0, duration: 0.9, ease: 'expo.out', delay: 0.35 + i * 0.08, scrollTrigger: { trigger: '#technik', start: 'top 45%' } });
  });
  gsap.fromTo('[data-layers]', { '--gap': '2%' }, { '--gap': '24%', ease: 'none', scrollTrigger: { trigger: '#technik', start: 'top 70%', end: 'center 35%', scrub: 0.6 } });
  gsap.from('[data-tile]', { y: 40, opacity: 0, duration: 1, ease: 'expo.out', scrollTrigger: { trigger: '#technik', start: 'top 50%' } });

  /* 5 Projekt */
  up('#projekt'); fade('#projekt');
  gsap.fromTo('[data-proj-img]', { clipPath: 'inset(0 0 0 100%)' }, { clipPath: 'inset(0 0 0 0%)', ease: 'none', scrollTrigger: { trigger: '#projekt', start: 'top 80%', end: 'top 20%', scrub: 0.6 } });
  gsap.fromTo('[data-proj-img] img', { scale: 1.15 }, { scale: 1, ease: 'none', scrollTrigger: { trigger: '#projekt', start: 'top bottom', end: 'bottom top', scrub: true } });

  /* 6 Vorher/Nachher */
  gsap.from('[data-vn=a]', { clipPath: 'inset(0 100% 0 0)', duration: 1.3, ease: 'expo.out', scrollTrigger: { trigger: '#vorher-nachher', start: 'top 55%' } });
  gsap.from('[data-vn=b]', { clipPath: 'inset(0 0 0 100%)', duration: 1.3, ease: 'expo.out', delay: 0.15, scrollTrigger: { trigger: '#vorher-nachher', start: 'top 55%' } });

  /* 7 Studio */
  up('#studio'); fade('#studio');
  gsap.from('[data-studio-img]', { clipPath: 'inset(0 0 100% 0)', duration: 1.3, ease: 'expo.out', scrollTrigger: { trigger: '#studio', start: 'top 55%' } });

  /* 8 Kontakt */
  gsap.from('[data-k]', { y: 16, opacity: 0, duration: 0.9, ease: 'expo.out', stagger: 0.06, scrollTrigger: { trigger: '#kontakt', start: 'top 55%' } });

  navTheme();
})();
