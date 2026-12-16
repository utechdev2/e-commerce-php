(() => {
'use strict';
if(window.__storeNavigationLoader)return;window.__storeNavigationLoader=true;
const overlay=document.createElement('div');overlay.className='navigation-loader';overlay.setAttribute('aria-hidden','true');overlay.innerHTML='<div class="navigation-loader-card"><span class="navigation-loader-mark">✳</span><span class="navigation-loader-spinner"></span><span class="navigation-loader-label">A moment, please</span></div>';
const show=()=>{overlay.classList.add('is-visible');overlay.setAttribute('aria-hidden','false')},hide=()=>{overlay.classList.remove('is-visible');overlay.setAttribute('aria-hidden','true')};
document.addEventListener('DOMContentLoaded',()=>document.body.appendChild(overlay),{once:true});

/* One shared hamburger controller for every public storefront page. */
const closeStoreMenu = header => {
  if (!header) return;
  const nav = header.querySelector('.main-nav');
  const button = header.querySelector('.menu-toggle');
  if (!nav || !button) return;
  nav.classList.remove('is-open');
  button.setAttribute('aria-expanded', 'false');
  button.setAttribute('aria-label', 'Open navigation menu');
};
document.addEventListener('click', event => {
  const button = event.target.closest('.site-header .menu-toggle');
  if (button) {
    const header = button.closest('.site-header');
    const nav = header?.querySelector('.main-nav');
    if (!nav) return;
    const open = button.getAttribute('aria-expanded') !== 'true';
    nav.classList.toggle('is-open', open);
    button.setAttribute('aria-expanded', String(open));
    button.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
    return;
  }
  const navLink = event.target.closest('.site-header .main-nav a');
  if (navLink) {
    closeStoreMenu(navLink.closest('.site-header'));
    return;
  }
  document.querySelectorAll('.site-header').forEach(header => {
    const nav = header.querySelector('.main-nav');
    const toggle = header.querySelector('.menu-toggle');
    if (nav?.classList.contains('is-open') && !nav.contains(event.target) && !toggle?.contains(event.target)) closeStoreMenu(header);
  });
});
document.addEventListener('keydown', event => {
  if (event.key === 'Escape') document.querySelectorAll('.site-header').forEach(closeStoreMenu);
});

document.addEventListener('click',e=>{const a=e.target.closest('a[href]');if(!a||e.defaultPrevented||e.button!==0||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey||a.target==='_blank'||a.hasAttribute('download')||a.getAttribute('href')?.startsWith('#'))return;const u=new URL(a.href,location.href);if(u.origin!==location.origin||u.href===location.href)return;show()});
document.addEventListener('submit',e=>{const f=e.target;if(f instanceof HTMLFormElement&&f.target!=='_blank'&&f.dataset.noLoader!=='true')show()});
window.addEventListener('pageshow',hide);window.addEventListener('pagehide',hide);window.addEventListener('beforeunload',show);window.addEventListener('load',hide,{once:true});
const body=document.body,endpoint=body?.dataset.notificationsEndpoint;if(!endpoint||!window.fetch)return;
let lastId=Number(body.dataset.notificationLastId||0),busy=false;
const badges=[...document.querySelectorAll('[data-live-unread]')];
const updateBadges=count=>badges.forEach(n=>{n.textContent=count>99?'99+':String(count);n.hidden=count<1&&n.dataset.liveUnreadDisplay!=='always';n.setAttribute('aria-label',count+' unread notifications')});
const toast=item=>{let region=document.querySelector('.live-notification-region');if(!region){region=document.createElement('div');region.className='live-notification-region';region.setAttribute('aria-live','polite');region.setAttribute('aria-atomic','false');document.body.appendChild(region)}
const card=document.createElement('div');card.className='live-notification-toast';const label=document.createElement('span');label.className='live-notification-toast-label';label.textContent='NEW NOTIFICATION';const close=document.createElement('button');close.type='button';close.textContent='×';close.setAttribute('aria-label','Dismiss notification');close.addEventListener('click',()=>card.remove());const title=document.createElement('strong');title.textContent=item.title;const message=document.createElement('p');message.textContent=item.message;const link=document.createElement('a');link.href=item.target_url||'notifications.php';link.textContent='View update ↗';card.append(label,close,title,message,link);region.prepend(card);window.setTimeout(()=>card.remove(),9000)};
const poll=async()=>{if(busy||document.hidden)return;busy=true;try{const response=await fetch(endpoint+'?after='+encodeURIComponent(lastId),{credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},cache:'no-store'});if(response.status===401||response.status===403)return;if(!response.ok)throw new Error('Polling failed');const data=await response.json();updateBadges(Number(data.unread_count||0));(data.notifications||[]).forEach(n=>{lastId=Math.max(lastId,Number(n.id||0));toast(n)});body.dataset.notificationLastId=String(lastId)}catch(_){/* transient network errors are harmless */}finally{busy=false}};
updateBadges(Number(body.dataset.notificationUnread||0));poll();window.setInterval(poll,12000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)poll()});
})();