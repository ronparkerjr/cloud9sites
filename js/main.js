(() => {
'use strict';
/* ---------- Settings you can change ---------- */
const CONFIG = {
  email: 'hello@cloud9sites.com', // where project requests go
  formEndpoint: 'https://formsubmit.co/ajax/5bf0a57fcc8e82c3c87b1fdf62d1b352' // submissions go to hello@cloud9sites.com via FormSubmit
};

const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const root = document.documentElement, Sky = window.Sky || {};
const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v)), mix = (a, b, t) => a + (b - a) * t;
const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;
if (calm) { root.classList.add('calm'); Sky.still = true; }

/* ---------- Header ---------- */
const top = $('.top'), burger = $('.burger');
const menu = o => { top.classList.toggle('open', o); burger.setAttribute('aria-expanded', o); };
burger.onclick = () => menu(!top.classList.contains('open'));
$('nav', top).onclick = e => e.target.closest('a') && menu(false);
addEventListener('keydown', e => { if (e.key === 'Escape' && top.classList.contains('open')) { menu(false); burger.focus(); } });

const pause = $('.pause');
if (calm) pause.hidden = true, pause.style.display = 'none';
pause.onclick = () => {
  const s = root.classList.toggle('still'); Sky.still = s;
  pause.setAttribute('aria-pressed', s); pause.setAttribute('aria-label', s ? 'Play motion' : 'Pause motion');
};

/* ---------- Your name on the sign ---------- */
const sign = $('#sign-text'), nameIn = $('#biz'), bizField = $('#f-biz'), endName = $('#end-name');
const ruler = document.createElement('canvas').getContext('2d');
const store = { get: () => { try { return sessionStorage.getItem('biz') || ''; } catch { return ''; } }, set: v => { try { sessionStorage.setItem('biz', v); } catch {} } };
const setName = (v, from) => {
  const n = v.trim();
  if (sign) {
    const t = n || 'Your Business';
    ruler.font = '600 38px Outfit, sans-serif';
    sign.textContent = t; sign.setAttribute('font-size', Math.max(13, Math.min(38, 38 * 300 / ruler.measureText(t).width)).toFixed(1));
  }
  if (endName) endName.textContent = n || 'your business';
  if (bizField && from !== bizField) bizField.value = v;
  if (nameIn && from !== nameIn) nameIn.value = v;
  store.set(v);
};
if (nameIn) {
  setName(store.get());
  document.fonts?.ready.then(() => setName(nameIn.value));
  nameIn.oninput = () => setName(nameIn.value, nameIn);
  bizField.oninput = () => setName(bizField.value, bizField);
  $('.name').onsubmit = e => { e.preventDefault(); goAsk(); };
}
/* Every consultation button goes straight to the form and holds it there while the page settles,
   until the visitor scrolls, taps or types. A long smooth scroll could be cut short partway. */
function goAsk() {
  const form = $('form.ask'), until = performance.now() + 2500, evs = ['wheel', 'touchstart', 'pointerdown', 'keydown'];
  let on = true; const stop = () => { on = false; evs.forEach(v => removeEventListener(v, stop, true)); };
  evs.forEach(v => addEventListener(v, stop, { capture: true, passive: true }));
  if (matchMedia('(hover:hover)').matches) $('#f-name').focus({ preventScroll: true });
  const hold = () => {
    if (!on) return;
    const d = form.getBoundingClientRect().top - (parseFloat(getComputedStyle(root).scrollPaddingTop) || 0) - 4;
    if (Math.abs(d) > 1) scrollBy({ top: d, behavior: 'instant' });
    if (performance.now() < until) requestAnimationFrame(hold); else stop();
  };
  hold();
}
if ($('form.ask')) {
  document.addEventListener('click', e => {
    const a = e.target.closest?.('a[href$="#contact"]');
    if (!a || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || a.pathname.replace(/index\.html$/, '') !== location.pathname.replace(/index\.html$/, '')) return;
    e.preventDefault(); if (location.hash !== '#contact') history.pushState(null, '', '#contact');
    setTimeout(goAsk);   // after the project viewer has closed
  });
  addEventListener('hashchange', () => { if (location.hash === '#contact') goAsk(); });
  if (location.hash === '#contact' && performance.getEntriesByType('navigation')[0]?.type === 'navigate') { goAsk(); addEventListener('load', goAsk); }
}

/* ---------- Flight through the portfolio ---------- */
const flight = $('.flight'), stage = $('.stage'), sites = $$('.site'); // sites: in flight order
let items = [], stops = 0;
const GAP = 1600, P = 900;
if (flight && !calm) {
  const real = $$('.fly', stage); stops = real.length - 1;
  items = real.map((el, i) => ({ el, z: i * GAP, side: el.classList.contains('site') ? (i % 2 ? 1 : -1) : 0, i }));
  const src = ['cloud-1', 'cloud-2', 'cloud-3'];
  for (let i = 0; i < 30; i++) {
    const el = document.createElement('div'); el.className = 'fly puff'; el.setAttribute('aria-hidden', 'true');
    el.innerHTML = `<img src="assets/img/${src[i % 3]}.webp" alt="" width="900" height="480">`;
    const a = i * 2.4;
    items.push({ el, puff: 1, z: 500 + i * (stops * GAP) / 29, x: (i % 2 ? 1 : -1) * (60 + i * 11 % 38), y: 6 + (i * 17 % 38), big: .75 + (i * 13 % 7) / 16 });
  }
  items.sort((a, b) => b.z - a.z).forEach(o => stage.insertBefore(o.el, $('.hop')));
  stage.addEventListener('focusin', e => {
    const o = items.find(o => !o.puff && o.el.contains(e.target));
    if (o && e.target.matches(':focus-visible')) scrollTo({ top: flight.offsetTop + o.i / stops * (flight.offsetHeight - innerHeight), behavior: 'instant' });
  });
}
let fp = -1, lastFly = 0;
const DRIFT = 2.6; // cloud drift, in % of screen width per second (distant clouds move slower)
const fly = () => {
  if (!items.length) return;
  const r = flight.getBoundingClientRect();
  if (r.bottom < -50 || r.top > innerHeight + 50) return;
  const now = performance.now(), dt = root.classList.contains('still') ? 0 : Math.min(now - lastFly, 100) / 1000; lastFly = now;
  const goal = clamp(-r.top / (r.height - innerHeight)) * stops;
  fp = fp < 0 || Math.abs(goal - fp) > 2 ? goal : mix(fp, goal, .14);
  const u = fp, e = u - Math.sin(2 * Math.PI * u) / (2 * Math.PI) * .88, cam = e * GAP;
  Sky.travel = e * 2.6;
  $('.hop').style.visibility = u > stops - .7 ? 'hidden' : '';
  const vw = innerWidth / 100, vh = innerHeight / 100, small = innerWidth < 820;
  for (const o of items) {
    const d = o.z - cam, el = o.el;
    if (d < -P * .62 || d > GAP * 2.6) { if (o.on !== 0) { el.style.visibility = 'hidden'; o.on = 0; } continue; }
    const s = P / (P + d);
    let x, y, k = s, a;
    if (o.puff) {
      k *= o.big; y = o.y * vh * s;
      const half = (small ? 280 : 450) * k, edge = 50 * vw + half; // just out of sight
      o.x += DRIFT * dt; x = o.x * vw * s;
      if (x > edge) { x = -edge; o.x = x / (vw * s); } // left on the right, so come back in from the left
      a = clamp((GAP * 2.6 - d) / 900) * clamp((d + P * .62) / 330) * .96;
      // clouds nearer than the site in focus thin out before they can cover it
      const room = small ? (Math.abs(x) - 25 * vw) / (25 * vw) : (Math.abs(x) - half * .85 - 18 * vw) / (12 * vw);
      a *= Math.max(1 - clamp((250 - d) / 250), clamp(room));
    }
    else {
      x = o.side * (small ? .02 * Math.max(d, 0) : 11 + .05 * Math.max(d, 0) - .03 * Math.min(d, 0)) * vw * s;
      y = o.side ? -.006 * d * vh * s : 0;
      a = clamp((GAP * 1.9 - d) / 800) * clamp(1 + (d + 60) / 330);
      if (o.i === 1 && innerWidth < 1100) a *= clamp((1250 - d) / 250); // wait for the headline to pass
      if (!o.side && d > 0) a *= clamp(1 - (d - 200) / 900);
      el.style.pointerEvents = Math.abs(d) < 500 ? 'auto' : 'none';
    }
    el.style.transform = `translate3d(${x.toFixed(1)}px,${y.toFixed(1)}px,0) scale(${k.toFixed(4)})`;
    el.style.opacity = a.toFixed(3);
    if (o.on !== 1) { el.style.visibility = 'visible'; o.on = 1; }
  }
};

/* ---------- Before and after ---------- */
const frame = $('.frame');
if (frame) {
  const D = {
    timber: ['Maine Timber Frames', 'The barn raising moved out of a small slideshow and now fills the page.'],
    cedar: ['Cedar Construction Group', 'The home is brighter, the headline is readable and the estimate button stands out.'],
    haz: ['HazWaste Solutions', 'One clear promise at the top, with the quote request right underneath it.'],
    estate: ['Estate Alley Group', 'Listings, home values and consultations are now one click from the top.'],
    tb: ['Teaching Believers', 'A warmer welcome, with the books and the author front and center.'],
    wff: ['Westerville Fire Fighters Memorial', 'Readable type and clear navigation, with an easy way to donate.'],
    anchor: ['Anchor of Hope Church', 'A warmer welcome, with service times, the address and a way to watch online right at the top.']
  };
  const rng = $('input', frame), was = $('.was', frame), now = $('.now', frame), gloom = $('.gloom'), bright = $('.bright');
  const put = v => {
    frame.style.setProperty('--p', v + '%'); gloom.style.opacity = clamp(v / 45); bright.style.opacity = clamp((100 - v) / 45);
    $('.tag.l').style.opacity = v > 14 ? 1 : 0; $('.tag.r').style.opacity = v < 86 ? 1 : 0;
  };
  let tick = 0, idle = 0;
  // "Play again" shows whenever the comparison is standing still
  const rest = (on, wait = 0) => { clearTimeout(idle); if (on) idle = setTimeout(() => { frame.classList.add('rest'); $('.ba .picks').classList.remove('playing'); }, wait); else frame.classList.remove('rest'); };
  const glide = (a, b, ms = 1300, then = () => rest(true)) => {
    const id = ++tick, t0 = performance.now(); rest(false); if (calm) { rng.value = b; return put(b); }
    const f = t => { if (id !== tick) return; const k = clamp((t - t0) / ms), e = 1 - (1 - k) ** 3; rng.value = mix(a, b, e); put(+rng.value); if (k < 1) requestAnimationFrame(f); else then(id); };
    requestAnimationFrame(f);
  };
  rng.oninput = () => { tick++; put(+rng.value); rest(false); rest(true, 450); };
  let cur = 'anchor';
  const picks = $('.ba .picks'), keys = $$('button', picks).map(b => b.dataset.k);
  const name = k => {
    cur = k; $('#ba-text').textContent = D[k][1];
    $$('button', picks).forEach(b => {
      b.setAttribute('aria-pressed', b.dataset.k === k);
      if (b.dataset.k === k) picks.scrollTo({ left: b.offsetLeft - (picks.clientWidth - b.offsetWidth) / 2, behavior: calm ? 'auto' : 'smooth' });
    });
  };
  const setWas = k => { was.src = `assets/work/${k}-before.webp`; was.alt = `${D[k][0]} website before the redesign`; };
  const setNow = k => { now.src = `assets/work/${k}-after.webp`; now.alt = `${D[k][0]} website after the redesign`; };
  const show = async k => {
    const id = ++tick; rest(false); picks.classList.remove('playing'); name(k); setWas(k); setNow(k);
    try { await Promise.all([was.decode(), now.decode()]); } catch {}
    if (id === tick) glide(96, 38);
  };
  // the show: every project in turn, old site first, then the new one. Anything that changes `tick` stops it.
  let seen = false;
  const sweep = (a, b, ms) => new Promise(ok => glide(a, b, ms, ok));
  const hold = ms => new Promise(ok => { const id = tick; setTimeout(() => { if (id === tick) ok(); }, ms); });
  const ready = async () => { while (!seen || document.hidden || $('.zoom')?.open) await hold(300); };
  const fetchPair = k => Promise.all(['before', 'after'].map(s => { const i = new Image(); i.src = `assets/work/${k}-${s}.webp`; return i.decode().catch(() => {}); }));
  const play = async () => {
    const from = keys.indexOf(cur), order = keys.map((_, i) => keys[(from + i) % keys.length]);
    picks.classList.remove('playing'); void picks.offsetWidth; picks.classList.add('playing');   // the underline fills as each project plays
    await sweep(+rng.value, 100, 500);
    for (let i = 0; i < order.length; i++) {
      const next = order[(i + 1) % order.length], got = fetchPair(next);
      await hold(900); await sweep(100, 0, 1900); await hold(1500); await ready();
      const id = tick; await got; if (id !== tick) return;
      // the next old site slides in over this new one
      if (i === order.length - 1) picks.classList.remove('playing');
      name(next); setWas(next); try { await was.decode(); } catch {} if (id !== tick) return;
      await sweep(0, 100, 900); setNow(next); await hold(60);
    }
    glide(100, 38);
  };
  const again = $('.again', frame);
  again.onclick = e => { if (!e.detail) rng.focus({ preventScroll: true }); play(); };
  $('.pause')?.addEventListener('click', () => { if (root.classList.contains('still')) { tick++; rest(true); } });
  $$('.ba .picks button').forEach(b => b.onclick = () => show(b.dataset.k));
  $('#ba-link').onclick = () => {
    const ks = $$('.ba .picks button').map(b => b.dataset.k);
    view(ks.map(k => ({ k, n: D[k][0], t: D[k][1] })), ks.indexOf(cur));
  };
  put(50);
  new IntersectionObserver((e, o) => { if (e[0].isIntersecting) { o.disconnect(); if (calm) put(38); else if (root.classList.contains('still')) rest(true); else play(); } }, { threshold: .5 }).observe(frame);
  new IntersectionObserver(e => seen = e[0].isIntersecting, { threshold: .3 }).observe(frame);
}

/* ---------- Website forecast ---------- */
const cast = $('.cast');
const ticked = () => $$('.ticks input:checked').map(i => i.value);
if (cast) {
  const V = [
    ['Clear skies', 'Nothing ticked, so your site may be in good shape. Tick anything that sounds familiar and watch the weather.', 'Book a free consultation'],
    ['Partly cloudy', 'A good base with a few clouds hanging around. These are usually quick to talk through.', 'Brighten my website'],
    ['Overcast', 'Visitors are probably getting stuck, and some will give up. This is worth fixing soon.', 'Clear my skies'],
    ['Thunderstorms', 'Your website is likely working against you. The good news is that this is exactly what we fix.', 'Get me out of this storm']
  ];
  const upd = () => {
    const n = ticked().length, w = n === 0 ? 0 : n < 3 ? 1 : n < 5 ? 2 : 3;
    cast.dataset.w = w; $('#wx-name').textContent = V[w][0]; $('#wx-text').textContent = V[w][1]; $('#wx-go').textContent = V[w][2];
  };
  $$('.ticks input').forEach(i => i.onchange = upd); upd();
  $('#wx-go').onclick = () => {
    const t = ticked(), m = $('#f-msg');
    if (t.length && !m.value.trim()) m.value = `My website forecast: ${$('#wx-name').textContent.toLowerCase()}.\n` + t.map(x => `- ${x}`).join('\n');
  };
  const rc = $('.rain'), c = rc.getContext('2d'), drops = Array.from({ length: 150 }, () => ({ x: Math.random(), y: Math.random(), v: .6 + Math.random() * .7 }));
  let see = false;
  new IntersectionObserver(e => see = e[0].isIntersecting).observe(cast);
  const rain = () => {
    if (!calm) requestAnimationFrame(rain);
    if (!see || +cast.dataset.w < 2 || root.classList.contains('still')) return;
    const w = rc.clientWidth, h = rc.clientHeight; if (rc.width !== w || rc.height !== h) { rc.width = w; rc.height = h; }
    c.clearRect(0, 0, w, h); c.strokeStyle = '#cfe6ff'; c.lineWidth = 1.5; c.beginPath();
    for (const d of drops) { d.y += d.v * .02; if (d.y > 1) { d.y = -.05; d.x = Math.random(); } const x = d.x * w, y = d.y * h; c.moveTo(x, y); c.lineTo(x - 5 * d.v, y + 26 * d.v); }
    c.stroke();
  };
  rain();
}

/* ---------- Flight path ---------- */
const route = $('#route'), plane = $('#plane'), path = $('.path');
let len = 0; if (route) len = route.getTotalLength();
const glider = () => {
  if (!route) return;
  const r = $('.steps').getBoundingClientRect(); if (r.bottom < 0 || r.top > innerHeight) return;
  const k = calm ? 1 : clamp((innerHeight * .92 - r.top) / (innerHeight * .95)), l = k * len;
  const a = route.getPointAtLength(Math.max(0, l - 2)), b = route.getPointAtLength(Math.min(len, l + 2));
  plane.setAttribute('transform', `translate(${b.x} ${b.y}) rotate(${Math.atan2(b.y - a.y, b.x - a.x) * 57.2958})`);
  $('#trail rect').setAttribute('width', Math.max(0, b.x));
};

/* ---------- Stars ---------- */
const stars = $('.stars');
if (stars) {
  const draw = () => {
    const w = stars.width = stars.clientWidth, h = stars.height = stars.clientHeight, c = stars.getContext('2d');
    let s = 99; const r = () => (s = s * 16807 % 2147483647) / 2147483647;
    for (let i = 0; i < w * 620 / 3600; i++) {
      const y = r() ** 1.3 * 620; c.globalAlpha = (.25 + r() * .75) * clamp(y / 200) * clamp((620 - y) / 260); c.fillStyle = '#fff';
      c.beginPath(); c.arc(r() * w, y, .5 + r() * 1.3, 0, 7); c.fill();
    }
  };
  let sw = 0; const starSize = new ResizeObserver(() => { if (sw !== stars.clientWidth) { sw = stars.clientWidth; draw(); } }); starSize.observe(stars);
}

/* ---------- Scroll loop: header, altitude, sky ---------- */
const ask = $('.ask'), live = $$('[data-night]'), altN = $('.alt span'), bar = $('.bar'), contact = $('.end');
let night = 0, height = 2.3;
// menu: mark the section on screen. Home covers everything above the forecast; at the form nothing is marked
const links = $$('.top nav a'), marks = $('.hero') ? links.filter(a => a.hash && a.hash !== '#main').map(a => [$(a.hash), a]) : [];
let lit;
const spy = H => {
  if (!marks.length) return;
  let now = links[0]; for (const [s, a] of marks) if (s.getBoundingClientRect().top < H * .45) now = a;
  if (contact && contact.getBoundingClientRect().top < H * .45) now = null;
  if (now === lit) return; lit = now;
  links.forEach(a => a === now ? a.setAttribute('aria-current', a === links[0] ? 'page' : 'true') : a.removeAttribute('aria-current'));
};
const loop = () => {
  requestAnimationFrame(loop);
  const y = scrollY, H = innerHeight;
  let vis = 0, goal = null;
  for (const s of live) { const r = s.getBoundingClientRect(); if (r.bottom > -260 && r.top < H + 260) { vis = 1; if (r.top < H * .6 || goal === null) goal = s; } }
  Sky.active = !!vis;
  if (goal) {
    const gn = +goal.dataset.night, gh = +goal.dataset.h, was = night + height;
    const k = goal !== loop.g && !loop.v ? 1 : .06; night = mix(night, gn, k); height = mix(height, gh, k); loop.g = goal;
    Sky.night = night; Sky.height = height; if (Sky.still && Math.abs(was - night - height) > .001) Sky.redraw?.();
  }
  loop.v = vis;
  if (altN) {
    const end = contact ? contact.offsetTop : root.scrollHeight - H, n = Math.round(1 + 8 * clamp(y / Math.max(1, end - H * .3)));
    if (altN.textContent !== 'Cloud ' + n) altN.textContent = 'Cloud ' + n;
  }
  spy(H);
  if (bar) bar.classList.toggle('on', y > H * .9 && (!contact || contact.getBoundingClientRect().top > H * .7));
  if (ask && (innerWidth <= 820 || H <= 520)) { const r = ask.getBoundingClientRect(); pause.classList.toggle('tuck', r.top < H - 20 && r.bottom > H - 70); } // never cover the form
  fly(); glider();
};

loop();

/* ---------- Rest animations that are off screen ---------- */
const rest = new IntersectionObserver(es => es.forEach(e => e.target.classList.toggle('off', !e.isIntersecting)), { rootMargin: '300px' });
$$('.roll, .shop, .whead').forEach(e => rest.observe(e.className === 'roll' ? e.closest('section') : e));

/* ---------- Preselect a service, then the form ---------- */
$$('[data-need]').forEach(a => a.addEventListener('click', () => { const s = $('#f-need'); if (s) s.value = a.dataset.need; else try { sessionStorage.setItem('need', a.dataset.need); } catch {} }));
// arriving from a service page: choose that service in the form
try { const n = sessionStorage.getItem('need'); if (n && $('#f-need')) { $('#f-need').value = n; sessionStorage.removeItem('need'); } } catch {}
if (ask) ask.onsubmit = async e => {
  e.preventDefault();
  const say = $('.done'), data = new FormData(ask), btn = $('button', ask);
  if (data.get('website')) return; // spam trap
  if (CONFIG.formEndpoint) {
    btn.disabled = true; say.textContent = 'Sending…';
    const slow = setTimeout(() => say.textContent = 'Still sending. Please keep this page open for a moment.', 6000);
    data.delete('website');
    data.set('_subject', 'Free consultation request: ' + (data.get('business') || data.get('name')));
    data.set('_template', 'table');
    data.set('_captcha', 'false');
    try {
      const r = await fetch(CONFIG.formEndpoint, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
      const text = await r.text();
      let j = {};
      try { j = JSON.parse(text); } catch { /* FormSubmit sometimes answers non-JSON */ }
      const msg = String(j.message || text || '');
      // FormSubmit answers 200 with success "false" while activation is pending,
      // but keeps the submission and delivers it once activated — the visitor's
      // request has been received either way, so thank them.
      const received = String(j.success) === 'true'
        || /submitted successfully|needs activation|activate form/i.test(msg);
      if (!r.ok || !received) throw 0;
      ask.reset(); say.textContent = 'Thank you. Your request is on its way and we’ll be in touch.';
    } catch { say.textContent = `That didn’t send. Please email us at ${CONFIG.email}.`; }
    clearTimeout(slow); btn.disabled = false; return;
  }
  const f = k => data.get(k) || '-';
  const body = `Name: ${f('name')}\nBusiness: ${f('business')}\nEmail: ${f('email')}\nPhone: ${f('phone')}\nNeeds: ${f('need')}\n\n${f('message')}`;
  location.href = `mailto:${CONFIG.email}?subject=${encodeURIComponent('Free consultation: ' + (data.get('business') || data.get('name')))}&body=${encodeURIComponent(body)}`;
  say.textContent = `Your email app should now be open with everything filled in. Press send there to finish. If nothing opened, write to ${CONFIG.email}.`;
};

/* ---------- Work page filter ---------- */
const works = $$('.works li');
if (works.length) $$('.wgrid .picks button').forEach(b => b.onclick = () => {
  let n = 0;
  $$('.wgrid .picks button').forEach(x => x.setAttribute('aria-pressed', x === b));
  works.forEach(w => { w.hidden = b.dataset.f !== 'all' && w.dataset.t !== b.dataset.f; if (!w.hidden) n++; });
  $('#count').textContent = `Showing ${n} projects`;
});

/* ---------- Project viewer (both pages) ---------- */
const zoom = $('.zoom');
let view = () => {}; // view(list of { k: image, n: name, t: text }, which one to open)
if (zoom) {
  const pic = $('figure img', zoom), big = k => `assets/work/${k}.webp`;
  let at = 0, list = [];
  const show = i => {
    at = (i + list.length) % list.length;
    const { k, n, t } = list[at];
    pic.style.backgroundImage = `url(assets/work/${k}-s.webp)`; // shows while the large one loads
    pic.src = big(k); pic.alt = `${n} website`;
    $('b', zoom).textContent = n; $('p span', zoom).textContent = t;
    if (!calm) { pic.style.animation = 'none'; pic.offsetWidth; pic.style.animation = ''; }
    [1, -1].forEach(d => { new Image().src = big(list[(at + d + list.length) % list.length].k); });
  };
  view = (l, i) => { list = l; show(i); zoom.showModal(); };
  const opens = (all, shown = () => true) => all.forEach(b => b.onclick = () => {
    const now = all.filter(shown); view(now.map(x => x.dataset), now.indexOf(b));
  });
  opens($$('.works button'), b => !b.closest('li').hidden); // stay inside the chosen filter
  opens(sites);
  $('figcaption .btn', zoom).addEventListener('click', () => zoom.close());
  $('.back', zoom).onclick = () => show(at - 1);
  $('.fwd', zoom).onclick = () => show(at + 1);
  $('.shut', zoom).onclick = () => zoom.close();
  zoom.addEventListener('click', e => { if (e.target === zoom) zoom.close(); });
  zoom.addEventListener('keydown', e => { const d = { ArrowLeft: -1, ArrowRight: 1 }[e.key]; if (d) { e.preventDefault(); show(at + d); } });
  // hold the page still behind the viewer, but still allow pinch-zoom
  zoom.addEventListener('wheel', e => e.ctrlKey || e.preventDefault(), { passive: false });
  zoom.addEventListener('touchmove', e => { if (e.touches.length === 1 && (window.visualViewport?.scale || 1) <= 1.05) e.preventDefault(); }, { passive: false });
  let sx = null, sy = 0;
  zoom.addEventListener('touchstart', e => { sx = e.touches.length === 1 ? e.touches[0].clientX : null; sy = e.touches[0].clientY; }, { passive: true });
  zoom.addEventListener('touchend', e => {
    if (sx === null || (window.visualViewport?.scale || 1) > 1.05) return; // leave pinch-zoomed panning alone
    const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy; sx = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) show(at + (dx < 0 ? 1 : -1));
  });
}
})();
