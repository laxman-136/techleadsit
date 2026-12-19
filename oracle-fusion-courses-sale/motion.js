(() => {
  "use strict";
  const reduce = matchMedia("(prefers-reduced-motion: reduce)").matches;
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  /* Marquees: clone the group once so the loop is seamless, then start it */
  $$(".marquee").forEach(m => {
    if (reduce) return;
    const g = m.querySelector(".marquee-group");
    if (!g) return;
    const c = g.cloneNode(true);
    c.setAttribute("aria-hidden", "true");
    c.querySelectorAll("a,button").forEach(x => x.setAttribute("tabindex", "-1"));
    const track = document.createElement("div");
    track.className = "marquee-track";
    g.replaceWith(track); track.append(g, c);
    const w = g.scrollWidth || 1200;
    const pxPerSec = m.classList.contains("marquee-logos") ? 55 : 42;
    track.style.setProperty("--dur", Math.max(20, w / pxPerSec) + "s");
    m.classList.add("ready");
  });


  /* Reviews: clamp long text and offer Read more (no outbound links) */
  const markMore = () => $$(".review-card").forEach(card => {
    const q = card.querySelector("blockquote"), foot = card.querySelector(".rc-foot");
    if (!q || !foot || card.dataset.more) return;
    card.dataset.more = "1";
    if (q.scrollHeight <= q.clientHeight + 2) return;
    const b = document.createElement("button");
    b.type = "button"; b.className = "rc-more"; b.textContent = "Read more"; b.setAttribute("aria-expanded", "false");
    foot.append(b);
  });
  document.addEventListener("click", e => {
    const b = e.target.closest(".rc-more"); if (!b) return;
    const card = b.closest(".review-card"), open = card.classList.toggle("open");
    b.textContent = open ? "Show less" : "Read more"; b.setAttribute("aria-expanded", String(open));
    const m = card.closest(".marquee"); if (m) m.classList.toggle("hold", !!m.querySelector(".review-card.open"));
  });
  (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(() => setTimeout(markMore, 60));

  /* Scroll reveal: only hide what is below the fold, so nothing flashes */
  const targets = $$(".reveal");
  if (reduce || !("IntersectionObserver" in window)) return runCounters(true);
  const vh = innerHeight;
  const io = new IntersectionObserver(es => es.forEach(e => {
    if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); if (e.target.querySelector("[data-count]")) runCounters(false, e.target); }
  }), { threshold: .14, rootMargin: "0px 0px -6% 0px" });
  targets.forEach(t => {
    const r = t.getBoundingClientRect();
    if (r.top < vh * .92) { t.classList.add("in"); if (t.querySelector("[data-count]")) runCounters(false, t); return; }
    t.classList.add("pre");
    $$(":scope > *", t).forEach((k, i) => k.style.setProperty("--i", i));
    io.observe(t);
  });

  /* Count-up for the stat numbers */
  function runCounters(instant, root = document) {
    $$("[data-count]", root).forEach(el => {
      if (el.dataset.done) return; el.dataset.done = "1";
      const end = +el.dataset.count, suf = el.dataset.suffix || "";
      const fmt = n => n.toLocaleString("en-IN") + suf;
      el.textContent = fmt(end); return; /* no count-up animation */
      if (instant) { el.textContent = fmt(end); return; }
      const t0 = performance.now(), dur = 1400;
      const step = t => { const p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3); el.textContent = fmt(Math.round(end * e)); if (p < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    });
  }
})();


/* Phones: long card lists scroll sideways in a loop. Swipe works; it drifts on its own and pauses while touched. */
(function () {
  var phone = matchMedia("(max-width:700px)");
  var reduce = matchMedia("(prefers-reduced-motion:reduce)");
  var IDLE = 2600; /* drift speed (px/s) comes from data-hloop-speed on each list; no attribute means swipe only */
  var items = [];

  function build(el) {
    var kids = Array.prototype.slice.call(el.children);
    function mk(k) {
      var c = k.cloneNode(true);
      c.setAttribute("aria-hidden", "true"); c.setAttribute("data-clone", "");
      c.querySelectorAll("a,button,input,select,textarea,summary").forEach(function (x) { x.setAttribute("tabindex", "-1"); });
      return c;
    }
    var before = kids.map(mk), after = kids.map(mk);
    before.forEach(function (c) { el.insertBefore(c, kids[0]); });
    after.forEach(function (c) { el.appendChild(c); });
    var st = { speed: parseFloat(el.getAttribute("data-hloop-speed")) || 0, el: el, kids: kids, before: before, after: after, pos: 0, last: 0, touch: false, stamp: 0, seen: false, W: 0 };
    function measure() { st.W = kids[0].offsetLeft - before[0].offsetLeft; return st.W; }
    requestAnimationFrame(function () { measure(); el.scrollLeft = st.pos = st.W; });
    el.addEventListener("scroll", function () {
      if (Math.abs(el.scrollLeft - st.pos) > 2) { st.pos = el.scrollLeft; st.stamp = performance.now(); }
      var W = st.W; if (!W) return;
      if (el.scrollLeft >= 2 * W) { el.scrollLeft -= W; st.pos = el.scrollLeft; }
      else if (el.scrollLeft <= 1) { el.scrollLeft += W; st.pos = el.scrollLeft; }
    }, { passive: true });
    function hold() { st.touch = true; st.stamp = performance.now(); }
    function free() { st.touch = false; st.stamp = performance.now(); }
    el.addEventListener("touchstart", hold, { passive: true });
    el.addEventListener("touchend", free, { passive: true });
    el.addEventListener("touchcancel", free, { passive: true });
    el.addEventListener("pointerdown", hold, { passive: true });
    el.addEventListener("pointerup", free, { passive: true });
    el.addEventListener("focusin", hold);
    el.addEventListener("focusout", free);
    if ("IntersectionObserver" in window) {
      new IntersectionObserver(function (es) { st.seen = es[0].isIntersecting; }).observe(el);
    } else { st.seen = true; }
    return st;
  }

  function tick(t) {
    items.forEach(function (st) {
      var dt = st.last ? Math.min(t - st.last, 64) : 16; st.last = t;
      if (!st.seen || st.touch || document.hidden || !st.W) return;
      if (t - st.stamp < IDLE) return;
      if (document.querySelector("dialog[open]")) return;
      if (!st.speed) return;
      st.pos += st.speed * dt / 1000;
      if (st.pos >= 2 * st.W) st.pos -= st.W;
      st.el.scrollLeft = st.pos;
    });
    requestAnimationFrame(tick);
  }

  function enable() {
    if (items.length || reduce.matches) return;
    document.querySelectorAll("[data-hloop]").forEach(function (el) { items.push(build(el)); });
    requestAnimationFrame(tick);
  }
  function disable() {
    items.forEach(function (st) { st.before.concat(st.after).forEach(function (c) { c.remove(); }); st.el.scrollLeft = 0; });
    items = [];
  }
  function sync() { if (phone.matches) enable(); else disable(); }
  (phone.addEventListener ? phone.addEventListener("change", sync) : phone.addListener(sync));
  if (document.readyState === "complete") sync(); else addEventListener("load", sync);
})();
