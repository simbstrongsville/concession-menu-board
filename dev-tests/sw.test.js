const fs=require('fs'),vm=require('vm');
const src=fs.readFileSync(process.argv[2],'utf8').replace('__CMB_VERSION__','0.5.2');
function setup(fetchImpl, saved){
  const store={'cmb-pages':new Map(saved?[[ 'https://x/menu-board/a/', saved ]]:[])};
  const handlers={};
  const caches={open:n=>{store[n]=store[n]||new Map();const m=store[n];return Promise.resolve({match:k=>Promise.resolve(m.get(k)),put:(k,v)=>{m.set(k,v);return Promise.resolve();}})},
    match:k=>Promise.resolve(Object.values(store).map(m=>m.get(k)).find(Boolean)),keys:()=>Promise.resolve(Object.keys(store))};
  class R{constructor(b){this.body=b;this.ok=true}clone(){return this}}
  const ctx={self:{addEventListener:(e,f)=>handlers[e]=f,clients:{}},caches,fetch:fetchImpl,Response:R,URL,setTimeout,clearTimeout,Promise};
  vm.runInNewContext(src,ctx);
  return {go:()=>new Promise(res=>handlers.fetch({request:{method:'GET',url:'https://x/menu-board/a/',mode:'navigate'},respondWith:p=>p.then(res)})),store};
}
(async()=>{
  // slow site (8s), nothing saved -> waits and gets real page
  let t=Date.now(); let r=await setup(()=>new Promise(r=>setTimeout(()=>r({ok:true,body:'REAL',clone(){return this}}),8000))).go();
  console.log('slow, no saved:',r.body, Math.round((Date.now()-t)/1000)+'s');
  r=await setup(()=>Promise.reject(new Error('down'))).go();
  console.log('down, no saved:',/Connecting/.test(r.body)&&/reload/.test(r.body)?'retry page':r.body);
  r=await setup(()=>Promise.reject(new Error('down')),{body:'SAVED'}).go();
  console.log('down, saved:',r.body);
  r=await setup(()=>Promise.resolve({ok:true,body:'REAL',clone(){return this}})).go();
  console.log('online:',r.body);
})();
