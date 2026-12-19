/* After the sale end time the page keeps working as an enquiry page: price, coupons and payment buttons give way to "get the current fee".
   Loaded in the head so the ended look is applied before the page paints. Uses the same clock rule as app.js. */
(function () {
  "use strict";
  var SALE = window.TLIT_SALE; if (!SALE) return;
  var end = Date.parse(SALE.saleEnd);
  function now() {
    if (/^(localhost|127\.0\.0\.1)$/.test(location.hostname)) {
      var p = new URLSearchParams(location.search).get("preview_now");
      if (p && !isNaN(Date.parse(p))) return Date.parse(p);
    }
    return Date.now();
  }
  var root = document.documentElement;
  var ENDED_TICKER = [
    "<b>The year-end offer has ended</b> · ask for the current fee",
    "Get the <b>current fee</b> and access details for any course",
    "<b>70 hours</b> of real recorded live classes",
    "Trainers with <b>18+ years</b> in the industry",
    "<b>1 year</b> of access to the recorded live classes on LMS and mobile app",
    "<b>Lifetime</b> access to Google Drive study material",
    "Practise on a real <b>Fusion instance</b>",
    "Share your details. <b>We will send you the fee.</b>"
  ];

  function label(btn, text) {
    var n = btn.firstChild;
    while (n && !(n.nodeType === 3 && n.nodeValue.trim())) n = n.nextSibling;
    if (n) n.nodeValue = text + (btn.querySelector("svg") ? " " : ""); else btn.textContent = text;
  }

  function apply() {
    if (root.getAttribute("data-applied") === "ended") return;
    root.setAttribute("data-applied", "ended"); root.setAttribute("data-sale", "ended");
    document.title = "Oracle Fusion Self-Paced Courses | Tech Leads IT";
    Array.prototype.forEach.call(document.querySelectorAll('[data-open="buy"]'), function (b) {
      b.setAttribute("data-open", "enquire"); b.removeAttribute("data-plan"); label(b, "Get the current fee");
    });
    Array.prototype.forEach.call(document.querySelectorAll(".ticker-set"), function (ul) {
      ul.innerHTML = ENDED_TICKER.map(function (t) { return "<li>" + t + "</li>"; }).join("");
    });
    var sr = document.querySelector(".ticker .sr-only");
    if (sr) sr.textContent = "The year-end offer ended on 31 December 2026. Ask for the current fee.";
    var tk = document.querySelector(".ticker"); if (tk) tk.setAttribute("aria-label", "Course highlights");
  }

  if (now() >= end) {
    root.setAttribute("data-sale", "ended");
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", apply); else apply();
  } else {
    root.setAttribute("data-sale", "open");
    var ms = end - now();
    if (ms > 0 && ms < 2147000000) setTimeout(function () { if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", apply); else apply(); }, ms + 50);
  }
})();
