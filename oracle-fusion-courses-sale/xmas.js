/* Christmas extras: bell sound for the phone Santa. The visuals are pure CSS (see site.css v17). */
(function () {
  "use strict";
  var root = document.documentElement;
  if (!root.classList.contains("xmas")) return;
  var tap = document.querySelector(".xsanta-tap"), toggle = document.querySelector(".xsound");
  if (!tap || !toggle) return;
  var muted = false, unlocked = false, ctx = null;
  try { muted = localStorage.getItem("xmas_mute") === "1"; } catch (e) {}

  function audio() {
    var C = window.AudioContext || window.webkitAudioContext;
    if (!C) return null;
    if (!ctx) { try { ctx = new C(); } catch (e) { return null; } }
    if (ctx.state === "suspended") { try { ctx.resume(); } catch (e) {} }
    return ctx;
  }
  // A short shake of sleigh bells, made from a few bright tones. No recorded or copyrighted audio.
  function jingle(force) {
    if (document.hidden || (muted && !force) || (!unlocked && !force)) return;
    var c = audio(); if (!c) return;
    var base = [1318.5, 1568, 1760, 2093, 2349.3], t = c.currentTime + 0.03;
    for (var i = 0; i < 9; i++) {
      var f = base[Math.floor(Math.random() * base.length)], at = t + i * 0.105 + Math.random() * 0.02;
      [1, 2.76].forEach(function (mul, k) {
        var o = c.createOscillator(), g = c.createGain();
        o.type = "sine"; o.frequency.value = f * mul;
        g.gain.setValueAtTime(0.0001, at);
        g.gain.exponentialRampToValueAtTime((k ? 0.025 : 0.07) * (0.7 + Math.random() * 0.3), at + 0.008);
        g.gain.exponentialRampToValueAtTime(0.0001, at + 0.42);
        o.connect(g); g.connect(c.destination); o.start(at); o.stop(at + 0.45);
      });
    }
  }
  function paint() {
    toggle.setAttribute("aria-pressed", muted ? "false" : "true");
    toggle.setAttribute("aria-label", muted ? "Sleigh bell sound is off. Tap to turn on" : "Sleigh bell sound is on. Tap to mute");
  }
  // Browsers only allow sound after the visitor has touched the page once.
  function unlock() {
    if (unlocked) return;
    unlocked = true; audio();
    ["pointerdown", "touchstart", "keydown"].forEach(function (n) { window.removeEventListener(n, unlock, true); });
  }
  ["pointerdown", "touchstart", "keydown"].forEach(function (n) { window.addEventListener(n, unlock, { capture: true, passive: true }); });

  // One shake of the bells each time Santa starts a new pass.
  tap.addEventListener("animationiteration", function () { jingle(false); });
  tap.addEventListener("click", function () { unlocked = true; jingle(true); });
  toggle.addEventListener("click", function () {
    muted = !muted; unlocked = true;
    try { localStorage.setItem("xmas_mute", muted ? "1" : "0"); } catch (e) {}
    paint(); if (!muted) jingle(true);
  });
  paint();
})();
