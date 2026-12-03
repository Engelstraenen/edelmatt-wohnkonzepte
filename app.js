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

  /* ---------- Farbfächer (funktioniert auch ohne GSAP) ---------- */
  const imgs = $$('[data-raum] img'), name = $('[data-name]'), blades = $$('.blade');
  const pick = (b) => {
    blades.forEach(x => x.setAttribute('aria-checked', x === b));
    imgs.forEach(i => { const on = i.dataset.c === b.dataset.c; i.classList.toggle('on', on); i.alt = on ? 'Bad mit Wänden in ' + b.dataset.n : ''; });
    name.textContent = b.dataset.n;
  };
  blades.forEach((b, i) => {
    b.addEventListener('click', () => pick(b));
    b.addEventListener('keydown', e => {
      const d = e.key === 'ArrowRight' || e.key === 'ArrowUp' ? 1 : e.key === 'ArrowLeft' || e.key === 'ArrowDown' ? -1 : 0;
      if (!d) return; e.preventDefault(); const n = blades[(i + d + blades.length) % blades.length]; n.focus(); pick(n);
    });
  });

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
  tl.to(edge, { opacity: 1, duration: 0.2 })
    .to(st, { p: -62, duration: 2.1, ease: 'power2.inOut', onUpdate: draw }, '<')
    .to(edge, { opacity: 0, duration: 0.35 }, '-=0.35')
    .to('.intro-title .ch', { opacity: 1, y: 0, filter: 'blur(0px)', duration: 1.1, ease: 'expo.out', stagger: 0.06 }, '-=0.9')
    .to('[data-sub]', { opacity: 1, y: 0, duration: 0.9, ease: 'expo.out' }, '-=0.7')
    .to('.scroll-cue', { opacity: 1, duration: 0.6 }, '-=0.4');
  window.__introTL = tl;
  gsap.to('.intro-type', { yPercent: -18, opacity: 0, ease: 'none', scrollTrigger: { trigger: intro, start: 'top top', end: 'bottom top', scrub: true } });
  gsap.to(wall, { scale: 1.06, ease: 'none', scrollTrigger: { trigger: intro, start: 'top top', end: 'bottom top', scrub: true } });

  }
  /* ---------- 2 Technik: Spachtel zieht Material ---------- */
  const tech = $('#technik');
  const ti = $('[data-tech-img]');
  const m = { r: 0 };
  const drawTech = () => { ti.style.clipPath = `ellipse(${m.r * 0.62}% ${m.r}% at 0% 52%)`; };
  gsap.timeline({ scrollTrigger: { trigger: tech, start: 'top 85%', end: 'top 10%', scrub: 0.6 } })
    .fromTo(m, { r: 18 }, { r: 190, ease: 'none', onUpdate: drawTech }, 0)
    .fromTo('[data-tech-img] img', { xPercent: -6 }, { xPercent: 0, ease: 'none' }, 0);
  gsap.from('[data-up]', { yPercent: 105, duration: 1.1, ease: 'expo.out', stagger: 0.08, scrollTrigger: { trigger: tech, start: 'top 45%' } });
  $$('[data-li]').forEach((li, i) => {
    gsap.fromTo(li, { '--s': 0 }, { '--s': 1, duration: 1.0, ease: 'expo.out', delay: 0.25 + i * 0.08, scrollTrigger: { trigger: tech, start: 'top 45%' } });
    gsap.from(li.firstElementChild, { x: 36, opacity: 0, duration: 0.9, ease: 'expo.out', delay: 0.35 + i * 0.08, scrollTrigger: { trigger: tech, start: 'top 45%' } });
  });

  /* ---------- 3–5 Räume: Ken Burns + Streiflicht ---------- */
  $$('.room').forEach(sec => {
    const img = $('[data-kb]', sec), light = $('[data-light]', sec), cap = $('[data-cap]', sec);
    gsap.fromTo(img, { yPercent: -3, scale: 1.09 }, { yPercent: 3, scale: 1.0, ease: 'none', scrollTrigger: { trigger: sec, start: 'top bottom', end: 'bottom top', scrub: true } });
    gsap.fromTo(light, { xPercent: -70 }, { xPercent: 70, ease: 'none', scrollTrigger: { trigger: sec, start: 'top bottom', end: 'bottom top', scrub: true } });
    const parts = [...cap.children];
    gsap.from(parts, { y: 20, opacity: 0, duration: 1.0, ease: 'expo.out', stagger: 0.08, scrollTrigger: { trigger: sec, start: 'top 40%', toggleActions: 'play none none reverse' } });
    const rule = $('.cap-rule', sec); if (rule) gsap.from(rule, { scaleX: 0, duration: 1.1, ease: 'expo.out', scrollTrigger: { trigger: sec, start: 'top 40%' } });
  });

  /* ---------- 6 Fächer fächert auf ---------- */
  const farben = $('#farben');
  const spread = matchMedia('(max-width:760px)').matches ? 10 : 8.5;
    blades.forEach(b => {
      const i = parseFloat(b.style.getPropertyValue('--i'));
      gsap.set(b, { rotation: (i - 5.5) * spread, transformOrigin: '50% 94%' });
    });
    gsap.from(blades, { opacity: 0, duration: 0.8, ease: 'expo.out', stagger: 0.04, scrollTrigger: { trigger: farben, start: 'top 70%' } });
  gsap.fromTo('[data-raum]', { yPercent: -3 }, { yPercent: 3, ease: 'none', scrollTrigger: { trigger: farben, start: 'top bottom', end: 'bottom top', scrub: true } });

  /* ---------- 7 Kontakt ---------- */
  const kon = $('#kontakt');
  if (kon) {
  gsap.from('[data-k]', { y: 16, opacity: 0, duration: 0.9, ease: 'expo.out', stagger: 0.06, scrollTrigger: { trigger: kon, start: 'top 55%' } });
  gsap.fromTo('[data-k-img] img', { scale: 1.08, xPercent: 3 }, { scale: 1, xPercent: 0, ease: 'none', scrollTrigger: { trigger: kon, start: 'top bottom', end: 'bottom bottom', scrub: true } });
  }

  navTheme();
})();
