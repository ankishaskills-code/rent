const {chromium}=require('playwright');const fs=require('fs');
(async()=>{const b=await chromium.launch();const p=await b.newPage({viewport:{width:1080,height:1920},deviceScaleFactor:1});
await p.goto('file://'+process.cwd()+'/v.html');await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(1500);
const only=process.argv[2];fs.mkdirSync('f',{recursive:true});
const times=only?only.split(',').map(Number):[...Array(42*30).keys()].map(i=>i/30);
for(let i=0;i<times.length;i++){await p.evaluate(t=>render(t),times[i]);await p.screenshot({path:only?`chk_${times[i]}.png`:`f/${String(i).padStart(4,'0')}.jpg`,...(only?{type:'png'}:{type:'jpeg',quality:92})});}
await b.close()})();
