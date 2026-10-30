/* AYOO System Settings: descriptive-only tooltips; no settings or form mutations. */
(() => {
  'use strict';
  const buttons = [...document.querySelectorAll('button[data-ayoo-help]')];
  if (!buttons.length) return;

  const tip = document.createElement('div');
  tip.id = 'ayoo-settings-help-tooltip';
  tip.className = 'ayoo-settings-tooltip';
  tip.setAttribute('role', 'tooltip');
  tip.hidden = true;
  const title = document.createElement('strong');
  title.className = 'ayoo-settings-tooltip-title';
  const body = document.createElement('span');
  body.className = 'ayoo-settings-tooltip-body';
  const footer = document.createElement('span');
  footer.className = 'ayoo-settings-tooltip-footer';
  footer.textContent = 'Itapat ang mouse o pindutin ang ⓘ para makita ang paliwanag.';
  tip.append(title, body, footer);
  document.body.appendChild(tip);
  let active = null;
  let pinned = false;

  function hide() {
    if (active) {
      active.setAttribute('aria-expanded', 'false');
      active.removeAttribute('aria-describedby');
    }
    tip.hidden = true;
    active = null;
    pinned = false;
  }
  function place() {
    if (!active || tip.hidden) return;
    const trigger = active.getBoundingClientRect();
    const width = tip.offsetWidth;
    const height = tip.offsetHeight;
    const margin = 10;
    const left = Math.max(margin, Math.min(trigger.left, window.innerWidth - width - margin));
    let top = trigger.bottom + 9;
    if (top + height + margin > window.innerHeight && trigger.top - height - 9 >= margin) {
      top = trigger.top - height - 9;
    } else {
      top = Math.max(margin, Math.min(top, window.innerHeight - height - margin));
    }
    tip.style.left = `${left}px`;
    tip.style.top = `${top}px`;
  }
  function show(button, keepOpen) {
    if (active && active !== button) {
      active.setAttribute('aria-expanded', 'false');
      active.removeAttribute('aria-describedby');
    }
    active = button;
    pinned = keepOpen;
    // Only ever use textContent. Data comes from escaped server-side attributes.
    title.textContent = button.dataset.helpTitle || 'Ano ito?';
    body.textContent = button.dataset.helpText || 'Wala pang paliwanag para sa setting na ito.';
    button.setAttribute('aria-expanded', 'true');
    button.setAttribute('aria-describedby', tip.id);
    tip.hidden = false;
    place();
  }
  buttons.forEach(button => {
    button.addEventListener('mouseenter', () => { if (!pinned) show(button, false); });
    button.addEventListener('mouseleave', () => { if (!pinned && document.activeElement !== button) hide(); });
    button.addEventListener('focus', () => { if (!pinned || active !== button) show(button, false); });
    button.addEventListener('blur', () => { if (!pinned) hide(); });
    button.addEventListener('click', event => {
      event.preventDefault();
      event.stopPropagation();
      if (pinned && active === button) hide();
      else show(button, true);
    });
  });
  document.addEventListener('click', event => {
    if (pinned && !event.target.closest('button[data-ayoo-help]')) hide();
  });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
  window.addEventListener('resize', place);
  window.addEventListener('scroll', place, true);
})();
