import http from 'http'; import fs from 'fs'; import path from 'path';
const OUT='/home/claude/h2p/wpbuild/h2p-v2'; const C=JSON.parse(fs.readFileSync('chrome.json','utf8'));
const shell=(pre='')=>`<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>How2Peptide</title>
<link rel="stylesheet" href="/wp-content/themes/h2p-v2/assets/app.css"></head><body>
${C.header}<main class="wrap" id="app">${pre}</main>${C.footer}
<script>window.H2P={log:"/wp-content/themes/h2p-v2/assets/how2peptide-log.pdf"};</script><script src="/wp-content/themes/h2p-v2/assets/app.js"></script></body></html>`;
http.createServer((q,r)=>{ const u=new URL(q.url,'http://x');
  if(u.pathname.startsWith('/wp-content/themes/h2p-v2/')){ const f=path.join(OUT,u.pathname.replace('/wp-content/themes/h2p-v2/','')); if(fs.existsSync(f)){ const t={'.css':'text/css','.js':'text/javascript','.pdf':'application/pdf'}[path.extname(f)]||'application/octet-stream'; r.writeHead(200,{'content-type':t}); return fs.createReadStream(f).pipe(r);} r.writeHead(404); return r.end(); }
  if(u.pathname.includes('.')){ r.writeHead(404); return r.end(); }
  r.writeHead(200,{'content-type':'text/html'}); r.end(shell());
}).listen(8765,()=>console.log('up'));
