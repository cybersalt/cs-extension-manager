/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 *
 * Timed blur on email addresses (Joomla Brain: "Timed Blur on Email Addresses
 * and Shown Secrets"; ported from StageIt / cs-mcp-for-j). A passing mouse
 * shouldn't reveal anything, so the pointer has to stay on the value for
 * DELAY seconds (a countdown shows). It blurs again after HIDE seconds, or as
 * soon as the mouse leaves. A click shows it straight away; an input stays
 * visible until you leave it. An empty box is never blurred. Copy and form
 * submit are unaffected: only the look changes.
 *
 * window.CsemBlur.attach(root)   wire every [data-csem-blur] inside root
 * window.CsemBlur.fill(el, text) put text in el with each email blurred
 * window.CsemBlur.refresh(el)    re-check an input whose value was set by code
 */
(() => {
  'use strict';

  const opts = (window.Joomla && Joomla.getOptions('com_csextensionmanager.blur')) || {};
  const ON = !!opts.on;
  const DELAY = Number(opts.delay) || 0;
  const HIDE = Number(opts.hide) || 0;
  const EMAIL = /[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/g;
  const txt = (key, fallback) => {
    const s = window.Joomla && Joomla.Text ? Joomla.Text._(key) : '';
    return s && s !== key ? s : fallback;
  };
  const LABEL = txt('COM_CSEXTENSIONMANAGER_BLUR_COUNTDOWN', 'Showing in {seconds}s');
  const HINT = txt('COM_CSEXTENSIONMANAGER_BLUR_HINT', '');

  function wire(el) {
    if (!ON || el.dataset.csemBlurReady) { return; }
    el.dataset.csemBlurReady = '1';

    const isInput = el.tagName === 'INPUT';

    // A wrapper so the countdown pill can sit centred on the value.
    const scope = document.createElement('span');
    scope.className = 'csem-blur-scope' + (isInput ? '' : ' is-inline');
    el.parentNode.insertBefore(scope, el);
    scope.appendChild(el);

    const pill = document.createElement('span');
    pill.className = 'csem-blur-countdown';
    pill.setAttribute('aria-hidden', 'true');
    scope.appendChild(pill);

    let tick = null;
    let reveal = null;
    let hide = null;
    let left = 0;
    let editing = false;

    const isEmpty = () => isInput && el.value.trim() === '';

    const clearTimers = () => {
      if (tick !== null) { clearInterval(tick); tick = null; }
      if (reveal !== null) { clearTimeout(reveal); reveal = null; }
      if (hide !== null) { clearTimeout(hide); hide = null; }
      pill.classList.remove('is-visible');
      pill.textContent = '';
    };

    const blurAgain = () => {
      if (editing) { return; }
      clearTimers();
      el.classList.remove('csem-revealed');
      el.classList.toggle('csem-blur', !isEmpty());
    };

    const show = (autoHide) => {
      clearTimers();
      el.classList.add('csem-revealed');
      if (autoHide && HIDE > 0) { hide = setTimeout(blurAgain, HIDE * 1000); }
    };

    const start = () => {
      if (el.classList.contains('csem-revealed') || isEmpty()) { return; }
      if (DELAY <= 0) { show(true); return; }
      clearTimers();
      left = DELAY;
      pill.textContent = LABEL.replace('{seconds}', String(left));
      pill.classList.add('is-visible');
      tick = setInterval(() => {
        left -= 1;
        if (left > 0) { pill.textContent = LABEL.replace('{seconds}', String(left)); }
      }, 1000);
      reveal = setTimeout(() => show(true), DELAY * 1000);
    };

    // Hovering counts down; a click is deliberate, so it shows straight away.
    el.addEventListener('mouseenter', start);
    el.addEventListener('mouseleave', () => { if (!editing) { blurAgain(); } });
    el.addEventListener('mousedown', () => {
      if (isInput) { editing = true; show(false); } else { show(true); }
    });
    // Tabbing in counts down like hovering; Enter or Space on a value shows it.
    el.addEventListener('focus', start);
    el.addEventListener('blur', () => { editing = false; blurAgain(); });

    if (isInput) {
      // Typing means you're changing it: keep it visible until you leave.
      el.addEventListener('input', () => { editing = true; show(false); });
    } else {
      el.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); show(true); }
      });
    }

    el.csemBlurAgain = () => { editing = false; blurAgain(); };
    blurAgain();
  }

  const api = {
    attach(root) {
      (root || document).querySelectorAll('[data-csem-blur]').forEach(wire);
    },

    // Fill el with text, each email in its own blurred span. Text nodes only:
    // nothing in text is ever read as HTML.
    fill(el, text) {
      el.textContent = '';
      const s = String(text || '');
      if (!ON) { el.textContent = s; return; }
      let last = 0;
      s.replace(EMAIL, (email, offset) => {
        el.appendChild(document.createTextNode(s.slice(last, offset)));
        const span = document.createElement('span');
        span.className = 'csem-blur';
        span.dataset.csemBlur = '';
        span.tabIndex = 0;
        if (HINT) { span.title = HINT; }
        span.textContent = email;
        el.appendChild(span);
        wire(span);
        last = offset + email.length;
        return email;
      });
      el.appendChild(document.createTextNode(s.slice(last)));
    },

    refresh(el) {
      if (el && typeof el.csemBlurAgain === 'function') { el.csemBlurAgain(); }
    },
  };

  window.CsemBlur = api;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => api.attach(document));
  } else {
    api.attach(document);
  }
})();
