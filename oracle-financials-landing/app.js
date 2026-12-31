// Uses the existing same-origin Bridge API. No CRM or Teams secrets enter the browser.
const form=document.querySelector('#lead-form'), status=document.querySelector('#form-status'), submit=form.querySelector('[type=submit]');
const endpoint='/wp-json/tlit-leads/v1/';
const otpRequired=window.FINANCIALS_FORM_CONFIG?.otpRequired!==false;
const uuid=()=>crypto.randomUUID();
let requestId=uuid(),challenge='',draftToken='',draftQueue=Promise.resolve(),complete=false,busy=false,cooldownUntil=0,currentStep=0;
const keys='utm_source utm_medium utm_campaign utm_adgroup utm_term utm_content utm_id gclid fbclid gbraid wbraid fb_ad fb_campaign fb_adset_name fb_adset_id fb_lead_id adset_id ad_id'.split(' ');
const cleanUrl=value=>{try{const u=new URL(value);return u.origin+u.pathname}catch{return ''}};
const query=new URLSearchParams(location.search);
let tracking={};
try{tracking=JSON.parse(sessionStorage.getItem('financials-attribution')||'{}')}catch{}
// A new campaign starts a new attribution snapshot; subsequent page visits keep it.
if(keys.some(k=>query.has(k))) tracking={};
keys.forEach(k=>{if(query.get(k))tracking[k]=query.get(k).slice(0,500)});
tracking.landing_page=tracking.landing_page||cleanUrl(location.href);
tracking.referrer=tracking.referrer||cleanUrl(document.referrer)||'direct';
const cookie=name=>document.cookie.split('; ').find(v=>v.startsWith(name+'='))?.split('=').slice(1).join('=')||'';
tracking.fbp=cookie('_fbp');tracking.fbc=cookie('_fbc');
tracking.ga_client_id=cookie('_ga').split('.').slice(-2).join('.');
tracking.session_id=tracking.session_id||uuid();
try{sessionStorage.setItem('financials-attribution',JSON.stringify(tracking))}catch{}
function values(){return Object.fromEntries(new FormData(form))}
// How the page was used: timings and button names only, never answers or contact details.
const journey={start:Date.now(),seconds:0,scroll:0,sections:{},steps:[],events:[]};
const clock=()=>Math.round((Date.now()-journey.start)/1000);
function note(code){if(journey.events.length<60)journey.events.push([clock(),code])}
function journeySnapshot(){return {device:innerWidth<=600?'Mobile':innerWidth<=1024?'Tablet':'Desktop',seconds:journey.seconds,scroll:journey.scroll,sections:journey.sections,steps:Array.from(journey.steps,n=>n||0),events:journey.events}}
function payload(){
 tracking.fbp=cookie('_fbp')||tracking.fbp;tracking.fbc=cookie('_fbc')||tracking.fbc;tracking.ga_client_id=cookie('_ga').split('.').slice(-2).join('.')||tracking.ga_client_id;
 const v=values();
 return {request_id:requestId,intent:'general',page_variant:'oracle_financials',submission_url:cleanUrl(location.href),tracking:window.TLITAttribution?.collect()||tracking,name:v.name,phone:v.phone,email:v.email,goal:v.q_goal,status:v.q_status,timeline:'',question:'',
  details:{student_status:v.q_status,fin_english:v.q_english,fin_investment:v.q_payment,fin_attendance:v.q_attend,fin_state:v.fin_state},
  marketingConsent:false,consent_text:'I agree to be contacted by Tech Leads IT about this demo and course.',contact_consent:v.consent==='on',journey:journeySnapshot()};
}
function message(text,error=false){status.textContent=text;status.classList.toggle('error',error)}
async function api(route,data){const response=await fetch(endpoint+route,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify(data),signal:AbortSignal.timeout(route==='otp'?30000:20000)});let result;try{result=await response.json()}catch{throw Error('Registration is temporarily unavailable. Please call +91 8125 32 32 32.')}if(!response.ok||result.success!==true)throw Error(result.message||'Your request could not be saved. Please try again.');return result}

const questionSteps=[...form.querySelectorAll('fieldset.qg')];
let otpChannel = 'SMS';
let otpMinutes = 5;
const CONTACT=questionSteps.length, OTP=CONTACT+1;
const totalSteps=CONTACT+1+(otpRequired?1:0);
const contactStep=document.querySelector('#contact-step'),otpPanel=document.querySelector('#otp-panel'),backButton=document.querySelector('#form-back');
const stepLabel=document.querySelector('#step-label'),stepBar=document.querySelector('#step-bar'),stepNote=document.querySelector('#step-note');
const formSteps=document.querySelector('#form-steps'),formEnd=document.querySelector('#form-end');
const blockedText={
 q_english:'As our training is conducted in English, the ability to understand and speak English is required. We regret that we are unable to register you for this demo.',
 q_payment:'While the demo is complimentary, the complete course is a paid programme. We regret that we are unable to register you for this demo.'
};

function draft(state='incomplete',field='contact',error=''){
 if(complete)return Promise.resolve();
 const p=payload();if(!p.name?.trim()||!p.email||!form.elements.email.checkValidity())return Promise.resolve();
 const v={name:p.name,phone:p.phone,email:p.email,goal:p.goal,...p.details,contact_consent:p.contact_consent,marketing_consent:false,collection_notice:"Name and valid email start live form progress saving; notice v3, 2026-11-10"};const progress=currentStep+1;
 const issuedChallenge = state === 'otp_pending' ? challenge : '';
 draftQueue=draftQueue.catch(()=>{}).then(async()=>{if(complete)return;const r=await api('draft',{...p,draft_token:draftToken,values:v,lifecycle_status:state,current_step:progress,total_steps:totalSteps,last_field:field,otp_error:error,otp_challenge:issuedChallenge});draftToken=r.draft_token;}).catch(()=>{});
 return draftQueue;
}
const draftFields=['name','phone','email','fin_state','consent'];
let draftInputTimer;
form.addEventListener('input',event=>{if(!draftFields.includes(event.target.name))return;clearTimeout(draftInputTimer);draftInputTimer=setTimeout(()=>draft('incomplete',event.target.name),800)});
form.addEventListener('change',event=>{if(event.target.type==='radio'){message('');return}if(!draftFields.includes(event.target.name))return;clearTimeout(draftInputTimer);draft('incomplete',event.target.name)});

// GTM events. No names, contact details or answers go into the dataLayer.
function track(event,extra={}){
 try{
  window.dataLayer=window.dataLayer||[];
  window.dataLayer.push({event,form_id:'financials_demo',form_name:'financials_demo',form_location:form.closest('dialog')?'popup':'inline',lead_type:'demo',course:'oracle_fusion_financials',page_path:'/oracle-fusion-financials-course-online/',...extra});
 }catch{/* Analytics must never interrupt registration. */}
}
// form_start fires once per page view, on the first answer or typed character.
let started=false;
function markStarted(event){if(started||event.target.type==='hidden')return;started=true;note('start');track('form_start')}
form.addEventListener('input',markStarted);form.addEventListener('change',markStarted);
function showStep(step,focus=true){
 if(step>currentStep)note(step===OTP?'otp':`step:${step+1}`);
 currentStep=step;
 questionSteps.forEach((set,i)=>set.hidden=i!==step);
 contactStep.hidden=step!==CONTACT;otpPanel.hidden=step!==OTP;
 form.elements.otp.required=step===OTP;paintOtp();backButton.hidden=step===0;
 const short=step<CONTACT?questionSteps[step].dataset.step:step===CONTACT?'Contact details':'Verify mobile';
 stepLabel.textContent=`Step ${step+1} of ${totalSteps} · ${short}`;
 stepBar.style.width=`${(step+1)/totalSteps*100}%`;
 submit.textContent=step<CONTACT?'Continue':step===CONTACT?'Book My Free Demo':'Verify & Book My Free Demo';
 stepNote.textContent=step<CONTACT?'Free to attend · No payment needed':step===CONTACT?(otpRequired?'Next, we send a code to verify your mobile number.':'By booking, you agree to be contacted on WhatsApp and email.'):'Enter the code to confirm your request.';
 if(step===OTP)document.querySelector('.otp-destination').textContent='Enter the 4-digit code sent via '+otpChannel+' to +91 '+form.elements.phone.value;
 if(focus){const target=step<CONTACT?questionSteps[step].querySelector('input:checked,input'):step===CONTACT?form.elements.name:form.elements.otp;target.focus({preventScroll:true})}
}
function showEnd(title,text,canChange){
 formSteps.hidden=true;formEnd.hidden=false;
 formEnd.querySelector('.end-title').textContent=title;formEnd.querySelector('.end-text').textContent=text;
 formEnd.classList.toggle('blocked',canChange);
 document.querySelector('#form-edit').hidden=!canChange;
 stepLabel.textContent=canChange?'Demo booking':'All done';formEnd.focus({preventScroll:true});
}
// A disqualified visitor starts again from the first question with the answers cleared.
document.querySelector('#form-edit').addEventListener('click',()=>{questionSteps.forEach(set=>set.querySelectorAll('input:checked').forEach(input=>input.checked=false));note('back');formEnd.hidden=true;formSteps.hidden=false;message('');showStep(0)});

function validStep(){
 if(currentStep<CONTACT){
  const picked=questionSteps[currentStep].querySelector('input:checked');
  if(!picked){message('Choose one option to continue.',true);return false}
  if(picked.hasAttribute('data-block')){note('blocked');message('');showEnd('Thank you for your interest',blockedText[picked.name],true);return false}
  return true;
 }
 return [...(currentStep===CONTACT?contactStep:otpPanel).querySelectorAll('input,select')].every(field=>field.reportValidity());
}
showStep(0,false);
backButton.addEventListener('click',()=>{if(busy||complete)return;note('back');challenge='';form.elements.otp.value='';paintOtp();showStep(currentStep-1);message('');draft('incomplete','back')});
form.elements.phone.addEventListener('input',()=>{
 let digits=form.elements.phone.value.replace(/\D/g,'');
 if(digits.length>10&&digits.startsWith('91'))digits=digits.slice(2);
 form.elements.phone.value=digits.slice(0,10);
 challenge='';form.elements.otp.value='';paintOtp();
});
form.elements.phone.removeAttribute('maxlength');
async function sendCode(){const p=payload();await draft();const r=await api('otp',{name:p.name,phone:p.phone,intent:'general',otp_page:location.pathname});challenge=r.challenge;otpChannel=r.channel==='whatsapp'?'WhatsApp':'SMS';otpMinutes=Math.ceil((Number(r.expires_in)||300)/60);cooldownUntil=Date.now()+30000;showStep(OTP);message('Your code is valid for '+otpMinutes+' minutes.');await draft('otp_pending','otp')}
function finish(receipt){
 const attendance=values().q_attend||'';
 complete=true;message('');
 const later=attendance==='I would prefer another demo date';
 const text=later?'You asked for another demo date. We will share the next date on WhatsApp.':attendance==='Yes, please send me a reminder'?'We will send the demo details and a reminder to your WhatsApp.':'We will send the demo details to your WhatsApp.';
 showEnd(later?'Request received':'You’re Registered! 🎉',text,false);
 track('form_submitted',{event_id:'financials-'+receipt});
}
// Four boxes mirror one real input, so SMS autofill, paste and backspace keep working.
function paintOtp(){const code=form.elements.otp.value;document.querySelectorAll('.otp-boxes span').forEach((box,i)=>{box.textContent=code[i]||'';box.classList.toggle('next',i===Math.min(code.length,3))})}
form.elements.otp.addEventListener('input',event=>{event.target.value=event.target.value.replace(/\D/g,'').slice(0,4);paintOtp()});
form.elements.otp.addEventListener('focus',paintOtp);
paintOtp();
form.addEventListener('submit',async event=>{
 event.preventDefault();if(busy||complete||!formEnd.hidden||!validStep())return;
 if(currentStep<CONTACT){showStep(currentStep+1);message('');return}
 busy=true;submit.disabled=true;backButton.disabled=true;
 const sending=currentStep===OTP||!otpRequired;
 message(sending?(otpRequired?'Verifying and saving your request…':'Saving your request…'):'Sending your verification code…');
 try{
  if(!sending){await sendCode()}
  else{await draftQueue;note('submit');const data=payload();const result=await api('submit',{...data,challenge,otp:form.elements.otp.value});finish(result.receipt)}
 }catch(error){message(error.message||'Unable to connect. Please try again.',true);if(challenge)await draft('otp_failed','otp',error.message)}
 finally{busy=false;if(!complete){submit.disabled=false;backButton.disabled=false}}
});

document.querySelector('#resend').addEventListener('click',async()=>{if(busy)return;if(Date.now()<cooldownUntil){message('Please wait 30 seconds before requesting another code.',true);return}busy=true;submit.disabled=true;try{await sendCode()}catch(error){message(error.message,true)}finally{busy=false;submit.disabled=false}});

// The page has one form. Buttons move it into the popup, so answers carry over.
const dialog=document.querySelector('#lead-dialog'),slot=document.querySelector('#reserve'),dialogSlot=document.querySelector('#dialog-slot');
const formTitle=document.querySelector('#form-title'),popOffer=document.querySelector('#pop-offer'),home=document.createComment('lead form');
let opener=null;
if(dialog?.showModal){
 document.querySelectorAll('a[data-open]').forEach(link=>link.addEventListener('click',event=>{
  event.preventDefault();if(dialog.open)return;opener=link;
  const call=link.dataset.open==='call';
  formTitle.textContent=call?'Get a Priority Call Back':'Register for Free Demo';
  popOffer.textContent=call?'a priority call back':'FREE live demo';
  // Hold the page height so it does not jump while the form is in the popup.
  slot.before(home);const spacer=document.createElement('div');spacer.id='form-spacer';spacer.style.cssText=`flex:1 1 360px;max-width:450px;height:${slot.offsetHeight}px`;home.after(spacer);
  dialogSlot.append(slot);dialog.showModal();document.body.classList.add('dialog-open');dialog.scrollTop=0;
 }));
 dialog.querySelector('.pop-x').addEventListener('click',()=>dialog.close());
 dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close()});
 dialog.addEventListener('close',()=>{document.querySelector('#form-spacer')?.remove();home.replaceWith(slot);formTitle.textContent='Register for Free Demo';document.body.classList.remove('dialog-open');opener?.focus({preventScroll:true})});
}

// Count visible seconds per section and per form step for the lead's page in Bridge.
const sections=[...document.querySelectorAll('[data-section]')];
setInterval(()=>{
 if(complete||document.visibilityState!=='visible')return;
 journey.seconds++;
 const here=dialog?.open?'popup':sections.find(el=>{const box=el.getBoundingClientRect();return box.top<=innerHeight/2&&box.bottom>innerHeight/2})?.dataset.section;
 if(here)journey.sections[here]=(journey.sections[here]||0)+1;
 if(started||dialog?.open)journey.steps[currentStep]=(journey.steps[currentStep]||0)+1;
},1000);
const scrolled=()=>{journey.scroll=Math.max(journey.scroll,Math.min(100,Math.round((scrollY+innerHeight)/document.documentElement.scrollHeight*100)))};
addEventListener('scroll',scrolled,{passive:true});scrolled();
document.querySelectorAll('a[data-open]').forEach(link=>link.addEventListener('click',()=>note(`cta:${link.dataset.open}:${link.closest('.m-bar')?'bar':link.closest('[data-section]')?.dataset.section||'header'}`)));
dialog?.addEventListener('close',()=>note('popup_close'));
document.querySelectorAll('[data-section="faq"] details').forEach((item,i)=>item.addEventListener('toggle',()=>{if(item.open)note(`faq:${i+1}`)}));

// One button at a time catches the light, picked at random.
if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches){
 let last=null;
 setInterval(()=>{
  const scope=dialog?.open?dialog:document;
  const pool=[...scope.querySelectorAll('.shine')].filter(el=>el!==last&&el.getClientRects().length);
  last?.classList.remove('lit');
  last=pool[Math.floor(Math.random()*pool.length)]||null;
  last?.classList.add('lit');
 },1600);
}
