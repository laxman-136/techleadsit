(() => {
  document.querySelectorAll(".stories-window, .employer-window, .review-window").forEach(rail => {
  const original = rail.querySelector(".stories-group, .employer-group, .review-group");
  const motion = matchMedia("(prefers-reduced-motion: reduce)");
  const phone = matchMedia("(max-width:660px)");
  // Duplicate visual tracks make the wrap seamless; only one list is announced.
  for (let i=0;i<2;i++) {
    const copy=original.cloneNode(true);
    copy.setAttribute("aria-hidden","true");
    copy.removeAttribute("aria-label");
    if(rail.matches('.review-window'))copy.querySelectorAll('a').forEach(a=>a.tabIndex=-1);
    else copy.inert=true;
    rail.append(copy);
  }
  let cycle=0, position=0, written=0, frame=0, last=0;
  let visible=false, hovered=false, touching=false, touchTimer;
  const canMove=()=>cycle>0 && visible && !document.hidden && !motion.matches &&
    !hovered && !touching && !rail.matches(":focus-within");
  const normalize=value=>cycle + ((value-cycle)%cycle+cycle)%cycle;
  function writePosition() {
    rail.scrollLeft=position;
    written=rail.scrollLeft;
  }
  function measure() {
    const previous=cycle;
    cycle=motion.matches ? 0 : rail.children[1].offsetLeft-original.offsetLeft;
    position=cycle ? cycle + (previous ? ((position%previous)/previous)*cycle : 0) : 0;
    writePosition();
    sync();
  }
  function tick(now) {
    frame=0;
    if (!canMove()) {last=0;return;}
    if(last) {
      // Decreasing scrollLeft moves cards visually from left to right.
      const direction=rail.dataset.direction==='left'?1:-1;
      const speed=phone.matches ? .020 : .032;
      position=normalize(position+direction*Math.min(now-last,50)*speed);
      writePosition();
    }
    last=now;
    frame=requestAnimationFrame(tick);
  }
  function sync() {
    cancelAnimationFrame(frame);
    frame=0;
    last=0;
    if(canMove())frame=requestAnimationFrame(tick);
  }
  rail.addEventListener("scroll",()=>{
    if(Math.abs(rail.scrollLeft-written)>2) {
      position=rail.scrollLeft;
      if(cycle && !touching){position=normalize(position);writePosition();}
    }
  },{passive:true});
  rail.addEventListener("pointerenter",e=>{if(e.pointerType==="mouse"){hovered=true;sync();}});
  rail.addEventListener("pointerleave",()=>{hovered=false;sync();});
  rail.addEventListener("pointerdown",()=>{clearTimeout(touchTimer);touching=true;sync();},{passive:true});
  const release=()=>{clearTimeout(touchTimer);touchTimer=setTimeout(()=>{touching=false;position=rail.scrollLeft;sync();},phone.matches?3500:1200);};
  window.addEventListener("pointerup",()=>{if(touching)release();},{passive:true});
  window.addEventListener("pointercancel",()=>{if(touching)release();},{passive:true});
  rail.addEventListener("wheel",e=>{if(e.deltaX||e.shiftKey){touching=true;sync();release();}},{passive:true});
  rail.addEventListener("focusin",sync);
  rail.addEventListener("focusout",()=>queueMicrotask(sync));
  rail.addEventListener("keydown",e=>{
    if(!["ArrowRight","ArrowLeft","Home","End"].includes(e.key))return;
    e.preventDefault();
    const cards=original.children;
    const distance=cards[1].offsetLeft-cards[0].offsetLeft;
    position=e.key==="Home"?cycle:e.key==="End"?cycle+original.offsetWidth-rail.clientWidth:
      rail.scrollLeft+(e.key==="ArrowRight"?distance:-distance);
    if(cycle)position=normalize(position);
    writePosition();
  });
  new IntersectionObserver(([entry])=>{visible=entry.intersectionRatio>=.2;sync();},{threshold:.2}).observe(rail);
  new ResizeObserver(measure).observe(rail);
  motion.addEventListener("change",measure);
  document.addEventListener("visibilitychange",sync);
  measure();
  });
})();
