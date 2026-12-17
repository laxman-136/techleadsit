(() => {
  const form = document.querySelector('#course-test-checkout');
  const pay = form.querySelector('button');
  const status = form.querySelector('.checkout-status');
  let context = new URLSearchParams(location.hash.slice(1)).get('test_checkout');
  if (context) history.replaceState(null, '', location.pathname + location.search);
  pay.disabled = false;
  const script = document.createElement('script');
  script.src = 'https://checkout.razorpay.com/v1/checkout.js';
  const scriptReady = new Promise(resolve => {
    script.addEventListener('load', () => resolve(typeof window.Razorpay === 'function'), {once:true});
    script.addEventListener('error', () => resolve(false), {once:true});
  });
  document.head.append(script);

  async function call(endpoint, body) {
    const response = await fetch(endpoint, {
      method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json'},
      body:JSON.stringify(body),
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'The test payment step could not be completed.');
    return data;
  }

  let pendingVerification, buyer, registrationId;
  form.addEventListener('input', () => {
    if (!buyer) registrationId = null;
  });

  async function saveBuyer() {
    const fields = new FormData(form);
    const name = (fields.get('first_name').trim() + ' ' + fields.get('last_name').trim()).trim();
    const phone = fields.get('phone').replace(/[ ()-]/g, '');
    const normalized = /^\d{10}$/.test(phone) ? '+91' + phone
      : /^91\d{10}$/.test(phone) ? '+' + phone : phone;
    const contact = {
      name, email:fields.get('email').trim(), contact:normalized,
      months:Number(fields.get('instance_months')),
    };
    if (!context) {
      registrationId ??= crypto.randomUUID();
      const saved = await call(form.dataset.lead, {
        registrationId, intent:'sale', source:'inline', course:form.dataset.course,
        name:contact.name, email:contact.email, phone:contact.contact,
        consent:fields.get('consent') === 'on', website:fields.get('website') || '',
        billing:{address:fields.get('address'), city:fields.get('city'), state:fields.get('state'),
          postal_code:fields.get('postal_code'), country:fields.get('country'), months:contact.months},
        tracking:window.TLITAttribution?.collect() || {},
      });
      if (saved.success !== true || saved.registrationId !== registrationId ||
          !/^LP-[1-9]\d*$/.test(saved.receipt) || typeof saved.checkout?.test_context !== 'string') {
        throw new Error('Your checkout could not be confirmed. Please try again.');
      }
      context = saved.checkout.test_context;
    }
    return contact;
  }
  form.addEventListener('submit', async event => {
    event.preventDefault();
    pay.disabled = true;
    const details = [...form.querySelectorAll('fieldset, input[name="consent"]')];
    try {
      if (!pendingVerification) {
        status.textContent = 'Opening Razorpay test checkout…';
        if (!await scriptReady) throw new Error('Razorpay test checkout could not load.');
        buyer ??= await saveBuyer();
        details.forEach(field => field.disabled = true);
        const order = await call(form.dataset.order, {
          context, months:buyer.months, billing_country:'IN',
        });
        pendingVerification = await new Promise((resolve, reject) => {
          const checkout = new window.Razorpay({
            key:order.key_id, order_id:order.order_id, amount:order.amount, currency:order.currency,
            name:'Tech Leads IT', description:'Course access · test payment',
            prefill:{name:buyer.name, email:buyer.email, contact:buyer.contact},
            handler:resolve,
            modal:{ondismiss:() => reject(new Error('Checkout closed. You can reopen this test order.'))},
          });
          checkout.open();
        });
      }
      status.textContent = 'Checking the test payment…';
      const verified = await call(form.dataset.verify, {context, ...pendingVerification});
      if (verified.success !== true) throw new Error('The test payment has not been confirmed.');
      status.textContent = 'Test payment verified.';
      pay.textContent = 'Test payment verified';
    } catch (error) {
      status.textContent = error.message || 'Please try again.';
      pay.textContent = pendingVerification ? 'Recheck test payment' : 'Pay with Razorpay (test)';
      pay.disabled = false;
    }
  });
})();
