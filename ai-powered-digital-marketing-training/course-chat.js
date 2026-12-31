(async()=>{'use strict';
const scriptURL=document.currentScript.src,thankYou=window.TLITLeadConfig?.thankYouUrl||new URL('thank-you.html',scriptURL).href;
const base=window.COURSE_ENQUIRY_CONFIG?.apiBase||'/wp-json/tlit-dm/v1';let settings={enabled:true,otpRequired:false,ready:false};
async function api(route,data){const url=new URL(base.replace(/\/$/,'')+'/'+route,location.origin);if(url.origin!==location.origin)throw Error('Use the course website to continue.');const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),42000);try{const r=await fetch(url,{method:data?'POST':'GET',credentials:'same-origin',headers:data?{'Content-Type':'application/json'}:{},body:data?JSON.stringify(data):undefined,signal:controller.signal,cache:'no-store'});const j=await r.json();if(!r.ok||j.success===false){const error=Error(j.message||'The service is unavailable. Please try again.');error.whatsappAvailable=j.data?.whatsapp_available===true;throw error;}return j;}finally{clearTimeout(timer);}}
if(window.COURSE_ENQUIRY_CONFIG?.mode!=='preview'){try{settings=await api('chat-settings');}catch{settings.enabled=true;}}
if(!settings.enabled)return;
const {countries:phoneCountries,normalizePhone}=await import(new URL('course-phone.js?v=7e441cf87bfe',scriptURL).href);
const avatarURL=new URL('assets/lakshmi-avatar.webp',scriptURL).href;
const avatar=`<span class="chat-avatar" aria-hidden="true"><img src="${avatarURL}" alt="" width="256" height="256" decoding="async"></span>`;
const widget=document.createElement('aside');widget.className='course-chat';widget.innerHTML=`<button class="chat-launch" aria-expanded="false" aria-controls="course-chat-panel">${avatar} Ask Lakshmi</button><section id="course-chat-panel" class="chat-panel" role="dialog" aria-labelledby="chat-title" hidden><header>${avatar}<div><strong id="chat-title">Lakshmi</strong><small>Tech Leads IT · AI guide</small></div><button class="chat-close" aria-label="Close course chat">×</button></header><form class="chat-welcome"><p class="chat-welcome-title">Hi, I’m Lakshmi.</p><p>Let’s find the right next step for you.</p><div class="chat-name-step"><label for="chat-name">What should I call you?</label><input id="chat-name" autocomplete="name" minlength="2" maxlength="80" placeholder="Your name" required></div><div class="chat-language-step" hidden><label for="chat-language">Which language feels most comfortable?</label><select id="chat-language" required><option value="English">English</option><option value="Telugu">తెలుగు · Telugu</option><option value="Hindi">हिन्दी · Hindi</option><option value="Other">Other language</option></select><label for="chat-other-language" class="chat-other-label" hidden>Your preferred language</label><input id="chat-other-language" maxlength="40" placeholder="Type your language" hidden></div><p class="chat-welcome-error" role="alert"></p><button type="submit">Continue →</button></form><div class="chat-messages" role="log" aria-live="polite" aria-relevant="additions"></div><div class="chat-quick"><button type="button">What will I learn?</button><button type="button">Class timings</button></div><button class="chat-brochure" type="button">Download brochure ↓</button><form class="chat-lead" hidden><p class="chat-step"></p><progress class="chat-progress" value="1" max="3" aria-label="Brochure request progress"></progress><label class="chat-lead-label"></label><p class="chat-field-help" id="chat-field-help"></p><div class="chat-lead-field"></div><label class="chat-consent"><input type="checkbox" required> I agree to contact about this course enquiry. <a href="https://lp.techleadsit.com/privacy-policy/" target="_blank" rel="noopener">Privacy Policy</a></label><p class="chat-error" role="alert"></p><div class="chat-lead-actions"><button type="button" class="chat-back">Back</button><button type="submit">Continue →</button></div><button type="button" class="chat-cancel">Back to questions</button></form><form class="chat-compose"><label class="chat-sr" for="chat-question">Ask a course question</label><input id="chat-question" maxlength="400" placeholder="Ask your question…" required autocomplete="off"><button type="submit" aria-label="Send question">↑</button></form><p class="chat-ai-note">AI via OpenRouter · <a href="https://lp.techleadsit.com/privacy-policy/" target="_blank" rel="noopener">Privacy Policy</a></p><a class="chat-human" href="https://wa.me/918142929394?text=Hi%2C%20I%20have%20a%20question%20about%20the%20digital%20marketing%20course." target="_blank" rel="noopener">WhatsApp +91 81429 29394 ↗</a><a class="chat-call" href="tel:+918142929394">Call our course team</a></section>`;document.body.append(widget);
const panel=widget.querySelector('.chat-panel'),launch=widget.querySelector('.chat-launch'),log=widget.querySelector('.chat-messages'),lead=widget.querySelector('.chat-lead'),compose=widget.querySelector('.chat-compose'),field=widget.querySelector('.chat-lead-field'),label=widget.querySelector('.chat-lead-label'),error=widget.querySelector('.chat-error'),consent=widget.querySelector('.chat-consent input');
let introduced=false,language='English',chatStage='question',previewCount=0,pendingQuestion=null;let step=1,busy=false,answerBusy=false,conversation='',challenge='',lastSent=0,whatsappPhone='',deliveryChannel='SMS',requestId=crypto.randomUUID();const values={painPoint:'',name:'',email:'',phone:'',country:'IN',otp:''};
function makeCountrySelect(id){
 const select=document.createElement('select');select.id=id;select.className='chat-country';select.setAttribute('aria-label','Country calling code');select.autocomplete='country';
 for(const country of phoneCountries){const option=document.createElement('option');option.value=country.country;option.textContent=`+${country.dialCode} · ${country.name}`;select.append(option);}
 select.value=values.country;select.addEventListener('change',()=>{values.country=select.value;widget.querySelectorAll('.chat-country').forEach(other=>other.value=select.value);compose.querySelector('input').setCustomValidity('');});return select;
}
const chatCountry=makeCountrySelect('chat-country');chatCountry.hidden=true;chatCountry.disabled=true;compose.insertBefore(chatCountry,compose.querySelector('input'));
// A new introduction needs a new conversation. Restoring only a token, without
// its transcript and contact stage, can silently skip the mobile-number prompt.
function say(text,who='bot'){const bubble=document.createElement('p');bubble.className='chat-message '+who;bubble.textContent=text;log.append(bubble);while(log.children.length>35)log.firstElementChild.remove();log.scrollTop=log.scrollHeight;}
function close(){panel.hidden=true;launch.setAttribute('aria-expanded','false');launch.focus();document.body.classList.remove('course-chat-open');}
launch.addEventListener('click',()=>{if(!panel.hidden){close();return;}panel.hidden=false;launch.setAttribute('aria-expanded','true');document.body.classList.add('course-chat-open');(introduced?compose.querySelector('input'):widget.querySelector(values.name?'#chat-language':'#chat-name')).focus();window.courseTracking?.startGeo();});widget.querySelector('.chat-close').addEventListener('click',close);panel.addEventListener('keydown',e=>{if(e.key==='Escape')close();});
panel.classList.add('chat-welcome-mode');
const welcome=widget.querySelector('.chat-welcome'),languageSelect=widget.querySelector('#chat-language'),otherLanguage=widget.querySelector('#chat-other-language');
let welcomeStep='name';
languageSelect.addEventListener('change',()=>{const other=languageSelect.value==='Other';otherLanguage.hidden=!other;otherLanguage.required=other;widget.querySelector('.chat-other-label').hidden=!other;if(other)otherLanguage.focus();});
welcome.addEventListener('submit',async e=>{
 e.preventDefault();if(!welcome.reportValidity())return;
 const nameInput=widget.querySelector('#chat-name');
 if(welcomeStep==='name'){
  const name=nameInput.value.trim();if(name.length<2||/^\d+$/.test(name)){nameInput.setCustomValidity('Please enter your name.');nameInput.reportValidity();return;}
  values.name=name;welcomeStep='language';widget.querySelector('.chat-name-step').hidden=true;widget.querySelector('.chat-language-step').hidden=false;welcome.querySelector('.chat-welcome-title').textContent=`Nice to meet you, ${name}.`;languageSelect.focus();return;
 }
 if(welcomeStep==='language'){
  language=languageSelect.value==='Other'?otherLanguage.value.trim():languageSelect.value;
  if(!/^[\p{L}\p{M} ()-]{2,40}$/u.test(language)){otherLanguage.setCustomValidity('Please enter a language name.');otherLanguage.reportValidity();return;}
 }
 const button=welcome.querySelector('[type=submit]');if(button.disabled)return;button.disabled=true;widget.querySelector('.chat-welcome-error').textContent='';
 try{
  let stage='question';
  if(window.COURSE_ENQUIRY_CONFIG?.mode!=='preview'){
   const r=await api('chat-answer',{question:values.name,action:'intro',conversation,language,tracking:window.courseTracking?.collect()||{}});conversation=r.conversation;stage=r.stage;try{sessionStorage.setItem('tlit_chat_conversation',conversation);}catch{}
  }
  introduced=true;welcome.hidden=true;panel.classList.remove('chat-welcome-mode');
  say(language==='Telugu'?`${values.name}, డిజిటల్ మార్కెటింగ్ గురించి ఏమి తెలుసుకోవాలనుకుంటున్నారు?`:language==='Hindi'?`${values.name}, आप डिजिटल मार्केटिंग के बारे में क्या जानना चाहते हैं?`:`${values.name}, what would you like to know about digital marketing?`);applyStage(stage);
 }catch(e){widget.querySelector('.chat-welcome-error').textContent=e.message;}
 finally{button.disabled=false;}
});
function capturePrompt(stage){const copy={English:{phone:'I’d be happy to help you find the right next step. What’s your mobile number?',limit:'Let’s take the next step with our course team. Call or WhatsApp +91 81429 29394 to discuss your goals and the course.'},Telugu:{phone:'మీకు సరైన తదుపరి అడుగు ఎంచుకోవడంలో సహాయం చేస్తాను. మీ మొబైల్ నంబర్ చెప్పగలరా?',limit:'మీ లక్ష్యాలు, కోర్సు గురించి మా టీమ్‌తో మాట్లాడండి. +91 81429 29394 నంబర్‌కు కాల్ లేదా వాట్సాప్ చేయండి.'},Hindi:{phone:'आपके लिए सही अगला कदम चुनने में मदद करूँगी। आपका मोबाइल नंबर क्या है?',limit:'अपने लक्ष्य और कोर्स के बारे में हमारी टीम से बात करें। +91 81429 29394 पर कॉल या WhatsApp करें।'}};return (copy[language]||copy.English)[stage]||'';}
function applyStage(stage,prompt=true){chatStage=stage||'question';chatCountry.hidden=chatStage!=='phone';chatCountry.disabled=chatStage!=='phone';chatCountry.value=values.country;const input=compose.querySelector('input');compose.hidden=chatStage==='limit';input.type=chatStage==='email'?'email':chatStage==='phone'?'tel':'text';input.autocomplete=chatStage==='name'?'name':chatStage==='phone'?'tel':chatStage==='email'?'email':'off';input.maxLength=chatStage==='email'?254:chatStage==='name'?80:400;input.placeholder=chatStage==='name'?'Your name':chatStage==='phone'?'Mobile number':chatStage==='email'?'you@example.com':'Ask your question…';compose.querySelector('label').textContent=input.placeholder;widget.querySelector('.chat-quick').hidden=true;widget.querySelector('.chat-brochure').hidden=chatStage!=='question';if(prompt&&capturePrompt(chatStage))say(capturePrompt(chatStage));if(!compose.hidden)input.focus();}
welcome.addEventListener('input',e=>e.target.setCustomValidity?.(''));
function resumeCopy(waiting=false){const copy={English:waiting?'I’ll answer that as soon as you share your mobile number.':'Thanks! Let me answer your question.',Telugu:waiting?'మీ మొబైల్ నంబర్ ఇచ్చిన వెంటనే మీ ప్రశ్నకు సమాధానం చెబుతాను.':'ధన్యవాదాలు! ఇప్పుడు మీ ప్రశ్నకు సమాధానం చెబుతాను.',Hindi:waiting?'आप अपना मोबाइल नंबर साझा करें, फिर आपके सवाल का जवाब दूँगी।':'धन्यवाद! अब आपके सवाल का जवाब देती हूँ।'};return copy[language]||copy.English;}
function queueQuestion(q){if(!pendingQuestion||pendingQuestion.text!==q)pendingQuestion={text:q,id:crypto.randomUUID(),shown:false,deferred:false};if(!pendingQuestion.shown){say(q,'user');pendingQuestion.shown=true;}}
async function respond(q,{replay=false}={}){
 if(!introduced||answerBusy||chatStage==='limit')return;
 // A question typed while the number prompt is visible must not be treated as
 // an invalid number or lost when the visitor supplies their contact details.
 if(chatStage==='phone'&&!replay&&/\p{L}/u.test(q)){queueQuestion(q);pendingQuestion.deferred=true;say(resumeCopy(true));compose.querySelector('input').focus();return;}
 const contact=!replay&&['name','phone','email'].includes(chatStage),previousStage=chatStage;let replayQuestion=null;
 if(contact)say(q,'user');else queueQuestion(q);
 answerBusy=true;widget.querySelector('.chat-quick').hidden=true;
 const pending=document.createElement('p');pending.className='chat-message chat-typing';pending.innerHTML='<span class="chat-sr">The course assistant is typing…</span><span class="chat-typing-dots" aria-hidden="true"><i></i><i></i><i></i></span>';log.append(pending);log.scrollTop=log.scrollHeight;
 chatCountry.disabled=true;compose.setAttribute('aria-busy','true');compose.querySelector('button').disabled=true;widget.querySelectorAll('.chat-quick button').forEach(b=>b.disabled=true);
 try{
  let result;const submittedPhone=contact&&previousStage==='phone'?normalizePhone(q,values.country):'';
  if(contact&&previousStage==='phone'&&!submittedPhone)throw Error('Enter a valid mobile number for the selected country.');
  if(window.COURSE_ENQUIRY_CONFIG?.mode==='preview'){
   if(contact){if(chatStage==='name'&&(q.length<2||/^\d+$/.test(q)))throw Error('Please enter your name.');result={answer:language==='Telugu'?'ధన్యవాదాలు! ఇంకా ఏమి తెలుసుకోవాలనుకుంటున్నారు?':language==='Hindi'?'धन्यवाद! आप और क्या जानना चाहेंगे?':'Thanks! What else would you like to know?',stage:'question',contactAccepted:true};}else{previewCount++;result={answer:'Preview only: live AI answers appear here on the website.',stage:previewCount===3?'phone':previewCount>=13?'limit':'question'};}
  }else result=await api('chat-answer',{question:submittedPhone||q,conversation,language,action:contact?'contact':'question',contactStage:chatStage,...(contact&&previousStage==='phone'?{country:values.country}:{}),...(!contact?{requestId:pendingQuestion.id}:{})});
  if(contact&&result.contactAccepted===true)values[previousStage]=submittedPhone||q;
  if(result.conversation){conversation=result.conversation;try{sessionStorage.setItem('tlit_chat_conversation',conversation);}catch{}}

  if(typeof result.answer!=='string'||!result.answer)throw Error('I could not confirm an answer. Please try again.');
  const deferred=!contact&&result.questionDeferred===true;
  if(!contact){if(deferred)pendingQuestion.deferred=true;else pendingQuestion=null;}
  if(contact&&previousStage==='phone'&&result.contactAccepted===true&&result.stage==='question'&&pendingQuestion)replayQuestion=pendingQuestion.text;
  if(result.stage==='limit')pendingQuestion=null;
  conversation=result.conversation||conversation;pending.remove();say(replayQuestion?resumeCopy():result.answer);applyStage(result.stage,!contact&&!deferred&&result.answer!==capturePrompt(result.stage));
 }catch(e){pending.remove();say(e.name==='AbortError'?'The answer took too long. Please retry or contact the team on WhatsApp.':e.message);const input=compose.querySelector('input');if(!input.value)input.value=q;}
 finally{answerBusy=false;chatCountry.disabled=chatStage!=='phone';compose.setAttribute('aria-busy','false');compose.querySelector('button').disabled=false;widget.querySelectorAll('.chat-quick button').forEach(b=>b.disabled=false);}
 if(replayQuestion&&chatStage==='question')await respond(replayQuestion,{replay:true});
}
compose.addEventListener('submit',e=>{e.preventDefault();const input=compose.querySelector('input'),q=input.value.trim();if(!q||answerBusy)return;input.value='';respond(q);});widget.querySelectorAll('.chat-quick button').forEach(b=>b.addEventListener('click',()=>respond(b.textContent)));
function setBusy(on){busy=on;lead.querySelectorAll('button,input,select,textarea').forEach(b=>b.disabled=on);lead.setAttribute('aria-busy',String(on));if(!on)widget.querySelector('.chat-back').disabled=step===1;}
function render(){const names=['painPoint','name','email','phone','otp'],prompts=['What do you want to achieve, and what is holding you back?','What should we call you?','What is your email address?','What is your mobile number?','Enter the four-digit verification code.'];label.textContent=prompts[step];label.htmlFor=step===4?'chat-otp':'chat-detail';widget.querySelector('.chat-step').textContent=`YOUR COURSE BROCHURE · STEP ${step} OF ${settings.otpRequired?4:3}`;const progress=widget.querySelector('.chat-progress');progress.max=settings.otpRequired?4:3;progress.value=step;widget.querySelector('.chat-field-help').textContent=['','A few details, then the full course outline is yours.','Use an email address you check regularly.',settings.otpRequired?'We’ll send a code to verify your number.':'Enter your number so our course team can help you.','Enter the code sent by '+deliveryChannel+'.'][step];widget.querySelector('.chat-back').hidden=step===1;
field.innerHTML=step===0?'<textarea id="chat-detail" maxlength="600" minlength="3" required rows="3" placeholder="For example: I want my first job, but I need practical experience."></textarea>':step===4?'<input id="chat-otp" name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{4}" maxlength="4" required><button type="button" data-resend>Resend OTP</button>':`<input id="chat-detail" type="${step===2?'email':step===3?'tel':'text'}" autocomplete="${step===1?'name':step===2?'email':'tel'}" maxlength="${step===1?80:step===2?254:32}" required>`;
if(step===3){field.classList.add('chat-phone-field');field.prepend(makeCountrySelect('chat-brochure-country'));}else field.classList.remove('chat-phone-field');
const input=field.querySelector('input,textarea');input.value=values[names[step]];input.setAttribute('aria-describedby','chat-field-help');if(step<4)input.placeholder=['','Your full name','you@example.com','Mobile number'][step];if(step===4)window.enhanceOtpInput?.(input);widget.querySelector('.chat-consent').hidden=step!==(settings.otpRequired?4:3);consent.required=!widget.querySelector('.chat-consent').hidden;widget.querySelector('.chat-back').disabled=step===1;lead.querySelector('[type=submit]').textContent=step===4?'Verify & get brochure →':step===3?(settings.otpRequired?'Send OTP →':'Get brochure →'):'Continue →';error.textContent='';(field.querySelector('.otp-boxes input')||input).focus();field.querySelector('[data-resend]')?.addEventListener('click',()=>resendCode('sms'));showWhatsApp();}
function remember(){const input=field.querySelector('input,textarea');values[['painPoint','name','email','phone','otp'][step]]=input.value.trim();}
widget.querySelector('.chat-brochure').addEventListener('click',()=>{if(busy||!introduced)return;if(step===1&&values.name)step=2;lead.hidden=false;panel.classList.add('chat-lead-mode');widget.querySelector('#chat-title').textContent='Get the course brochure';compose.hidden=true;widget.querySelector('.chat-quick').hidden=true;render();});widget.querySelector('.chat-cancel').addEventListener('click',()=>{if(busy)return;remember();lead.hidden=true;panel.classList.remove('chat-lead-mode');widget.querySelector('#chat-title').textContent='Lakshmi';applyStage(chatStage,false);});widget.querySelector('.chat-back').addEventListener('click',()=>{if(busy||step===1)return;remember();step--;render();});
function showWhatsApp(){
 if(!settings.otpRequired||(step!==3&&step!==4)||!whatsappPhone||whatsappPhone!==values.phone||field.querySelector('[data-whatsapp]'))return;
 const button=document.createElement('button');
 button.type='button';button.dataset.whatsapp='';button.textContent='Send code on WhatsApp';
 button.onclick=()=>resendCode('whatsapp');field.append(button);
}
async function resendCode(channel){
 if(busy)return;
 if(Date.now()-lastSent<30000){error.textContent='Wait 30 seconds before requesting another code.';return;}
 if(step===3){
  remember();
  const phone=normalizePhone(values.phone,values.country);
  if(phone!==whatsappPhone){error.textContent='Request an SMS code for this number first.';return;}
  values.phone=phone;
 }
 setBusy(true);
 try{await sendOtp(channel);step=4;render();error.textContent='A new code has been sent.';}
 catch(e){error.textContent=e.message;}finally{setBusy(false);}
}
async function sendOtp(channel='sms'){
 if(values.country!=='IN')throw Error('Phone verification is currently available for Indian numbers. Please contact our team for help with your brochure.');
 let result;
 try{result=await api('send-otp',{phone:values.phone,name:values.name,channel});}
 catch(e){if(e.whatsappAvailable){whatsappPhone=values.phone;showWhatsApp();}throw e;}
 challenge=result.challenge;lastSent=Date.now();values.otp='';
 deliveryChannel=result.channel==='whatsapp'?'WhatsApp':'SMS';whatsappPhone=result.whatsapp_available?values.phone:'';
}
async function submit(){const payload={...values,conversation,goal:values.painPoint||'Brochure enquiry',challenge,requestId,intent:'chatbot_brochure',emailMarketing:false,tracking:window.courseTracking?.collect()||{},details:{form_placement:'chatbot',form_trigger:'chatbot_brochure'}};const r=await api(settings.otpRequired?'submit':'chat-submit',payload);try{if(r.bridgeReceipt&&r.downloadToken)sessionStorage.setItem('tlit_landing_download',JSON.stringify({receipt:r.bridgeReceipt,token:r.downloadToken}));}catch{}if(r.leadToken)try{sessionStorage.setItem('tlit_verified_enquiry',JSON.stringify({receipt:r.receipt,leadToken:r.leadToken,phone:values.phone}));}catch{}if(window.TLITLeadConfig)try{sessionStorage.setItem('tlit-v2-complete',JSON.stringify({intent:'brochure',receipt:r.receipt,preview:false,localTest:false}));}catch{}window.courseEvent?.('lead_submitted',{receipt:r.receipt});say('Thank you! Your enquiry has reached the team. Opening your thank-you page and brochure…');location.assign(thankYou+'?status=requested');}
lead.addEventListener('submit',async e=>{e.preventDefault();if(busy||!lead.reportValidity())return;remember();if(step===1&&(values.name.length<2||/^\d+$/.test(values.name))){error.textContent='Please enter your name.';return;}if(step===3){const phone=normalizePhone(values.phone,values.country);if(!phone){error.textContent='Enter a valid mobile number for the selected country.';return;}values.phone=phone;}setBusy(true);try{if(step===3){if(window.COURSE_ENQUIRY_CONFIG?.mode==='preview')throw Error('Lead submission is available on the live website.');const latest=await api('chat-settings');if(!latest.ready)throw Error('Online enquiries are temporarily unavailable. Please use WhatsApp.');if(latest.otpRequired!==settings.otpRequired){settings=latest;render();return;}settings=latest;if(settings.otpRequired){await sendOtp();step=4;render();}else await submit();}else if(step===4)await submit();else{step++;render();}}catch(e){error.textContent=e.name==='AbortError'?'Request timed out. Please retry.':e.message;}finally{setBusy(false);}});
})();
