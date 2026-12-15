(() => {
  'use strict';
  if (window.__storeNavigationLoader) return;
  window.__storeNavigationLoader = true;
  const overlay = document.createElement('div');
  overlay.className = 'navigation-loader';
  overlay.setAttribute('aria-hidden', 'true');
  overlay.innerHTML = '<div class="navigation-loader-card"><span class="navigation-loader-mark">✳</span><span class="navigation-loader-spinner"></span><span class="navigation-loader-label">A moment, please</span></div>';
  const show = () => { overlay.classList.add('is-visible'); overlay.setAttribute('aria-hidden', 'false'); };
  const hide = () => { overlay.classList.remove('is-visible'); overlay.setAttribute('aria-hidden', 'true'); };
  document.addEventListener('DOMContentLoaded', () => document.body.appendChild(overlay), { once: true });
  document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.target === '_blank' || link.hasAttribute('download') || link.getAttribute('href')?.startsWith('#')) return;
    const destination = new URL(link.href, window.location.href);
    if (destination.origin !== window.location.origin || destination.href === window.location.href) return;
    show();
  });
  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.target === '_blank') return;
    if (form.dataset.noLoader === 'true') return;
    show();
  });
  window.addEventListener('pageshow', hide);
  window.addEventListener('pagehide', hide);
  window.addEventListener('beforeunload', show);
  window.addEventListener('load', hide, { once: true });
})();