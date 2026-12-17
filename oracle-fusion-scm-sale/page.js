  var SALE_START = Date.parse("2026-12-20T00:00:00+05:30");
  var SALE_END = Date.parse("2027-01-01T00:00:00+05:30");
  function salePhase(time) {
    return time < SALE_START ? "upcoming" : time >= SALE_END ? "ended" : "active";
  }
  function saleCountdown(now) {
    const phase = salePhase(now);
    if (phase === "ended") return { phase, digits: [] };
    const target = phase === "upcoming" ? SALE_START : SALE_END;
    const seconds = Math.ceil((target - now) / 1000);
    const digits = [
      Math.floor(seconds / 86400), Math.floor(seconds / 3600) % 24,
      Math.floor(seconds / 60) % 60, seconds % 60
    ].map(value => String(value).padStart(2, "0"));
    return { phase, digits };
  }

  function setupPage() {
    const root = document.querySelector(".sale-site");
    const get = (selector) => root.querySelector(selector);
    const ac = new AbortController();
    const { signal } = ac;
    const motion = matchMedia("(prefers-reduced-motion: reduce)");
    const behavior = () => motion.matches ? "instant" : "smooth";
    const config = window.tlitScmSale;
    const countdown = get("#countdownBar");
    const units = countdown.querySelectorAll("strong");
    let timer;
    const clock = () => {
      clearTimeout(timer);
      const {phase, digits} = saleCountdown(Date.now());
      if (root.dataset.phase !== phase) {
        root.dataset.phase = phase;
        countdown.hidden = phase === "ended" || config?.countdownEnabled === false;
        get(".count-label").textContent = phase === "upcoming" ? "Starts in" : "Ends in";
      }
      if (phase === "ended") return;
      digits.forEach((value, i) => {
        if (units[i].textContent !== value) units[i].textContent = value;
      });
      if (!document.hidden) timer = setTimeout(clock, 1000 - Date.now() % 1000);
    };
    clock();
    document.addEventListener("visibilitychange",clock);
    const header = get("header");
    const setHeaderHeight = () => root.style.setProperty("--header-height", header.offsetHeight + "px");
    setHeaderHeight();
    new ResizeObserver(setHeaderHeight).observe(header);
    const aside = get("#course-inquiry"), form = get("form");
    const course = get("#inquiry-course"), name = get("#inquiry-name"), phone = get("[name=phone]");
    const response = get(".response");
    const offersStep = get('#course-offers-step');
    const stepLabels = Array.from(get('.enrollment-steps').children);
    const checkoutCourses = config?.checkoutCourses || {};
    const checkoutURL = value => Object.hasOwn(checkoutCourses, value) ? checkoutCourses[value] : '';
    const isCourseCheckout = () => Boolean(checkoutURL(course.value));

    function setFormStep(step) {
      form.hidden = step === 2;
      offersStep.hidden = step !== 2;
      stepLabels.forEach((label,index)=>{
        if(index===step-1)label.setAttribute('aria-current','step');
        else label.removeAttribute('aria-current');
      });
    }
    function showCourseOffers() {
      const selected = course.value;
      const packageInfo = window.COURSE_OFFERS[selected];
      const videoOnly = ['WMS','OTM'].includes(selected);
      const ended = salePhase(Date.now()) === 'ended';
      const container = get('#course-offer-cards');
      container.replaceChildren();
      const offers = packageInfo?.offers?.length ? packageInfo.offers : [null];
      response.textContent='';
      for (const offer of offers) {
      const card = document.createElement('article');
      card.className = 'coupon-card';
      card.dataset.course = selected;
      function add(tag,text,className) {
        const element = document.createElement(tag);
        element.textContent = text;
        if(className)element.className = className;
        card.append(element);
        return element;
      }
      get('#offer-course-name').textContent = packageInfo?.name || (videoOnly?'Oracle '+selected:'Help me choose a course');
      get('#form-heading').textContent = packageInfo ? 'Your course offers' : 'Your course enquiry';
      get('#form-description').textContent = packageInfo ? 'Enquiry received for '+packageInfo.name+'.' : videoOnly ? selected+' is available as video-only training.' : 'Choose a course to see its available offers.';
      if(packageInfo) {
        const ready = !ended && salePhase(Date.now()) === "active" && config?.checkoutEnabled === true && Boolean(offer?.code && offer?.paymentUrl);
        const offerPrice = offer?.price ?? packageInfo.price;
        add('h3',ended?'Year-End Sale ended':'Year-End Sale · Self-paced training');
        if(!ended){
          const price=add('p','₹'+offerPrice.toLocaleString('en-IN')+' ','coupon-price');
          const tax=document.createElement('small');tax.textContent='+ GST';price.append(tax);
        }
        add('p','1 year of video access · 3 months of instance access');
        const codeSlot=add('div','','coupon-code-slot');
        const codeLabel=document.createElement('span');codeLabel.textContent=ready?offer.code:'';
        if(ready)codeLabel.className='coupon-code-value';
        const copy=document.createElement('button');copy.type='button';copy.textContent='Copy code';copy.disabled=!ready;
        if(ready) codeSlot.append(codeLabel,copy);
        else codeSlot.remove();
        add('p',ended?'Contact us for current offers.':ready?'Paste this coupon on the '+packageInfo.name+' payment page to claim the offer. GST is added at checkout.':'Our team will confirm the offer and help you enrol.');
        const pay=add('button',ended?'Offer ended':ready?'Pay ₹'+offerPrice.toLocaleString('en-IN')+' + GST →':'Payment link coming soon','coupon-pay');
        pay.type='button';
        if(!ready) {
          pay.remove();
          const contact = add('a', 'Call +91 81253 23232', 'offers-contact');
          contact.href = 'tel:+918125323232';
        }
        if(ready){
          pay.dataset.paymentUrl=offer.paymentUrl;
          let copied=false;
          async function copyCoupon(){
            try {
              await navigator.clipboard.writeText(offer.code);
              copied=true;copy.textContent='Copied ✓';
              response.textContent=offer.code+' copied. Paste it in the coupon field at checkout.';
              return true;
            } catch {
              copy.textContent='Copy code';
              response.textContent='Select and copy '+offer.code+' manually, then paste it at checkout.';
              return false;
            }
          }
          copy.addEventListener('click',copyCoupon);
          pay.addEventListener('click',async()=>{
            if(salePhase(Date.now())!=='active'){pay.disabled=true;pay.textContent='Offer ended';return;}
            pay.disabled=true;
            if(!copied)await copyCoupon();
            window.location.assign(offer.paymentUrl);
          });
        }
      } else {
        add('h3',videoOnly?'Course details on request':'Let’s find your course');
        add('p',videoOnly?'Recorded videos only. Instance access is not included. Contact us for pricing and video access details.':'Return to your details to select a course, or speak with our team for guidance.');
        if(videoOnly){const contact=add('a','Call +91 81253 23232','offers-contact');contact.href='tel:+918125323232';}
      }
      container.append(card);
      }
      setFormStep(2);
      get('#form-heading').setAttribute('tabindex','-1');
      get('#form-heading').focus({preventScroll:true});
      if(enquiryDialog.open)enquiryDialog.scrollTop=0;
    }
    const enquiryDialog = get('#enrollment-dialog');
    let formSlot, popupTrigger;
    const onPhone = matchMedia("(max-width: 660px)");
    function placeForm(){
      if(enquiryDialog.open)return;
      const dest = onPhone.matches ? get("#mobile-inquiry .wrap") : get(".intro");
      if (aside.parentElement !== dest) dest.append(aside);
      // Phone visitors reach the form through any sales CTA; keep the page compact.
      get("#mobile-inquiry").hidden = true;
    }
    placeForm();
    onPhone.addEventListener("change",placeForm);
    const menu=get(".menu-toggle");
    function menuOpen(open){
      menu.setAttribute("aria-expanded",String(open));
      menu.setAttribute("aria-label",open?"Close navigation":"Open navigation");
      get("#main-nav").classList.toggle("open",open);
    }
    menu.addEventListener("click",()=>menuOpen(menu.getAttribute("aria-expanded")!=="true"));
    document.addEventListener("click",e=>{
      if (!menu.contains(e.target)) menuOpen(false);
    });
    document.addEventListener("focusin",e=>{if(!e.target.closest("header")) menuOpen(false)});
    document.addEventListener("keydown",e=>{
      if(e.key!=="Escape")return;
      if(menu.getAttribute("aria-expanded")==="true"){menuOpen(false);menu.focus()}
      if(get(".finder").open){get(".finder").open=false;get(".finder summary").focus()}
    });

    // Keep the active course independent of the first visible card on wider screens.
    const rail = get(".rail");
    const cards = Array.from(rail.querySelectorAll("article"));
    const jumps = Array.from(root.querySelectorAll("[data-card]"));
    const choices = get(".choice-row");
    const finder = get(".finder");
    const note=get(".match-note");
    let active=0;
    function mark(i){
      active = (i + cards.length) % cards.length;
      cards.forEach((c,j)=>{
        c.classList.toggle("selected",j===active);
        jumps[j].setAttribute("aria-pressed",String(j===active));
      });
    }
    function showCard(i,focus=false,instant=false){
      clearTimeout(settle);
      manualBrowse=false;
      note.textContent="";
      mark(i);
      const current=cards[active];
      rail.scrollTo({left:current.offsetLeft,behavior:"instant"});
      if(focus)current.querySelector('button').focus({preventScroll:true});
      scheduleSlide();
    }
    mark(0);
    // Visual copies keep all six courses in a continuous loop. Original cards
    // remain the keyboard-accessible set; copies retain working pointer CTAs.
    for (const side of ['before','after']) {
      const copies=cards.map(card=>{
        const copy=card.cloneNode(true);
        copy.dataset.loopCopy='true';
        copy.setAttribute('aria-hidden','true');
        copy.querySelectorAll('button').forEach(button=>button.tabIndex=-1);
        return copy;
      });
      if(side==='before')rail.prepend(...copies);else rail.append(...copies);
    }
    let settle, manualBrowse=false, slideTimer, lastSlide=0, slidePosition=0;
    let inViewport=false, touching=false, hovering=false;
    const courseCycle=()=>cards[0].offsetLeft-rail.firstElementChild.offsetLeft;
    function normalizeCourse(value) {
      const cycle=courseCycle(), start=cards[0].offsetLeft;
      return cycle?start+((value-start)%cycle+cycle)%cycle:value;
    }
    function scheduleSlide() {
      cancelAnimationFrame(slideTimer);
      lastSlide=0;
      slidePosition=rail.scrollLeft;
      if (!inViewport || document.hidden || motion.matches || touching || hovering || finder.open ||
          rail.matches(":focus-within") || choices.querySelector(":focus-visible")) return;
      slideTimer = requestAnimationFrame(advance);
    }
    function advance(now) {
      manualBrowse=false;
      if(lastSlide){
        slidePosition=normalizeCourse(slidePosition+Math.min(now-lastSlide,50)*(onPhone.matches ? .018 : .025));
        rail.scrollLeft=slidePosition;
      }
      lastSlide=now;
      slideTimer=requestAnimationFrame(advance);
    }
    rail.scrollLeft=cards[0].offsetLeft;
    const carouselObserver = new IntersectionObserver(([entry]) => {
      inViewport = entry.intersectionRatio >= 0.25;
      scheduleSlide();
    }, {threshold:0.25});
    carouselObserver.observe(rail);
    motion.addEventListener("change",scheduleSlide);
    document.addEventListener("visibilitychange",scheduleSlide);
    finder.addEventListener("toggle",scheduleSlide);
    for (const area of [choices,rail]) {
      area.addEventListener("focusin",scheduleSlide);
      area.addEventListener("focusout",()=>queueMicrotask(scheduleSlide));
      area.addEventListener("pointerenter",e=>{
        if(e.pointerType==="mouse"){hovering=true;scheduleSlide()}
      });
      area.addEventListener("pointerleave",()=>{hovering=false;scheduleSlide()});
    }
    rail.addEventListener("touchstart",()=>{touching=true;scheduleSlide()},{passive:true});
    for (const event of ["touchend","touchcancel"]) {
      rail.addEventListener(event,()=>{touching=false;scheduleSlide()},{passive:true});
    }
    // Only a user-initiated swipe or wheel scroll may change a selected tab.
    // A previous smooth scroll can still be settling when another button is pressed.
    rail.addEventListener("pointerdown",()=>{manualBrowse=true},{passive:true});
    rail.addEventListener("wheel",e=>{
      if(e.deltaX||e.shiftKey)manualBrowse=true;
    },{passive:true});
    rail.addEventListener("scroll",()=>{
      if(!manualBrowse)return;
      scheduleSlide();
      clearTimeout(settle);
      settle=setTimeout(()=>{
        if(!manualBrowse)return;
        const viewport=rail.getBoundingClientRect(), item=cards[active].getBoundingClientRect();
        if(item.left>=viewport.left-4 && item.right<=viewport.right+4)return;
        const closest=cards.reduce((a,b)=>Math.abs(a.offsetLeft-rail.scrollLeft)<Math.abs(b.offsetLeft-rail.scrollLeft)?a:b);
        mark(cards.indexOf(closest));
        note.textContent="";
      },180);
    },{passive:true});
    window.addEventListener("resize",()=>showCard(active,false,true));
    jumps.forEach((b,i)=>b.addEventListener("click",()=>showCard(i)));
    rail.addEventListener("keydown",e=>{
      if(!["Home","End","ArrowRight","ArrowLeft"].includes(e.key))return;
      e.preventDefault();
      const focused=cards.findIndex(card=>card.contains(document.activeElement));
      showCard(e.key==="Home"?0:e.key==="End"?cards.length-1:(focused<0?active:focused)+(e.key==="ArrowRight"?1:-1),true);
    });
    cards.forEach((card,i)=>card.addEventListener("focusin",()=>mark(i)));
    root.querySelectorAll("[data-match]").forEach(b=>b.addEventListener("click",()=>{
      const i=Number(b.dataset.match);
      get(".finder").open=false;
      showCard(i);
      note.textContent="For "+b.querySelector('span').textContent.toLowerCase()+", start with "+jumps[i].textContent+".";
      jumps[i].focus({preventScroll:true});
      get(".choice-row").scrollIntoView({block:"start",behavior:behavior()});
    }));
    const featured=jumps.map(el=>el.textContent.trim());
    const detailsStep = get('#sale-details');
    const verification = get('#sale-verification');
    const otp = form.elements.otp_code;
    const submit = get('#sale-submit');
    const resend = get('#sale-resend');
    let enquiry, challenge, savedReceipt, busy = false, resendAt = 0, timerId;
    function updateVerification() {
      detailsStep.hidden = detailsStep.disabled = Boolean(challenge);
      verification.hidden = verification.disabled = !challenge;
      submit.disabled = busy;
      const label = challenge ? 'Verify and continue' : isCourseCheckout()
        ? 'Continue to checkout' : 'Next';
      submit.querySelectorAll('span[class]').forEach(span => span.textContent = label);
      const seconds = Math.max(0, Math.ceil((resendAt - Date.now()) / 1000));
      resend.disabled = busy || seconds > 0;
      resend.textContent = seconds ? 'Resend in '+seconds+'s' : 'Resend code';
      get('#sale-edit').disabled = busy;
    }
    function resetEnquiry() {
      enquiry = challenge = null;
      otp.value = '';
      clearInterval(timerId);
      updateVerification();
    }
    function formLabels(){
      setFormStep(1);
      const c=course.value;
      const more=["WMS","OTM"].includes(c);
      const videoOnly=["WMS","OTM"].includes(c);
      const help=c==="Help me choose";
      const hasPlans = isCourseCheckout();
      for (const control of [name, phone, form.elements.email, form.elements.consent]) {
        control.disabled = hasPlans;
        control.closest('label').hidden = hasPlans;
      }
      get('.form-policies').hidden = hasPlans;
      get('.enrollment-steps').hidden = hasPlans;
      const idx=featured.indexOf(c);
      if(idx>=0&&idx!==active)showCard(idx);
      response.textContent="";
      get("#form-heading").textContent=hasPlans?"Get course access":more?"Ask about "+c:help?"Find a course":"Enquire Now";
      get("#form-description").textContent=videoOnly?c+" includes recorded videos only. Instance access is not included. Call +91 81253 23232 for pricing and video access details.":hasPlans?"Choose your access plan and enter your details at checkout.":help?"Tell our team about your experience and the work you want to do.":idx>=0?"Oracle Fusion "+c+": ₹11,999 + GST, including 1 year of video access and 3 months of instance access.":"Choose your course to get the fee, access details and steps to enroll.";
      if (salePhase(Date.now()) === 'ended' && !more && !help && !hasPlans) {
        get('#form-description').textContent = 'Ask our team for current fees and access details.';
      }
      get("#form-sale-terms").hidden=more||help||hasPlans;
      get(".offer-urgency").hidden=more||help||hasPlans;
      updateVerification();
    }
    get('.offers-back').addEventListener('click',()=>{
      formLabels();
      course.focus({preventScroll:true});
      if(enquiryDialog.open)enquiryDialog.scrollTop=0;
    });
    formLabels();
    course.addEventListener('change', () => { resetEnquiry(); savedReceipt = null; formLabels(); });
    function openEnquiry(trigger, selectedCourse) {
      if (checkoutURL(selectedCourse)) {
        location.assign(checkoutURL(selectedCourse));
        return;
      }
      if (!busy && selectedCourse !== undefined && course.value !== selectedCourse) {
        resetEnquiry();
        savedReceipt = null;
        course.value = selectedCourse;
        formLabels();
      }
      if (!busy && !challenge && offersStep.hidden) formLabels();
      popupTrigger=trigger;
      menuOpen(false);
      if(!enquiryDialog.open){
        formSlot=document.createElement('div');
        formSlot.className='enquiry-form-placeholder';
        formSlot.style.height=aside.offsetHeight+'px';
        formSlot.setAttribute('aria-hidden','true');
        aside.before(formSlot);
        enquiryDialog.querySelector('.enquiry-dialog-body').append(aside);
        document.documentElement.classList.add('enquiry-open');
        enquiryDialog.showModal();
        sizeEnquiry();
      }
      if(challenge) otp.focus({preventScroll:true});
      else if(!offersStep.hidden)get('#form-heading').focus({preventScroll:true});
      else if(!onPhone.matches)(isCourseCheckout() ? course : name).focus({preventScroll:true});
      else enquiryDialog.querySelector('.enquiry-dialog-close').focus({preventScroll:true});
    }
    function sizeEnquiry(){
      const viewport=window.visualViewport;
      enquiryDialog.style.setProperty('--enquiry-viewport-height',(viewport?.height||innerHeight)+'px');
      enquiryDialog.style.setProperty('--enquiry-viewport-top',(viewport?.offsetTop||0)+'px');
    }
    window.visualViewport?.addEventListener('resize',()=>{if(enquiryDialog.open)sizeEnquiry();});
    window.visualViewport?.addEventListener('scroll',()=>{if(enquiryDialog.open)sizeEnquiry();});
    enquiryDialog.querySelector('.enquiry-dialog-close').addEventListener('click',()=>enquiryDialog.close());
    enquiryDialog.addEventListener('click',event=>{
      if(event.target!==enquiryDialog)return;
      const rect=enquiryDialog.getBoundingClientRect();
      if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)enquiryDialog.close();
    });
    enquiryDialog.addEventListener('close',()=>{
      if(formSlot){formSlot.replaceWith(aside);formSlot=null;}
      document.documentElement.classList.remove('enquiry-open');
      placeForm();
      popupTrigger?.focus({preventScroll:true});
    });
    root.querySelectorAll("[data-course]").forEach(btn=>btn.addEventListener("click",()=>{
      openEnquiry(btn,btn.dataset.course);
    }));
    root.querySelectorAll('.nav-cta,.hero-buttons .browse,.career-next a,.success-next .browse,a[href="#course-inquiry"]').forEach(link=>{
      link.setAttribute('aria-haspopup','dialog');
      link.setAttribute('aria-controls','enrollment-dialog');
      link.addEventListener('click',event=>{event.preventDefault();openEnquiry(link);});
    });
    root.querySelectorAll('[data-course]').forEach(button=>{
      if (checkoutURL(button.dataset.course)) return;
      button.setAttribute('aria-haspopup','dialog');
      button.setAttribute('aria-controls','enrollment-dialog');
    });
    form.addEventListener('input', event => {
      event.target.setCustomValidity('');
      response.textContent = '';
      if (detailsStep.contains(event.target) && !busy) {
        enquiry = null;
        savedReceipt = null;
      }
    });
    async function postEnquiry(sendOtp, resending = false) {
      if (busy) return;
      const endpoint = sendOtp ? config?.otp : config?.submit;
      if (!endpoint) {
        response.replaceChildren();
        if (location.protocol === 'file:') {
          const preview = document.createElement('a');
          preview.href = 'http://127.0.0.1:9400/oracle-fusion-scm-sale#course-inquiry';
          preview.textContent = 'Open the WordPress preview';
          response.append('This HTML preview cannot submit the form. ', preview, '.');
        } else {
          response.textContent = 'The form could not connect to checkout. Reload the page and try again.';
        }
        return;
      }
      busy = true;
      detailsStep.inert = true;
      updateVerification();
      response.textContent = sendOtp ? 'Sending your verification code…' : 'Saving your enquiry…';
      try {
        const payload = sendOtp
          ? {name: enquiry.name, email: enquiry.email, phone: enquiry.phone,
             registrationId: enquiry.registrationId, source: enquiry.source, intent: enquiry.intent,
             course: enquiry.course, consent: enquiry.consent, website: enquiry.website}
          : {...enquiry, ...(challenge ? {challenge, otp: otp.value} : {})};
        const request = await fetch(endpoint, {
          method: 'POST', credentials: 'same-origin',
          headers: {'Content-Type': 'application/json'}, body: JSON.stringify(payload),
        });
        const result = await request.json();
        if (!request.ok || result.success !== true) {
          if (!sendOtp && challenge) otp.value = '';
          response.textContent = result.message || 'Please check your details and try again.';
          return;
        }
        if (sendOtp) {
          if (!/^[a-f0-9]{48}$/.test(result.challenge)) throw new Error('Missing verification challenge');
          challenge = result.challenge;
          otp.value = '';
          get('#sale-otp-number').textContent = enquiry.phone;
          resendAt = Date.now() + (Number(result.resendAfter) || 30) * 1000;
          clearInterval(timerId);
          timerId = setInterval(() => {
            updateVerification();
            if (Date.now() >= resendAt) clearInterval(timerId);
          }, 1000);
          response.textContent = resending ? 'A new code is on its way.' : '';
          return;
        }
        if (result.registrationId !== enquiry.registrationId || !/^LP-[1-9]\d*$/.test(result.receipt)) {
          throw new Error('Missing matching lead receipt');
        }
        const completed = enquiry;
        resetEnquiry();
        savedReceipt = result.receipt;
        showCourseOffers();
        response.textContent = 'Enquiry received. Reference ' + savedReceipt + '.';
        try {
          window.dataLayer = window.dataLayer || [];
          window.dataLayer.push({
            event: 'form_submitted', event_id: 'scm-sale-' + result.receipt,
            form_id: form.id, form_name: 'oracle_fusion_sale_enquiry', form_location: completed.source,
            lead_type: 'enquiry', course: completed.course, page_path: location.pathname,
          });
        } catch {} // Tracking must not affect a saved enquiry.
      } catch {
        response.textContent = 'We couldn’t confirm that step. Please try again.';
      } finally {
        busy = false;
        detailsStep.inert = false;
        updateVerification();
        if (challenge) otp.focus({preventScroll:true});
      }
    }
    get('#sale-edit').addEventListener('click', () => {
      resetEnquiry();
      formLabels();
      name.focus({preventScroll:true});
    });
    resend.addEventListener('click', () => {
      if (challenge && Date.now() >= resendAt) postEnquiry(true, true);
    });
    form.addEventListener('submit', event => {
      event.preventDefault();
      if (busy) return;
      if (isCourseCheckout()) {
        location.assign(checkoutURL(course.value));
        return;
      }
      if (challenge) {
        postEnquiry(false);
        return;
      }
      name.value = name.value.trim().replace(/\s+/g, ' ');
      const cleaned = phone.value.replace(/[ ()-]/g, '');
      const normalized = /^\d{10}$/.test(cleaned) ? '+91' + cleaned
        : /^91\d{10}$/.test(cleaned) ? '+' + cleaned : cleaned;
      if (!/\p{L}/u.test(name.value) || name.value.length < 2)
        name.setCustomValidity('Enter your name using at least two characters.');
      if (!/^\+[1-9]\d{7,14}$/.test(normalized) ||
          (normalized.startsWith('+91') && !/^\+91[6-9]\d{9}$/.test(normalized)))
        phone.setCustomValidity('Enter a valid mobile number, with the country code for international numbers.');
      if (!form.reportValidity()) return;
      if (savedReceipt) {
        showCourseOffers();
        response.textContent = 'Enquiry received. Reference ' + savedReceipt + '.';
        return;
      }
      enquiry ??= {
        registrationId: crypto.randomUUID(), intent: 'sale', source: enquiryDialog.open ? 'popup' : 'inline',
        name: name.value, phone: normalized, email: form.elements.email.value.trim(), course: course.value,
        consent: form.elements.consent.checked, website: form.elements.website.value,
        tracking: window.TLITAttribution?.collect() || {},
      };
      postEnquiry(normalized.startsWith('+91'));
    });
    const scene = get(".learning-scene");
    const journeyVideo = scene.querySelector("video");
    const segments = scene.querySelectorAll(".journey-track i");
    let sceneVisible = false, sceneLoaded = false;
    function renderScene() {
      const duration = Number.isFinite(journeyVideo.duration) ? journeyVideo.duration : 12;
      const chapter = duration / 3;
      const time = motion.matches ? 0 : journeyVideo.currentTime;
      const step = Math.min(2, Math.floor(time / chapter));
      if (scene.dataset.step !== String(step)) scene.dataset.step = String(step);
      scene.querySelector(".journey-counter").textContent = "0" + (step + 1) + " / 03";
      segments.forEach((segment,i) => {
        segment.style.transform = "scaleX(" + Math.max(0,Math.min(1,(time-i*chapter)/chapter)) + ")";
      });
    }
    function syncScene() {
      if (!sceneVisible || document.hidden || motion.matches) {
        journeyVideo.pause();
        if (motion.matches && sceneLoaded) journeyVideo.currentTime = 0;
        renderScene();
        return;
      }
      if (!sceneLoaded) {
        const source = journeyVideo.querySelector("source");
        source.src = source.dataset.src;
        journeyVideo.muted = true;
        journeyVideo.load();
        sceneLoaded = true;
      }
      if (!journeyVideo.ended) journeyVideo.play().catch(() => {
        // Autoplay restrictions leave the poster visible; no blocking play overlay.
      });
    }
    new IntersectionObserver(([entry]) => {
      const visible = entry.intersectionRatio >= 0.25;
      if (visible && !sceneVisible && sceneLoaded) journeyVideo.currentTime = 0;
      sceneVisible = visible;
      syncScene();
    }, {threshold:[0,0.25]}).observe(scene);
    journeyVideo.addEventListener("timeupdate",renderScene,{signal});
    journeyVideo.addEventListener("ended",renderScene,{signal});
    motion.addEventListener("change",syncScene,{signal});
    document.addEventListener("visibilitychange",syncScene,{signal});
    renderScene();
    const observer = new IntersectionObserver((entries) => {
      for (const entry of entries) if (entry.isIntersecting) {
        entry.target.classList.add("entered");

        observer.unobserve(entry.target);
      }
    },{threshold:.1});
    // Animate content, not section backgrounds or the sticky hero scene.
    root.querySelectorAll('main > section > .wrap, .intro, #mobile-inquiry > .wrap').forEach(el=>{
      el.classList.add('section-entrance');
      observer.observe(el);
    });
    if(['#courses','#course-inquiry','#how','#included','#faqs','#success-stories','#trust','#reviews','#career-growth'].includes(location.hash)){
      const target=get(location.hash);
      document.fonts.ready.then(()=>{
        if(location.hash==='#course-inquiry'&&onPhone.matches)openEnquiry(get('.nav-cta'));
        else target.scrollIntoView({behavior:'instant',block:'start'});
      });
    }
  }

// Drive the original hero clips with scroll position, keeping the poster for reduced motion.
function setupHero() {
  const band = document.querySelector('#learning-world');
  const layer = document.querySelector('.scroll-scrub__layer');
  if (!band || !layer) return;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const mobile = matchMedia('(hover: none) and (pointer: coarse), (max-width: 860px)');
  const video = document.createElement('video');
  video.className = 'scroll-scrub__video';
  video.muted = true;
  video.playsInline = true;
  video.preload = 'auto';
  video.hidden = true;
  layer.append(video);
  let raf = 0, introAt = 0, heroVisible=false;
  let introProgress=0;
  function tick(){
    raf = 0;
    if(reduced.matches || !heroVisible || document.hidden || document.querySelector('#enrollment-dialog')?.open || !Number.isFinite(video.duration) || video.seeking) return;
    const {top, height} = band.getBoundingClientRect();
    // Reveal the course icons on arrival. Scrolling completes the scene.
    if(!introAt)introAt=performance.now();
    introProgress=Math.min(1,(performance.now()-introAt)/2200);
    const scrollProgress=Math.max(0,Math.min(1,1-top/height-0.78));
    const reveal=0.4*(1-(1-introProgress)**2);
    const target=(reveal+(1-reveal)*scrollProgress)*(video.duration-0.03);
    if(introProgress<1)refresh();
    const delta = target-video.currentTime;
    if(Math.abs(delta) > 0.014){
      video.currentTime = Math.abs(delta)<0.065 ? target : video.currentTime + delta*0.3;
    }
  }
  function refresh(){ if(!raf) raf=requestAnimationFrame(tick); }
  function load(){
    video.hidden=true;
    layer.removeAttribute('data-video-painted');
    if(reduced.matches) video.removeAttribute('src');
    else video.src=mobile.matches ? '/assets/world/learning-mobile.mp4' : '/assets/world/learning.mp4';
    video.load();
  }
  video.addEventListener('loadeddata',()=>{
    if(!reduced.matches){
      video.hidden=false;
      layer.dataset.videoPainted='true';
      refresh();
    }
  });
  video.addEventListener('error',()=>{video.hidden=true;layer.removeAttribute('data-video-painted')});
  video.addEventListener('seeked',refresh);
  mobile.addEventListener('change',load);
  reduced.addEventListener('change',load);
  window.addEventListener('scroll',refresh,{passive:true});
  window.addEventListener('resize',refresh);
  new IntersectionObserver(([entry])=>{heroVisible=entry.isIntersecting;if(heroVisible)refresh();}).observe(document.querySelector('.scroll-scrub__stage'));
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
  document.querySelector('#enrollment-dialog')?.addEventListener('close',refresh);
  document.fonts.ready.then(refresh);
  load();
}
setupPage();
setupHero();
