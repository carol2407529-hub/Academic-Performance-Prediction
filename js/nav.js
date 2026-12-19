'use strict';

function renderNav() {
  const r = role();
  const page = pageName();
  const top = $('#top');
  const side = $('#side');
  if (top) {
    top.innerHTML = r ? `
      <a class="brand" href="${ME.mustChange ? 'profile.html' : ROLES[r].home}">MIU Performance Predictor</a>
      <nav>
        <span>${esc(displayName())} (${esc(r)})</span>
        ${!ME.mustChange && ['admin', 'instructor'].includes(r) ? `<a href="notifications.html" aria-label="Notifications">Notifications${S.notificationCount ? ` (${S.notificationCount})` : ''}</a>` : ''}
        <a class="btn ghost sm" href="login.html" id="signout">Sign out</a>
      </nav>` : `
      <a class="brand" href="index.html">MIU Performance Predictor</a>
      <nav><a href="index.html">Features</a><a href="login.html">Sign in</a><a class="btn sm" href="register.html">Create account</a></nav>`;
    const out = $('#signout');
    if (out) out.addEventListener('click', async event => {
      event.preventDefault();
      try { await signOut(); } catch (error) { toast(error.message); }
    });
  }
  if (typeof mountThemeToggle === 'function') mountThemeToggle();
  if (side && r) {
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'btn ghost sm';
    toggle.textContent = '\u2630 Hide sidebar';
    toggle.setAttribute('aria-controls', 'side');
    const app = side.closest('.app');
    const update = hidden => {
      app.classList.toggle('sidebar-collapsed', hidden);
      toggle.setAttribute('aria-expanded', String(!hidden));
      toggle.setAttribute('aria-label', hidden ? 'Show sidebar' : 'Hide sidebar');
      toggle.title = hidden ? 'Show sidebar' : 'Hide sidebar';
      toggle.textContent = hidden ? '\u2630 Show sidebar' : '\u2630 Hide sidebar';
    };
    try { update(sessionStorage.getItem('sidebarCollapsed') === '1'); } catch (_) { update(false); }
    toggle.onclick = () => {
      const hidden = !app.classList.contains('sidebar-collapsed');
      try { sessionStorage.setItem('sidebarCollapsed', hidden ? '1' : '0'); } catch (_) {}
      update(hidden);
    };
    top.querySelector('nav').prepend(toggle);
    side.innerHTML = (ME.mustChange ? [['profile.html', 'Change password']] : ROLES[r].nav).map(([href, label]) =>
      `<a href="${href}" class="${href === page ? 'on' : ''}">${label}</a>`
    ).join('');
  }
}

document.addEventListener('DOMContentLoaded', async () => {
  try {
    await initializeApp();
    if (!guard()) return;
    renderNav();
    if (typeof initPage === 'function') await initPage();
    const message = sessionStorage.getItem('flash');
    if (message) {
      sessionStorage.removeItem('flash');
      toast(message);
    }
  } catch (error) {
    const main = $('main');
    if (main) main.insertAdjacentHTML('afterbegin', `<div class="err" role="alert">${esc(error.message)}</div>`);
  }
});
