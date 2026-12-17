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

  function parsePhone(code, value) {
    let number = value.trim().replace(/[\s().-]/g, '');
    if (number.startsWith('00')) number = '+' + number.slice(2);
    if (number.startsWith('+')) {
      code = [2, 3, 4].map(length => number.slice(0, length)).find(prefix => Object.hasOwn(dialCodes, prefix));
      if (!code) return null;
      number = number.slice(code.length);
    }

    const [, lengths, usesZero] = dialCodes[code];
    if (usesZero && number.startsWith('0') && lengths.includes(number.length - 1)) number = number.slice(1);
    if (code === '+91' && /^91\d{10}$/.test(number)) number = number.slice(2);
    if (code === '+1' && /^1\d{10}$/.test(number)) number = number.slice(1);
    if (code === '+91' && !/^[6-9]\d{9}$/.test(number)) return null;
    if (code === '+1' && !/^[2-9]\d{9}$/.test(number)) return null;

    const normalized = code + number;
    if (!/^\d+$/.test(number) || !lengths.includes(number.length) || !/^\+[1-9]\d{7,14}$/.test(normalized)) return null;
    return { code, number, normalized };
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
    const countryCode = form.elements.countryCode;
    const preferredCodes = ['+91', '+1', '+44', '+971', '+966', '+61', '+49', '+65'];
    const otherCodes = Object.keys(dialCodes).filter(code => !preferredCodes.includes(code))
      .sort((a, b) => Number(a) - Number(b));
    for (const code of [...preferredCodes.slice(1), ...otherCodes]) {
      countryCode.add(new Option(code, code));
    }
    function updatePhonePlaceholder() {
      phone.placeholder = countryCode.value === '+91' ? '98765 43210' : 'Enter mobile number';
    }
    countryCode.addEventListener('change', () => {
      phone.setCustomValidity('');
      updatePhonePlaceholder();
    });
    const response = get(".response");
    const offersStep = get('#course-offers-step');
    const stepLabels = Array.from(get('.enrollment-steps').children);
    function offerPhase() {
      const phase = salePhase(Date.now());
      return phase === 'upcoming' && config?.previewUpcomingOffers === true ? 'active' : phase;
    }
    function setFormStep(step) {
      form.hidden = step === 2;
      offersStep.hidden = step !== 2;
      stepLabels.forEach((label,index)=>{
        if(index===step-1)label.setAttribute('aria-current','step');
        else label.removeAttribute('aria-current');
      });
    }
    function showCourseOffers(enquirySaved = true) {
      const selected = course.value;
      const packageInfo = window.COURSE_OFFERS[selected];
      const videoOnly = ['WMS','OTM'].includes(selected);
      const phase = offerPhase();
      const ended = phase === 'ended';
      const container = get('#course-offer-cards');
      container.replaceChildren();
      const offers = !ended && packageInfo ? packageInfo.offers : [null];
      response.textContent='';
      get('#offer-course-name').textContent = packageInfo?.name || (videoOnly?'Oracle '+selected:'Help me choose a course');
      get('#form-heading').textContent = packageInfo ? 'Your course offers' : 'Your course enquiry';
      get('#form-description').textContent = packageInfo
        ? (enquirySaved ? 'Enquiry received for ' : 'Choose a plan for ') + packageInfo.name + '.'
        : videoOnly ? selected + ' is available as video-only training.' : 'Choose a course to see its available offers.';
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
        if(offer) {
          add('h3', offer.name);
          add('p', '₹' + offer.price.toLocaleString('en-IN'), 'coupon-price');
          const ready = phase === 'active' && config?.checkoutEnabled === true && Boolean(offer.code && packageInfo.paymentUrl);
          if(ready) {
            const codeSlot = add('div', '', 'coupon-code-slot');
            const codeLabel = document.createElement('span');
            codeLabel.className = 'coupon-code-value';
            codeLabel.textContent = offer.code;
            const copy = document.createElement('button');
            copy.type = 'button';
            copy.textContent = 'Copy code';
            codeSlot.append(codeLabel, copy);
            const payLabel = offer.action;
            const pay = add('button', payLabel, 'coupon-pay');
            pay.type = 'button';
            let continueAfterManualCopy = false;

            async function copyCoupon(){
              try {
                await navigator.clipboard.writeText(offer.code);
                copy.textContent = 'Copied ✓';
                response.textContent = offer.code + ' copied. Paste it in the coupon field at checkout.';
                return true;
              } catch {
                copy.textContent = 'Copy code';
                response.textContent = 'Copy ' + offer.code + ' manually before opening the payment page.';
                return false;
              }
            }
            function paymentAvailable() {
              if (offerPhase() === 'active') return true;
              pay.disabled = true;
              pay.textContent = 'Offer ended';
              return false;
            }
            copy.addEventListener('click', async () => {
              if (await copyCoupon() && paymentAvailable()) {
                continueAfterManualCopy = false;
                pay.textContent = payLabel;
              }
            });
            pay.addEventListener('click', async () => {
              if (!paymentAvailable()) return;
              if (!continueAfterManualCopy) {
                pay.disabled = true;
                const copied = await copyCoupon();
                pay.disabled = false;
                if (!paymentAvailable()) return;
                if (!copied) {
                  continueAfterManualCopy = true;
                  pay.textContent = 'Continue to payment →';
                  return;
                }
              }
              window.location.assign(packageInfo.paymentUrl);
            });
          }
          add('small', offer.instanceMonths + ' months of Oracle Fusion instance access. Price excludes GST.', 'coupon-plan-note');
        } else if (packageInfo) {
          add('h3', 'Year-End Sale ended');
          add('p', 'Contact us for current offers.');
          const contact = add('a', 'Call +91 81253 23232', 'offers-contact');
          contact.href = 'tel:+918125323232';
        } else {
          add('h3',videoOnly?'Course details on request':'Let’s find your course');
          add('p',videoOnly?'Recorded videos only. Instance access is not included. Contact us for pricing and video access details.':'Return to your details to select a course, or speak with our team for guidance.');
          if(videoOnly){const contact=add('a','Call +91 81253 23232','offers-contact');contact.href='tel:+918125323232';}
        }
        container.append(card);
      }
      if (packageInfo && !ended) {
        const note = document.createElement('p');
        note.className = 'offers-footnote';
        if (phase === 'active' && config?.checkoutEnabled === true) {
          note.textContent = 'Your plan button copies the coupon. Paste it at checkout and confirm the total before paying.';
          if (config.previewUpcomingOffers && salePhase(Date.now()) === 'upcoming') {
            note.textContent += ' The sale starts on 20 December.';
          }
        } else if (phase === 'upcoming') {
          note.textContent = 'The sale starts on 20 December. Check back for checkout availability.';
        } else {
          note.textContent = 'Our team will confirm the offer and help you enrol.';
        }
        container.append(note);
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
      const label = challenge ? 'Verify and continue' : 'Next';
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
      const idx=featured.indexOf(c);
      if(idx>=0&&idx!==active)showCard(idx);
      response.textContent="";
      get("#form-heading").textContent=more?"Ask about "+c:help?"Find a course":"Your details";
      get("#form-description").textContent=videoOnly?c+" includes recorded videos only. Instance access is not included. Call +91 81253 23232 for pricing and video access details.":c==="PPM"?"Oracle Fusion PPM: ₹11,999 + GST, including 1 year of video access and 3 months of instance access.":help?"Tell our team about your experience and the work you want to do.":idx>=0?"Oracle Fusion "+c+": ₹11,999 + GST, including 1 year of video access and 3 months of instance access.":"Enter your details to see the offers for your course.";
      if (salePhase(Date.now()) === 'ended' && !more && !help) {
        get('#form-description').textContent = 'Ask our team for current fees and access details.';
      }
      get("#form-sale-terms").hidden=more||help;
      get(".offer-urgency").hidden=more||help;
      updateVerification();
    }
    get('.offers-back').addEventListener('click',()=>{
      formLabels();
      course.focus({preventScroll:true});
      if(enquiryDialog.open)enquiryDialog.scrollTop=0;
    });
    get('.plan-skip').addEventListener('click', () => {
      if (!busy && course.reportValidity()) showCourseOffers(false);
    });
    formLabels();
    course.addEventListener('change', () => { resetEnquiry(); savedReceipt = null; formLabels(); });
    function openEnquiry(trigger, selectedCourse) {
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
      else if(!onPhone.matches)name.focus({preventScroll:true});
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
      if (!config?.submit || (sendOtp && !config.otp)) {
        response.textContent = 'The enquiry form is unavailable. Please call +91 81253 23232.';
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
        const request = await fetch(sendOtp ? config.otp : config.submit, {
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
      if (challenge) {
        postEnquiry(false);
        return;
      }
      name.value = name.value.trim().replace(/\s+/g, ' ');
      const parsed = parsePhone(countryCode.value, phone.value);
      if (!/\p{L}/u.test(name.value) || name.value.length < 2)
        name.setCustomValidity('Enter your name using at least two characters.');
      if (!parsed)
        phone.setCustomValidity('Enter a valid mobile number for the selected country code.');
      if (!form.reportValidity()) return;
      const { code, number, normalized } = parsed;
      countryCode.value = code;
      phone.value = number;
      updatePhonePlaceholder();
      if (savedReceipt) {
        showCourseOffers();
        response.textContent = 'Enquiry received. Reference ' + savedReceipt + '.';
        return;
      }
      enquiry ??= {
        registrationId: crypto.randomUUID(), intent: 'sale', source: enquiryDialog.open ? 'popup' : 'inline',
        pageSlug: config?.pageSlug,
        name: name.value, phone: normalized, email: form.elements.email.value.trim(), course: course.value,
        consent: form.elements.consent.checked, website: form.elements.website.value,
        tracking: window.TLITAttribution?.collect() || {},
      };
      postEnquiry(config?.smsRequired !== false && normalized.startsWith('+91'));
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
