'use strict';

/* Dark / light mode.
   Loaded in <head> of every page so the saved theme is applied before the
   page is drawn (no white flash). The choice is remembered in localStorage;
   with no saved choice the device setting is used. */
(function () {
  const KEY = 'theme';
  const root = document.documentElement;

  function saved() {
    try { return localStorage.getItem(KEY); } catch (e) { return null; }
  }
  function systemTheme() {
    return window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  function current() {
    return root.getAttribute('data-theme') || systemTheme();
  }

  const SUN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
  const MOON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';

  function paint(button) {
    const dark = current() === 'dark';
    // The button shows the mode you will switch TO
    button.innerHTML = (dark ? SUN : MOON) + `<span class="label">${dark ? 'Light' : 'Dark'} mode</span>`;
    button.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
    button.setAttribute('aria-pressed', String(dark));
  }

  function apply(theme) {
    root.setAttribute('data-theme', theme);
    document.querySelectorAll('.theme-toggle').forEach(paint);
  }

  function setTheme(theme) {
    try { localStorage.setItem(KEY, theme); } catch (e) { /* storage blocked: still switch for this page */ }
    apply(theme);
  }

  // Apply immediately, before the body is drawn
  apply(saved() || systemTheme());

  // Follow device changes only while the user has not picked a theme
  if (window.matchMedia) {
    const mq = matchMedia('(prefers-color-scheme: dark)');
    const onChange = () => { if (!saved()) apply(systemTheme()); };
    if (mq.addEventListener) mq.addEventListener('change', onChange); else if (mq.addListener) mq.addListener(onChange);
  }

  // Keep every open tab in sync
  window.addEventListener('storage', event => {
    if (event.key === KEY && event.newValue) apply(event.newValue);
  });

  function makeButton() {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'theme-toggle';
    button.addEventListener('click', () => setTheme(current() === 'dark' ? 'light' : 'dark'));
    paint(button);
    return button;
  }

  /* Puts the toggle in the top bar. renderNav() rebuilds the top bar, so it
     calls this again afterwards; if a page has no top bar, the button floats. */
  function mountThemeToggle() {
    const nav = document.querySelector('#top nav');
    if (nav) {
      if (!nav.querySelector('.theme-toggle')) nav.prepend(makeButton());
      const floating = document.querySelector('.theme-toggle.floating');
      if (floating) floating.remove();
    } else if (!document.querySelector('.theme-toggle')) {
      const button = makeButton();
      button.classList.add('floating');
      document.body.appendChild(button);
    }
  }

  window.mountThemeToggle = mountThemeToggle;
  // Fallback for pages where the nav never renders (for example an error before login)
  window.addEventListener('load', mountThemeToggle);
})();
