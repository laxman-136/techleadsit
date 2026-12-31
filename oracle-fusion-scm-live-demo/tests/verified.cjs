// Both forms on the rendered WordPress route, with every browser request intercepted.
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '../..');
const host = 'https://event.example.test';
const slug = '/rm-smc-788988';
const html = execFileSync(process.env.PHP_BINARY || 'php', ['run_test.php', '--route', slug], {
  cwd:root, encoding:'utf8', env:{...process.env, TLIT_TEST_SITE_URL:host, TLIT_TEST_PLUGIN_URL:host+'/plugin/'}
});
assert.ok(html.includes('scm-event-registration') && !html.includes('zoom.us/j/') && !html.includes('n8n.'));
(async () => {
  const browser = await chromium.launch({channel:'chrome', headless:true});
  try {
    for (const source of ['inline','popup']) {
      const page = await browser.newPage({viewport:source === 'inline' ? {width:1280,height:800} : {width:390,height:844}});
      const saves = [], codes = [], unexpected = [];
      const challenge = 'a'.repeat(48);
      await page.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.origin === host && url.pathname === slug) return route.fulfill({contentType:'text/html',body:html});
        if (url.origin === host && url.pathname.startsWith('/plugin/')) {
          const file = path.join(root, url.pathname.slice(8));
          const ext = path.extname(file);
          if (fs.existsSync(file) && ['.js','.css'].includes(ext)) return route.fulfill({
            contentType:ext === '.js'?'application/javascript':'text/css',body:fs.readFileSync(file)
          });
        }
        if (url.origin === host && url.pathname.endsWith('/scm-event-otp')) {
          codes.push(req.postDataJSON());
          const channel = codes.length === 1 ? 'sms' : 'whatsapp';
          return route.fulfill({json:{success:true, challenge, channel, expiresIn:channel === 'sms' ? 300 : 600, resendAfter:1}});
        }
        if (url.origin === host && url.pathname.endsWith('/scm-event-registration')) {
          const data=req.postDataJSON(); saves.push(data);
          if(saves.length===1) return route.fulfill({status:400,json:{message:'Incorrect code.'}});
          if(saves.length===2) return route.fulfill({json:{success:true,receipt:'LP-25',registrationId:'mismatch',joinUrl:'https://zoom.us/j/1'}});
          return route.fulfill({json:{success:true,receipt:'LP-25',registrationId:data.registrationId,joinUrl:'https://zoom.us/j/1'}});
        }
        if(req.method()==='POST') unexpected.push(url.pathname);
        return route.abort();
      });
      await page.goto(host+slug+'?utm_source=facebook&adset_name=December&gclid=sample');
      if(source==='popup') await page.locator('[data-register]:visible').first().click();
      const form=page.locator(source==='popup'?'#demo-form':'#inline-demo-form');
      const submit=form.locator('[type=submit]');
      const country=form.locator('select[name=phoneCountry]');
      const mobile=form.locator('[name=mobile]');
      assert.equal(await country.inputValue(), 'IN');
      assert.equal(await country.locator('option:checked').textContent(), '+91');
      assert.equal(await submit.textContent(), 'I want "MY FREE" Spot..!!');
      await form.locator('[name=name]').fill('Event QA');
      await form.locator('[name=email]').fill('qa@example.invalid');
      await mobile.fill('9876543210');
      await form.locator('[name=careerObjective]').nth(1).check();
      await submit.click();
      const digits = form.locator('[data-digit]');
      await digits.first().waitFor({state:'visible'});
      assert.equal(await digits.count(),4);
      assert.ok(await form.locator('[data-details]').isHidden());
      assert.equal(await submit.textContent(), 'Confirm my seat');
      assert.ok(await form.locator('[data-resend]').isDisabled());
      assert.equal(codes[0].phone, '+919876543210');
      assert.equal(codes[0].otp_page, slug);
      assert.match(await form.locator('[data-caption]').textContent(), /via SMS/);
      assert.equal(await form.locator('[data-otp-expiry]').textContent(), 'Valid for 5 minutes');
      await form.getByRole('button',{name:'Change mobile number'}).click();
      assert.equal(await submit.textContent(), 'I want "MY FREE" Spot..!!');
      await country.selectOption('SG');
      await mobile.fill('812');
      await submit.click();
      assert.equal(codes.length,1);
      assert.ok(await form.locator('[data-details]').isVisible());
      await mobile.fill('81234567');
      assert.equal(await form.locator('[name=email]').inputValue(),'qa@example.invalid');
      await submit.click();
      await digits.first().waitFor();
      assert.equal(codes[1].phone, '+6581234567');
      assert.equal(codes[1].country, 'SG');
      assert.match(await form.locator('[data-caption]').textContent(), /via WhatsApp/);
      assert.equal(await form.locator('[data-otp-expiry]').textContent(), 'Valid for 10 minutes');
      assert.ok((await form.locator('[data-caption]').textContent()).replace(/\s/g,'').includes('+6581234567'));
      await form.locator('[data-resend]').click();
      await form.getByText('A new code is on its way. Use the latest message.').waitFor();
      assert.equal(codes.length,3);
      assert.equal(codes[2].phone, '+6581234567');
      await digits.first().pressSequentially('029');
      assert.ok(await digits.nth(3).evaluate(el=>el===document.activeElement));
      await digits.nth(3).press('Backspace');
      assert.equal(await digits.nth(2).inputValue(),'');
      await submit.click();
      assert.equal(saves.length,0);
      await digits.first().fill('0123'); // Mobile one-time-code autofill.
      assert.deepEqual(await digits.evaluateAll(items=>items.map(el=>el.value)), ['0','1','2','3']);
      await digits.nth(1).evaluate(el=>{
        const clip=new DataTransfer(); clip.setData('text/plain','0456');
        el.dispatchEvent(new ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:clip}));
      });
      assert.deepEqual(await digits.evaluateAll(items=>items.map(el=>el.value)), ['0','4','5','6']);
      assert.equal(saves.length,0);
      const events=()=>page.evaluate(()=>window.dataLayer || []);
      assert.equal((await events()).length,0);
      const hiddenKeys=await page.evaluate(()=>window.TLITAttribution.keys);
      for (const message of ['Incorrect code.', 'Your registration could not be confirmed. Please try again.']) {
        await submit.click();
        await form.getByText(message,{exact:true}).waitFor();
        assert.equal((await events()).length,0);
        assert.equal(await form.locator('a.zoom-link').count(),0);
      }
      await submit.click();
      await form.locator('a.zoom-link').waitFor();
      assert.equal(codes.length,3);
      assert.deepEqual(unexpected,[]);
      assert.equal(saves.length,3);
      assert.equal(new Set(saves.map(body=>body.registrationId)).size,1);
      const saved=saves[2];
      assert.ok(saves.every(body=>body.phone==='+6581234567' && body.country==='SG'));
      assert.deepEqual(Object.keys(saved.tracking).sort(),hiddenKeys.sort());
      assert.equal(saved.tracking.adset_name,'December');
      assert.equal(saved.tracking.gclid,'sample');
      assert.equal(saved.tracking.landing_page,host+slug);
      assert.equal(saved.source,source);
      assert.equal(saved.challenge,challenge);
      assert.equal(saved.otp,'0456');
      const tracked=await events();
      assert.equal(tracked.length,1);
      assert.equal(tracked[0].event,'form_submitted');
      assert.equal(tracked[0].event_id,'scm-LP-25');
      assert.ok(!JSON.stringify(tracked).includes(saved.phone));
      assert.ok(await submit.isDisabled());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      await page.close();
    }
    console.log('PASS: desktop inline and mobile popup, OTP, all attribution, errors and retry, one GTM event after receipt. All requests intercepted.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
