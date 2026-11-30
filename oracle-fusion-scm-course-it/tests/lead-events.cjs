const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Exercise the conversion bootstrap without loading the page UI or a tracking provider.
const app = fs.readFileSync(path.resolve(__dirname, '../app.js'), 'utf8');
const bootstrap = app.slice(0, app.indexOf('const demoDate ='));
function boot(saved = new Map(), blocked = false, dataLayer = []) {
  const context = vm.createContext({
    window: { dataLayer, addEventListener() {} },
    document: { title: 'SCM course', hidden: false, addEventListener() {} },
    sessionStorage: {
      getItem(key) { if (blocked) throw Error('Storage blocked'); return saved.get(key) || null; },
      setItem(key, value) { if (blocked) throw Error('Storage blocked'); saved.set(key, value); }
    }
  });
  vm.runInContext(bootstrap, context);
  return context;
}
const store = new Map(), a = boot(store);
const result = { receipt: 'LP-41', intent: 'demo', name: 'Must not be sent', phone: '+919999999999', email: 'private@example.invalid', otp: '1234', challenge: 'secret' };
a.trackConfirmedLead({ id: 'hero-demo-form' }, result, 'inline', 'demo');
assert.deepEqual(JSON.parse(JSON.stringify(a.window.dataLayer)), [{ event: 'form_submitted', event_id: 'scm-LP-41', form_id: 'hero-demo-form', form_name: 'scm_course_demo', form_location: 'inline', lead_type: 'demo', course: 'oracle_fusion_scm', page_path: '/oracle-fusion-scm-course-it' }]);
a.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo');
assert.equal(a.window.dataLayer.length, 1, 'Duplicate receipt across forms is suppressed');
const reloaded = boot(store);
reloaded.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo');
assert.equal(reloaded.window.dataLayer.length, 0, 'Session receipt survives reload');
reloaded.trackConfirmedLead({ id: 'demo-form' }, { receipt: 'LP-42', intent: 'brochure' }, 'popup', 'ai-brochure');
assert.equal(reloaded.window.dataLayer.length, 1, 'A distinct saved lead still counts');
assert.equal(reloaded.window.dataLayer[0].form_name, 'scm_course_ai-brochure');
const blocked = boot(new Map(), true);
assert.doesNotThrow(() => blocked.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo'));
blocked.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo');
assert.equal(blocked.window.dataLayer.length, 1, 'Blocked storage preserves in-memory deduplication');
const corrupt = boot(new Map([['tlit-scm-tracked-leads-v1', '{broken']]));
assert.doesNotThrow(() => corrupt.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo'));
const unavailable = boot(new Map(), false, { push() { throw Error('Tracking blocked'); } });
assert.doesNotThrow(() => unavailable.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo'));
unavailable.window.dataLayer = [];
unavailable.trackConfirmedLead({ id: 'demo-form' }, result, 'popup', 'demo');
assert.equal(unavailable.window.dataLayer.length, 1, 'An unqueued event is not marked sent');
console.log('PASS: Confirmed-lead event schema, no contact/OTP data, duplicate receipts across forms/reloads, blocked/corrupt storage and unavailable tracking. No external requests.');
