import { chromium } from 'playwright'; import fs from 'fs';
const b=await chromium.launch({executablePath:'/opt/pw-browsers/chromium'});
const pg=await b.newPage({viewport:{width:1400,height:900}}); const errs=[]; pg.on('pageerror',e=>errs.push(e.message));
await pg.goto('http://localhost:8765/'); await pg.waitForTimeout(400);
const keys=await pg.evaluate(()=>["home","peptides",...P.map(p=>p.slug),"tools","methodology","about","disclaimer","corrections","bac-water","news",...NEWS.map(a=>"news/"+a.slug)]);
const meta={}; fs.mkdirSync('h2p-v2/prerender',{recursive:true});
for(const k of keys){ const p=await pg.evaluate(k=>h2pPath(k),k); await pg.goto('http://localhost:8765'+p); await pg.waitForTimeout(300);
  const r=await pg.evaluate(()=>({title:document.title,html:document.getElementById('app').innerHTML,h1:document.querySelector('#app h1')?.textContent?.trim(),key:h2pKey(),hashLinks:[...document.querySelectorAll('a[href^="#"]')].map(a=>a.getAttribute('href')).filter(h=>!/^#(sec-|src-|main|$)/.test(h)).slice(0,5)}));
  fs.writeFileSync(`h2p-v2/prerender/${k.replace('/','__')}.html`,r.html); meta[k]={path:p,title:r.title,h1:r.h1};
  if(r.key!==k||r.hashLinks.length) console.log('WARN',k,r.key,r.hashLinks); }
fs.writeFileSync('routes.json',JSON.stringify(meta,null,1));
console.log(Object.keys(meta).length,'routes; errors',errs);
await b.close();
