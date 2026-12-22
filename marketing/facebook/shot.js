// node shot.js OUTDIR name1 name2 ... -> OUTDIR/nameN.jpg (1080x1350)
const {chromium}=require('playwright');(async()=>{const [dir,...names]=process.argv.slice(2);const b=await chromium.launch();
const p=await b.newPage({viewport:{width:1080,height:1350},deviceScaleFactor:1});
for(const n of names){await p.goto('file://'+dir+'/'+n+'.html');await p.waitForLoadState('networkidle');await p.evaluate(()=>document.fonts.ready);
const over=await p.evaluate(()=>{const f=document.querySelector('.foot').getBoundingClientRect().top;const els=[...document.querySelectorAll('.list,.sub,h1')];return Math.max(...els.map(e=>e.getBoundingClientRect().bottom))-f;});
if(over>-20)console.log('OVERLAP',n,Math.round(over));
await p.screenshot({path:dir+'/'+n+'.jpg',type:'jpeg',quality:90});}await b.close();})();
