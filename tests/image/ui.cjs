const fs=require('fs');const assert=require('assert');const {JSDOM}=require('jsdom');
const html=fs.readFileSync(process.argv[2] || '/tmp/mara-image-ui.html','utf8');
const code=fs.readFileSync(require('path').join(__dirname,'../../public/assets/js/image.js'),'utf8');
const pause=()=>new Promise(r=>setTimeout(r,25));
(async()=>{
const dom=new JSDOM(html,{url:'http://mara.test/image/view',runScripts:'outside-only'});const w=dom.window;
let images=[{name:'gen_20261220_120000_aaaaaaaaaaaaaaaa.png',image:'http://mara.test/genimages/user_1/a.png'},{name:'gen_20261220_120001_bbbbbbbbbbbbbbbb.png',image:'http://mara.test/genimages/user_1/b.png'}];
let generated=[],deleted=[],failGenerate=0;let logReads=0;let clickedDownload=false;
w._confirm=(text,callback)=>{assert(text.includes('2'));callback();};w.modalClose=()=>{};w.modalOpen=()=>{};
w.URL.createObjectURL=()=> 'blob:http://mara.test/test';w.URL.revokeObjectURL=()=>{};
w.HTMLAnchorElement.prototype.click=function(){clickedDownload=this.download==='mara-images.zip';};
w.fetch=async (url,options={})=>{
 const p=new URL(url,w.location.href).pathname.split('/').pop();
 const body=options.body?JSON.parse(options.body):{};
 let data;
 if(p==='options')data={samplers:['Euler'],schedulers:[],models:[],upscalers:[]};
 else if(p==='gallery')data={images};
 else if(p==='logs'){logReads++;data={events:[{event:'error',message:'CUDA out of memory'}]};}
 else if(p==='generate'){
  generated.push(body);if(failGenerate && generated.length===failGenerate)return {ok:false,status:500,json:async()=>({success:false,error:'test failure'})};
  data={images:[`http://mara.test/genimages/user_1/generated${generated.length}.png`],elapsed:1,seed:body.seed};
 }
 else if(p==='deleteimage'){deleted.push(body);images=images.filter(i=>i.name!==body.name);data={};}
 else if(p==='downloadselected')return {ok:true,status:200,headers:{get:()=> 'application/zip'},blob:async()=>new w.Blob(['zip'])};
 else if(p==='progress')data={active:false};
 else if(p==='server')data={available:true};
 else throw new Error('Unexpected '+p);
 return {ok:true,status:200,json:async()=>({success:true,...data})};
};
w.eval(code);await pause();await pause();
const d=w.document;const el=id=>d.getElementById(id);
assert(!el('image_count').disabled);assert(el('image_count').querySelector('[value="6"]').disabled);
const before=[...el('image_size').options].map(o=>o.value);
const ratios=['1:1','1:1','1:1','1:1','4:3','13:19','19:13','16:9','9:16'];
assert.deepEqual([...el('image_size').options].map(o=>o.text.match(/\(([^)]+)\)/)[1]),ratios);
el('img2img-mode').checked=true;el('img2img-mode').dispatchEvent(new w.Event('change'));
assert.deepEqual([...el('image_size').options].map(o=>o.value),before);
el('img2img-mode').checked=false;el('img2img-mode').dispatchEvent(new w.Event('change'));
el('image_count').value='2';el('prompt').value='A painting';el('seed').value='100';
el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
assert.equal(generated.length,2);assert.deepEqual(generated.map(g=>g.image_count),[1,1]);assert.deepEqual(generated.map(g=>g.seed),[100,101]);assert.equal(el('batchGallery').children.length,2);
// Four images use four distinct sequential requests, wrapping explicit seeds safely.
generated=[];el('image_count').value='4';el('seed').value='2147483647';
el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
assert.equal(generated.length,4);assert.deepEqual(generated.map(g=>g.seed),[2147483647,0,1,2]);assert.equal(el('batchGallery').children.length,6);
el('image_count').value='2';
// Later failure must retain the first completed image and show a partial-batch notice.
generated=[];failGenerate=2;el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
assert.equal(el('batchGallery').children.length,7);assert(el('image-status').textContent.includes('remain saved'));
d.querySelector('[data-tab="settings"]').click();await pause();assert.equal(logReads,1);assert(el('image-log-content').textContent.includes('CUDA'));
d.querySelector('[data-tab="gallery"]').click();await pause();assert.equal(d.querySelectorAll('.gallery-select').length,2);
el('gallery-select-all').click();assert.equal(el('gallery-select-all').getAttribute('aria-pressed'),'true');
el('gallery-select-all').click();assert(el('gallery-delete-selected').hidden);
d.querySelector('.gallery-select').click();el('gallery-select-all').click();
assert(!el('gallery-delete-selected').hidden);assert(el('gallery-selection-count').textContent.includes('2'));
el('gallery-download-selected').click();await pause();assert(clickedDownload);
el('gallery-delete-selected').click();await pause();await pause();assert.equal(deleted.length,2);assert(deleted.every(x=>x.csrf_token==='fixture-csrf'));assert.equal(el('gallery').children.length,0);assert(el('gallery-delete-selected').hidden);assert(el('gallery-select-all').disabled);
dom.window.close();console.log('Real rendered Image UI: all edit sizes, Qwen sequential batches/seeds, partial preservation, logs, selection, ZIP and multi-delete: PASS');
})().catch(error=>{console.error(error);process.exit(1);});
