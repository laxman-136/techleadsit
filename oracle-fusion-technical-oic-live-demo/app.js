'use strict';
const dialog = document.querySelector('#registration');
const form = document.querySelector('#demo-form');
const isLocalPreview = ['localhost', '127.0.0.1'].includes(location.hostname);
const registrationEndpoint = isLocalPreview ? '/api/technical-oic-registration' : 'https://n8n.techleadsit.com/webhook/technical-oic-demo-registration';
const brochureUrl = 'https://drive.google.com/file/d/1V95TWUfiMTB78rb2TVf-vTSm__Crm73d/view';

const trackedRegistrations = new Set();
const trackingStorageKey = 'tlit-technical-oic-tracked-leads-v1';
try {
  const saved = JSON.parse(sessionStorage.getItem(trackingStorageKey) || '[]');
  if (Array.isArray(saved)) saved.filter(id => typeof id === 'string').forEach(id => trackedRegistrations.add(id));
} catch { /* Tracking storage is optional. */ }

function trackConfirmedLead(currentForm, registrationId, brochureRequested) {
  if (trackedRegistrations.has(registrationId)) return;
  try {
    window.dataLayer = window.dataLayer || [];
    // The published GTM container maps form_submitted to GA4 generate_lead.
    // Only confirmed receipts reach this function; no personal answers are sent.
    window.dataLayer.push({
      event: 'form_submitted',
      event_id: 'technical-oic-' + registrationId,
      form_id: currentForm.id,
      form_name: brochureRequested ? 'technical_oic_brochure' : 'technical_oic_demo',
      form_location: currentForm.id === 'inline-demo-form' ? 'inline' : 'popup',
      lead_type: brochureRequested ? 'brochure' : 'demo',
      course: 'oracle_fusion_technical_oic',
      page_path: '/oracle-fusion-technical-oic-live-demo/'
    });
    trackedRegistrations.add(registrationId);
    try { sessionStorage.setItem(trackingStorageKey, JSON.stringify([...trackedRegistrations].slice(-100))); } catch { /* Private browsing may block storage. */ }
  } catch { /* Analytics must never interrupt a confirmed registration. */ }
}

// Reserve a tab during the user's submit gesture; reveal the brochure only
// after the registration endpoint confirms the matching registration ID.
function reserveBrochureTab() {
  try {
    const tab = window.open('about:blank', '_blank');
    if (tab) {
      tab.opener = null;
      tab.document.title = 'Confirming your registration';
      tab.document.body.textContent = 'Confirming your registration. The brochure will open here shortly.';
    }
    return tab;
  } catch { return null; }
}
function revealBrochure(tab, message) {
  const link = document.createElement('a');
  link.href = brochureUrl;
  link.target = '_blank';
  link.rel = 'noopener noreferrer';
  link.className = 'cta brochure-link';
  link.textContent = 'Open Course Brochure ↗';
  const note = document.createElement('p');
  note.textContent = 'Your registration is confirmed. If the brochure tab did not open, use this link.';
  message.append(note, link);
  try { if (tab && !tab.closed) tab.location.replace(brochureUrl); } catch { /* The confirmed link remains available. */ }
}

const demoTime = Date.parse('2026-12-09T20:00:00+05:30');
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
    if (form.getAttribute('aria-busy') === 'true') {
      dialog.showModal();
      document.body.classList.add('modal-open');
      return;
    }
    opener = button;
    const brochure = button.hasAttribute('data-brochure');
    form.dataset.intent = brochure ? 'brochure' : 'demo';
    document.querySelector('#form-title').textContent = brochure ? 'View the course brochure.' : 'Take your next step.';
    document.querySelector('#form-description').textContent = brochure ? 'Complete your free demo registration to open the brochure in a new tab.' : 'Oracle Fusion Technical + OIC · 9 December · 8:00 PM IST';
    form.dispatchEvent(new Event('registration-intent'));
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
document.querySelectorAll('form').forEach(currentForm => {
  const countryCode = currentForm.elements.countryCode;
  const otherField = currentForm.elements.otherCountryCode.closest('label');
  const message = currentForm.querySelector('[role="status"]');
  const submit = currentForm.querySelector('[type="submit"]');
  let originalLabel = 'Reserve My Free Seat';
  submit.disabled = !registrationEndpoint;
  submit.textContent = registrationEndpoint ? originalLabel : 'Registration opens soon';
  message.textContent = registrationEndpoint ? '' : 'Call +91 8125323232 to reserve your free demo seat.';
  let registrationId;
  let submitting = false;
  let registered = false;
  currentForm.addEventListener('registration-intent', () => {
    if (submitting) return;
    originalLabel = currentForm.dataset.intent === 'brochure' ? 'Submit & View Brochure' : 'Reserve My Free Seat';
    if (registered) {
      registered = false;
      registrationId = undefined;
      message.replaceChildren();
    }
    submit.disabled = !registrationEndpoint;
    submit.textContent = originalLabel;
  });
  const resetValidity = () => {
    currentForm.elements.mobile.setCustomValidity('');
    currentForm.elements.name.setCustomValidity('');
  };
  currentForm.addEventListener('input', resetValidity);
  countryCode.addEventListener('change', () => {
    resetValidity();
    const other = countryCode.value === 'other';
    otherField.hidden = !other;
    currentForm.elements.otherCountryCode.disabled = !other;
    currentForm.elements.otherCountryCode.required = other;
  });
  currentForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (!registrationEndpoint || submitting || registered) return;
    resetValidity();
    const name = currentForm.elements.name.value.trim();
    const code = countryCode.value === 'other' ? currentForm.elements.otherCountryCode.value.trim() : countryCode.value;
    const mobile = currentForm.elements.mobile.value.replace(/[\s()-]/g, '');
    const fullMobile = code + mobile.replace(/^0+/, '');
    if (!name) currentForm.elements.name.setCustomValidity('Please enter your name.');
    if (!/^\d{6,14}$/.test(mobile) || !/^\+[1-9]\d{7,14}$/.test(fullMobile) || (code === '+91' && !/^[6-9]\d{9}$/.test(mobile))) {
      currentForm.elements.mobile.setCustomValidity('Enter a valid mobile number without the country code.');
    }
    if (!currentForm.reportValidity()) return;
    registrationId ||= crypto.randomUUID();
    const payload = new URLSearchParams({
      ...(window.TLITAttribution?.collect() || {}),
      name,
      email: currentForm.elements.email.value.trim().toLowerCase(),
      countryCode: code,
      mobile,
      careerObjective: currentForm.elements.careerObjective.value,
      source: currentForm.id === 'inline-demo-form' ? 'inline' : 'popup',
      registrationId,
      website: currentForm.elements.website.value
    });
    const brochureRequested = currentForm.dataset.intent === 'brochure';
    const brochureTab = brochureRequested ? reserveBrochureTab() : null;
    submitting = true;
    submit.disabled = true;
    submit.textContent = 'Reserving your seat…';
    currentForm.setAttribute('aria-busy', 'true');
    message.textContent = 'Saving your registration…';
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);
    try {
      const response = await fetch(registrationEndpoint, { method: 'POST', body: payload, signal: controller.signal, credentials: 'omit' });
      const result = await response.json();
      if (!response.ok || result.success !== true || result.registrationId !== registrationId) throw new Error('Registration not confirmed');
      registered = true;
      trackConfirmedLead(currentForm, registrationId, brochureRequested);
      submit.textContent = 'You’re registered ✓';
      message.textContent = 'Your free seat is reserved! Join the Oracle Fusion Technical + OIC live demo on 9 December 2026 at 8:00 PM IST. Zoom meeting ID: 8125334466. Password: techleads.';
      const zoomLink = document.createElement('a');
      zoomLink.href = 'https://zoom.us/j/8125334466';
      zoomLink.target = '_blank';
      zoomLink.rel = 'noopener noreferrer';
      zoomLink.className = 'cta zoom-link';
      zoomLink.textContent = 'Join Zoom Demo ↗';
      message.append(document.createElement('br'), zoomLink);
      if (brochureRequested) revealBrochure(brochureTab, message);
      
      currentForm.reset();
      otherField.hidden = true;
      currentForm.elements.otherCountryCode.disabled = true;
      currentForm.elements.otherCountryCode.required = false;
    } catch {
      try { if (brochureTab && !brochureTab.closed) brochureTab.close(); } catch { /* The unconfirmed tab never receives a brochure URL. */ }
      message.textContent = 'We couldn’t confirm your registration. Please try again, or call +91 8125323232 for help.';
      submit.textContent = originalLabel;
      submit.disabled = false;
    } finally {
      clearTimeout(timeout);
      submitting = false;
      currentForm.removeAttribute('aria-busy');
      message.focus();
    }
  });
});


