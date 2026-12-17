(() => {
  const mediaBase = new URL('.', document.currentScript.src);
  const section = document.querySelector('#stories');
  const rail = section.querySelector('.story-scroll');
  const track = rail.firstElementChild;
  const dialog = section.querySelector('dialog');
  const player = dialog.querySelector('video');
  const stories = [
    ['Manohar','manohar',15,'From EEE to SCM consulting'],
    ['Sai Kiran','sai-kiran',4,'Preparing for interviews'],
    ['Daniel','daniel',9,'Landing an SCM analyst role'],
    ['Mani','mani',null,'12 years in procurement','mani-poster.webp?v=50'],
    ['Bashir Ahmad','bashir-ahmad',3,'Choosing SCM training']
  ];
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let swiping = false, visible = false, position = 0, last = 0, frame, resumeTimer;
  function updateMotion() {
    cancelAnimationFrame(frame);
    last = 0;
    position = rail.scrollLeft;
    const hovering = matchMedia('(hover:hover)').matches && rail.matches(':hover');
    if (!reduced.matches && !swiping && visible && !dialog.open && !hovering && !rail.querySelector(':focus-visible')) {
      frame = requestAnimationFrame(tick);
    }
  }
  function tick(time) {
    const span = track.offsetWidth / 2;
    position = (position + Math.min(time - (last || time), 60) * .028) % span;
    rail.scrollLeft = position;
    last = time;
    frame = requestAnimationFrame(tick);
  }
  function showVideo(name, url) {
    dialog.setAttribute('aria-label',name + '’s story');
    player.src = url;
    dialog.showModal();
    updateMotion();
    player.play().catch(() => {}); // Native controls remain available.
  }
  dialog.querySelector('button').onclick = () => dialog.close();
  dialog.onclick = e => { if (e.target === dialog) dialog.close(); };
  dialog.onclose = () => {
    player.pause();
    player.removeAttribute('src');
    player.load();
    updateMotion();
  };
  function cardFor([name,slug,start,topic,poster], repeat) {
    const card = document.createElement('button');
    card.className = 'story-card';
    card.type = 'button';
    card.setAttribute('aria-label','Play video by ' + name + '. ' + topic);
    if (repeat) {
      card.tabIndex = -1;
      card.setAttribute('aria-hidden','true');
    }
    const clip = document.createElement('video');
    clip.muted = true;
    clip.playsInline = true;
    clip.preload = 'metadata';
    clip.setAttribute('aria-hidden','true');
    const url = new URL(slug + '.mp4', mediaBase).href;
    if (poster) clip.poster = new URL(poster, mediaBase).href;
    else clip.dataset.source = url + '#t=' + start;
    const label = document.createElement('span');
    label.textContent = name;
    const description = document.createElement('small');
    description.textContent = topic;
    label.append(description);
    card.append(clip,label);
    card.onclick = () => showVideo(name,url);
    return card;
  }
  for (const repeat of [false,true]) {
    for (const story of stories) track.append(cardFor(story,repeat));
  }
  const loader = new IntersectionObserver(entries => {
    for (const entry of entries) if (entry.isIntersecting) {
      entry.target.src = entry.target.dataset.source;
      loader.unobserve(entry.target);
    }
  },{rootMargin:'350px'});
  track.querySelectorAll('video[data-source]').forEach(v => loader.observe(v));
  new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    updateMotion();
  }).observe(rail);
  reduced.onchange = updateMotion;
  rail.onpointerenter = rail.onpointerleave = rail.onfocusin = updateMotion;
  rail.onfocusout = () => queueMicrotask(updateMotion);
  rail.addEventListener('touchstart', () => {
    clearTimeout(resumeTimer);
    swiping = true;
    updateMotion();
  }, {passive:true});
  rail.ontouchend = rail.ontouchcancel = () => {
    resumeTimer = setTimeout(() => { swiping = false; updateMotion(); }, 2500);
  };
})();
