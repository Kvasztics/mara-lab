const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { JSDOM } = require('jsdom');
const settle = () => new Promise(resolve => setTimeout(resolve, 10));

(async () => {
  const dom = new JSDOM(`<form>
    <select id="model-provider"><option value="llamacpp">llama.cpp</option><option value="ollama">Ollama</option><option value="openai">External API</option></select>
    <select id="base-model"><option value="saved.gguf">saved.gguf</option></select>
    <input id="modelinfo" value="{}"><div id="remote-model-field"><input id="remote-model-id"><button id="remote-model-apply" type="button">Apply</button></div>
  </form>`, { url: 'http://mara.test/main/models/1', runScripts: 'outside-only' });
  const w = dom.window, d = w.document;
  const provider = d.querySelector('#model-provider'), model = d.querySelector('#base-model');
  let release, failProvider = '', failWithException = false;
  const catalogues = { llamacpp: ['saved.gguf', 'second.gguf'], ollama: ['ollama:model'], openai: ['remote/model'] };
  const requests = [];
  w.console.error = () => {};
  w.fetch = async (url, options) => {
    const engine = options.body.get('provider');
    requests.push({ url, engine });
    if (url.endsWith('providermodels')) {
      if (release) await new Promise(resolve => { release.resolve = resolve; });
      if (engine === failProvider && failWithException) throw new Error('fixture network failure');
      return { ok: engine !== failProvider, json: async () => ({ success: engine !== failProvider, models: catalogues[engine] }) };
    }
    return { ok: true, json: async () => ({ success: true, modelinfo: { capabilities_known: false } }) };
  };
  w.eval(fs.readFileSync(path.join(__dirname, '../public/assets/js/model.js'), 'utf8'));
  await settle();
  const values = () => [...model.options].map(option => option.value);
  const change = engine => { provider.value = engine; provider.dispatchEvent(new w.Event('change')); };
  assert.deepEqual(values(), catalogues.llamacpp);
  release = {};
  change('ollama');
  assert.deepEqual(values(), [], 'Old provider options disappear immediately, before the next response');
  assert.equal(model.disabled, true);
  const resume = release.resolve; release = null; resume(); await settle();
  assert.deepEqual(values(), catalogues.ollama);
  change('openai'); await settle();
  assert.deepEqual(values(), catalogues.openai, 'External list contains no local GGUF or Ollama entries');
  d.querySelector('#remote-model-id').value = 'private/manual-model';
  d.querySelector('#remote-model-apply').click(); await settle();
  assert.equal(model.value, 'private/manual-model');
  change('llamacpp'); await settle();
  assert.deepEqual(values(), catalogues.llamacpp);
  assert.equal(model.value, 'saved.gguf');
  change('openai'); await settle();
  assert.equal(model.value, 'private/manual-model', 'Manual API ID survives a round trip to a local engine');
  failProvider = 'ollama';
  change('ollama'); await settle();
  assert.equal(provider.value, 'openai');
  assert.equal(model.value, 'private/manual-model', 'Failed local list restores both the previous engine and selection');
  assert.deepEqual(values(), ['private/manual-model', 'remote/model']);
  failProvider = ''; change('llamacpp'); await settle();
  failProvider = 'openai'; failWithException = true;
  change('openai'); await settle();
  assert.equal(provider.value, 'openai');
  assert.deepEqual(values(), ['private/manual-model'], 'Unavailable API catalogue keeps only its own manual ID');
  assert.equal(model.disabled, false);
  assert(requests.some(request => request.engine === 'ollama'));
  dom.window.close();
  console.log('PASS provider model selector: list isolation, pending response, manual IDs, engine round trips and catalogue failures.');
})().catch(error => { console.error(error); process.exitCode = 1; });
