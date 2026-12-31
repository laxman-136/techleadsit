import { countries, normalizePhone } from '../ai-powered-digital-marketing-course/course-phone.js';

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
    (form.querySelector('.zoom-link') || form.querySelector('[data-digit]:enabled') || form.elements.name).focus();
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
    course: 'oracle_fusion_scm', page_path: '/rm-smc-788988'});
  try { sessionStorage.setItem(key, '1'); } catch { /* The form also blocks repeat submissions. */ }
}

function bindDigits(inputs) {
  function write(start, raw) {
    const digits = raw.replace(/\D/g, '').slice(0, inputs.length);
    if (!digits) { inputs[start].value = ''; return; }
    if (digits.length === inputs.length) start = 0;
    [...digits].slice(0, inputs.length - start).forEach((digit, offset) => {
      inputs[start + offset].value = digit;
    });
    const next = inputs[Math.min(start + digits.length, inputs.length - 1)];
    next.focus();
    next.select();
  }
  inputs.forEach((input, index) => {
    input.addEventListener('focus', () => input.select());
    input.addEventListener('click', () => input.select());
    input.addEventListener('input', () => write(index, input.value));
    input.addEventListener('paste', event => {
      event.preventDefault();
      write(index, event.clipboardData.getData('text'));
    });
    input.addEventListener('keydown', event => {
      if (event.key === 'Backspace' && !input.value && index > 0) {
        event.preventDefault();
        inputs[index - 1].value = '';
        inputs[index - 1].focus();
      } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        inputs[Math.max(0, Math.min(3, index + (event.key === 'ArrowLeft' ? -1 : 1)))].focus();
      }
    });
  });
}

function enableRegistration(form) {
  const fields = form.elements;
  const submit = form.querySelector('[type="submit"]');
  const detailsSubmitLabel = submit.textContent;
  const status = form.querySelector('[role="status"]');
  const details = form.querySelector('[data-details]');
  const verification = form.querySelector('[data-verification]');
  const inputs = Array.from(form.querySelectorAll('[data-digit]'));
  const resend = form.querySelector('[data-resend]');
  const step = form.querySelector('[data-step]');
  const title = form.querySelector('[data-title]');
  const caption = form.querySelector('[data-caption]');
  const expiry = form.querySelector('[data-otp-expiry]');
  const schedule = caption.textContent;
  const source = form.id === 'inline-demo-form' ? 'inline' : 'popup';
  let registrationId = crypto.randomUUID();
  let tracking, challenge, busy = false, complete = false, resendAt = 0, timer;
  bindDigits(inputs);

  for (const { country, dialCode, name } of countries) {
    if (country !== 'IN') fields.phoneCountry.add(new Option('+' + dialCode + ' ' + name, country));
  }
  function validatePhone() {
    const phone = normalizePhone(fields.mobile.value, fields.phoneCountry.value);
    fields.mobile.setCustomValidity(fields.mobile.value && !phone ? 'Enter a valid mobile number for the selected country.' : '');
    return phone;
  }
  fields.phoneCountry.addEventListener('change', () => {
    fields.mobile.placeholder = fields.phoneCountry.value === 'IN' ? '10-digit number' : 'Mobile number';
    validatePhone();
  });
  fields.mobile.addEventListener('input', validatePhone);

  function updateResend() {
    const seconds = Math.max(0, Math.ceil((resendAt - Date.now()) / 1000));
    resend.disabled = !!seconds || busy;
    resend.textContent = seconds ? 'Resend in ' + seconds + 's' : 'Resend code';
    if (!seconds) clearInterval(timer);
  }
  function render() {
    details.hidden = !!challenge || complete;
    verification.hidden = !challenge || complete;
    inputs.forEach(input => {
      input.disabled = verification.hidden;
      input.required = !verification.hidden;
    });
    step.hidden = complete;
    step.textContent = challenge ? 'Step 2 of 2 · Mobile verification' : 'Step 1 of 2 · Your details';
    title.textContent = complete ? 'Your seat is reserved' : challenge ? 'Confirm your mobile number' : 'Reserve your free seat';
    caption.textContent = challenge && !complete ? 'Enter the code sent via ' + challenge.channel + ' to ' + challenge.phone + '.' : schedule;
    if (challenge && expiry) expiry.textContent = 'Valid for ' + challenge.minutes + ' minutes';
    submit.hidden = complete;
    submit.disabled = busy || complete || !config || !window.TLITAttribution;
    submit.textContent = challenge ? 'Confirm my seat' : detailsSubmitLabel;
    updateResend();
  }
  render();
  if (!config || !window.TLITAttribution) {
    status.textContent = 'Refresh this page to load registration.';
    return;
  }
  details.addEventListener('input', event => {
    if (event.target.type !== 'hidden') registrationId = crypto.randomUUID();
  });
  form.querySelector('[data-edit]').addEventListener('click', () => {
    if (busy) return;
    clearInterval(timer);
    challenge = null;
    inputs.forEach(input => { input.value = ''; });
    status.textContent = '';
    render();
    fields.mobile.focus();
    fields.mobile.select();
  });

  async function sendOrVerify(sendCode) {
    if (busy || complete || fields.website.value) return;
    const phone = challenge?.phone ?? validatePhone();
    const country = challenge?.country ?? fields.phoneCountry.value;
    if ((!challenge || !sendCode) && !form.reportValidity()) return;
    const record = {registrationId, intent:'demo', source, name:fields.name.value.trim(),
      phone, country, email:fields.email.value.trim(), goal:fields.careerObjective.value};
    tracking ||= window.TLITAttribution.collect();
    busy = true;
    form.inert = true;
    form.setAttribute('aria-busy','true');
    submit.disabled = true;
    submit.textContent = sendCode ? 'Sending code…' : 'Confirming your seat…';
    status.textContent = '';
    delete status.dataset.error;
    try {
      if (sendCode) {
        const result = await post(config.otp, {registrationId, intent:record.intent, source, name:record.name, phone, country, otp_page:location.pathname});
        if (!/^[a-f0-9]{48}$/.test(result.challenge || '')) throw new Error('Please request a new code.');
        const wasResend = !!challenge;
        challenge = {
          token: result.challenge, phone, country,
          channel: result.channel === 'whatsapp' ? 'WhatsApp' : 'SMS',
          minutes: Math.ceil((Number(result.expiresIn) || 300) / 60),
        };
        inputs.forEach(input => { input.value = ''; });
        resendAt = Date.now() + (result.resendAfter ?? 30) * 1000;
        clearInterval(timer);
        timer = setInterval(updateResend, 1000);
        if (wasResend) status.textContent = 'A new code is on its way. Use the latest message.';
      } else {
        const otp = inputs.map(input => input.value).join('');
        const result = await post(config.submit, {...record, tracking, challenge:challenge.token, otp});
        if (result.registrationId !== registrationId || !/^LP-[1-9]\d*$/.test(result.receipt) ||
            typeof result.joinUrl !== 'string' || !/^https:\/\/zoom\.us\/j\/\d+$/.test(result.joinUrl)) {
          throw new Error('Your registration could not be confirmed. Please try again.');
        }
        complete = true;
        clearInterval(timer);
        inputs.forEach(input => { input.value = ''; });
        const link = document.createElement('a');
        link.href = result.joinUrl;
        link.className = 'cta zoom-link';
        link.textContent = 'Join the Zoom demo';
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        status.replaceChildren(link);
        try { trackRegistration(result.receipt, form, source); } catch { /* The seat is already saved. */ }
      }
    } catch (error) {
      status.dataset.error = 'true';
      status.textContent = error instanceof TypeError || error.name === 'AbortError' || error instanceof SyntaxError
        ? 'We couldn’t confirm the request. Please try again.' : error.message;
    } finally {
      busy = false;
      form.inert = false;
      form.removeAttribute('aria-busy');
      render();
      if (complete) status.querySelector('a').focus();
      else if (challenge) (inputs.find(input => !input.value) || inputs[0]).focus();
    }
  }
  form.addEventListener('submit', event => { event.preventDefault(); sendOrVerify(!challenge); });
  resend.addEventListener('click', () => sendOrVerify(true));
}

document.querySelectorAll('#inline-demo-form, #demo-form').forEach(enableRegistration);
