'use strict';
const dialog = document.querySelector('#registration');
const form = document.querySelector('#demo-form');

const demoTime = Date.parse(JSON.parse(document.querySelector('script[type="application/ld+json"]').textContent).startDate);
function updateCountdown() {
  const remaining = Math.max(0, Math.floor((demoTime - Date.now()) / 1000));
  const parts = {
    days: Math.floor(remaining / 86400),
    hours: Math.floor(remaining / 3600) % 24,
    minutes: Math.floor(remaining / 60) % 60,
    seconds: remaining % 60
  };
  Object.entries(parts).forEach(([unit, value]) => {
    document.querySelector(`[data-countdown="${unit}"]`).textContent = String(value).padStart(2, '0');
  });
  if (remaining === 0) {
    document.querySelector('#countdown-label').textContent = 'THE DEMO START TIME HAS ARRIVED';
  }
  return remaining;
}
if (updateCountdown() > 0) {
  const countdownInterval = setInterval(() => {
    if (updateCountdown() === 0) clearInterval(countdownInterval);
  }, 1000);
}

let opener;
document.querySelectorAll('[data-register]').forEach(button => {
  button.addEventListener('click', () => {
    opener = button;
    dialog.showModal();
    document.body.classList.add('modal-open');
    form.elements.name.focus();
  });
});
document.querySelector('.close').addEventListener('click', () => dialog.close());
dialog.addEventListener('click', event => {
  const rect = dialog.getBoundingClientRect();
  if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
});
dialog.addEventListener('close', () => {
  document.body.classList.remove('modal-open');
  opener?.focus();
});
const config = window.scmEventRegistration;

async function post(url, payload) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 30000);
  try {
    const response = await fetch(url, {
      method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify(payload), signal: controller.signal
    });
    const result = await response.json();
    if (!response.ok || result.success !== true) throw new Error(result.message || 'Please try again.');
    return result;
  } finally {
    clearTimeout(timer);
  }
}

function trackRegistration(receipt, form, source) {
  const key = 'scm-batch-80-tracked-' + receipt;
  try { if (sessionStorage.getItem(key)) return; } catch { /* Storage is optional. */ }
  window.dataLayer = window.dataLayer || [];
  window.dataLayer.push({event: 'form_submitted', event_id: 'scm-' + receipt,
    form_id: form.id, form_name: 'scm_batch_80_demo', form_location: source, lead_type: 'demo',
    course: 'oracle_fusion_scm', page_path: '/scm-batch-80-otp'});
  try { sessionStorage.setItem(key, '1'); } catch { /* The form also blocks repeat submissions. */ }
}

function enableRegistration(form) {
  const fields = form.elements;
  const submit = form.querySelector('[type="submit"]');
  const status = form.querySelector('[role="status"]');
  const verification = form.querySelector('[data-verification]');
  const resend = form.querySelector('[data-resend]');
  const source = form.id === 'inline-demo-form' ? 'inline' : 'popup';
  let registrationId = crypto.randomUUID();
  let tracking, challenge, busy = false, complete = false;
  function showStep() {
    verification.hidden = !challenge;
    fields.otp.disabled = !challenge;
    fields.otp.required = Boolean(challenge);
    submit.textContent = challenge ? 'Verify & reserve my seat' : 'Send SMS code';
  }
  showStep();
  if (!config || !window.TLITAttribution) {
    status.textContent = 'Registration could not load. Refresh this page to try again.';
    return;
  }
  status.textContent = '';
  submit.disabled = false;

  form.addEventListener('input', event => {
    if (event.target === fields.otp || event.target.type === 'hidden' || complete || busy) return;
    // Edits start a new registration. A retry of unchanged data keeps its ID and attribution.
    registrationId = crypto.randomUUID();
    challenge = null;
    fields.otp.value = '';
    showStep();
    status.textContent = '';
  });

  async function sendOrVerify(sendCode) {
    if (busy || complete || fields.website.value) return;
    if (sendCode) fields.otp.required = false;
    const valid = form.reportValidity();
    fields.otp.required = Boolean(challenge);
    if (!valid) return;
    const record = {registrationId, intent: 'demo', source, name: fields.name.value.trim(),
      phone: '+91' + fields.mobile.value, email: fields.email.value.trim(), goal: fields.careerObjective.value};
    tracking ||= window.TLITAttribution.collect();
    busy = true;
    const controls = Array.from(fields).filter(field => !field.disabled && field.type !== 'hidden');
    controls.forEach(field => { field.disabled = true; });
    form.setAttribute('aria-busy', 'true');
    status.textContent = sendCode ? 'Sending your SMS code…' : 'Verifying and saving your seat…';
    try {
      if (sendCode) {
        const result = await post(config.otp, {registrationId, intent: record.intent, source, name: record.name, phone: record.phone});
        if (!/^[a-f0-9]{48}$/.test(result.challenge || '')) throw new Error('The SMS could not be confirmed. Try again.');
        challenge = result.challenge;
        fields.otp.value = '';
        status.textContent = 'Enter the four-digit code sent to ' + record.phone + '. It expires in five minutes.';
      } else {
        const result = await post(config.submit, {...record, tracking, challenge, otp: fields.otp.value});
        if (result.registrationId !== registrationId || !/^LP-[1-9]\d*$/.test(result.receipt) ||
            typeof result.joinUrl !== 'string' || !/^https:\/\/zoom\.us\/j\/\d+$/.test(result.joinUrl)) {
          throw new Error('Your registration could not be confirmed. Please try again.');
        }
        complete = true;
        const link = document.createElement('a');
        link.href = result.joinUrl;
        link.className = 'cta zoom-link';
        link.textContent = 'Join the Zoom demo';
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        status.textContent = 'Your seat is reserved. ';
        status.append(link);
        verification.hidden = true;
        fields.otp.value = '';
        submit.textContent = 'Seat reserved';
        try { trackRegistration(result.receipt, form, source); } catch { /* A tracking failure cannot undo a saved seat. */ }
      }
    } catch (error) {
      status.textContent = error instanceof TypeError || error.name === 'AbortError' || error instanceof SyntaxError
        ? 'We couldn’t confirm the request. Please try again.' : error.message;
    } finally {
      busy = false;
      form.removeAttribute('aria-busy');
      if (!complete) {
        controls.forEach(field => { field.disabled = false; });
        showStep();
        if (challenge) fields.otp.focus();
      } else {
        status.focus();
      }
    }
  }
  form.addEventListener('submit', event => { event.preventDefault(); sendOrVerify(!challenge); });
  resend.addEventListener('click', () => sendOrVerify(true));
}

document.querySelectorAll('#inline-demo-form, #demo-form').forEach(enableRegistration);
