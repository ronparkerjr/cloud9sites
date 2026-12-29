/* New client form (client-onboarding.html). Each field's name is the label shown in the email you receive. */
(() => {
'use strict';
const CONFIG = {
  email: 'hello@cloud9sites.com',
  formEndpoint: 'https://formsubmit.co/ajax/4a569a7b039c5bcb79ac2996a80d9726' // Ron's own inbox, not the one the contact form uses
};
const KEY = 'c9-client-form';
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const form = $('#onboard'), rows = $('#services'), say = $('.done', form), send = $('#send');

/* ---------- Services: add as many as needed ---------- */
const number = () => $$('.svcrow', rows).forEach((r, i, all) => {
  $('legend', r).textContent = `Service ${i + 1}`;
  const b = $('.remove', r); b.hidden = all.length === 1; b.setAttribute('aria-label', `Remove service ${i + 1}`);
});
const addService = (name = '', info = '') => {
  const r = $('#service-row').content.firstElementChild.cloneNode(true);
  $('[data-part=name]', r).value = name; $('[data-part=info]', r).value = info;
  $('.remove', r).onclick = () => { r.remove(); number(); save(); $('#add-service').focus(); };
  rows.append(r); number(); return r;
};
$('#add-service').onclick = () => { $('input', addService()).focus(); save(); };
const services = () => $$('.svcrow', rows).map(r => [$('[data-part=name]', r).value.trim(), $('[data-part=info]', r).value.trim()]);

/* ---------- Questions that depend on an earlier answer ---------- */
const answer = n => new FormData(form).get(n) || '';
const branch = () => $$('[data-if]', form).forEach(e => {
  const v = answer(e.dataset.if);
  e.hidden = 'is' in e.dataset ? v !== e.dataset.is : v === e.dataset.not;
});

/* ---------- Save as you type, on this device only ---------- */
const save = () => {
  const values = {};
  for (const [k, v] of new FormData(form)) if (v && k !== 'website') (values[k] ??= []).push(v);
  try { localStorage.setItem(KEY, JSON.stringify({ values, services: services() })); } catch { /* private browsing */ }
};
const forget = () => { try { localStorage.removeItem(KEY); } catch {} };
const start = d => {
  form.reset(); rows.replaceChildren();
  for (const e of form.elements) {
    const v = e.name && d?.values?.[e.name]; if (!v) continue;
    if (e.type === 'radio' || e.type === 'checkbox') e.checked = v.includes(e.value); else e.value = v[0];
  }
  (d?.services?.length ? d.services : [['', '']]).forEach(s => addService(...s));
  branch();
};
let draft = null; try { draft = JSON.parse(localStorage.getItem(KEY)); } catch {}
start(draft);
form.addEventListener('input', () => { branch(); save(); });

/* ---------- Collect the answers, leaving out blanks and hidden questions ---------- */
const collect = () => {
  const out = new Map();
  for (const e of form.elements) {
    if (!e.name || e.name === 'website' || e.closest('[hidden]')) continue;
    if ((e.type === 'radio' || e.type === 'checkbox') && !e.checked) continue;
    const v = e.value.trim(); if (v) out.set(e.name, out.has(e.name) ? `${out.get(e.name)}, ${v}` : v);
  }
  services().filter(s => s[0] || s[1]).forEach(([n, i], x) => out.set(`Service ${x + 1}`, [n, i].filter(Boolean).join(': ')));
  return out;
};

$('#copy').onclick = async () => {
  const text = [...collect()].map(([k, v]) => `${k === 'email' ? 'Email' : k}: ${v}`).join('\n');
  try { await navigator.clipboard.writeText(text); say.textContent = 'Copied. You can paste your answers into an email or document.'; }
  catch { say.textContent = 'Your browser didn’t allow copying.'; }
};
$('#clear').onclick = () => {
  if (!confirm('Clear all your answers? This can’t be undone.')) return;
  forget(); start(); say.textContent = 'The form is clear.';
};

/* ---------- Send ---------- */
form.onsubmit = async e => {
  e.preventDefault();
  if (answer('website')) return; // spam trap
  const data = new FormData(), got = collect();
  got.forEach((v, k) => data.set(k, v));
  data.set('_subject', 'New client form: ' + got.get('Business name'));
  data.set('_template', 'table');
  data.set('_captcha', 'false');
  send.disabled = true; say.textContent = 'Sending. This can take up to two minutes, so please keep this page open.';
  try {
    const r = await fetch(CONFIG.formEndpoint, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
    const j = await r.json();
    if (!r.ok || String(j.success) !== 'true') throw 0;
    forget(); say.textContent = '';
    form.hidden = true; $('.toc').hidden = true;
    const t = $('#thanks'); t.hidden = false; t.focus({ preventScroll: true }); t.scrollIntoView();
  } catch {
    say.textContent = `That didn’t send, but your answers are still here. Try again, or choose “Copy my answers” and email them to ${CONFIG.email}.`;
  }
  send.disabled = false;
};
})();
