const { chromium } = require('playwright');
const fs=require('fs'); const R=require('path').join(__dirname,'../assets/');
const mk=(n,q,times)=>({name:n,qty:q,cents:q*300,times});
const data={orders:9,items_sold:20,cash:1800,card:2000,other:0,tips:150,refunds:0,total:3950,last_sale:'2026-12-17T23:40:00Z',
 items:[mk('Hotdog',8,[[216,3],[217,1],[222,4]]),mk('Water',5,[[218,2],[230,3]]),mk('Popcorn',3,[[240,3]])],
 date:'2026-12-17',is_today:true,today:'2026-12-17',timezone:'America/New_York',bucket_minutes:5,fetched_at:'2026-12-17T23:41:00Z',refresh_seconds:2};
const html=`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${fs.readFileSync(R+'sales.css')}</style></head><body><div id="app"></div>
<script>window.CMB_SALES={api:'/api'};window.__calls=[];window.fetch=(u)=>{__calls.push(u);return Promise.resolve({ok:true,json:()=>Promise.resolve(${JSON.stringify(data)})})};</script>
<script>${fs.readFileSync(R+'sales.js')}</script></body></html>`;
let fails=0; const ok=(c,m)=>{console.log((c?'PASS ':'FAIL ')+m); if(!c) fails++;};
(async()=>{
 const b=await chromium.launch();
 for (const vp of [{width:1366,height:900,n:'desktop'},{width:390,height:844,n:'phone'}]) {
  const p=await (await b.newContext({viewport:vp,deviceScaleFactor:2})).newPage();
  const errs=[]; p.on('pageerror',e=>errs.push(e.message));
  await p.route('http://t/',r=>r.fulfill({contentType:'text/html',body:html}));
  await p.goto('http://t/'); await p.waitForSelector('.timeline');
  ok(!(await p.$('select.loc')),'no location pulldown');
  ok(!(await p.evaluate(()=>__calls[0])).includes('location'),'no location in request');
  const order=await p.$$eval('main > section',s=>s.map(x=>x.className)); ok(order[order.length-1]==='timeline','timeline is last');
  ok(await p.$$eval('.tl-chart .bar',x=>x.length)===6,'all-products bars');
  await p.selectOption('.tl-pick','Hotdog');
  ok(await p.$$eval('.tl-chart .bar',x=>x.length)===3,'hotdog bars');
  const note=await p.textContent('.timeline .note'); ok(note.includes('8 sold') && note.includes('6:30 PM–6:35 PM'),'note: '+note);
  await p.$eval('.timeline',e=>e.scrollIntoView()); const box=await p.$eval('.tl-chart .bar:nth-child(3)',e=>{const r=e.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height-2}});
  await p.mouse.move(box.x-5,box.y-5); await p.mouse.move(box.x,box.y); console.log(box, await p.evaluate(([x,y])=>{const e=document.elementFromPoint(x,y);return e&&e.outerHTML.slice(0,80)},[box.x,box.y])); const tip=await p.textContent('.tl-tip'); ok(tip.includes('4 sold')&&tip.includes('6:30'),'tooltip: '+tip);
  await p.waitForFunction(()=>__calls.length>=2,null,{timeout:6000});
  await p.waitForTimeout(300);
  ok(await p.inputValue('.tl-pick')==='Hotdog','choice kept after live refresh');
  ok(!(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth)),'no sideways scroll');
  ok(!errs.length,'no errors '+errs);
  await p.mouse.move(box.x,box.y);
  await p.screenshot({path:`/tmp/tl-${vp.n}.png`,fullPage:true});
 }
 console.log(fails?fails+' FAILED':'ALL PASSED'); await b.close();
})();
