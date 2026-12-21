const fs=require('fs');const assert=require('assert');const {JSDOM}=require('jsdom');
const html=fs.readFileSync(process.argv[2] || '/tmp/mara-image-ui.html','utf8');
const code=fs.readFileSync(require('path').join(__dirname,'../../public/assets/js/image.js'),'utf8');
const pause=()=>new Promise(r=>setTimeout(r,25));
(async()=>{
const dom=new JSDOM(html,{url:'http://mara.test/image/view',runScripts:'outside-only'});const w=dom.window;
let images=[{name:'gen_20261220_120000_aaaaaaaaaaaaaaaa.png',image:'http://mara.test/genimages/user_1/a.png'},{name:'gen_20261220_120001_bbbbbbbbbbbbbbbb.png',image:'http://mara.test/genimages/user_1/b.png'}];
let generated=[],deleted=[],failGenerate=0;let logReads=0;let clickedDownload=false;
let timeoutSaves=[];let launchSaves=[];let forgeLaunchSaves=[];let serverActions=[];let failSaveAction=null;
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
 else if(p==='server'){
  serverActions.push(body);
  if(body.action===failSaveAction)return {ok:false,status:500,json:async()=>({success:false,error:'test save failure'})};
  if(body.action==='save-timeout'){timeoutSaves.push(body);data={timeout:body.timeout,message:'Runtime setting saved.'};}
  else if(body.action==='save-qwen-launch'){launchSaves.push(body);data={settings:body.settings,message:'Launch settings saved.'};}
  else if(body.action==='save-forge-launch'){forgeLaunchSaves.push(body);data={settings:body.settings,message:'Launch settings saved.'};}
  else data={available:true};
 }
 else throw new Error('Unexpected '+p);
 return {ok:true,status:200,json:async()=>({success:true,...data})};
};
w.eval(code);await pause();await pause();
const d=w.document;const el=id=>d.getElementById(id);
assert(!el('image_count').disabled);assert(el('image_count').querySelector('[value="6"]').disabled);
const before=[...el('image_size').options].map(o=>o.value);
const ratios=['1:1','1:1','1:1','1:1','4:3','13:19','19:13','16:9','9:16','1:1','1:1','4:3','3:4','16:9','9:16'];
const common=['512x512','768x768','1024x1024','992x992','1152x864','832x1216','1216x832','1024x576','576x1024'];
const large=['1536x1536','2048x2048','2048x1536','1536x2048','2048x1152','1152x2048'];
assert.deepEqual(before,[...common,...large]);
const selectSize=size=>{el('image_size').value=size;el('image_size').dispatchEvent(new w.Event('change'));};
const selectBackend=async backend=>{el('image-backend').value=backend;el('image-backend').dispatchEvent(new w.Event('change'));await pause();};
assert(el('qwen-large-size-note').hidden);
selectSize('2048x1152');
assert.equal(el('width').value,'2048');assert.equal(el('height').value,'1152');
assert(!el('qwen-large-size-note').hidden);
await selectBackend('forge');
assert.deepEqual([...el('image_size').options].map(o=>o.value),common);
assert.equal(el('image_size').value,'1024x1024');assert(el('qwen-large-size-note').hidden);
selectSize('832x1216');
await selectBackend('qwen2');assert.equal(el('image_size').value,'2048x1152');
await selectBackend('forge');assert.equal(el('image_size').value,'832x1216');
await selectBackend('qwen2');assert.equal(el('image_size').value,'2048x1152');

assert.deepEqual([...el('image_size').options].map(o=>o.text.match(/\(([^)]+)\)/)[1]),ratios);
el('img2img-mode').checked=true;el('img2img-mode').dispatchEvent(new w.Event('change'));
assert.deepEqual([...el('image_size').options].map(o=>o.value),before);
el('img2img-mode').checked=false;el('img2img-mode').dispatchEvent(new w.Event('change'));
assert(!el('qwen-rgba-controls').hidden);assert(!el('transparent_background').disabled);
assert(!el('transparent_background').checked);assert(el('qwen-rgba-note').hidden);
el('transparent_background').click();assert(!el('qwen-rgba-note').hidden);
assert(!el('qwen-vae-controls').hidden);
assert(!el('vae_tiling').checked);assert(el('vae_tile_size').disabled);
el('vae_tiling').click();el('vae_tile_size').value='384';
assert(!el('vae-tile-size-group').hidden);assert(!el('vae_tile_size').disabled);
await selectBackend('forge');
assert(el('qwen-vae-controls').hidden);assert(el('vae_tiling').disabled);
assert(el('qwen-rgba-controls').hidden);assert(el('transparent_background').disabled);
await selectBackend('qwen2');
assert(el('vae_tiling').checked);assert.equal(el('vae_tile_size').value,'384');
assert(el('transparent_background').checked);assert(!el('qwen-rgba-note').hidden);
selectSize('2048x2048');
el('image_count').value='2';el('prompt').value='A painting';el('seed').value='100';
el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
assert.equal(generated.length,2);assert(generated.every(g=>g.width===2048 && g.height===2048 && g.backend==='qwen2' && g.vae_tiling===true && g.vae_tile_size===384 && g.transparent_background===true && g.prompt==='A painting'));assert.deepEqual(generated.map(g=>g.image_count),[1,1]);assert.deepEqual(generated.map(g=>g.seed),[100,101]);assert.equal(el('batchGallery').children.length,2);
el('vae_tiling').click();assert(el('vae_tile_size').disabled);
el('transparent_background').click();assert(el('qwen-rgba-note').hidden);
selectSize('1024x1024');
assert(el('qwen-large-size-note').hidden);
// Four images use four distinct sequential requests, wrapping explicit seeds safely.
generated=[];el('image_count').value='4';el('seed').value='2147483647';
el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
assert.equal(generated.length,4);assert(generated.every(g=>g.vae_tiling===false && !("vae_tile_size" in g) && g.transparent_background===false));assert.deepEqual(generated.map(g=>g.seed),[2147483647,0,1,2]);assert.equal(el('batchGallery').children.length,6);
el('image_count').value='2';
// Later failure must retain the first completed image and show a partial-batch notice.
generated=[];failGenerate=2;el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
assert.equal(el('batchGallery').children.length,7);assert(el('image-status').textContent.includes('remain saved'));
d.querySelector('[data-tab="settings"]').click();await pause();assert.equal(logReads,1);assert(el('image-log-content').textContent.includes('CUDA'));
const qwenSettings=d.querySelector('[data-runtime-backend="qwen2"]');
const forgeSettings=d.querySelector('[data-runtime-backend="forge"]');
const launchSection=el('qwen-launch-settings'),forgeSection=el('forge-launch-settings');
const qwenTimeout=el('runtime-timeout-qwen2'),forgeTimeout=el('runtime-timeout-forge');
const submit=async settings=>{settings.querySelector('button[type="submit"]').click();await pause();};
for(const settings of [qwenSettings,forgeSettings]){
 assert.equal(settings.tagName,'FORM');
 assert.equal(settings.querySelectorAll('button[type="submit"]').length,1);
 assert.equal(settings.querySelectorAll('.image-runtime-reset').length,1);
 assert.equal(settings.querySelectorAll('.image-runtime-status').length,1);
 assert.equal(settings.querySelectorAll('[data-launch-settings]').length,1);
 assert.equal(settings.querySelectorAll('input[name="timeout"]').length,1);
 assert.equal(settings.querySelectorAll('form').length,0);
}
assert(qwenSettings.contains(launchSection));assert(forgeSettings.contains(forgeSection));
assert.equal(qwenTimeout.value,'1800');assert.equal(forgeTimeout.value,'600');
assert.equal(el('qwen-vram').value,'18');
assert.equal(launchSection.querySelector('output').value,'9');
el('qwen-vram').value='17';el('qwen-vram').dispatchEvent(new w.Event('input',{bubbles:true}));
assert.equal(launchSection.querySelector('output').value,'8.5');
el('qwen-cache-type').value='q8_0';el('qwen-rng').value='cpu';el('qwen-prefix_cache').click();
assert(el('qwen-cache-type').disabled);
qwenTimeout.value='2400';qwenTimeout.dispatchEvent(new w.Event('input',{bubbles:true}));
assert.equal(qwenSettings.querySelector('output[for="runtime-timeout-qwen2"]').value,'2400');
await submit(qwenSettings);
assert.deepEqual(launchSaves,[{csrf_token:'fixture-csrf',backend:'qwen2',action:'save-qwen-launch',settings:{vram_half_gib:17,cpu_offload:true,diffusion_fa:true,prefix_cache:false,cache_type:'q8_0',verbose:true,rng:'cpu'}}]);
assert.deepEqual(timeoutSaves,[{csrf_token:'fixture-csrf',backend:'qwen2',action:'save-timeout',timeout:2400}]);
assert(el('qwen-cache-type').disabled);
assert(qwenSettings.querySelector('.image-runtime-status').textContent.includes('Launch settings saved.'));
assert(qwenSettings.querySelector('.image-runtime-status').textContent.includes('Runtime setting saved.'));
await submit(qwenSettings);
assert.equal(serverActions.length,2);
assert(qwenSettings.querySelector('.image-runtime-status').textContent.includes('No settings changed.'));
qwenSettings.querySelector('.image-runtime-reset').click();
assert.equal(el('qwen-vram').value,'18');assert(el('qwen-prefix_cache').checked);assert(!el('qwen-cache-type').disabled);
assert.equal(el('qwen-cache-type').value,'auto');assert.equal(qwenTimeout.value,'1800');
assert.equal(serverActions.length,2);
await submit(qwenSettings);
assert.equal(launchSaves[1].settings.vram_half_gib,18);assert.equal(launchSaves[1].settings.rng,'auto');assert.equal(timeoutSaves[1].timeout,1800);
assert.equal(forgeTimeout.value,'600');assert.equal(forgeLaunchSaves.length,0);

assert.equal(el('forge-vram_mode').value,'auto');
el('forge-vram_mode').value='low';el('forge-attention').value='pytorch';
el('forge-upcast').value='force';el('forge-cuda_stream').click();el('forge-offload').click();
forgeTimeout.value='900';await submit(forgeSettings);
assert.deepEqual(forgeLaunchSaves,[{csrf_token:'fixture-csrf',backend:'forge',action:'save-forge-launch',settings:{vram_mode:'low',attention:'pytorch',upcast:'force',offload:true,cuda_malloc:false,cuda_stream:true,pin_shared_memory:false,disable_xformers:false}}]);
assert.equal(timeoutSaves[2].backend,'forge');assert.equal(timeoutSaves[2].timeout,900);
forgeSettings.querySelector('.image-runtime-reset').click();
assert.equal(el('forge-vram_mode').value,'auto');assert.equal(el('forge-attention').value,'auto');
assert(!el('forge-cuda_stream').checked);assert(!el('forge-offload').checked);
assert.equal(forgeTimeout.value,'600');
assert.equal(forgeLaunchSaves.length,1);assert.equal(el('qwen-vram').value,'18');

// Partial save: successful timeout is retained, only failed launch is retried.
failSaveAction='save-forge-launch';await submit(forgeSettings);
const forgeStatus=forgeSettings.querySelector('.image-runtime-status');
assert(forgeStatus.classList.contains('error'));assert(forgeStatus.textContent.includes('test save failure'));
assert(forgeStatus.textContent.includes('Runtime setting saved.'));
assert.equal(timeoutSaves[3].timeout,600);assert.equal(forgeLaunchSaves.length,1);
failSaveAction=null;await submit(forgeSettings);
assert.equal(forgeLaunchSaves.length,2);assert.equal(timeoutSaves.length,4);assert(!forgeStatus.classList.contains('error'));

// Conversely, retry only timeout after launch succeeds.
el('qwen-prefix_cache').click();qwenTimeout.value='2700';
failSaveAction='save-timeout';await submit(qwenSettings);
const qwenStatus=qwenSettings.querySelector('.image-runtime-status');
assert(qwenStatus.classList.contains('error'));assert(qwenStatus.textContent.includes('Launch settings saved.'));
assert(qwenStatus.textContent.includes('test save failure'));assert(el('qwen-cache-type').disabled);
assert.equal(launchSaves.length,3);assert.equal(timeoutSaves.length,4);
failSaveAction=null;await submit(qwenSettings);
assert.equal(launchSaves.length,3);assert.equal(timeoutSaves.length,5);assert.equal(timeoutSaves[4].timeout,2700);
assert(!qwenStatus.classList.contains('error'));
assert(serverActions.every(x=>x.action.startsWith('save-')));
console.log('Unified Qwen/Forge save and reset, both output sliders, no-op, partial failure and retry: PASS');

d.querySelector('[data-tab="gallery"]').click();await pause();assert.equal(d.querySelectorAll('.gallery-select').length,2);
el('gallery-select-all').click();assert.equal(el('gallery-select-all').getAttribute('aria-pressed'),'true');
el('gallery-select-all').click();assert(el('gallery-delete-selected').hidden);
d.querySelector('.gallery-select').click();el('gallery-select-all').click();
assert(!el('gallery-delete-selected').hidden);assert(el('gallery-selection-count').textContent.includes('2'));
el('gallery-download-selected').click();await pause();assert(clickedDownload);
el('gallery-delete-selected').click();await pause();await pause();assert.equal(deleted.length,2);assert(deleted.every(x=>x.csrf_token==='fixture-csrf'));assert.equal(el('gallery').children.length,0);assert(el('gallery-delete-selected').hidden);assert(el('gallery-select-all').disabled);
dom.window.close();console.log('Real rendered Image UI: native Qwen 2K, Forge size isolation, all edit sizes, Qwen sequential batches/seeds, partial preservation, logs, selection, ZIP and multi-delete: PASS');
})().catch(error=>{console.error(error);process.exit(1);});
