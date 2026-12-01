import { chromium } from 'playwright'; import fs from 'fs';
const b=await chromium.launch({executablePath:'/opt/pw-browsers/chromium'});
const pg=await b.newPage(); const errs=[]; pg.on('pageerror',e=>errs.push(e.message));
await pg.goto('http://localhost:8765/'); await pg.waitForTimeout(300);
const d=await pg.evaluate(()=>{ const o={}; const cut=t=>{t=String(t||"").replace(/\s+/g," ").trim(); return t.length>158?t.slice(0,155).replace(/\s\S*$/,"")+"…":t;};
  P.forEach(p=>o[p.slug]=cut(`What labels, studies and clinics publish about ${p.name} dosing, reconstitution, safety and regulatory status, with sources side by side.`));
  NEWS.forEach(a=>o["news/"+a.slug]=cut(a.dek)); o["bac-water"]=cut(BAC.summary); return o; });
Object.assign(d,{home:"How2Peptide collects what FDA labels, studies and clinics publish about peptides: dosing, reconstitution, research, safety and regulatory status, all sourced.",
 peptides:"Browse the How2Peptide library: source-cited reference pages on peptide dosing, reconstitution, safety and regulatory status.",
 tools:"Free How2Peptide tools: a units calculator with syringe diagram, a printable peptide log, and the bacteriostatic water guide.",
 methodology:"How How2Peptide sources its pages: every number links to an identifiable source, and we never merge sources into a recommended dose.",
 about:"How2Peptide is a standalone, source-driven peptide reference. It sells nothing and no one pays to be listed.",
 disclaimer:"How2Peptide is an educational reference, not medical advice.",
 corrections:"Report a wrong number, broken link or outdated source on How2Peptide.",
 news:"Regulatory updates, research news and plain-language peptide explainers from How2Peptide, every article sourced."});
const r=JSON.parse(fs.readFileSync('routes.json')); for(const k in r) r[k].desc=d[k]||"";
fs.writeFileSync('routes.json',JSON.stringify(r,null,1));
await pg.goto('http://localhost:8765/peptides/'); await pg.waitForTimeout(300);
const first=await pg.evaluate(()=>[...document.querySelectorAll('#app a')].map(a=>a.getAttribute('href')).filter(h=>h.startsWith('/peptides/')).slice(0,3));
await pg.goto('http://localhost:8765/peptides/?q=sema'); await pg.waitForTimeout(300);
const q=await pg.evaluate(()=>({q:state.q,n:document.querySelectorAll('.result, .pcard, #results a').length}));
await pg.goto('http://localhost:8765/peptides/bpc-157/'); await pg.waitForTimeout(300);
await pg.fill('#c-ml','3'); await pg.waitForTimeout(150);
const calc=await pg.evaluate(()=>document.querySelector('#c-table')?.innerText.slice(0,120));
const logBtn=await pg.evaluate(()=>!!document.querySelector('[data-logdl]'));
const [dl]=await Promise.all([pg.waitForEvent('download',{timeout:3000}).catch(()=>null), pg.click('[data-logdl]')]);
await pg.goto('http://localhost:8765/tools/'); await pg.waitForTimeout(200); await pg.click('a[href="/bac-water/"]'); await pg.waitForTimeout(400);
const bac=pg.url();
await pg.goto('http://localhost:8765/peptides/ss-31/'); await pg.waitForTimeout(400);
const ss=await pg.evaluate(()=>({h1:document.querySelector('#app h1')?.textContent, mol:!!document.querySelector('#app img[src^="data:image/webp"]')}));
console.log(JSON.stringify({first,q,calc,logBtn,download:dl&&dl.suggestedFilename(),bac,ss,errs},null,1));
await b.close();
