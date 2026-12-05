/* Progressive enhancement. Existing TMS functions and API are untouched. */
(function(){
'use strict';
function loadError(){
 var target=document.getElementById('v');if(!target)return;
 // Only replace the initial loading state, never a page already populated by TMS.
 if(target.textContent.indexOf('Memuat workspace TMS')===-1)return;
 var panel=document.createElement('section');panel.className='card gjs-load-error';
 var h=document.createElement('h2');h.textContent='Workspace belum dapat dimuat';
 var p=document.createElement('p');p.textContent='Pastikan folder app, api, assets/js dan assets/vendor dari instalasi lama masih lengkap, serta Apache dan MySQL aktif. Muat ulang halaman setelah diperiksa.';
 var a=document.createElement('a');a.href='app.php';a.textContent='Muat ulang';panel.appendChild(h);panel.appendChild(p);panel.appendChild(a);target.textContent='';target.appendChild(panel);
}
window.GJSModern={loadError:loadError};
var input=document.getElementById('passwordInput'),toggle=document.getElementById('gjsShowPassword');
if(input&&toggle){toggle.addEventListener('click',function(){var visible=input.type==='password';input.type=visible?'text':'password';toggle.textContent=visible?'Sembunyikan password':'Tampilkan password';toggle.setAttribute('aria-pressed',String(visible));});}
var role=document.getElementById('selectedRole');
if(role){var ids=['admin','training','member'];function sync(){ids.forEach(function(key){var btn=document.getElementById(key+'Role');if(btn)btn.setAttribute('aria-pressed',String(role.value===key));});}sync();ids.forEach(function(key){var btn=document.getElementById(key+'Role');if(btn)btn.addEventListener('click',sync);});}
var nav=document.getElementById('nav');
if(nav&&window.APP_INFO&&window.APP_INFO.user){
 function addCatalog(){if(nav.querySelector('.gjs-catalog-link'))return;var a=document.createElement('a');a.className='gjs-executive-link gjs-catalog-link';a.href='program-training.php';a.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5c-3-2-6-2-9-1v15c3-1 6-1 9 1 3-2 6-2 9-1V4c-3-1-6-1-9 1v15"/></svg><span>Program Training</span>';nav.appendChild(a);}
 addCatalog();if(typeof MutationObserver!=='undefined')new MutationObserver(addCatalog).observe(nav,{childList:true,subtree:true});
}

if(nav&&window.APP_INFO&&window.APP_INFO.user&&window.APP_INFO.user.role==='admin'){
 function addLink(){if(nav.querySelector('.gjs-executive-link:not(.gjs-catalog-link)'))return;var a=document.createElement('a');a.className='gjs-executive-link';a.href='ringkasan-eksekutif.php';a.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M7 16v-4m5 4V8m5 8v-6"/></svg><span>Ringkasan Manajemen</span>';nav.appendChild(a);}
 addLink();if(typeof MutationObserver!=='undefined')new MutationObserver(addLink).observe(nav,{childList:true});
}
})();
