/** Quiet initial enhancement (optional) and explicit cache-respecting manual refresh. */
((Drupal, once) => {
  const pending=new Map(), sections=new Set();let manual=null;
  const tr=s=>Drupal.t?Drupal.t(s):s;
  const allowed=url=>typeof url==='string' && /^\/(?:[^?#]*\/)?meck-air-quality\/panel\/[2-5]$/.test(url) && !url.startsWith('//');
  function load(url, fetchImpl){
    if(!allowed(url))return Promise.resolve(null);
    if(!pending.has(url)){
      const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),15000);
      const request=Promise.resolve().then(()=>fetchImpl(url,{credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{Accept:'application/json'}}))
        .then(r=>r.ok?r.json():null).catch(()=>null).finally(()=>{clearTimeout(timer);pending.delete(url);});
      pending.set(url,request);
    }return pending.get(url);
  }
  function apply(section,data){
    const body=section.querySelector('[data-maq-body]');
    if(!body||!data||typeof data.html!=='string'||!data.html)return false;
    if(body.contains(section.ownerDocument.activeElement)||body.innerHTML.trim()===data.html.trim())return false;
    body.innerHTML=data.html;return true;
  }
  function announce(root,text){const node=root.querySelector('[data-maq-status]');if(node)node.textContent=tr(text);}
  function refresh(root){
    if(manual)return manual;
    const targets=[...sections].filter(s=>s.isConnected),buttons=targets.map(s=>s.querySelector('[data-maq-button]')).filter(Boolean);
    buttons.forEach(b=>b.setAttribute('aria-disabled','true'));announce(root,'Loading readings…');
    const urls=[...new Set(targets.map(s=>s.getAttribute('data-maq-refresh')))];
    manual=Promise.all(urls.map(async url=>[url,await load(url,Drupal.meckAirQuality.fetch)])).then(results=>{
      let deferred=false,failed=false;
      for(const target of targets){
        const data=results.find(([url])=>url===target.getAttribute('data-maq-refresh'))?.[1];
        if(!data||typeof data.html!=='string'||!data.html){failed=true;continue;}
        const body=target.querySelector('[data-maq-body]');
        if(body.contains(target.ownerDocument.activeElement)){deferred=true;continue;}apply(target,data);
      }
      const dispositions=[...root.querySelectorAll('[data-maq-timing]')].map(n=>n.getAttribute('data-disposition')).filter(Boolean);
      announce(root,failed||dispositions.includes('failed')||dispositions.includes('backoff')?'Some readings could not be updated. Please try again in a few minutes.':deferred?'Some readings were not updated while a link in them is selected. Please try again.':'The readings are up to date.');
    }).finally(()=>{buttons.forEach(b=>b.removeAttribute('aria-disabled'));manual=null;});return manual;
  }
  Drupal.behaviors.meckAirQuality={attach(context){
    once('meck-air-quality','[data-maq-refresh]',context).forEach(section=>{
      const url=section.getAttribute('data-maq-refresh');if(!allowed(url))return;sections.add(section);
      const button=section.querySelector('[data-maq-button]');if(button){button.hidden=false;button.addEventListener('click',()=>refresh(section));}
      if(section.getAttribute('data-maq-auto')!=='0')load(url,Drupal.meckAirQuality.fetch).then(data=>apply(section,data));
    });
  }};
  Drupal.meckAirQuality={fetch:(...args)=>window.fetch(...args),load,apply,pending,refresh};
})(Drupal,once);
