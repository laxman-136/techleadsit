(() => {
  "use strict";
  const SALE = window.TLIT_SALE;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const inr = n => "₹" + n.toLocaleString("en-IN");

  // Test hook for localhost only: ?preview_now=2027-01-01T00:00:00%2B05:30
  const nowMs = () => {
    if (/^(localhost|127\.0\.0\.1)$/.test(location.hostname)) {
      const p = new URLSearchParams(location.search).get("preview_now");
      if (p && !isNaN(Date.parse(p))) return Date.parse(p);
    }
    return Date.now();
  };
  const endMs = Date.parse(SALE.saleEnd);
  const saleOpen = () => nowMs() < endMs;

  const trackedReceiptsKey = "tlit-year-end-sale-tracked-leads-v1";
  const trackedReceipts = new Set();
  try {
    const saved = JSON.parse(sessionStorage.getItem(trackedReceiptsKey) || "[]");
    if (Array.isArray(saved)) saved.filter(receipt => /^LP-[1-9]\d*$/.test(receipt)).forEach(receipt => trackedReceipts.add(receipt));
  } catch { /* Keep deduplication in memory when storage is unavailable. */ }

  function trackConfirmedLead(receipt, source, course) {
    if (trackedReceipts.has(receipt)) return;
    try {
      // The published GTM container turns this success signal into GA4 generate_lead.
      (window.dataLayer = window.dataLayer || []).push({
        event: "form_submitted",
        event_id: "year-end-sale-" + receipt,
        form_id: "year-end-sale-" + source,
        form_name: "oracle_fusion_year_end_sale",
        form_location: source,
        lead_type: "sale",
        course,
        page_path: location.pathname
      });
      trackedReceipts.add(receipt);
      try { sessionStorage.setItem(trackedReceiptsKey, JSON.stringify([...trackedReceipts].slice(-100))); } catch {}
    } catch { /* Analytics must not interrupt a confirmed enquiry. */ }
  }

  /* ---------- Attribution: capture the original campaign, never invent values ---------- */
  const KEYS = ("fbp fbc gclid gbraid wbraid fbclid ga_client_id session_id utm_source utm_medium utm_campaign utm_adgroup utm_term utm_content landing_page referrer " +
    "utm_id campaign_name ad_name adset_name campaign_id adset_id ad_id fb_campaign fb_ad fb_adset_name fb_adset_id fb_lead_id").split(" ");
  const STORE = "tlit_sale_attribution";
  const clean = v => String(v || "").replace(/[\u0000-\u001f\u007f]/g, "").slice(0, 500);
  const cookie = n => { try { const m = document.cookie.split(/;\s*/).find(x => x.startsWith(n + "=")); return m ? decodeURIComponent(m.slice(n.length + 1)) : ""; } catch { return ""; } };
  const safeUrl = v => { try { const u = new URL(v); return /^https?:$/.test(u.protocol) ? u.origin + u.pathname : ""; } catch { return ""; } };
  let saved = {};
  try { saved = JSON.parse(sessionStorage.getItem(STORE) || "{}") || {}; } catch {}
  const qp = new URLSearchParams(location.search);
  const fresh = KEYS.some(k => !["landing_page", "referrer"].includes(k) && qp.get(k));
  const attribution = Object.fromEntries(KEYS.map(k => [k, clean(qp.get(k) || (fresh ? "" : saved[k]))]));
  attribution.landing_page = safeUrl(attribution.landing_page) || safeUrl(location.href);
  attribution.referrer = safeUrl(attribution.referrer) || safeUrl(document.referrer) || "direct";
  function collect() {
    attribution.fbp = clean(cookie("_fbp")) || attribution.fbp;
    attribution.fbc = clean(cookie("_fbc")) || attribution.fbc;
    const ga = cookie("_ga").match(/^GA\d+\.\d+\.(\d+\.\d+)$/);
    if (ga) attribution.ga_client_id = ga[1];
    try { sessionStorage.setItem(STORE, JSON.stringify(attribution)); } catch {}
    return { ...attribution };
  }
  collect();

  /* ---------- Routing: where does Buy Now go? ---------- */
  const DIALS = [["+91","IN"],["+1","US/CA"],["+44","UK"],["+971","UAE"],["+966","SA"],["+974","QA"],["+965","KW"],["+968","OM"],["+973","BH"],["+65","SG"],["+61","AU"],["+64","NZ"],["+49","DE"],["+33","FR"],["+31","NL"],["+353","IE"],["+60","MY"],["+81","JP"],["+852","HK"],["+977","NP"],["+94","LK"],["+880","BD"],["+27","ZA"],["+234","NG"],["+254","KE"]];
  const isIndia = dial => dial === "+91";
  /* Note shown before payment: OK is the only button, and OK continues. Esc goes back without paying. */
  function accessNote(proceed) {
    let box = document.getElementById("access-note");
    if (!box) {
      box = document.createElement("dialog");
      box.id = "access-note";
      box.setAttribute("aria-labelledby", "access-note-title");
      box.innerHTML = `<h2 id="access-note-title">Important note on your access</h2>
        <p>Your Fusion instance and profile access are issued only to you, the registered learner. They may be used only by the authorised person who has been given the access.</p>
        <p>Please do not share your login details, instance or profile with anyone else.</p>
        <p>If we notice any suspicious activity, such as use by more than one person or sharing of the instance, Tech Leads IT reserves the right to take appropriate action, including suspending or withdrawing the access.</p>
        <p class="an-accept">By selecting OK, you confirm that you have read and accepted this note.</p>
        <button class="btn btn-green btn-lg btn-block" type="button" autofocus>OK</button>
        <p class="an-gst">Prices shown exclude GST. GST is added at payment.</p>`;
      document.body.appendChild(box);
    }
    if (typeof box.showModal !== "function") { window.alert(box.textContent.replace(/\s*OK\s*(?=Prices shown)/, "\n\n").replace(/\n\s+/g, "\n\n")); proceed(); return; }
    $("button", box).onclick = () => { box.close(); ev("access_note_accepted", {}); proceed(); };
    box.showModal();
  }

  function routeFor(courseKey, planKey, dial) {
    const c = SALE.courses[courseKey];
    if (!c || c.enquiryOnly) return null;
    if (c.razorpay) {
      const slug = c.razorpay[planKey][isIndia(dial) ? "gst" : "nogst"];
      return { url: SALE.razorpayBase + slug, coupon: "", region: isIndia(dial) ? "India (amount + GST)" : "International (amount only)" };
    }
    const coupon = c.coupons[planKey];
    // The payment page reads the coupon from the end of the link (base64), so it is applied automatically.
    return { url: c.payUrl + "/" + btoa(coupon), coupon, region: isIndia(dial) ? "India" : "International" };
  }
  window.TLIT_ROUTE = routeFor; // exposed for testing

  /* ---------- Lead delivery hooks (no network unless leadEndpoint is set) ---------- */
  function emit(type, detail) {
    const payload = { type, at: new Date().toISOString(), ...detail, tracking: collect() };
    document.dispatchEvent(new CustomEvent("tlit:" + type, { detail: payload }));
    try {
      (window.dataLayer = window.dataLayer || []).push({ event: "tlit_" + type, course: detail.course, plan: detail.plan, mode: detail.mode });
    } catch { /* Analytics must not interrupt the form. */ }
    if (SALE.leadEndpoint) {
      try { fetch(SALE.leadEndpoint, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload), keepalive: true }).catch(() => {}); } catch {}
    }
  }

  /* Funnel events for tracking.js (no network here; tracking.js decides where they go) */
  function ev(type, detail) { try { document.dispatchEvent(new CustomEvent("tlit:" + type, { detail: Object.assign({ at: new Date().toISOString() }, detail) })); } catch {} }
  window.TLIT_ATTR = collect;

  /* ---------- Form component (used inline in the hero and inside the dialog) ---------- */
  let uid = 0;
  function createForm(mount) {
    const id = "f" + (++uid);
    const S = { step: 1, mode: saleOpen() ? "buy" : "enquire", course: "", plan: "essential", name: "", dial: "+91", phone: "", email: "", consent: false };
    const journey = [];
    const fieldsEntered = new Set();
    function record(event, value = "") {
      // Keep room for the steps after submission, even if the visitor tries several CTAs.
      if (journey.length >= (S.journeyToken ? 40 : 16)) return;
      journey.push({ event, value, at: Math.floor(Date.now() / 1000) });
      const url = window.tlitScmSale?.journey;
      if (!url || !S.journeyToken) return;
      fetch(url, {
        method: "POST", credentials: "same-origin", keepalive: true,
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ receipt: S.receipt, token: S.journeyToken, events: journey })
      }).catch(() => {});
    }
    const courseOptions = Object.entries(SALE.courses).map(([k, c]) => `<option value="${k}">${c.name}${c.enquiryOnly ? " (fee on enquiry)" : ""}</option>`).join("");
    const dialOptions = DIALS.map(([d, n]) => `<option value="${d}">${n} ${d}</option>`).join("");

    const TITLES = {
      buy: ["Claim your year-end price", "Share your details, then pick your plan. It takes under a minute."],
      enquire: ["Get the fee and access details", "Share your details and we will help you choose the right course and plan."]
    };

    function stepsDots() { return ""; }

    function renderStep1() {
      const [t, s] = TITLES[S.mode];
      mount.innerHTML = `<form class="lead-form" novalidate>
        ${stepsDots()}
        <h2 class="f-title" tabindex="-1">${t}</h2>
        <p class="f-sub">${s}</p>
        <div class="field" data-f="name"><label for="${id}-name">Full name</label><input id="${id}-name" name="name" autocomplete="name" placeholder="Your full name" value=""><p class="err" role="alert"></p></div>
        <div class="field" data-f="phone"><label for="${id}-phone">Mobile number</label>
          <div class="phone-row"><select id="${id}-dial" name="dial" aria-label="Country code" autocomplete="tel-country-code">${dialOptions}</select>
          <input id="${id}-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="98765 43210"></div><p class="err" role="alert"></p></div>
        <div class="field" data-f="course"><label for="${id}-course">Course</label><select id="${id}-course" name="course"><option value="">Select your course</option>${courseOptions}</select><p class="err" role="alert"></p></div>
        <div class="field" data-f="email"><label for="${id}-email">Email</label><input id="${id}-email" name="email" type="email" autocomplete="email" placeholder="you@example.com"><p class="err" role="alert"></p></div>
        <div class="field" data-f="consent"><label class="check" for="${id}-consent"><input id="${id}-consent" type="checkbox" name="consent"><span>Tech Leads IT may contact me about this enquiry. I have read the <a href="/privacy-policy/" target="_blank" rel="noopener">Privacy Policy</a>.</span></label><p class="err" role="alert"></p></div>
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
        <p class="err save-err" role="alert" style="display:block;margin:0 0 10px"></p>
        <button class="btn btn-green btn-lg btn-block" type="submit">${!saleOpen() ? "Send my enquiry" : S.mode === "buy" ? "Steal This Deal" : "Next: see plans and fees"} <svg class="ic"><use href="#i-arrow"/></svg></button>
        <p class="form-tag">${saleOpen() ? "Offer closes " + SALE.saleEndLabel : "The year-end offer has ended"}</p>
        <p class="legal">Prices exclude GST. <a href="/terms-and-conditions/" target="_blank" rel="noopener">Terms</a> · <a href="/refund-cancellation-policy/" target="_blank" rel="noopener">Refund Policy</a></p>
      </form>`;
      const f = $("form", mount);
      let started = false;
      f.addEventListener("focusin", () => {
        if (started) return;
        started = true;
        record("form_started", mount.dataset.formMount);
        ev("form_start", { location: mount.dataset.formMount || "form", mode: S.mode, course: S.course || "" });
      });
      f.elements.name.value = S.name; f.elements.dial.value = S.dial; f.elements.phone.value = S.phone;
      f.elements.course.value = S.course; f.elements.email.value = S.email; f.elements.consent.checked = S.consent;
      f.addEventListener("submit", e => { e.preventDefault(); submitStep1(f); });
      f.elements.phone.addEventListener("input", () => splitTypedDial(f));
      f.addEventListener("input", e => {
        const fld = e.target.closest(".field");
        if (fld) setErr(fld, "");
        const field = e.target;
        if (fld && !fieldsEntered.has(field.name) && (field.type === "checkbox" ? field.checked : field.value.trim())) {
          fieldsEntered.add(field.name);
          record("field", field.name);
        }
      });
    }

    // If someone types "+91 98765..." in the number box, move the code to the selector.
    function splitTypedDial(f) {
      const v = f.elements.phone.value.trim();
      if (!v.startsWith("+")) return;
      const digits = v.replace(/[^\d+]/g, "");
      const hit = DIALS.map(d => d[0]).sort((a, b) => b.length - a.length).find(d => digits.startsWith(d));
      if (hit) { f.elements.dial.value = hit; f.elements.phone.value = digits.slice(hit.length); }
    }

    function setErr(fld, msg) {
      fld.classList.toggle("bad", !!msg);
      $(".err", fld).textContent = msg;
      const inp = $("input,select", fld);
      if (inp) inp.setAttribute("aria-invalid", msg ? "true" : "false");
    }

    function submitStep1(f) {
      const v = {
        name: f.elements.name.value.trim(), dial: f.elements.dial.value,
        phone: f.elements.phone.value.replace(/[\s()-]/g, ""), course: f.elements.course.value,
        email: f.elements.email.value.trim(), consent: f.elements.consent.checked
      };
      const errors = {};
      if (v.name.length < 2) errors.name = "Please enter your full name.";
      const digits = v.phone.replace(/\D/g, "");
      if (isIndia(v.dial)) { if (!/^[6-9]\d{9}$/.test(digits)) errors.phone = "Enter a valid 10-digit Indian mobile number."; }
      else if (digits.length < 6 || digits.length > 14) errors.phone = "Enter a valid mobile number for the selected country.";
      if (!v.course) errors.course = "Please choose a course.";
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.email)) errors.email = "Please enter a valid email address.";
      if (!v.consent) errors.consent = "Please tick to continue.";
      $$(".field", f).forEach(fld => setErr(fld, errors[fld.dataset.f] || ""));
      const first = Object.keys(errors)[0];
      if (first) { $(`[data-f="${first}"] input,[data-f="${first}"] select`, f).focus(); return; }
      // Overseas numbers are often typed with a trunk 0, which the server rejects after the country code.
      Object.assign(S, v, { phone: isIndia(v.dial) ? digits : digits.replace(/^0+/, "") });
      const proceed = () => {
        emit("lead", { mode: S.mode, name: S.name, phone: S.dial + S.phone, email: S.email, course: S.course, courseName: SALE.courses[S.course].name, receipt: S.receipt || "" });
        if (SALE.courses[S.course].enquiryOnly || !saleOpen()) { S.step = 3; return render(); }
        S.step = 2; render();
      };
      // On WordPress the page injects window.tlitScmSale. The lead is saved in the
      // Conversation Bridge first, and the next step opens only after it is stored.
      const cfg = window.tlitScmSale;
      // Save again whenever the details or course changed since the last saved lead.
      const key = JSON.stringify([S.name, S.dial, S.phone, S.email, S.course]);
      if (!cfg || !cfg.submit || (S.receipt && S.savedKey === key)) return proceed();
      // A request ID belongs to one set of details; the server refuses a reused ID with different ones.
      if (S.sentKey !== key) { S.sentKey = key; S.rid = ""; }
      const btn = $("button[type=submit]", f), errEl = $(".save-err", f), label = btn.innerHTML;
      if (btn.disabled) return;
      btn.disabled = true; btn.textContent = "Saving your details…"; errEl.textContent = "";
      try { S.rid = S.rid || crypto.randomUUID(); } catch { S.rid = S.rid || "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, c => { const r = Math.random() * 16 | 0; return (c === "x" ? r : (r & 3 | 8)).toString(16); }); }
      const source = mount.closest("dialog") ? "popup" : "inline";
      const submittedCourse = S.course;
      fetch(cfg.submit, {
        method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          registrationId: S.rid, intent: "sale", source, pageSlug: cfg.pageSlug,
          name: S.name, phone: S.dial + S.phone, email: S.email, course: SALE.courses[submittedCourse].short,
          consent: S.consent === true, website: f.elements.website.value, recordJourney: !!cfg.journey,
          tracking: typeof window.TLITAttribution?.collect === "function" ? window.TLITAttribution.collect() : collect()
        })
      }).then(r => r.json().then(j => ({ ok: r.ok && j && j.success === true && j.registrationId === S.rid && /^LP-[1-9]\d*$/.test(j.receipt || ""), j })))
        .then(res => {
          if (!res.ok) { btn.disabled = false; btn.innerHTML = label; errEl.textContent = (res.j && res.j.message) || "We could not save your details. Please try again."; return; }
          S.receipt = res.j.receipt;
          S.journeyToken = res.j.journeyToken;
          S.savedKey = key;
          // Count one ad conversion per phone number, not one per correction or course change.
          if (S.savedPhone !== S.dial + S.phone) trackConfirmedLead(S.receipt, source, submittedCourse);
          S.savedPhone = S.dial + S.phone;
          record("details_saved");
          proceed();
        })
        .catch(() => { btn.disabled = false; btn.innerHTML = label; errEl.textContent = "We could not save your details. Check your connection and try again."; });
    }

    function planCard(key) {
      const p = SALE.plans[key], c = SALE.courses[S.course];
      const detail = c.videoOnly ? "1 year of class videos" : `1 year of class videos, lifetime study material, ${p.instance} of Fusion instance`;
      return `<label class="plan-opt"><input type="radio" name="plan" value="${key}" ${S.plan === key ? "checked" : ""}><b>${p.label}</b><span class="pp">${inr(p.price)} <small>+ GST</small></span><span class="d">${detail}</span></label>`;
    }

    function renderStep2() {
      const c = SALE.courses[S.course], vo = !!c.videoOnly;
      if (vo) S.plan = "essential";
      mount.innerHTML = `<form class="lead-form" novalidate>
        ${stepsDots()}
        <h2 class="f-title" tabindex="-1">Your year-end price</h2>
        <p class="f-sub">${c.name}. ${vo ? "70 hours of recorded live classes with 1 year of access to the class videos, the LMS and the mobile app. This course includes the class videos only, with no study material or Fusion instance." : "70 hours of recorded live classes, 1 year of access to the class videos, lifetime Google Drive study material, the LMS and the mobile app."}</p>
        <div class="plan-pick"><div class="plan-opt" style="padding-left:16px;border-color:var(--blue);background:var(--sky)"><b>${SALE.plans.essential.label === "Essential" ? "Self-paced course" : SALE.plans.essential.label}</b><span class="pp">${inr(SALE.plans.essential.price)} <small>+ GST</small></span><span class="d">${vo ? "1 year of class videos" : `1 year of videos, ${SALE.plans.essential.instance} of Fusion instance`}</span></div></div>
        ${vo ? "" : `<label class="upgrade"><input type="checkbox" name="upgrade" ${S.plan === "premium" ? "checked" : ""}><span><b>Need 5 months of Fusion instance?</b> Extend your practice time for ${inr(SALE.plans.premium.price)} + GST.</span></label>`}
        <div data-pay></div>
        <button class="btn btn-green btn-lg btn-block" type="submit" data-pay-btn>Select plan &amp; continue to payment <svg class="ic"><use href="#i-arrow"/></svg></button>
        <button class="link-btn" type="button" data-decide>Not ready to pay? Send me the details instead</button>
        <button class="link-btn" type="button" data-back>Back to my details</button>
        <p class="form-tag">Offer closes ${SALE.saleEndLabel}</p>
      </form>`;
      const f = $("form", mount);
      ev("plan_view", { location: mount.dataset.formMount || "form", course: S.course, plan: S.plan });
      record("plans_viewed");
      const paint = () => {
        const r = routeFor(S.course, S.plan, S.dial);
        const box = $("[data-pay]", f);
        const where = isIndia(S.dial) ? "Paying from India" : "Paying from outside India";
        box.innerHTML = (r.coupon ? `<div class="coupon"><div><small>Your coupon</small><code>${r.coupon}</code></div><button type="button" data-copy>Copy</button></div>
          <p class="pay-note">Your coupon is applied automatically on the payment page. If you do not see it there, paste the code above (it is also copied for you). ${where}. Prices exclude GST.</p>`
          : `<p class="pay-note">Your year-end price of ${inr(SALE.plans[S.plan].price)} is built into the secure payment link. ${isIndia(S.dial) ? "GST is included on the payment page for payments from India." : "You will use our international payment link, with the amount only."}</p>`);
        const cp = $("[data-copy]", box);
        if (cp) cp.addEventListener("click", () => copyText(r.coupon).then(ok => { cp.textContent = ok ? "Copied" : "Select and copy"; ev("coupon_copied", { course: S.course, plan: S.plan, coupon: r.coupon, ok: !!ok, method: "button" }); }));
      };
      paint();
      S.plan = S.plan === "premium" ? "premium" : "essential";
      const upg = $("input[name=upgrade]", f); if (upg) upg.addEventListener("change", e => { S.plan = e.target.checked ? "premium" : "essential"; record("plan_selected", S.plan); paint(); const rr = routeFor(S.course, S.plan, S.dial); ev("plan_selected", { course: S.course, plan: S.plan, price: SALE.plans[S.plan].price, coupon: rr.coupon || "", source: "upgrade_toggle" }); });
      f.addEventListener("submit", e => {
        e.preventDefault();
        const btn = $("[data-pay-btn]", f);
        ev("access_note_view", { course: S.course, plan: S.plan });
        accessNote(() => {
          const r = routeFor(S.course, S.plan, S.dial);
          btn.disabled = true; btn.textContent = "Opening secure payment…";
          record("checkout_clicked", S.plan);
          ev("plan_selected", { course: S.course, plan: S.plan, price: SALE.plans[S.plan].price, coupon: r.coupon || "", source: "continue" });
          emit("checkout", { mode: S.mode, name: S.name, phone: S.dial + S.phone, email: S.email, course: S.course, courseName: SALE.courses[S.course].name, plan: S.plan, coupon: r.coupon, region: r.region, paymentUrl: r.url });
          (r.coupon ? copyText(r.coupon).then(ok => { ev("coupon_copied", { course: S.course, plan: S.plan, coupon: r.coupon, ok: !!ok, method: "auto" }); }) : Promise.resolve()).finally(() => setTimeout(() => location.assign(r.url), 350));
        });
      });
      $("[data-decide]", f).addEventListener("click", () => { record("decide_later"); emit("enquiry", { mode: "enquire", course: S.course, plan: S.plan }); S.step = 3; render(); });
      $("[data-back]", f).addEventListener("click", () => { record("details_reopened"); S.step = 1; render(); });
    }

    function renderDone() {
      record("enquiry_confirmed");
      const c = SALE.courses[S.course];
      const closed = !saleOpen();
      mount.innerHTML = `<div class="lead-form done"><div class="ok"><svg class="ic"><use href="#i-check"/></svg></div>
        <h2 class="f-title" tabindex="-1">Thank you, <span data-n></span></h2>
        <p>${closed ? "The year-end offer has ended, but we have noted your interest in" : "We have noted your interest in"} <b data-c></b>. ${c.enquiryOnly ? "We will share the fee and access details for this course." : "Your fee and access details are on the way."}</p>
        ${!closed && !c.enquiryOnly ? `<p class="pay-note" style="margin-top:12px">Ready now? You can still claim the year-end price before ${SALE.saleEndLabel}.</p><button class="btn btn-green btn-block" type="button" data-again>Choose my plan</button>` : ""}
      </div>`;
      $("[data-n]", mount).textContent = S.name.split(" ")[0];
      $("[data-c]", mount).textContent = c.name;
      const again = $("[data-again]", mount);
      if (again) again.addEventListener("click", () => { S.step = 2; render(); });
    }

    function render() {
      if (S.step === 1) renderStep1(); else if (S.step === 2) renderStep2(); else renderDone();
      const h = $(".f-title", mount); if (h && api.userDriven) h.focus({ preventScroll: true });
    }

    const api = {
      userDriven: false,
      closed() { if (S.journeyToken) record("dialog_closed"); },
      set(mode, course, plan, location) {
        if (/^[a-z0-9_-]{1,52}$/.test(location)) record("cta", location);
        S.mode = mode || S.mode;
        if (course) S.course = course;
        if (plan) S.plan = plan;
        if (S.step === 3) S.step = 1;
        if (S.step === 2 && !S.course) S.step = 1;
        render();
      },
      focusFirst() { const i = $("input,select", mount); if (i) i.focus({ preventScroll: true }); }
    };
    render();
    return api;
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text).then(() => true, () => false);
    try {
      const ta = document.createElement("textarea"); ta.value = text; ta.setAttribute("readonly", ""); ta.style.cssText = "position:fixed;top:-100px;opacity:0";
      document.body.appendChild(ta); ta.select(); const ok = document.execCommand("copy"); ta.remove(); return Promise.resolve(!!ok);
    } catch { return Promise.resolve(false); }
  }

  /* ---------- Wiring ---------- */
  const hero = createForm($('[data-form-mount="hero"]'));
  const dlg = $("#lead-dialog");
  const dialogForm = createForm($('[data-form-mount="dialog"]'));
  dlg.addEventListener("close", () => dialogForm.closed());

  document.addEventListener("click", e => {
    const t = e.target.closest("[data-open]");
    if (t) {
      const mode = t.dataset.open === "buy" ? "buy" : "enquire";
      const host = t.closest(".mobile-bar") ? "mobile_bar" : t.closest("header") ? "header" : t.closest("footer") ? "footer" : (t.closest("section") || {}).id || t.closest("section")?.className.split(" ")[0] || "page";
      ev("cta_click", { mode, course: t.dataset.course || "", plan: t.dataset.plan || "", location: host, label: (t.textContent || "").trim().slice(0, 40) });
      const inHero = !!t.closest(".hero");
      if (inHero) {
        hero.userDriven = true;
        hero.set(mode, t.dataset.course, t.dataset.plan, host);
        $("#hero-form").scrollIntoView({ behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth", block: "start" });
        setTimeout(() => hero.focusFirst(), 450);
      } else {
        dialogForm.userDriven = true;
        dialogForm.set(mode, t.dataset.course, t.dataset.plan, host);
        if (typeof dlg.showModal === "function") dlg.showModal(); else dlg.setAttribute("open", "");
        dialogForm.focusFirst();
      }
      return;
    }
    if (e.target.closest("[data-close]") || e.target === dlg) { dlg.close ? dlg.close() : dlg.removeAttribute("open"); }
  });

  /* ---------- Countdown ---------- */
  const cd = { d: $('[data-cd="d"]'), h: $('[data-cd="h"]'), m: $('[data-cd="m"]'), s: $('[data-cd="s"]') };
  const label = $(".cd-label");
  function tick() {
    const left = Math.max(0, Math.floor((endMs - nowMs()) / 1000));
    if (left === 0) { label.textContent = "The year-end offer has ended"; $("[data-countdown]").hidden = true; return; }
    const p = n => String(n).padStart(2, "0");
    cd.d.textContent = p(Math.floor(left / 86400)); cd.h.textContent = p(Math.floor(left / 3600) % 24);
    cd.m.textContent = p(Math.floor(left / 60) % 60); cd.s.textContent = p(left % 60);
    setTimeout(tick, 1000);
  }
  tick();

  /* ---------- Ticker, menu, mobile bar ---------- */
  const track = $(".ticker-track");
  if (track) { const set = $(".ticker-set", track); track.append(set.cloneNode(true)); }

  const menuBtn = $(".menu-btn"), nav = $("#main-nav");
  menuBtn.addEventListener("click", () => {
    const open = nav.classList.toggle("open");
    menuBtn.setAttribute("aria-expanded", String(open));
  });
  nav.addEventListener("click", e => { if (e.target.closest("a")) { nav.classList.remove("open"); menuBtn.setAttribute("aria-expanded", "false"); } });

  const bar = $(".mobile-bar"), heroEl = $(".hero");
  if ("IntersectionObserver" in window) {
    new IntersectionObserver(([en]) => bar.classList.toggle("show", !en.isIntersecting), { threshold: 0 }).observe(heroEl);
  } else bar.classList.add("show");
})();
