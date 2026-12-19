/* Tech Leads IT funnel tracking. One place for every tracking event on the sale page.
   - app.js raises plain "tlit:*" DOM events. This file turns them into named funnel events.
   - Each event goes to: window.dataLayer (no personal data), a "tlit:track" DOM event (full payload),
     and, if TLIT_SALE.tracking.endpoint is set, a first-party POST (WordPress). Nothing leaves the browser until then.
 */
(function () {
  "use strict";
  var SALE = window.TLIT_SALE || {}, CFG = SALE.tracking || {};

  function rid() {
    try { if (crypto.randomUUID) return crypto.randomUUID(); } catch (e) {}
    return "e" + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
  }
  var sid = "";
  try { sid = sessionStorage.getItem("tlit_sid") || ""; if (!sid) { sid = rid(); sessionStorage.setItem("tlit_sid", sid); } } catch (e) { sid = rid(); }

  var AUDIENCE = {
    cta_click: "cta_clicked", form_start: "form_started", step1_complete: "lead_captured", plan_view: "plan_viewed",
    plan_selected: "plan_selected", coupon_copied: "coupon_copied", payment_redirect: "payment_redirected",
    decided_later: "lead_no_payment", form_abandon: "form_abandoned"
  };
  var HAS_LEAD = { step1_complete: 1, plan_view: 1, plan_selected: 1, coupon_copied: 1, payment_redirect: 1, decided_later: 1, form_abandon: 1 };
  var st = { stage: "visit", filled: {}, lead: null, started: false, done: false, abandoned: {}, loc: "", course: "", plan: "" };

  function post(p) {
    if (!CFG.endpoint) return;
    var body = JSON.stringify(p);
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(CFG.endpoint, new Blob([body], { type: "application/json" }))) return;
    } catch (e) {}
    try { fetch(CFG.endpoint, { method: "POST", headers: { "Content-Type": "application/json" }, body: body, keepalive: true, credentials: "same-origin" }).catch(function () {}); } catch (e) {}
  }

  function send(name, d) {
    d = d || {};
    var attr = {}; try { attr = window.TLIT_ATTR ? window.TLIT_ATTR() : {}; } catch (e) {}
    var p = { event: name, event_id: rid(), session_id: sid, at: new Date().toISOString(), audience: AUDIENCE[name] || name,
      stage: st.stage, page: location.origin + location.pathname, offer_status: document.documentElement.getAttribute("data-sale") || "open" };
    for (var k in d) if (Object.prototype.hasOwnProperty.call(d, k) && k !== "at") p[k] = d[k];
    if (!p.course) p.course = st.course; if (!p.plan) p.plan = st.plan; if (!p.location) p.location = st.loc;
    if (HAS_LEAD[name] && st.lead) p.lead = st.lead;
    p.attribution = attr;
    // dataLayer: no personal data
    try {
      (window.dataLayer = window.dataLayer || []).push({ event: "tlit_" + name, event_id: p.event_id, session_id: sid, audience: p.audience, stage: p.stage,
        course: p.course || "", plan: p.plan || "", price: p.price || "", coupon: p.coupon || "", form_location: p.location || "", region: p.region || "" });
    } catch (e) {}
    try { document.dispatchEvent(new CustomEvent("tlit:track", { detail: p })); } catch (e) {}
    post(p);
  }

  function on(type, fn) { document.addEventListener("tlit:" + type, function (e) { fn(e.detail || {}); }); }

  on("cta_click", function (d) { send("cta_click", d); });
  on("form_start", function (d) {
    st.started = true; st.stage = "form_started"; st.loc = d.location || st.loc; if (d.course) st.course = d.course;
    send("form_start", d);
  });
  on("lead", function (d) {
    st.lead = { name: d.name || "", phone: d.phone || "", email: d.email || "" };
    st.stage = "step1_complete"; st.course = d.course || st.course;
    send("step1_complete", { course: d.course, course_name: d.courseName, mode: d.mode, fields_filled: ["name", "phone", "course"].concat(d.email ? ["email"] : [], ["consent"]) });
  });
  on("plan_view", function (d) { st.stage = "plan_viewed"; st.course = d.course || st.course; st.plan = d.plan || st.plan; send("plan_view", d); });
  on("plan_selected", function (d) { st.stage = "plan_selected"; st.plan = d.plan || st.plan; send("plan_selected", d); });
  on("coupon_copied", function (d) { st.stage = "coupon_copied"; send("coupon_copied", d); });
  on("checkout", function (d) {
    st.stage = "payment_redirect"; st.done = true;
    send("payment_redirect", { course: d.course, course_name: d.courseName, plan: d.plan, coupon: d.coupon, region: d.region, payment_url: d.paymentUrl });
  });
  on("enquiry", function (d) { st.stage = "decided_later"; st.done = true; send("decided_later", d); });

  // which fields were touched (names only, never values) for the abandon event
  document.addEventListener("input", function (e) {
    var el = e.target; if (!el || !el.closest || !el.closest(".lead-form") || !el.name) return;
    if (el.type === "checkbox") st.filled[el.name] = !!el.checked; else st.filled[el.name] = String(el.value || "").trim().length > 0;
  }, true);

  function abandon() {
    if (!st.started || st.done || st.abandoned[st.stage]) return;
    st.abandoned[st.stage] = true;
    var f = Object.keys(st.filled).filter(function (k) { return st.filled[k] && k !== "dial"; });
    send("form_abandon", { last_stage: st.stage, fields_filled: f });
  }
  document.addEventListener("visibilitychange", function () { if (document.visibilityState === "hidden") abandon(); });
  window.addEventListener("pagehide", abandon);
})();
