const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {JSDOM,VirtualConsole}=require('jsdom');
const pause=()=>new Promise(resolve=>setTimeout(resolve,25));
(async()=>{
 const html=fs.readFileSync(process.argv[2]||'/tmp/external-image-render.html','utf8');
 const errors=[],vc=new VirtualConsole();vc.on('jsdomError',e=>errors.push(e));
 const dom=new JSDOM(html,{url:'http://mara.test/image/view',runScripts:'outside-only',virtualConsole:vc});
 const w=dom.window,d=w.document;const calls=[],generated=[],progress=[];
 let profile='venice',failAt=0;
 w.URL.createObjectURL=()=> 'blob:http://mara.test/fixture';w.URL.revokeObjectURL=()=>{};
 w.fetch=async (url,options={})=>{
  const parsed=new URL(url,w.location.href),route=parsed.pathname.split('/').pop();
  const body=options.body?JSON.parse(options.body):null;
  if(parsed.pathname.startsWith('/genimages/'))return {ok:true,status:200,blob:async()=>new w.Blob([Uint8Array.from(Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==','base64'))],{type:'image/png'})};
  calls.push({route,body});let data={};
  if(route==='options'){
   if(parsed.searchParams.get('backend')==='external')data={profile,models:profile==='venice'?['painting']:[],edit_models:profile==='venice'?['painting-edit']:[],model_info:{painting:{aspectRatios:['1:1','16:9'],resolutions:['1K','2K'],qualities:['low','high']}},edit_model_info:{'painting-edit':{aspectRatios:['1:1','16:9']}},samplers:[],schedulers:[],upscalers:[]};
   else data={samplers:['Euler'],schedulers:[],models:['local-checkpoint.safetensors'],upscalers:[]};
  }else if(route==='generate'){
   generated.push(body);
   if(generated.length===failAt)return {ok:false,status:502,json:async()=>({success:false,error:'fixture API failure'})};
   data={images:[`http://mara.test/genimages/user_1/generated-${generated.length}.png`],elapsed:1,seed:null};
  }else if(route==='progress'){progress.push(body);data={active:false};}
  else if(route==='externalsettings'){
   if(body.action==='save'){profile=body.settings.profile;data={settings:{profile,url:body.settings.url,timeout:body.settings.timeout,key_configured:!!body.settings.api_key}};}
  }else if(route==='gallery')data={images:[]};
  else if(route==='logs')data={events:[]};
  return {ok:true,status:200,json:async()=>({success:true,...data})};
 };
 w.eval(fs.readFileSync(path.join(__dirname,'../../public/assets/js/image.js'),'utf8'));
 await pause();
 d.querySelector('#image-backend').value='external';d.querySelector('#image-backend').dispatchEvent(new w.Event('change'));await pause();
 assert.equal(d.querySelector('#api-model-id').value,'painting');
 assert.deepEqual([...d.querySelector('#modelSelect').options].map(x=>x.value),['painting'],'No stale local models in external selector');
 assert.equal(d.querySelector('#sampler_name').closest('.form-group').hidden,true);
 assert.equal(d.querySelector('#qwen-vae-controls').hidden,true);
 assert.equal(d.querySelector('#qwen-rgba-controls').hidden,true);
 assert.equal(d.querySelector('#image-mark-open').hidden,true);
 d.querySelector('#prompt').value='A canal';d.querySelector('#image_count').value='2';
 d.querySelector('#api-sizing').value='ratio';d.querySelector('#api-sizing').dispatchEvent(new w.Event('change'));
 d.querySelector('#api-ratio').value='16:9';d.querySelector('#api-resolution').value='2K';d.querySelector('#api-quality').value='low';
 d.querySelector('#image-form').dispatchEvent(new w.Event('submit',{cancelable:true}));await pause();await pause();
 assert.equal(generated.length,2,'Explicit two-image request becomes exactly two paid generation calls');
 assert(generated.every(x=>x.backend==='external'&&x.image_count===1&&x.model==='painting'&&x.api_ratio==='16:9'));
 assert(generated.every(x=>!Object.hasOwn(x,'vae_tiling')&&!Object.hasOwn(x,'transparent_background')));
 assert.equal(progress.length,0,'Never poll local progress endpoints for an external API job');
 d.querySelector('#img2img-mode').checked=true;d.querySelector('#img2img-mode').dispatchEvent(new w.Event('change'));
 assert.equal(d.querySelector('#api-model-id').value,'painting-edit','Editing selects the edit catalogue');
 assert.equal(d.querySelector('#api-quality').value,'','Edit request cannot inherit unsupported generation quality');
 assert.equal(d.querySelector('#api-quality-group').hidden,true);
 d.querySelector('#image_count').value='1';
 d.querySelector('#image-form').dispatchEvent(new w.Event('submit',{cancelable:true}));await pause();await pause();
 const edit=generated.at(-1);assert.equal(edit.mode,'img2img');assert(edit.init_image.startsWith('data:image/png;base64,'));assert.equal(edit.api_advanced,false);
 d.querySelector('#image-api-profile').value='openai';d.querySelector('#image-api-profile').dispatchEvent(new w.Event('change'));
 d.querySelector('#image-api-key').value='DUMMY-PRIVATE-KEY';
 d.querySelector('#image-api-settings').dispatchEvent(new w.Event('submit',{cancelable:true}));await pause();await pause();
 assert.equal(d.querySelector('#api-model-id').value,'','Changing service clears previous service model IDs');
 assert.equal(d.querySelector('#image-api-key').value,'','Key input cleared after save');
 assert.equal(d.querySelector('#api-size-group').hidden,false);
 assert.equal(d.querySelector('#api-sizing-group').hidden,true);
 d.querySelector('#image-api-url').value='https://draft-ignored.example.test/v1';
 d.querySelector('#image-api-test').click();await pause();
 const test=calls.filter(x=>x.route==='externalsettings'&&x.body.action==='test').at(-1);
 assert.equal(Object.hasOwn(test.body,'settings'),false,'Connection test never sends draft endpoint/key');
 d.querySelector('#img2img-mode').checked=false;d.querySelector('#img2img-mode').dispatchEvent(new w.Event('change'));
 d.querySelector('#api-model-id').value='manual-image-id';d.querySelector('#api-model-id').dispatchEvent(new w.Event('input'));
 d.querySelector('#image_count').value='2';failAt=generated.length+2;
 const before=generated.length;
 d.querySelector('#image-form').dispatchEvent(new w.Event('submit',{cancelable:true}));await pause();await pause();
 assert.equal(generated.length,before+2,'Batch failure never retries or sends later requests');
 assert(d.querySelector('#image-status').textContent.includes('fixture API failure'));
 assert(d.querySelector('#batchGallery').children.length>=1,'Successful earlier image remains visible after batch failure');
 assert.deepEqual(errors,[]);
 w.close();
 console.log('PASS external image UI: separate catalogues, backend/control isolation, generate/edit, explicit batches, partial failure, saved settings and secret-safe test.');
})().catch(error=>{console.error(error);process.exitCode=1;});
