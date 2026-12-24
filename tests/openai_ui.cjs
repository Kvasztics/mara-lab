/* Optional UI regressions: NODE_PATH=/path/to/node_modules node tests/openai_ui.cjs */
const {JSDOM, VirtualConsole} = require('jsdom');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const tick = () => new Promise(resolve => setImmediate(resolve));
async function boot(html, script, setup) {
  const errors = [];
  const vc = new VirtualConsole();
  vc.on('jsdomError', error => errors.push(error));
  const dom = new JSDOM(html, {url: 'https://mara.test/', runScripts:'outside-only', virtualConsole:vc});
  setup(dom.window);
  dom.window.eval(fs.readFileSync(path.join(root,script),'utf8'));
  await tick(); await tick();
  assert.deepEqual(errors, [], 'No UI initialization errors');
  return dom;
}
(async () => {
  let failCatalogue = false;
  const model = await boot(`<form><select id="model-provider"><option value="llamacpp">Local</option><option value="openai" selected>API</option></select>
    <select name="basemodel" id="base-model"><option value="owner/saved-outside-catalogue">Saved</option></select>
    <input id="modelinfo" value="{}"><div id="modelinfo-capabilities"></div>
    <div id="remote-model-field"><input id="remote-model-id" value="owner/saved-outside-catalogue"><button type="button" id="remote-model-apply">Use</button></div>
    <input type="checkbox" id="cap-tools"><input type="checkbox" id="cap-thinking">
    <div id="model-mmproj-field"></div></form>`, 'public/assets/js/model.js', window => {
      window.fetch = async (url, options) => {
        if (url.endsWith('providermodels')) return {ok:true,json:async()=>failCatalogue ? {success:false} : {success:true,models:['owner/a','owner/b']}};
        return {json:async()=>({success:true,modelinfo:{capabilities_known:false}})};
      };
    });
  const w=model.window, d=w.document;
  assert.equal(d.querySelector('#base-model').value,'owner/saved-outside-catalogue','Keep saved model absent from capped catalogue');
  assert.equal(d.querySelector('#cap-tools').disabled,false,'Unknown capabilities allow tool opt-in');
  d.querySelector('#remote-model-id').value='owner/manual';
  d.querySelector('#remote-model-apply').click();
  await tick();
  assert.equal(d.querySelector('#base-model').value,'owner/manual','Manual ID reaches real submitted selector');
  d.querySelector('#base-model').value='owner/b';
  d.querySelector('#base-model').dispatchEvent(new w.Event('change'));
  await tick();
  assert.equal(d.querySelector('#remote-model-id').value,'owner/b','Dropdown selection updates manual field');
  d.querySelector('#remote-model-id').value='owner/submit-without-apply';
  d.querySelector('form').dispatchEvent(new w.Event('submit',{cancelable:true}));
  assert.equal(new w.FormData(d.querySelector('form')).get('basemodel'),'owner/submit-without-apply','Save applies typed ID even without Use button');
  failCatalogue=true;
  d.querySelector('#model-provider').dispatchEvent(new w.Event('change'));
  await tick(); await tick();
  assert.equal(d.querySelector('#model-provider').value,'openai','Catalogue failure does not force local provider');
  d.querySelector('#remote-model-id').value='owner/works-without-catalogue';
  d.querySelector('#remote-model-apply').click();
  assert.equal(d.querySelector('#base-model').value,'owner/works-without-catalogue','Manual mode survives unavailable catalogue');
  w.close();

  const calls=[];
  const settings = await boot(`<form><select id="model-provider"><option value="llamacpp" selected>Local</option><option value="openai">API</option></select>
    <input id="provider_data"><input id="provider_url"><input type="hidden" id="external-api-url" name="external_api[url]" value="https://api.example.test/v1">
    <input id="external-api-csrf" value="csrf-fixture"><input id="external-api-key" type="password" value="">
    <div class="settings-provider-fields" data-provider="llamacpp"></div><div class="settings-provider-fields" data-provider="openai" hidden></div>
    <button id="provider-test" type="button">Test</button><span id="provider-status"></span></form>`, 'public/assets/js/scripts.js', window => {
      window.providerData={llamacpp:{url:'http://127.0.0.1:8082'},openai:{url:'https://api.example.test/v1'}};
      window.fetch=async (url,options)=>{calls.push(options.body);return {json:async()=>({success:true,message:'OK'})};};
    });
  const sw=settings.window, sd=sw.document;
  sd.querySelector('#model-provider').value='openai';
  sd.querySelector('#model-provider').dispatchEvent(new sw.Event('change'));
  assert.equal(sd.querySelector('#provider_url').value,'https://api.example.test/v1');
  assert.equal(sd.querySelector('[data-provider="openai"]').hidden,false);
  sd.querySelector('#provider_url').value='https://draft.example.test/v1';
  sd.querySelector('#model-provider').value='llamacpp';
  sd.querySelector('#model-provider').dispatchEvent(new sw.Event('change'));
  assert.equal(sd.querySelector('#external-api-url').value,'https://draft.example.test/v1','Remote URL survives switching away before Save');
  sd.querySelector('#model-provider').value='openai';
  sd.querySelector('#model-provider').dispatchEvent(new sw.Event('change'));
  assert.equal(sd.querySelector('#provider_url').value,'https://draft.example.test/v1');
  sd.querySelector('#provider-test').click();await tick();
  assert.equal(calls[0].get('csrf_token'),'csrf-fixture','Remote connection test includes session token');
  assert.equal(sd.querySelector('#external-api-key').value,'','Stored secret not populated into password input');
  sw.close();
  console.log('PASS OpenAI UI: saved/manual IDs, catalogue failure, dropdown/form synchronization, endpoint retention and CSRF.');
})().catch(error=>{console.error(error);process.exitCode=1;});
