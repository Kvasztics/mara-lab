const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {JSDOM}=require('jsdom');
const tick=()=>new Promise(resolve=>setTimeout(resolve,15));
(async()=>{
 const html=`<div id="modelImageModal"><div class="image-modal-header"><button id="model-portrait-upload">Upload</button><input id="model-portrait-file" type="file"></div><div class="image-modal-body"><p id="model-portrait-status" data-token="csrf" data-model-id="3" data-uploading="Uploading" data-success="Selected; save character" data-error="Upload failed" data-limit="Image too big"></p><div class="main-gallery-grid"></div></div></div><img id="model-avatar"><input id="hidden-image-input">`;
 const rendered=process.argv[2]?fs.readFileSync(process.argv[2],'utf8'):html;
 const dom=new JSDOM(rendered,{url:'https://mara.test/main/models/3',runScripts:'outside-only'}),w=dom.window,d=w.document;
 if(process.argv[2]){
  const css=fs.readFileSync(path.join(__dirname,'../public/assets/css/basic.css'),'utf8');const style=d.createElement('style');style.textContent=css.slice(css.lastIndexOf('#modelImageModal .image-modal-content'));d.head.append(style);
  assert.equal(w.getComputedStyle(d.querySelector('.image-modal-body')).overflowY,'auto','Gallery body is scrollable');
  assert.equal(w.getComputedStyle(d.querySelector('.image-modal-content')).display,'flex','Modal uses bounded column layout');
  assert(d.querySelector('.image-modal-header #model-portrait-upload'),'Upload is beside the modal heading');
 }
 const filename='portrait_7_'+'a'.repeat(32)+'.png';let requests=[],fail=false;
 w.loadGalleryImage=url=>{d.querySelector('#model-avatar').src=url;d.querySelector('#hidden-image-input').value=url.split('/').pop();};
 w.confirm=()=>true;
 w.fetch=async(url,options)=>{requests.push({url,options});if(url.endsWith('deleteportrait'))return {ok:!fail,json:async()=>fail?{success:false,error:'Portrait in use'}:{success:true,fallback:'https://mara.test/assets/img/models/noimage.png'}};return {ok:!fail,json:async()=>fail?{success:false,error:'Server rejected image'}:{success:true,filename,url:'https://mara.test/assets/img/models/'+filename}};};
 w.eval(fs.readFileSync(path.join(__dirname,'../public/assets/js/model-portrait.js'),'utf8'));await tick();
 const input=d.querySelector('#model-portrait-file'),status=d.querySelector('#model-portrait-status');
 Object.defineProperty(input,'files',{configurable:true,value:[new w.File(['png'],'photo.png',{type:'image/png'})]});
 input.dispatchEvent(new w.Event('change'));await tick();
 assert.equal(requests.length,1);assert.equal(requests[0].options.body.get('token'),'csrf');assert.equal(requests[0].options.body.get('model_id'),'3');
 assert.equal(d.querySelector('#hidden-image-input').value,filename,'Upload selects filename for later explicit character save');
 assert.equal(d.querySelector('.main-gallery-grid img').alt,'photo.png');assert.equal(status.textContent,status.dataset.success);
 assert.equal(d.querySelector('#model-portrait-upload').disabled,false);
 const remove=d.querySelector('[data-portrait-delete]');assert(remove&&remove.tagName==='BUTTON','Uploaded portraits get touch/keyboard delete button');
 fail=true;remove.click();await tick();assert.equal(status.textContent,'Portrait in use');assert(d.querySelector('[data-portrait-delete]'),'Rejected deletion retains image');
 fail=false;remove.click();await tick();assert.equal(d.querySelectorAll('.main-gallery-grid img').length,0);assert.equal(d.querySelector('#hidden-image-input').value,'noimage.png','Deleted unsaved selection resets preview');
 input.dispatchEvent(new w.Event('change'));await tick();

 fail=true;input.dispatchEvent(new w.Event('change'));await tick();
 assert.equal(status.textContent,'Server rejected image');assert.equal(d.querySelectorAll('.main-gallery-grid img').length,1,'Failed upload leaves previous selection intact');
 Object.defineProperty(input,'files',{configurable:true,value:[{name:'big.png',size:11*1024*1024}]});
 input.dispatchEvent(new w.Event('change'));await tick();assert.equal(requests.length,5,'Oversized image blocked before network');assert.equal(status.textContent,status.dataset.limit);
 w.close();console.log('PASS portrait UI: multipart/CSRF, gallery insertion, selection without save, errors and client size limit.');
})().catch(error=>{console.error(error);process.exitCode=1;});
