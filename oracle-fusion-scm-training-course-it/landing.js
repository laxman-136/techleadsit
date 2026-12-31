'use strict';
// Follow the actual hero height, including the stacked demo form on phones.
const pageHeader = document.querySelector('header');
new IntersectionObserver(([hero]) => {
  pageHeader.classList.toggle('past-hero', hero.boundingClientRect.bottom <= 0);
}, {threshold:[0, 0.00001]}).observe(document.querySelector('.hero'));

const lesson = document.querySelector('#lesson');
const lessons = [
  [lesson.querySelector('h4').textContent, lesson.querySelector('p').textContent],
  ['Inventory management', 'Receive the 40 units against the purchase order. Check the warehouse location and confirm all 100 units are now available for the customer.'],
  ['Order management', 'Reserve all 100 units, check the promised date and release the order for picking. Confirm the shipment and trace the order through to invoicing.']
];
const controls = document.querySelectorAll('[data-step]');
for (const button of controls) button.addEventListener('click', () => {
  for (const other of controls) other.setAttribute('aria-pressed', String(button === other));
  const [title, body] = lessons[button.dataset.step];
  lesson.querySelector('h4').textContent = title;
  lesson.querySelector('p').textContent = body;
});

const popup = document.getElementById('demo-popup');
const popupForm = document.getElementById('demo').cloneNode(true);
popupForm.id = 'popup-form';
popupForm.querySelector('h2').id = 'popup-title';
popupForm.setAttribute('aria-labelledby','popup-title');
popup.append(popupForm);
function openDemo(topic) {
  if (document.querySelector('dialog[open]')) return;
  if (topic && !busy && !draft?.receipt && !isCodeStep()) {
    popupForm.elements.topic.selectedIndex = Number(topic);
    popupForm.elements.topic.dispatchEvent(new Event('input'));
  }
  popup.showModal();
  if (isCodeStep()) popupForm.querySelector('.otp-digit').focus();
}
popup.querySelector('button').onclick = () => popup.close();
popup.addEventListener('click', e => {
  if (e.target === popup) popup.close();
});
for (const link of document.querySelectorAll('[data-enquire]')) {
  link.addEventListener('click', e => {
    e.preventDefault();
    openDemo(link.dataset.enquire);
  });
}
const forms = document.querySelectorAll('form.lead');
for (const link of document.querySelectorAll('a[href="#demo"]')) {
  link.addEventListener('click', event => {
    event.preventDefault();
    const demo = document.getElementById('demo');
    demo.scrollIntoView({block:'nearest'});
    const target = draft?.receipt ? demo.querySelector('.form-status')
      : isCodeStep() ? demo.querySelector('.otp-digit') : demo.elements.fullname;
    target.focus({preventScroll:true});
  });
}

function normalizedPhone(code, value) {
  const [, lengths, usesZero] = dialCodes[code];
  let number = value.trim().replace(/[\s().-]/g, '');
  if (number.startsWith('+')) {
    if (!number.startsWith(code)) return null;
    number = number.slice(code.length);
  }
  if (usesZero && number.startsWith('0')) number = number.slice(1);
  if (code === '+91' && /^91\d{10}$/.test(number)) number = number.slice(2);
  if (code === '+1' && /^1\d{10}$/.test(number)) number = number.slice(1);
  if (code === '+91' && !/^[6-9]\d{9}$/.test(number)) return null;
  if (code === '+1' && !/^[2-9]\d{9}$/.test(number)) return null;
  if (!/^\d+$/.test(number) || !lengths.includes(number.length) || code.length + number.length > 16) return null;
  return code + number;
}
const preferred = ['+91', '+1', '+44', '+971', '+966', '+61', '+49', '+65'];
const remaining = Object.keys(dialCodes).filter(code => !preferred.includes(code))
  .sort((a,b) => dialCodes[a][0].localeCompare(dialCodes[b][0]));
function codeBoxes(form) {
  return Array.from(form.querySelectorAll('.otp-digit'));
}
function setupCodeBoxes(form) {
  const boxes = codeBoxes(form);
  function distribute(index, text) {
    const digits = text.replace(/\D/g, '').slice(0, boxes.length);
    if (digits.length === boxes.length) index = 0;
    for (const digit of digits) {
      if (index === boxes.length) break;
      boxes[index++].value = digit;
    }
    boxes[Math.min(index, boxes.length - 1)].focus();
  }
  boxes.forEach((box, i) => {
    box.addEventListener('focus', () => box.select());
    box.addEventListener('paste', event => {
      event.preventDefault();
      distribute(i, event.clipboardData.getData('text'));
    });
    box.addEventListener('input', () => {
      const digits = box.value.replace(/\D/g, '');
      box.value = '';
      if (digits) distribute(i, digits);
    });
    box.addEventListener('keydown', event => {
      if (event.key === 'Backspace' && !box.value && i > 0) {
        event.preventDefault();
        boxes[i - 1].value = '';
        boxes[i - 1].focus();
      } else if (event.key === 'ArrowLeft' && i > 0) {
        event.preventDefault();
        boxes[i - 1].focus();
      } else if (event.key === 'ArrowRight' && i < boxes.length - 1) {
        event.preventDefault();
        boxes[i + 1].focus();
      }
    });
  });
}
for (const form of forms) {
  setupCodeBoxes(form);
  const fields = form.elements;
  // Keep the native picker while letting long selections wrap on small screens.
  for (const select of [fields.careerGoal, fields.topic]) {
    const picker = document.createElement('span');
    picker.className = 'goal-picker';
    const value = document.createElement('span');
    value.className = 'goal-value';
    value.setAttribute('aria-hidden', 'true');
    value.textContent = select.selectedOptions[0].text;
    select.before(picker);
    picker.append(select, value);
  }
  for (const code of [...preferred.slice(1), ...remaining]) {
    fields.countryCode.add(new Option(dialCodes[code][0] + ' (' + code + ')', code));
  }
  for (const field of form.querySelectorAll('input:not([type=hidden]):not(.otp-digit),select')) {
    function syncField() {
      if (draft?.receipt || field.name === 'phone' || field.name === 'countryCode') {
        draft = null;
        clearCodes();
        showStatus('');
        updateForms();
      }
      for (const target of forms) {
        const input = target.elements[field.name];
        if (input !== field) input.value = field.value;
        input.setCustomValidity('');
        if (input.matches('.goal-picker select')) input.nextElementSibling.textContent = input.selectedOptions[0].text;
        if (field.name === 'countryCode') {
          target.querySelector('.dial-display').textContent = field.value;
          target.elements.phone.setCustomValidity('');
        }
      }
    }
    field.addEventListener('input', syncField);
    field.addEventListener('change', syncField);
  }
  form.addEventListener('submit', event => {
    event.preventDefault();
    submitDemo(form);
  });
  form.querySelector('.resend').addEventListener('click', () => submitDemo(form, true));
  form.querySelector('.edit-details').addEventListener('click', () => {
    if (busy || !isCodeStep()) return;
    draft.editing = true;
    for (const target of forms) for (const box of codeBoxes(target)) box.value = '';
    showStatus('');
    updateForms();
    form.elements.phone.focus({preventScroll:true});
    form.elements.phone.scrollIntoView({block:'nearest'});
  });
}

// The three forms share one request so moving between sections never sends a second SMS.
let draft = null, busy = false, resendTimer;
function clearCodes() {
  clearInterval(resendTimer);
  for (const form of forms) for (const box of codeBoxes(form)) box.value = '';
}
function showStatus(message, state = '') {
  for (const form of forms) {
    const status = form.querySelector('.form-status');
    status.className = 'form-status ' + state;
    status.textContent = message;
  }
}
function updateResend() {
  const seconds = Math.max(0, Math.ceil(((draft?.resendAt || 0) - Date.now()) / 1000));
  for (const form of forms) {
    const button = form.querySelector('.resend');
    button.disabled = busy || seconds > 0;
    button.textContent = seconds ? 'Resend code in ' + seconds + 's' : 'Resend code';
  }
  if (!seconds) clearInterval(resendTimer);
}
function isCodeStep() {
  return !!draft?.challenge && !draft.editing;
}
function focusStep(form) {
  const target = isCodeStep() ? form.querySelector('.otp-digit') : form.querySelector('.form-status');
  target.focus({preventScroll:true});
  if (form === popupForm) popup.scrollTop = 0;
  form.scrollIntoView({block:'nearest'});
  target.scrollIntoView({block:'nearest'});
}
function updateForms() {
  const sent = isCodeStep();
  const done = !!draft?.receipt;
  for (const form of forms) {
    const details = form.querySelector('.details-step');
    const edit = form.querySelector('.edit-details');
    const submit = form.querySelector('[type=submit]');
    form.dataset.stage = done ? 'done' : sent ? 'code' : draft?.editing ? 'edit' : 'details';
    form.querySelector('h2').textContent = done ? 'Request received' : sent ? 'Verify your number' : 'Join a free live demo';
    details.hidden = sent || done;
    details.disabled = busy || sent || done;
    edit.hidden = !sent;
    edit.disabled = busy;
    form.querySelector('.otp-step').hidden = !sent;
    form.querySelector('.otp-number').textContent = sent ? '+91 ••••••' + draft.request.phone.slice(-4) : '';
    form.querySelector('.otp-channel').textContent = draft?.channel === 'whatsapp' ? 'WhatsApp' : 'SMS';
    form.querySelector('.otp-expiry').textContent = 'Valid for ' + Math.ceil((draft?.expiresIn ?? 300) / 60) + ' minutes';
    for (const box of codeBoxes(form)) box.disabled = busy || !sent;
    submit.hidden = done;
    submit.disabled = busy || done;
    form.querySelector('.action-label').textContent = busy ? 'Please wait…' : sent ? 'Verify and submit'
      : draft?.challenge ? 'Continue to code' : 'Request a free demo';
  }
  updateResend();
}
async function submitDemo(form, resend = false) {
  if (busy || draft?.receipt || (resend && (!draft?.challenge || Date.now() < draft.resendAt))) return;
  const fields = form.elements;
  const code = fields.countryCode.value;
  const phone = normalizedPhone(code, fields.phone.value);
  if (!phone) {
    fields.phone.setCustomValidity(code === '+91' ? 'Enter your 10-digit Indian mobile number or change the country code.' : 'Check the mobile number and selected country code.');
    fields.phone.reportValidity();
    return;
  }
  if (resend) {
    for (const field of [fields.fullname, fields.email, fields.phone]) if (!field.reportValidity()) return;
  } else if (!form.reportValidity()) return;
  // Reuse the code when returning from Edit details with the same phone number.
  if (draft?.challenge && draft.editing && draft.request.phone === phone) {
    draft.editing = false;
    showStatus('');
    updateForms();
    focusStep(form);
    return;
  }
  if (!window.scmTraining) {
    showStatus('Open the live course page to submit your request.', 'error');
    return;
  }
  if (draft?.request.phone !== phone) {
    clearCodes();
    draft = {
      formId: form.id,
      request: {
        phone, registrationId: crypto.randomUUID(), intent: 'demo',
        source: form === popupForm ? 'popup' : 'inline',
        tracking: window.TLITAttribution?.collect() || {}
      }
    };
  }
  const request = {...draft.request, name: fields.fullname.value.trim(), email: fields.email.value.trim(),
    goal: fields.careerGoal.value, question: fields.topic.value};
  const india = phone.startsWith('+91');
  const sendCode = india && (resend || !draft.challenge);
  const payload = india && !sendCode
    ? {...request, challenge: draft.challenge, otp: codeBoxes(form).map(box => box.value).join('')}
    : request;
  busy = true;
  updateForms();
  showStatus(sendCode ? 'Sending your verification code…' : 'Submitting your request…');
  try {
    const response = await fetch(sendCode ? window.scmTraining.otp : window.scmTraining.submit, {
      method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(payload), signal:AbortSignal.timeout(30000)
    });
    const result = await response.json();
    if (!response.ok || result.success !== true) {
      if (isCodeStep() && !sendCode && response.status === 400) {
        for (const box of codeBoxes(form)) box.value = '';
      }
      showStatus(result.message || 'Please check your details and try again.', 'error');
      return;
    }
    if (sendCode) {
      if (!/^[a-f0-9]{48}$/.test(result.challenge)) throw new Error();
      clearCodes();
      draft.challenge = result.challenge;
      draft.channel = result.channel;
      draft.expiresIn = result.expiresIn;
      draft.resendAt = Date.now() + (result.resendAfter ?? 30) * 1000;
      resendTimer = setInterval(updateResend, 1000);
      showStatus(resend ? 'A new code has been sent.' : '');
      return;
    }
    if (result.registrationId !== request.registrationId || !/^LP-[1-9]\d*$/.test(result.receipt)) throw new Error();
    clearCodes();
    draft.receipt = result.receipt;
    draft.challenge = null;
    showStatus('We’ll contact you with the next demo time and joining link. Reference ' + result.receipt + '.', 'success');
    try {
      window.dataLayer = window.dataLayer || [];
      window.dataLayer.push({event:'form_submitted',event_id:'scm-' + result.receipt,
        form_id:draft.formId,form_name:'scm_training_demo',form_location:request.source,
        lead_type:'demo',course:'oracle_fusion_scm',page_path:'/oracle-fusion-scm-training-course-it'});
    } catch {} // Tracking cannot invalidate a saved receipt.
  } catch {
    showStatus('We couldn’t confirm that step. Please try again.', 'error');
  } finally {
    busy = false;
    updateForms();
    focusStep(form);
  }
}

const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

function setupTrainerCounters(metrics) {
  if (reducedMotion.matches) return;
  const format = new Intl.NumberFormat('en-IN');
  const counters = [];
  for (const term of metrics.querySelectorAll('dt')) {
    const label = term.textContent.trim();
    const match = label.match(/^([\d,]+)(\+.*)$/);
    if (!match) continue;
    counters.push({term, label, target: Number(match[1].replaceAll(',', '')), suffix: match[2]});
  }

  const observer = new IntersectionObserver(([entry]) => {
    if (entry.intersectionRatio < 0.4) return;
    observer.disconnect();
    if (reducedMotion.matches) return;

    // Keep the final figures accessible while the visual numbers change.
    for (const counter of counters) {
      counter.term.setAttribute('aria-label', counter.label);
      counter.display = document.createElement('span');
      counter.display.setAttribute('aria-hidden', 'true');
      counter.term.replaceChildren(counter.display);
    }
    const start = performance.now();
    function draw(now) {
      const progress = reducedMotion.matches ? 1 : Math.min(1, Math.max(0, now - start) / 1600);
      const eased = 1 - (1 - progress) ** 2;
      for (const {term, label, target, suffix, display} of counters) {
        if (progress === 1) {
          term.textContent = label;
          term.removeAttribute('aria-label');
        } else {
          display.textContent = format.format(Math.floor(target * eased)) + suffix;
        }
      }
      if (progress < 1) requestAnimationFrame(draw);
    }
    draw(start);
  }, {threshold: 0.4});
  observer.observe(metrics);
}
const trainerMetrics = document.querySelector('#trainer .metrics');
if (trainerMetrics) setupTrainerCounters(trainerMetrics);

// All ranges remain readable without JavaScript. Animate once when the chart comes into view.
function setupCareerChart(chart) {
  const roles = chart.querySelectorAll('.pay-role');
  const detail = chart.querySelector('.pay-detail');
  const rupees = new Intl.NumberFormat('en-IN', {style:'currency', currency:'INR', maximumFractionDigits:0});
  for (const role of roles) {
    role.addEventListener('click', () => {
      for (const option of roles) option.setAttribute('aria-pressed', String(option === role));
      const amount = rupees.format(Number(role.style.getPropertyValue('--pay')) * 100000);
      const plus = role.querySelector('.pay-label').textContent.endsWith('+') ? '+' : '';
      detail.querySelector('strong').textContent = role.querySelector('.pay-title').textContent;
      detail.querySelector('span').textContent = amount + plus + ' per year';
      detail.querySelector('p').textContent = role.dataset.work;
    });
  }
  reducedMotion.addEventListener('change', () => {
    if (reducedMotion.matches) chart.classList.remove('growing');
  });
  const observer = new IntersectionObserver(([entry]) => {
    if (!entry.isIntersecting) return;
    observer.disconnect();
    if (!reducedMotion.matches) chart.classList.add('growing');
  }, {threshold:0.2});
  observer.observe(chart.querySelector('.pay-plot'));
}
const careerChart = document.querySelector('#salaries');
if (careerChart) setupCareerChart(careerChart);

// Visual feedback only. Keep the native pointer and ignore touch and pen input.
const ring = document.createElement('span');
ring.className = 'cursor-ring';
ring.setAttribute('aria-hidden', 'true');
const hideRing = () => ring.remove();
document.addEventListener('pointermove', event => {
  if (event.pointerType !== 'mouse' || reducedMotion.matches) return hideRing();
  const layer = event.target.closest('dialog[open]') || document.body;
  if (ring.parentElement !== layer) layer.append(ring);
  ring.classList.toggle('over-control', !!event.target.closest('a,button,summary,input,select'));
  ring.style.transform = 'translate3d(' + event.clientX + 'px,' + event.clientY + 'px,0)';
}, {passive:true});
document.addEventListener('pointerleave', hideRing);
document.addEventListener('keydown', hideRing);
document.addEventListener('close', hideRing, true);
window.addEventListener('blur', hideRing);
reducedMotion.addEventListener('change', hideRing);
// A second identical set makes each track wrap without a visible jump.
function syncTrustLoops() {
  for (const loop of document.querySelectorAll('.trust-loop')) {
    const track = loop.querySelector('.trust-track');
    track.querySelector('ul[aria-hidden]')?.remove();
    if (!reducedMotion.matches) {
      const repeat = track.firstElementChild.cloneNode(true);
      repeat.setAttribute('aria-hidden','true');
      track.append(repeat);
      loop.scrollLeft = 0;
    }
    loop.classList.toggle('running', !reducedMotion.matches);
  }
}
reducedMotion.addEventListener('change', syncTrustLoops);
syncTrustLoops();
// Keep one accessible set of five reviews per row. The copies fill the loop at either end.
const pagedReviews = matchMedia('(max-width: 1024px)');
const reviewRows = [...document.querySelectorAll('.reviews')].map(row => {
  const original = row.firstElementChild;
  row.classList.add('ready');
  for (const position of ['beforebegin','afterend']) {
    const copy = original.cloneNode(true);
    copy.setAttribute('aria-hidden','true');
    copy.querySelectorAll('a,button').forEach(control => control.tabIndex = -1);
    original.insertAdjacentElement(position, copy);
  }
  const state = {row, direction:row.dataset.direction === 'right' ? -1 : 1, width:0, offset:0, hold:false};
  const count = original.childElementCount;
  const pages = document.createElement('div');
  pages.className = 'review-pages';
  pages.setAttribute('role','group');
  pages.setAttribute('aria-label', row.getAttribute('aria-label') + ' navigation');
  row.after(pages);
  const step = () => state.width / count;
  const position = () => Math.round(row.scrollLeft / step());
  function goTo(index) {
    row.scrollTo({left:index * step(), behavior:reducedMotion.matches ? 'instant' : 'smooth'});
  }
  for (const [i, card] of Array.from(original.children).entries()) {
    const dot = document.createElement('button');
    dot.type = 'button';
    dot.setAttribute('aria-label','Show review by ' + card.querySelector('h3').textContent);
    dot.onclick = () => {
      state.resumeAt = performance.now() + 12000;
      goTo(count + i);
    };
    pages.append(dot);
  }
  function showPage() {
    if (!pagedReviews.matches || !state.width) return;
    const index = position() % count;
    Array.from(pages.children).forEach((dot, i) => dot.setAttribute('aria-current',String(i === index)));
  }
  // Return to the original set after a swipe across either end of the loop.
  let settle;
  row.addEventListener('scroll', () => {
    if (!pagedReviews.matches) return;
    clearTimeout(settle);
    settle = setTimeout(() => {
      if (!pagedReviews.matches || state.touching || !state.width) return;
      const index = position();
      if (index < count || index >= count * 2) row.scrollLeft = (count + index % count) * step();
      showPage();
    }, 120);
  }, {passive:true});
  state.advance = time => {
    if (state.touching || state.hold || state.reading || time < state.resumeAt ||
        row.matches(':focus-within') || pages.querySelector(':focus-visible')) return;
    goTo(position() + state.direction);
  };
  function updateExcerpts() {
    // Only collapse reviews that actually have more than four lines to read.
    Array.from(original.children).forEach((card, index) => {
      if (card.classList.contains('expanded')) return;
      const quote = card.querySelector('p');
      const clipped = quote.scrollHeight > quote.clientHeight + 1;
      for (const set of row.children) set.children[index].classList.toggle('clipped', clipped);
    });
  }
  function resize() {
    updateExcerpts();
    const fraction = state.width ? row.scrollLeft / state.width : 1;
    state.width = original.getBoundingClientRect().width;
    row.scrollLeft = pagedReviews.matches ? Math.round(fraction * count) * step() : state.width * fraction;
    showPage();
    state.offset = 0;
  }
  new ResizeObserver(resize).observe(original);
  document.fonts.ready.then(updateExcerpts);
  resize();
  row.addEventListener('pointerenter', e => state.hold = e.pointerType === 'mouse');
  row.addEventListener('pointerleave', () => state.hold = false);
  row.addEventListener('touchstart', () => state.touching = true, {passive:true});
  for (const event of ['touchend','touchcancel']) {
    row.addEventListener(event, () => {
      state.touching = false;
      state.resumeAt = performance.now() + (pagedReviews.matches ? 12000 : 3500);
    }, {passive:true});
  }
  row.addEventListener('click', event => {
    const button = event.target.closest('.review-more');
    if (!button) return;
    const card = button.closest('article');
    const open = !card.classList.contains('expanded');
    const index = [...card.parentElement.children].indexOf(card);
    // Keep the same review in sync across the ends of the loop.
    for (const set of row.children) {
      const item = set.children[index];
      const control = item.querySelector('.review-more');
      item.classList.toggle('expanded', open);
      control.setAttribute('aria-expanded', String(open));
      control.textContent = open ? 'Read less' : 'Read more';
    }
    state.reading = !!original.querySelector('.expanded');
    if (!open) updateExcerpts();
    if (open) card.scrollIntoView({block:'nearest', inline:'nearest'});
  });
  row.addEventListener('focusin', e => {
    if (e.target.matches(':focus-visible')) e.target.closest('article').scrollIntoView({block:'nearest',inline:'nearest'});
  });
  return state;
});
let inView = false, lastFrame = 0, animation, slideTimer;
function moveReviews(time) {
  const distance = Math.min(64, time - (lastFrame || time)) * .027;
  lastFrame = time;
  for (const state of reviewRows) {
    const {row,width,direction,hold} = state;
    if (!width || hold || state.touching || state.reading || time < state.resumeAt || row.querySelector(':focus-visible')) continue;
    let x = row.scrollLeft + state.offset + distance * direction;
    if (x < width * .5) x += width;
    if (x >= width * 1.5) x -= width;
    row.scrollLeft = x;
    state.offset = x - row.scrollLeft;
  }
  animation = requestAnimationFrame(moveReviews);
}
function setReviewMotion() {
  cancelAnimationFrame(animation);
  clearInterval(slideTimer);
  lastFrame = 0;
  if (!inView || reducedMotion.matches || document.hidden) return;
  if (pagedReviews.matches) {
    slideTimer = setInterval(() => {
      for (const state of reviewRows) state.advance(performance.now());
    }, 7500);
  } else {
    animation = requestAnimationFrame(moveReviews);
  }
}
pagedReviews.addEventListener('change', setReviewMotion);
reducedMotion.addEventListener('change', setReviewMotion);
document.addEventListener('visibilitychange', setReviewMotion);
new IntersectionObserver(([entry]) => {
  inView = entry.isIntersecting;
  setReviewMotion();
}).observe(document.querySelector('#review-rows'));
