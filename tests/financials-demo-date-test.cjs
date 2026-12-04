// Exercise the public WordPress routes against the offline settings and HTTP stubs.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const course = '/oracle-fusion-financials-course-online';
const event = '/oracle-fusion-financials-live-demo';
function render(route, setting) {
  const args = ['run_test.php', '--route', route, 'GET'];
  if (setting !== undefined) args.push(setting);
  return execFileSync(process.env.PHP_BINARY || 'php', args, {cwd:root, encoding:'utf8'});
}
function visibleText(html) {
  return html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
}

const template = readFileSync(path.join(root, 'oracle-financials-landing/index.html'), 'utf8');
const timestamp = template.match(/data-start="([^"]+)"/)[1];
const date = visibleText(template.match(/<time\b[^>]*>(.*?)<\/time>/s)[1]).split(' · ')[0];
const shown = render(course, '1');
assert.equal(visibleText(shown).split(date).length - 1, 4, 'Date should appear in the header, hero, registration card and next-demo section.');
assert.ok(shown.includes('data-start="' + timestamp + '"') && shown.includes('role="timer"'));

for (const hidden of [render(course), render(course, '0')]) {
  assert.ok(!visibleText(hidden).includes(date) && !hidden.includes(timestamp));
  assert.doesNotMatch(hidden, /header-with-countdown|id="batch-countdown"|class="registration-date"|class="demo-schedule"/);
  assert.match(hidden, /href="#reserve"/);
  const leadForm = /<form id="lead-form"[^>]*>[\s\S]*?<\/form>/;
  assert.ok(shown.match(leadForm), 'The registration form must be present.');
  assert.equal(hidden.match(leadForm)?.[0], shown.match(leadForm)[0]);
}

const separateEvent = render(event, '0');
assert.match(separateEvent, /"startDate"\s*:\s*"[^"]+"/);
assert.equal(separateEvent, render(event, '1'), 'The independent Financials event page keeps its own schedule.');
console.log('PASS: Financials course demo date visibility, registration form and independent event schedule.');
