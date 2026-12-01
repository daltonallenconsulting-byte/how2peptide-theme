import re, os, shutil, json
SRC='/home/claude/h2p/how2peptide.html'; OUT='/home/claude/h2p/wpbuild/h2p-v2'
s=open(SRC).read()
css='\n'.join(m for m in re.findall(r'<style>(.*?)</style>',s,re.S))
i_h=s.index('<header class="top">'); j_h=s.index('</header>',i_h)+len('</header>')
header=s[i_h:j_h]
i_f=s.index('<footer>'); j_f=s.index('</footer>',i_f)+len('</footer>')
footer=s[i_f:j_f]
js=s[s.index('<script>',j_f)+len('<script>'):s.rindex('</script>')]
STATIC=['home','peptides','tools','methodology','about','disclaimer','corrections','bac-water','news','shop']
def path(k):
    if k in ('home','shop'): return '/'
    if k=='peptides': return '/peptides/'
    return '/'+k+'/'
def rew_static(html):
    def f(m):
        k=m.group(1)
        return f'href="{path(k)}"' if k in STATIC else m.group(0)
    return re.sub(r'href="#([a-z0-9/-]+)"',f,html)
header=rew_static(header); footer=rew_static(footer)
def rep(old,new,count=1):
    global js
    assert js.count(old)==count, (old[:60], js.count(old))
    js=js.replace(old,new)
rep('const h=(location.hash||"#home").slice(1)||"home";','const h=h2pKey();')
rep('window.addEventListener("hashchange",route);\n','')
rep('else { state.q=input.value; if(location.hash==="#peptides") drawResults(); else location.hash="peptides"; } });',
    'else { state.q=input.value; if(h2pKey()==="peptides") drawResults(); else location.href=h2pPath("peptides")+"?q="+encodeURIComponent(input.value); } });')
rep('function go(p){ location.hash = p.summary ? p.slug : "peptides"; }','function go(p){ location.href = h2pPath(p.summary ? p.slug : "peptides"); }')
rep('const j=e.target.closest("[data-jumpto]"); if(j){ pendingJump=j.dataset.jumpto; if(location.hash==="#tesamorelin"){ e.preventDefault(); route(); } }',
    'const j=e.target.closest("[data-jumpto]"); if(j){ try{sessionStorage.setItem("h2p-jump",j.dataset.jumpto)}catch(_){} }')
rep('const sessionStorage_get=()=>{const j=pendingJump;pendingJump=null;return j};',
    'const sessionStorage_get=()=>{let j=pendingJump;pendingJump=null;if(!j){try{j=sessionStorage.getItem("h2p-jump");sessionStorage.removeItem("h2p-jump")}catch(_){}}return j};')
rep('const state = {q:"", f:"all"};','const state = {q:(new URLSearchParams(location.search).get("q")||""), f:"all"};')
js=re.sub(r'const LOG_PDF_B64="[^"]*"','const LOG_PDF_B64=""',js)
rep('async function downloadLog(btn){','async function downloadLog(btn){ if(window.H2P&&H2P.log){ const a=document.createElement("a"); a.href=H2P.log; a.download="how2peptide-log.pdf"; document.body.appendChild(a); a.click(); a.remove(); return; }')
# ---- v2.1.0: WordPress posts merged into /news/ (recovered from live app.js, 1 Dec 2026) ----
rep('const list=NEWS.slice().sort(','const ALLN=NEWS.concat((window.H2P&&H2P.posts)||[]); const list=ALLN.slice().sort(')
rep('${NEWS.length?"No articles in this category yet"','${ALLN.length?"No articles in this category yet"')
rep('${NEWS.length?"Try another category."','${ALLN.length?"Try another category."')
rep('const more=NEWS.filter(x=>x.slug!==a.slug)','const more=NEWS.concat((window.H2P&&H2P.posts)||[]).filter(x=>x.slug!==a.slug)')
adapter=r'''
/* ---------- WordPress path routing (replaces #hash routing) ---------- */
const H2P_STATIC=["home","peptides","tools","methodology","about","disclaimer","corrections","bac-water","news","shop"];
function h2pKey(){ const p=location.pathname.replace(/\/+$/,"").replace(/^\/+/,""); if(!p) return "home"; const a=p.split("/");
  if(a[0]==="peptides") return a[1]||"peptides"; if(a[0]==="news") return a[1]?"news/"+a[1]:"news"; return a[0]; }
function h2pIsPep(k){ return typeof P!=="undefined" && P.some(x=>x.slug===k); }
function h2pPath(k){ if(k==="home"||k==="shop") return "/"; if(k==="peptides") return "/peptides/"; if(h2pIsPep(k)) return "/peptides/"+k+"/"; return "/"+k+"/"; }
function h2pRewrite(root){ (root||document).querySelectorAll('a[href^="#"]').forEach(a=>{ const k=a.getAttribute("href").slice(1); if(H2P_STATIC.includes(k)||h2pIsPep(k)||k.startsWith("news/")) a.setAttribute("href",h2pPath(k)); }); }

function h2pStaticArticle(){ document.querySelectorAll("[data-nav]").forEach(a=>a.classList.toggle("on",a.dataset.nav==="news"));
  const box=document.getElementById("h2p-more"); if(!box) return;
  const more=NEWS.concat((window.H2P&&H2P.posts)||[]).filter(x=>x.slug!==H2P.current).sort((x,y)=>y.date.localeCompare(x.date)).slice(0,2);
  if(more.length){ box.innerHTML=`<h3 style="margin:26px 0 12px">More from News</h3><div class="ngrid">${more.map(newsCard).join("")}</div>`; h2pRewrite(box); } }
'''
js=adapter+js
rep('\nroute();\n','\nnew MutationObserver(()=>h2pRewrite(document.getElementById("app"))).observe(document.getElementById("app"),{childList:true,subtree:true});\nif(!(window.H2P&&(H2P.notFound||H2P.static))) route(); else { wireSearch(); if(H2P.static) h2pStaticArticle(); } h2pRewrite(document);\n')
if os.path.exists(OUT): shutil.rmtree(OUT)
os.makedirs(OUT+'/assets'); os.makedirs(OUT+'/prerender')
open(OUT+'/assets/app.css','w').write(css)
open(OUT+'/assets/app.js','w').write(js)
shutil.copy('/home/claude/h2p/how2peptide-log.pdf',OUT+'/assets/how2peptide-log.pdf')
json.dump({'header':header,'footer':footer},open('/home/claude/h2p/wpbuild/chrome.json','w'))
for f in ['functions.php','shell.php','index.php','style.css']: shutil.copy('/home/claude/h2p/wpbuild/php/'+f, OUT+'/'+f)
open(OUT+'/header-markup.html','w').write(header); open(OUT+'/footer-markup.html','w').write(footer)
print('css',len(css),'js',len(js),'header',len(header),'footer',len(footer))
