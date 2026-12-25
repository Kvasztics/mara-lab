//-----------------------------------------------------------------------------
//  Modal nyitása
//-----------------------------------------------------------------------------
function modalOpen(mid)
  {
    document.getElementById(mid).style.visibility = 'visible';
    document.getElementById(mid).style.opacity    = 1;
    return false;
  }
//-----------------------------------------------------------------------------
//  Modal nyitása
//-----------------------------------------------------------------------------
function modalClose(mid)
  {
    document.getElementById(mid).style.visibility = 'hidden';
    document.getElementById(mid).style.opacity    = 0;
    return false;
  }  
//-----------------------------------------------------------------------------
// Adat törlése
//-----------------------------------------------------------------------------
function delete_callback(id, href)
  {   
    wXHR.onsuccess = function(event)
      {
        document.getElementById('_loader').className = '';
        var jsonData = JSON.parse(event.responseText);  
        if (jsonData.msg) {_alert(jsonData.msg);}
        if (jsonData.href) {window.location.href = jsonData.href;} else {modalClose('modal_pconfirm');}
      }        
    document.getElementById('_loader').className = 'loader';            
    wXHR.post(DIR_HOST+'/mara/'+href+'delete', {'id': id});
    return false;               
  }
//-----------------------------------------------------------------------------
// Sidebar nyitása / zárása
//-----------------------------------------------------------------------------
function toggleSidebar(force = null)
{
    const body = document.body;
    const toggle = document.getElementById('sidebar-toggle');

    const open = force === null
        ? !body.classList.contains('sidebar-open')
        : force;

    body.classList.toggle('sidebar-open', open);

    if (toggle) {
        toggle.setAttribute(
            'aria-expanded',
            open ? 'true' : 'false'
        );
    }
}
/* ==========================================================================
   MODEL PARAMETERS
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.range-group').forEach(group => {

        const range  = group.querySelector('input[type="range"]');
        const number = group.querySelector('.range-number');
        const optional = group.hasAttribute('data-range-optional');

        if (!range || !number) {
            return;
        }

        // Slider -> számmező
        range.addEventListener('input', function () {
            number.value = range.value;
        });

        // Számmező -> slider
        number.addEventListener('input', function () {

            if (number.value === '') {
                if (optional) range.value = range.dataset.default;
                return;
            }

            let value = Number(number.value);

            if (!Number.isFinite(value)) {
                return;
            }

            const min = Number(range.min);
            const max = Number(range.max);

            value = Math.max(min, Math.min(max, value));

            range.value = value;
        });

        // Elhagyáskor igazítsuk a tényleges sliderértékhez
        number.addEventListener('change', function () {

            if (optional) return;

            if (number.value === '') {
                number.value = range.value;
                return;
            }

            number.value = range.value;
        });

    });


    /* --------------------------------------------------------------
       REPEAT LAST N - speciális -1 állapot
       -------------------------------------------------------------- */

    const repeatLastAuto =
        document.getElementById('repeat-last-auto');

    const repeatLastRange =
        document.getElementById('param-repeat-last-n');

    const repeatLastNumber =
        document.getElementById('number-repeat-last-n');

    if (repeatLastAuto && repeatLastRange && repeatLastNumber) {

        const repeatLastItem =
            repeatLastRange.closest('.parameter-item');

        function updateRepeatLastN()
        {
            const automatic = repeatLastAuto.checked;

            repeatLastRange.disabled = automatic;
            repeatLastNumber.disabled = automatic;

            repeatLastItem.classList.toggle(
                'is-auto',
                automatic
            );
        }

        repeatLastAuto.addEventListener(
            'change',
            updateRepeatLastN
        );

        updateRepeatLastN();
    }

});
/* ==========================================================================
   MODEL EDITOR - PSYCHE
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const psycheSwitch =
        document.getElementById('model-psyche-enabled');

    const psycheContent =
        document.getElementById('model-psyche-content');

    if (!psycheSwitch || !psycheContent) {
        return;
    }

    function updatePsyche()
    {
        psycheContent.hidden = !psycheSwitch.checked;
    }

    psycheSwitch.addEventListener('change', updatePsyche);

    const selection = document.getElementById('psyche-id');
    const version = document.getElementById('psyche-version');
    const insert = document.getElementById('psyche-insert');
    const entries = psycheContent.querySelectorAll('[data-psyche]');
    entries.forEach(entry => entry.addEventListener('click', () => {
        const record = JSON.parse(entry.dataset.psyche);
        selection.value = record.id;
        version.value = record.version;
        document.getElementById('psyche-prompt').value = record.prompt;
        document.getElementById('psyche-memory').value = record.memory;
        document.getElementById('psyche-reason').value = record.reason;
        insert.checked = false;
        insert.disabled = entry.dataset.current !== '1';
        entries.forEach(item => {
            item.classList.toggle('active', item === entry);
            item.setAttribute('aria-pressed', String(item === entry));
        });
    }));

    updatePsyche();

});
/* ==========================================================================
   MODEL EDITOR - TABS
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const tabs =
        document.querySelectorAll('[data-model-tab]');

    const panels =
        document.querySelectorAll('[data-model-panel]');

    if (!tabs.length || !panels.length) {
        return;
    }


    tabs.forEach(tab => {

        tab.addEventListener('click', function () {

            const target =
                this.dataset.modelTab;


            tabs.forEach(item => {
                item.classList.remove('active');
            });


            panels.forEach(panel => {

                panel.hidden =
                    panel.dataset.modelPanel !== target;

            });


            this.classList.add('active');

        });

    });

});

/* ==========================================================================
   SETTINGS - SPEECH RECOGNITION
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const sttSelect = document.getElementById('stt-provider');

    if (!sttSelect) {
        return;
    }

    const sttProviders =
        document.querySelectorAll('.stt-provider');


    function updateSttProvider()
    {
        const provider = sttSelect.value;

        sttProviders.forEach(item => {

            const visible =
                item.dataset.sttProvider === provider;

            item.hidden = !visible;

        });
    }


    sttSelect.addEventListener(
        'change',
        updateSttProvider
    );


    // Oldal betöltésekor is állítsuk be
    updateSttProvider();

});
//-----------------------------------------------------------------------------
// Setting page tabs
//-----------------------------------------------------------------------------
document.addEventListener('DOMContentLoaded', function () {

    const tabs = document.querySelectorAll('.settings-tab');
    const panels = document.querySelectorAll('.settings-panel');

    tabs.forEach(tab => {

        tab.addEventListener('click', function () {

            const target = this.dataset.tab;

            // Tabok kikapcsolása
            tabs.forEach(item => {
                item.classList.remove('active');
            });

            // Panelek elrejtése
            panels.forEach(panel => {
                panel.classList.remove('active');
                panel.hidden = true;
            });

            // Kiválasztott tab
            this.classList.add('active');

            // Kiválasztott panel
            const targetPanel =
                document.getElementById('settings-' + target);

            if (targetPanel) {
                targetPanel.hidden = false;
                targetPanel.classList.add('active');
            }

        });

    });

});
/* ==========================================================================
   SETTINGS - MODEL PROVIDER
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const providerSelect =
        document.getElementById('model-provider');

    const providerDataInput =
        document.getElementById('provider_data');

    if (!providerSelect || !providerDataInput) {
        return;
    }

    const providerFields =
        document.querySelectorAll('.settings-provider-fields');

    const providerUrl =
        document.getElementById('provider_url');

    const llamaModelDir =
        document.getElementById('llamacpp_model_dir');

    const llamaMode =
        document.getElementById('llamacpp_mode');

    const testButton =
        document.getElementById('provider-test');

    const providerStatus =
        document.getElementById('provider-status');

    let currentProvider = providerSelect.value;


    /* --------------------------------------------------------------
       LOAD SELECTED PROVIDER DATA
       -------------------------------------------------------------- */

    function updateProviderFields()
    {
        const provider = providerSelect.value;
        const data = providerData[provider] || {};

        providerFields.forEach(field => {

            field.hidden =
                field.dataset.provider !== provider;

        });

        if (providerUrl) {
            providerUrl.value = data.url || '';
        }

        if (llamaModelDir) {
            llamaModelDir.value = data.model_dir || '';
        }

        if (llamaMode) {
            llamaMode.value = data.mode === 'router'
                ? 'router' : 'direct';
        }
    }


    /* --------------------------------------------------------------
       STORE CURRENT PROVIDER DATA
       -------------------------------------------------------------- */

    function storeProviderFields()
    {
        if (!providerData[currentProvider]) {
            providerData[currentProvider] = {};
        }

        if (providerUrl) {
            providerData[currentProvider].url =
                providerUrl.value;
        }

        if (currentProvider === 'llamacpp' && llamaModelDir) {
            providerData[currentProvider].model_dir =
                llamaModelDir.value;
        }

        if (currentProvider === 'llamacpp' && llamaMode) {
            providerData[currentProvider].mode =
                llamaMode.value;
        }

        if (currentProvider === 'openai' && document.getElementById('external-api-url')) {
            document.getElementById('external-api-url').value = providerUrl.value;
        }

        if (providerDataInput) {
            providerDataInput.value =
                JSON.stringify(providerData);
        }
    }


    /* --------------------------------------------------------------
       PROVIDER CHANGE
       -------------------------------------------------------------- */

    providerSelect.addEventListener('change', function () {

        // Előző provider módosításainak megőrzése
        storeProviderFields();

        // Új provider lesz az aktuális
        currentProvider = providerSelect.value;

        // Új provider adatainak betöltése
        updateProviderFields();

        // Hidden JSON frissítése
        if (providerDataInput) {
            providerDataInput.value =
                JSON.stringify(providerData);
        }

        // Régi teszteredmény törlése
        if (providerStatus) {
            providerStatus.textContent = '';
            providerStatus.classList.remove(
                'success',
                'error'
            );
        }

    });


    /* --------------------------------------------------------------
       PROVIDER CONNECTION TEST
       -------------------------------------------------------------- */

    if (testButton && providerStatus && providerUrl) {

        testButton.addEventListener('click', async function () {

            providerStatus.textContent = '...';
            providerStatus.classList.remove(
                'success',
                'error'
            );

            const data = new FormData();

            data.append(
                'provider',
                providerSelect.value
            );

            data.append(
                'url',
                providerUrl.value
            );
            if (providerSelect.value === 'openai') data.append('csrf_token', document.getElementById('external-api-csrf')?.value || '');

            try {

                const response = await fetch(
                    '/main/providertest',
                    {
                        method: 'POST',
                        body: data
                    }
                );

                const result = await response.json();

                providerStatus.textContent =
                    result.message;

                providerStatus.classList.toggle(
                    'success',
                    result.success
                );

                providerStatus.classList.toggle(
                    'error',
                    !result.success
                );

            } catch (error) {

                providerStatus.textContent =
                    'Connection error';

                providerStatus.classList.remove(
                    'success'
                );

                providerStatus.classList.add(
                    'error'
                );
            }

        });
    }


    /* --------------------------------------------------------------
       FORM SUBMIT
       -------------------------------------------------------------- */

    const settingsForm =
        providerSelect.closest('form');

    if (settingsForm) {

        settingsForm.addEventListener(
            'submit',
            function () {

                // Az utoljára szerkesztett provider adatai is
                // kerüljenek bele a mentendő JSON-ba.
                storeProviderFields();

            }
        );
    }


    /* --------------------------------------------------------------
       INITIAL STATE
       -------------------------------------------------------------- */

    updateProviderFields();

    if (providerDataInput) {
        providerDataInput.value =
            JSON.stringify(providerData);
    }

});

/* ==========================================================================
   MODEL EDITOR - CAPABILITIES / TOOLS
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const toolsSwitch =
        document.getElementById('cap-tools');

    const toolsBox =
        document.getElementById('model-tools');

    const toolSelect =
        document.getElementById('tool-select');

    const toolAdd =
        document.getElementById('tool-add');

    const toolList =
        document.getElementById('active-tools');

    const toolValue =
        document.getElementById('builtin-tools');


    if (!toolsSwitch || !toolsBox) {
        return;
    }


    /* ----------------------------------------------------------
       TOOLS ENABLE / DISABLE
       ---------------------------------------------------------- */

    function updateToolsState()
    {
        toolsBox.classList.toggle(
            'is-disabled',
            !toolsSwitch.checked
        );
    }

    toolsSwitch.addEventListener(
        'change',
        updateToolsState
    );

    updateToolsState();


    if (!toolSelect || !toolAdd || !toolList || !toolValue) {
        return;
    }


    /* ----------------------------------------------------------
       READ CURRENT TOOLS
       ---------------------------------------------------------- */

    function getTools()
    {
        return Array.from(
            toolList.querySelectorAll('.model-tool-item')
        ).map(item => item.dataset.tool);
    }


    /* ----------------------------------------------------------
       UPDATE HIDDEN VALUE
       ---------------------------------------------------------- */

    function updateToolValue()
    {
        toolValue.value =
            JSON.stringify(getTools());
    }


    /* ----------------------------------------------------------
       CREATE TOOL
       ---------------------------------------------------------- */

    function createTool(tool)
    {
        const item = document.createElement('div');

        item.className = 'model-tool-item';
        item.dataset.tool = tool;

        const name = document.createElement('span');
        name.textContent = tool;

        const remove = document.createElement('button');

        remove.type = 'button';
        remove.className = 'model-tool-remove';
        remove.title = 'Tool eltávolítása';
        remove.textContent = '×';

        item.appendChild(name);
        item.appendChild(remove);

        toolList.appendChild(item);
    }


    /* ----------------------------------------------------------
       ADD TOOL
       ---------------------------------------------------------- */

    toolAdd.addEventListener('click', function () {

        const tool = toolSelect.value;

        if (!tool) {
            return;
        }

        if (getTools().includes(tool)) {
            return;
        }

        createTool(tool);

        toolSelect.value = '';

        updateToolValue();
    });


    /* ----------------------------------------------------------
       REMOVE TOOL
       ---------------------------------------------------------- */

    toolList.addEventListener('click', function (event) {

        const button =
            event.target.closest('.model-tool-remove');

        if (!button) {
            return;
        }

        const item =
            button.closest('.model-tool-item');

        if (item) {
            item.remove();
            updateToolValue();
        }

    });


    updateToolValue();

});

/* ==========================================================================
   MODEL EDITOR - RAG
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const ragEnabled =
        document.getElementById('rag-enabled');

    const ragSettings =
        document.getElementById('rag-settings');

    const ragSelect =
        document.getElementById('rag-item-select');

    const ragAdd =
        document.getElementById('rag-item-add');

    const ragList =
        document.getElementById('rag-item-list');

    const ragValue =
        document.getElementById('rag-items');


    if (!ragEnabled || !ragSettings) {
        return;
    }


    /* ----------------------------------------------------------
       ENABLE / DISABLE
       ---------------------------------------------------------- */

    function updateRagState()
    {
        ragSettings.classList.toggle(
            'is-disabled',
            !ragEnabled.checked
        );
    }

    ragEnabled.addEventListener(
        'change',
        updateRagState
    );

    updateRagState();


    if (!ragSelect || !ragAdd || !ragList || !ragValue) {
        return;
    }


    /* ----------------------------------------------------------
       CURRENT ITEMS
       ---------------------------------------------------------- */

    function getRagItems()
    {
        return Array.from(
            ragList.querySelectorAll('.model-tool-item')
        ).map(item => item.dataset.ragId);
    }


    function updateRagValue()
    {
        ragValue.value =
            JSON.stringify(getRagItems());
    }


    /* ----------------------------------------------------------
       ADD
       ---------------------------------------------------------- */

    ragAdd.addEventListener('click', function () {

        const id =
            ragSelect.value;

        const option =
            ragSelect.options[ragSelect.selectedIndex];

        if (!id) {
            return;
        }

        if (getRagItems().includes(id)) {
            return;
        }


        const item =
            document.createElement('div');

        item.className = 'model-tool-item';
        item.dataset.ragId = id;


        const name =
            document.createElement('span');

        name.textContent =
            option.textContent.trim();


        const remove =
            document.createElement('button');

        remove.type = 'button';
        remove.className = 'model-tool-remove';
        remove.title = 'Tudásanyag eltávolítása';
        remove.textContent = '×';


        item.appendChild(name);
        item.appendChild(remove);

        ragList.appendChild(item);

        ragSelect.value = '';

        updateRagValue();

    });


    /* ----------------------------------------------------------
       REMOVE
       ---------------------------------------------------------- */

    ragList.addEventListener('click', function (event) {

        const button =
            event.target.closest('.model-tool-remove');

        if (!button) {
            return;
        }

        const item =
            button.closest('.model-tool-item');

        if (item) {
            item.remove();
            updateRagValue();
        }

    });


    updateRagValue();

});

/* ==========================================================================
   KNOWLEDGE EDITOR - TABS
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const tabs =
        document.querySelectorAll('[data-knowledge-tab]');

    const panels =
        document.querySelectorAll('[data-knowledge-panel]');

    if (!tabs.length || !panels.length) {
        return;
    }

    tabs.forEach(tab => {

        tab.addEventListener('click', function () {

            const target =
                this.dataset.knowledgeTab;

            tabs.forEach(item => {
                item.classList.remove('active');
            });

            panels.forEach(panel => {

                panel.hidden =
                    panel.dataset.knowledgePanel !== target;

            });

            this.classList.add('active');

        });

    });

});

/* ==========================================================================
   KNOWLEDGE - DELETE
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.knowledge-delete').forEach(function (button) {

        button.addEventListener('click', function (event) {

            event.preventDefault();
            event.stopPropagation();

            const id = button.dataset.id;

            _confirm(
                LANG.MSG_YOU_WANT_DELETE,
                async function () {

                    modalClose('modal_pconfirm');

                    const data = new FormData();
                    data.append('id', id);

                    try
                      {
                        const response = await fetch(
                            '/main/ragdelete',
                            {
                                method: 'POST',
                                body: data
                            }
                        );

                        const result = await response.json();

                        if (!result.success)
                          {
                            if (result.error) _alert(result.error);
                            throw new Error(result.error || 'Knowledge delete failed');
                          }

                        window.location.reload();
                      }
                    catch (error)
                      {
                        console.error(
                            'Knowledge delete error:',
                            error
                        );
                      }
                }
            );

        });

    });

});

/* ==========================================================================
   SETTINGS - XTTS
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const testButton =
        document.getElementById('xtts-test');

    const status =
        document.getElementById('xtts-status');

    const serviceStatus =
        document.getElementById('xtts-service-status');

    const url =
        document.querySelector(
            '[name="tts_data[xtts][url]"]'
        );

    if (!testButton || !status || !url) {
        return;
    }


    /* --------------------------------------------------------------
       XTTS TEST
       -------------------------------------------------------------- */

    async function testXTTS()
    {
        const data = new FormData();

        data.append('provider', 'xtts');
        data.append('url', url.value);

        try {

            const response = await fetch(
                '/main/ttstest',
                {
                    method: 'POST',
                    body: data
                }
            );

            return await response.json();

        } catch (error) {

            return {
                success: false,
                message: 'Connection error'
            };
        }
    }


    /* --------------------------------------------------------------
       SERVICE STATUS
       -------------------------------------------------------------- */

    async function updateXTTSStatus()
    {
        if (!serviceStatus) {
            return;
        }

        const dot =
            serviceStatus.querySelector('.status-dot');

        const text =
            serviceStatus.querySelector('.status-text');

        const result = await testXTTS();

        serviceStatus.classList.toggle(
            'running',
            result.success
        );

        serviceStatus.classList.toggle(
            'stopped',
            !result.success
        );

        if (text) {
            text.textContent =
                result.success
                    ? serviceStatus.dataset.running
                    : serviceStatus.dataset.stopped;
        }
    }


    /* --------------------------------------------------------------
       CONNECTION TEST BUTTON
       -------------------------------------------------------------- */

    testButton.addEventListener('click', async function () {

        status.textContent = '...';

        status.classList.remove(
            'success',
            'error'
        );

        const result = await testXTTS();

        status.textContent =
            result.message;

        status.classList.toggle(
            'success',
            result.success
        );

        status.classList.toggle(
            'error',
            !result.success
        );

        // A fejléc státuszát is frissítjük.
        updateXTTSStatus();

    });


    /* --------------------------------------------------------------
       INITIAL STATUS
       -------------------------------------------------------------- */

    updateXTTSStatus();

});

/* ==========================================================================
   SETTINGS - PIPER
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const testButton =
        document.getElementById('piper-test');

    const status =
        document.getElementById('piper-status');

    const serviceStatus =
        document.getElementById('piper-service-status');

    const binary =
        document.querySelector(
            '[name="tts_data[piper][binary]"]'
        );

    const modelDir =
        document.querySelector(
            '[name="tts_data[piper][model_dir]"]'
        );

    if (!testButton || !status || !binary || !modelDir) {
        return;
    }


    /* --------------------------------------------------------------
       PIPER TEST
       -------------------------------------------------------------- */

    async function testPiper()
      {
        const data = new FormData();

        data.append('provider', 'piper');
        data.append('binary', binary.value);
        data.append('model_dir', modelDir.value);

        try
          {
            const response = await fetch(
                '/main/ttstest',
                {
                    method: 'POST',
                    body: data
                }
            );

            return await response.json();
          }
        catch (error)
          {
            return {
                success: false,
                message: 'Connection error'
            };
          }
      }


    /* --------------------------------------------------------------
       PIPER STATUS
       -------------------------------------------------------------- */

    async function updatePiperStatus()
      {
        if (!serviceStatus) {
            return;
        }

        const text =
            serviceStatus.querySelector('.status-text');

        const result = await testPiper();

        serviceStatus.classList.toggle(
            'running',
            result.success
        );

        serviceStatus.classList.toggle(
            'stopped',
            !result.success
        );

        if (text)
          {
            text.textContent =
                result.success
                    ? serviceStatus.dataset.running
                    : serviceStatus.dataset.stopped;
          }
      }


    /* --------------------------------------------------------------
       CONNECTION TEST BUTTON
       -------------------------------------------------------------- */

    testButton.addEventListener('click', async function () {

        status.textContent = '...';

        status.classList.remove(
            'success',
            'error'
        );

        const result = await testPiper();

        status.textContent =
            result.message;

        status.classList.toggle(
            'success',
            result.success
        );

        status.classList.toggle(
            'error',
            !result.success
        );

        updatePiperStatus();

    });


    /* --------------------------------------------------------------
       INITIAL STATUS
       -------------------------------------------------------------- */

    updatePiperStatus();

});

/* ==========================================================================
   SETTINGS - ESPEAK
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const testButton =
        document.getElementById('espeak-test');

    const status =
        document.getElementById('espeak-status');

    const serviceStatus =
        document.getElementById('espeak-service-status');

    const binary =
        document.querySelector(
            '[name="tts_data[espeak][binary]"]'
        );

    const voice =
        document.querySelector(
            '[name="tts_data[espeak][voice]"]'
        );

    if (!testButton || !status || !binary || !voice) {
        return;
    }


    /* --------------------------------------------------------------
       ESPEAK TEST
       -------------------------------------------------------------- */

    async function testEspeak()
      {
        const data = new FormData();

        data.append('provider', 'espeak');
        data.append('binary', binary.value);
        data.append('voice', voice.value);

        try
          {
            const response = await fetch(
                '/main/ttstest',
                {
                    method: 'POST',
                    body: data
                }
            );

            return await response.json();
          }
        catch (error)
          {
            return {
                success: false,
                message: 'Connection error'
            };
          }
      }


    /* --------------------------------------------------------------
       ESPEAK STATUS
       -------------------------------------------------------------- */

    async function updateEspeakStatus()
      {
        if (!serviceStatus) {
            return;
        }

        const text =
            serviceStatus.querySelector('.status-text');

        const result = await testEspeak();

        serviceStatus.classList.toggle(
            'running',
            result.success
        );

        serviceStatus.classList.toggle(
            'stopped',
            !result.success
        );

        if (text)
          {
            text.textContent =
                result.success
                    ? serviceStatus.dataset.running
                    : serviceStatus.dataset.stopped;
          }
      }


    /* --------------------------------------------------------------
       CONNECTION TEST BUTTON
       -------------------------------------------------------------- */

    testButton.addEventListener('click', async function () {

        status.textContent = '...';

        status.classList.remove(
            'success',
            'error'
        );

        const result = await testEspeak();

        status.textContent =
            result.message;

        status.classList.toggle(
            'success',
            result.success
        );

        status.classList.toggle(
            'error',
            !result.success
        );

        updateEspeakStatus();

    });


    /* --------------------------------------------------------------
       INITIAL STATUS
       -------------------------------------------------------------- */

    updateEspeakStatus();

});

/* ==========================================================================
   VOICES
   ========================================================================== */
document.addEventListener('DOMContentLoaded', function () {

/* --------------------------------------------------------------
  XTTS PARAMETERS
  -------------------------------------------------------------- */
    const voiceXttsSpeed =
        document.getElementById('voice-xtts-speed');

    const voiceXttsSpeedNumber =
        document.getElementById('voice-xtts-speed-number');

    const voiceXttsTemperature =
        document.getElementById('voice-xtts-temperature');

    const voiceXttsTemperatureNumber =
        document.getElementById('voice-xtts-temperature-number');
/* --------------------------------------------------------------
  PIPER PARAMETERS
  -------------------------------------------------------------- */
    const voicePiperLengthScale =
        document.getElementById('voice-piper-length-scale');

    const voicePiperLengthScaleNumber =
        document.getElementById('voice-piper-length-scale-number');

    const voicePiperNoiseW =
        document.getElementById('voice-piper-noise-w');

    const voicePiperNoiseWNumber =
        document.getElementById('voice-piper-noise-w-number');
/* --------------------------------------------------------------
  PIPER PARAMETERS
  -------------------------------------------------------------- */
    const voiceFieldsEspeak =
        document.getElementById('voice-fields-espeak');

    const voiceEspeakVoice =
        document.getElementById('voice-espeak-voice');

    const voiceEspeakPitch =
        document.getElementById('voice-espeak-pitch');

    const voiceEspeakPitchNumber =
        document.getElementById('voice-espeak-pitch-number');

    const voiceEspeakSpeed =
        document.getElementById('voice-espeak-speed');

    const voiceEspeakSpeedNumber =
        document.getElementById('voice-espeak-speed-number');


    const voiceFieldsPiper =
        document.getElementById('voice-fields-piper');

    const voiceSamplePiper =
        document.getElementById('voice-sample-piper');

    const voiceSave =
        document.getElementById('voice-save');

    const voiceFieldsXTTS =
        document.getElementById('voice-fields-xtts');

    const voiceSample =
        document.getElementById('voice-sample');

    const voiceReftext =
        document.getElementById('voice-reftext');

    const voiceEditor =
        document.getElementById('voice-editor');

    const voiceId =
        document.getElementById('voice-id');

    const voiceName =
        document.getElementById('voice-name');

    const voiceProvider =
        document.getElementById('voice-provider');

    const voiceAdd =
        document.getElementById('voice-add');

    if (!voiceEditor || !voiceProvider) {
    return;
    }

    function updateVoiceProviderFields()
      {
        const provider = voiceProvider.value;

        const edgeFields = document.getElementById('voice-fields-edge');
        if (edgeFields) edgeFields.hidden = provider !== 'edge';
        if (provider === 'edge') window.MaraEdgeOnline?.ensureVoices();
        const browserFields = document.getElementById('voice-fields-browser');
        if (browserFields) browserFields.hidden = provider !== 'browser';

        voiceFieldsXTTS.hidden =
            !['xtts','f5tts'].includes(provider);

        voiceFieldsPiper.hidden =
            provider !== 'piper';

        voiceFieldsEspeak.hidden =
            provider !== 'espeak';
      }    

    /* --------------------------------------------------------------
      OPEN EXISTING VOICE
      -------------------------------------------------------------- */

    document.querySelectorAll('.voice-item').forEach(function (item) {

        item.addEventListener('click', function (event) {

            if (event.target.closest('.voice-delete'))
              {
                return;
              }

            const id = parseInt(
                item.dataset.id,
                10
            );

            const voice = voiceData.find(function (voice) {
                return parseInt(voice.id, 10) === id;
            });

            if (!voice)
              {
                return;
              }

            document.querySelectorAll('.voice-item').forEach(function (row) {
                row.classList.remove('active');
            });

            item.classList.add('active');

            voiceId.value =
                voice.id;

            voiceName.value =
                voice.name ?? '';

            voiceProvider.value =
                voice.provider ?? '';

            voiceSample.value =
                voice.sample ?? '';

            voiceReftext.value =
                voice.reftext ?? '';

            voiceSamplePiper.value =
                voice.provider === 'piper'
                    ? (voice.sample ?? '')
                    : '';                

            const parameters =
                voice.parameters ?? {};
            window.MaraBrowserSpeech?.loadEditor(parameters);
            window.MaraEdgeOnline?.loadEditor(parameters);

            /* ESPEAK */

            voiceEspeakVoice.value =
                parameters.voice ?? 'mb-hu1';

            voiceEspeakPitch.value =
                parameters.pitch ?? 70;

            voiceEspeakPitchNumber.value =
                parameters.pitch ?? 70;

            voiceEspeakSpeed.value =
                parameters.speed ?? 100;

            voiceEspeakSpeedNumber.value =
                parameters.speed ?? 100;

            /* XTTS */

            voiceXttsSpeed.value =
                parameters.speed ?? 1.00;

            voiceXttsSpeedNumber.value =
                parameters.speed ?? 1.00;

            voiceXttsTemperature.value =
                parameters.temperature ?? 0.65;

            voiceXttsTemperatureNumber.value =
                parameters.temperature ?? 0.65;

            /* PIPER */

            voicePiperLengthScale.value =
                parameters.length_scale ?? 1.00;

            voicePiperLengthScaleNumber.value =
                parameters.length_scale ?? 1.00;

            voicePiperNoiseW.value =
                parameters.noise_w ?? 0.80;

            voicePiperNoiseWNumber.value =
                parameters.noise_w ?? 0.80;                

            updateVoiceProviderFields();

            voiceEditor.hidden = false;
        });

    });


    /* --------------------------------------------------------------
      NEW VOICE
      -------------------------------------------------------------- */

    if (voiceAdd)
      {
        voiceAdd.addEventListener('click', function () {

            document.querySelectorAll('.voice-item').forEach(function (row) {
                row.classList.remove('active');
            });

            voiceId.value = '';
            voiceName.value = '';

            if (voiceProvider.options.length > 0)
              {
                voiceProvider.selectedIndex = 0;
              }
            voiceSample.value = '';
            voiceReftext.value = '';
            voiceSamplePiper.value = ''; 
            window.MaraBrowserSpeech?.loadEditor({});
            window.MaraEdgeOnline?.loadEditor({});
            /* ESPEAK */
            voiceEspeakVoice.value = 'mb-hu1';
            voiceEspeakPitch.value = 70;
            voiceEspeakPitchNumber.value = 70;
            voiceEspeakSpeed.value = 100;
            voiceEspeakSpeedNumber.value = 100;                       
            /* XTTS */
            voiceXttsSpeed.value = 1.00;
            voiceXttsSpeedNumber.value = 1.00;
            voiceXttsTemperature.value = 0.65;
            voiceXttsTemperatureNumber.value = 0.65;
            /* PIPER */
            voicePiperLengthScale.value = 1.00;
            voicePiperLengthScaleNumber.value = 1.00;
            voicePiperNoiseW.value = 0.80;
            voicePiperNoiseWNumber.value = 0.80;
            updateVoiceProviderFields();

            voiceEditor.hidden = false;
        });
      }

    /* --------------------------------------------------------------
      CHANGE PROVIDER
      -------------------------------------------------------------- */

    voiceProvider.addEventListener('change', function () {
        updateVoiceProviderFields();
    });
    
/* --------------------------------------------------------------
  SAVE VOICE
  -------------------------------------------------------------- */

    voiceSave.addEventListener('click', async function () {
        if (voiceSave.disabled) return;
        const status=document.getElementById('voice-save-status');
        const message=(key)=>status?.dataset[key] || (typeof LANG!=='undefined'&&LANG['VOICE_SAVE_ERROR']) || 'Voice save failed.';
        const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),30000);
        voiceSave.disabled=true;
        if(status)status.textContent=message('saving');
        try {
            const name=voiceName.value.trim();
            if(!name||Array.from(name).length>32||!voiceProvider.value)throw new Error(message('error'));
            const data=new FormData();
            data.set('id',voiceId.value);data.set('name',name);data.set('provider',voiceProvider.value);
            data.set('csrf_token',document.getElementById('voice-csrf')?.value || '');
            let parameters={},sample='',reftext='';
            if(voiceProvider.value==='browser')parameters=window.MaraBrowserSpeech.readEditor();
            else if(voiceProvider.value==='edge')parameters=window.MaraEdgeOnline.readEditor();
            else if(['xtts','f5tts'].includes(voiceProvider.value)) {sample=voiceSample.value.trim();reftext=voiceReftext.value.trim();parameters={speed:voiceXttsSpeed.value,temperature:voiceXttsTemperature.value};}
            else if(voiceProvider.value==='piper') {sample=voiceSamplePiper.value.trim();parameters={length_scale:voicePiperLengthScale.value,noise_w:voicePiperNoiseW.value};}
            else if(voiceProvider.value==='espeak')parameters={voice:voiceEspeakVoice.value.trim(),pitch:voiceEspeakPitch.value,speed:voiceEspeakSpeed.value};
            for(const [key,value] of Object.entries(parameters))data.set('parameters['+key+']',String(value));
            data.set('sample',sample);data.set('reftext',reftext);
            const response=await fetch('/main/voicesave',{method:'POST',body:data,signal:controller.signal,credentials:'same-origin'});
            if(response.redirected||response.status===401||response.status===403)throw new Error(message('refresh'));
            const result=await response.json();
            if(!response.ok||!result.success)throw new Error(message('error'));
            window.location.reload();
        } catch(error) {
            if(status)status.textContent=error instanceof TypeError ? message('refresh') : (error.message===message('refresh')?message('refresh'):message('error'));
            if(typeof _alert==='function')_alert(status?.textContent || message('error'));
        } finally {clearTimeout(timer);voiceSave.disabled=false;}
    });

/* --------------------------------------------------------------
  ESPEAK RANGES
  -------------------------------------------------------------- */

      voiceEspeakPitch.addEventListener('input', function () {
          voiceEspeakPitchNumber.value =
              voiceEspeakPitch.value;
      });

      voiceEspeakPitchNumber.addEventListener('input', function () {
          voiceEspeakPitch.value =
              voiceEspeakPitchNumber.value;
      });

      voiceEspeakSpeed.addEventListener('input', function () {
          voiceEspeakSpeedNumber.value =
              voiceEspeakSpeed.value;
      });

      voiceEspeakSpeedNumber.addEventListener('input', function () {
          voiceEspeakSpeed.value =
              voiceEspeakSpeedNumber.value;
      });

    /* --------------------------------------------------------------
      XTTS RANGES
      -------------------------------------------------------------- */

    voiceXttsSpeed.addEventListener('input', function () {
        voiceXttsSpeedNumber.value =
            voiceXttsSpeed.value;
    });

    voiceXttsSpeedNumber.addEventListener('input', function () {
        voiceXttsSpeed.value =
            voiceXttsSpeedNumber.value;
    });

    voiceXttsTemperature.addEventListener('input', function () {
        voiceXttsTemperatureNumber.value =
            voiceXttsTemperature.value;
    });

    voiceXttsTemperatureNumber.addEventListener('input', function () {
        voiceXttsTemperature.value =
            voiceXttsTemperatureNumber.value;
    });


    /* --------------------------------------------------------------
      PIPER RANGES
      -------------------------------------------------------------- */

    voicePiperLengthScale.addEventListener('input', function () {
        voicePiperLengthScaleNumber.value =
            voicePiperLengthScale.value;
    });

    voicePiperLengthScaleNumber.addEventListener('input', function () {
        voicePiperLengthScale.value =
            voicePiperLengthScaleNumber.value;
    });

    voicePiperNoiseW.addEventListener('input', function () {
        voicePiperNoiseWNumber.value =
            voicePiperNoiseW.value;
    });

    voicePiperNoiseWNumber.addEventListener('input', function () {
        voicePiperNoiseW.value =
            voicePiperNoiseWNumber.value;
    });      
      
/* --------------------------------------------------------------
   DELETE VOICE
   -------------------------------------------------------------- */

      document.querySelectorAll('.voice-delete').forEach(function (button) {

          button.addEventListener('click', function (event) {

              event.stopPropagation();

              const id =
                  button.dataset.id;

              _confirm(
                  'Biztosan törölni szeretnéd ezt a hangot?',
                  async function () {

                      modalClose('modal_pconfirm');

                      const data =
                          new FormData();

                      data.append(
                          'id',
                          id
                      );
                      data.append('csrf_token', document.getElementById('voice-csrf')?.value || '');

                      try
                        {
                          const response = await fetch(
                              '/main/voicedelete',
                              {
                                  method: 'POST',
                                  body: data
                              }
                          );

                          const result =
                              await response.json();

                          if (!result.success)
                            {
                              throw new Error(
                                  'Voice delete failed'
                              );
                            }

                          window.location.reload();
                        }
                      catch (error)
                        {
                          console.error(
                              'Voice delete error:',
                              error
                          );
                        }
                  }
              );

          });

      });      
      
});
/* --------------------------------------------------------------
   WHISPER-TEST
   -------------------------------------------------------------- */
document.addEventListener('DOMContentLoaded', function () {

    const testButton =
        document.getElementById('whisper-test');

    const serviceStatus =
        document.getElementById('whisper-status');

    const host =
        document.querySelector(
            '[name="whisper_host"]'
        );

    const port =
        document.querySelector(
            '[name="whisper_port"]'
        );

    if (!testButton || !serviceStatus || !host || !port) {
        return;
    }


    /* --------------------------------------------------------------
       WHISPER TEST
       -------------------------------------------------------------- */

    async function testWhisper()
    {
        const data = new FormData();

        data.append('provider', 'whisper');
        data.append('host', host.value);
        data.append('port', port.value);

        try {

            const response = await fetch(
                '/main/stttest',
                {
                    method: 'POST',
                    body: data
                }
            );

            return await response.json();

        } catch (error) {

            return {
                success: false,
                message: 'Connection error'
            };
        }
    }


    /* --------------------------------------------------------------
       SERVER STATUS
       -------------------------------------------------------------- */

    async function updateWhisperStatus()
    {
        const text =
            serviceStatus.querySelector(
                '#whisper-status-text'
            );

        const result = await testWhisper();

        serviceStatus.classList.toggle(
            'running',
            result.success
        );

        serviceStatus.classList.toggle(
            'stopped',
            !result.success
        );

        if (text) {
            text.textContent =
                result.success
                    ? serviceStatus.dataset.running
                    : serviceStatus.dataset.stopped;
        }
    }


    /* --------------------------------------------------------------
       CONNECTION TEST BUTTON
       -------------------------------------------------------------- */

    testButton.addEventListener('click', async function () {

        const result = await testWhisper();

        serviceStatus.classList.toggle(
            'running',
            result.success
        );

        serviceStatus.classList.toggle(
            'stopped',
            !result.success
        );

        const text =
            serviceStatus.querySelector(
                '#whisper-status-text'
            );

        if (text) {
            text.textContent = result.message;
        }

    });


    /* --------------------------------------------------------------
       INITIAL STATUS
       -------------------------------------------------------------- */

    updateWhisperStatus();

}); 

document.addEventListener('DOMContentLoaded', function () {
/* --------------------------------------------------------------
   DELETE MODEL
   -------------------------------------------------------------- */

  document.querySelectorAll('.model-delete-btn').forEach(function (button) {

      button.addEventListener('click', function (event) {

          event.preventDefault();
          event.stopPropagation();

          const id =
              button.dataset.id;

          _confirm(
              LANG.MSG_YOU_WANT_DELETE,
              async function () {

                  modalClose('modal_pconfirm');

                  const data =
                      new FormData();

                  data.append(
                      'id',
                      id
                  );

                  try
                    {
                      const response = await fetch(
                          '/main/modeldelete',
                          {
                              method: 'POST',
                              body: data
                          }
                      );

                      const result =
                          await response.json();

                      if (!result.success)
                        {
                          throw new Error(
                              'Model delete failed'
                          );
                        }

                      window.location.reload();
                    }
                  catch (error)
                    {
                      console.error(
                          'Model delete error:',
                          error
                      );
                    }
              }
          );

      });

  });
}); 


//-----------------------------------------------------------------------------
//  
//-----------------------------------------------------------------------------
function loadGalleryImage(img) 
  {
    let filename = img.split('/').pop().split('?')[0];
    document.getElementById('model-avatar').src = img;
    document.getElementById('hidden-image-input').value = filename;
  }
function addImage(mid)
{
    document.getElementById(mid).style.display = 'block';
}

function closeImageModal(mid)
{
    document.getElementById(mid).style.display = 'none';
}
// Settings log viewer: reads only while its tab is visible.
document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('settings-logs');
    if (!panel) return;
    const content = document.getElementById('logs-content');
    const status = document.getElementById('logs-status');
    const auto = document.getElementById('logs-auto');
    const refresh = document.getElementById('logs-refresh');
    let controller = null;
    let version = 0;
    let timer = null;
    let raw = '';
    function visible() {
        return panel.classList.contains('active') && !panel.hidden && !document.hidden;
    }
    function cancel() {
        version++;
        if (controller) controller.abort();
        controller = null;
        refresh.disabled = false;
        clearTimeout(timer);
    }
    function schedule() {
        clearTimeout(timer);
        if (visible() && auto.checked) timer = setTimeout(read, 5000);
    }
    async function read() {
        if (!visible()) return;
        cancel();
        const current = version;
        const selected = panel.querySelector('[name="log_view_source"]:checked');
        if (!selected) return;
        controller = new AbortController();
        refresh.disabled = true;
        status.textContent = 'Betöltés…';
        try {
            const response = await fetch('/main/logread?source=' + encodeURIComponent(selected.value), {
                cache: 'no-store', signal: controller.signal,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.error || 'A napló nem olvasható.');
            if (current !== version || !visible()) return;
            raw = result.text;
            const box = content.parentElement;
            const follow = box.scrollHeight - box.scrollTop - box.clientHeight < 40 || !content.textContent;
            content.textContent = raw;
            if (typeof w3CodeColor === 'function') w3CodeColor(content, 'log');
            if (follow) box.scrollTop = box.scrollHeight;
            status.textContent = raw ? result.lines + ' sor · ' + new Date(result.updated).toLocaleTimeString() + (result.limited ? ' · csak a napló vége' : '') : 'A napló üres.';
        } catch (error) {
            if (current !== version || error.name === 'AbortError') return;
            raw = '';
            content.textContent = '';
            status.textContent = error.message;
        } finally {
            if (current === version) {
                controller = null;
                refresh.disabled = false;
                schedule();
            }
        }
    }
    refresh.addEventListener('click', read);
    panel.querySelectorAll('[name="log_view_source"]').forEach(input => input.addEventListener('change', function () {
        raw = ''; content.textContent = ''; read();
    }));
    auto.addEventListener('change', schedule);
    document.querySelectorAll('.settings-tab').forEach(tab => tab.addEventListener('click', function () {
        cancel();
        if (visible()) read();
    }));
    document.addEventListener('visibilitychange', function () {
        cancel();
        if (visible() && auto.checked) read();
    });
    window.addEventListener('pagehide', cancel);
    document.getElementById('logs-copy').addEventListener('click', async function () {
        try {
            if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(raw);
            else {
                const area = document.createElement('textarea');
                area.value = raw;
                area.style.position = 'fixed'; area.style.opacity = '0';
                document.body.appendChild(area);
                try {
                    area.select();
                    if (!document.execCommand('copy')) throw new Error('A másolás nem engedélyezett.');
                } finally { area.remove(); }
            }
            status.textContent = 'Napló másolva.';
        } catch (error) { status.textContent = 'Nem sikerült másolni; a szöveg kézzel is kijelölhető.'; }
    });
});

// GPU monitoring: one request at a time, only on a visible enabled surface.
document.addEventListener('DOMContentLoaded', () => {
    const mini = document.getElementById('gpu-mini');
    const test = document.getElementById('test_mode');
    const toggle = document.getElementById('gpu-enabled');
    const panel = document.getElementById('settings-system');
    const details = document.getElementById('gpu-details');
    if (!mini && !details) return;
    let timer = null, controller = null, busy = false, generation = 0;
    function mode() {
        if (document.hidden) return '';
        if (mini && test?.checked) return 'mini';
        if (details && toggle?.checked && panel && !panel.hidden) return 'details';
        return '';
    }
    function unavailable(message) {
        if (mini) {
            const bar = document.getElementById('gpu-mini-bar');
            bar.removeAttribute('aria-valuenow');
            bar.setAttribute('aria-valuetext', message);
            bar.title = message;
            document.getElementById('gpu-mini-fill').style.width = '0%';
            document.getElementById('gpu-mini-value').textContent = 'N/A';
        }
        if (details) details.textContent = message;
    }
    function render(data, view) {
        if (!data.available || !data.gpus?.length) { unavailable(data.message || 'GPU-adatok nem elérhetők.'); return; }
        if (view === 'mini') {
            // Sidebar represents the first GPU. Details show each GPU separately.
            const gpu = data.gpus[0];
            const percent = Math.max(0, Math.min(100, Number(gpu.percent)));
            const bar = document.getElementById('gpu-mini-bar');
            const title = gpu.name + ': ' + gpu.used + ' / ' + gpu.total + ' MiB VRAM';
            bar.setAttribute('aria-valuenow', String(percent));
            bar.setAttribute('aria-valuetext', title);
            bar.title = title;
            document.getElementById('gpu-mini-fill').style.width = percent + '%';
            document.getElementById('gpu-mini-value').textContent = Math.round(percent) + '%';
        } else {
            details.replaceChildren();
            const add = text => { const p = document.createElement('p'); p.textContent = text; details.appendChild(p); };
            for (const gpu of data.gpus) {
                add(gpu.name + ' (GPU ' + gpu.index + ')');
                add('VRAM: ' + gpu.used + ' / ' + gpu.total + ' MiB (' + gpu.percent + '%) · Szabad: ' + (gpu.free ?? 'N/A') + ' MiB');
                add('GPU-terhelés: ' + (gpu.utilization ?? 'N/A') + '% · Hőmérséklet: ' + (gpu.temperature ?? 'N/A') + ' °C');
                const processes = (data.processes || []).filter(p => p.gpu_uuid === gpu.uuid);
                add('Számítási folyamatok (a grafikus alkalmazások nincsenek a listában):');
                if (!data.processes_available) add('A folyamatlista nem elérhető.');
                else if (!processes.length) add('Nincs aktív számítási folyamat.');
                for (const process of processes) add('PID ' + process.pid + ' · ' + process.name + ' · ' + (process.memory ?? 'N/A') + ' MiB');
            }
        }
    }
    async function refresh() {
        const view = mode();
        if (!view || busy) return;
        busy = true;
        const ticket = generation;
        const request = new AbortController();
        controller = request;
        const deadline = setTimeout(() => request.abort(), 9000);
        try {
            const response = await fetch('/main/gpustatus' + (view === 'details' ? '?details=1' : ''), {cache:'no-store', signal:request.signal});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.error || 'GPU-adatok nem elérhetők.');
            if (ticket === generation && mode() === view) render(data, view);
        } catch (error) {
            if (ticket === generation && mode() === view) unavailable(error.name === 'AbortError' ? 'A GPU lekérdezése túllépte a várakozási időt.' : error.message);
        } finally {
            clearTimeout(deadline);
            busy = false;
            if (controller === request) controller = null;
            if (mode()) timer = setTimeout(refresh, ticket === generation ? 5000 : 0);
        }
    }
    function sync() {
        generation++;
        clearTimeout(timer);
        timer = null;
        if (controller) controller.abort();
        if (mini) mini.hidden = !test?.checked;
        if (details) details.hidden = !toggle?.checked;
        if (mode() && !busy) refresh();
    }
    test?.addEventListener('change', sync);
    toggle?.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);
    if (panel) new MutationObserver(sync).observe(panel, {attributes:true,attributeFilter:['hidden']});
    window.addEventListener('pagehide', () => { generation++; clearTimeout(timer); controller?.abort(); });
    sync();
});

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('rag-embedding-form');
    if (!form) return;

    const save = form.querySelector('[type="submit"]');
    const test = document.getElementById('rag-embedding-test');
    const progress = document.getElementById('rag-embedding-progress');
    const feedback = document.getElementById('rag-embedding-feedback');
    const setBusy = (busy) => {
        save.disabled = busy;
        test.disabled = busy;
        progress.hidden = !busy;
    };

    test.hidden = false;
    form.addEventListener('submit', (event) => {
        if (save.disabled) {
            event.preventDefault();
            return;
        }
        feedback.textContent = form.dataset.working;
        setBusy(true);
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            feedback.textContent = '';
            setBusy(false);
        }
    });

    test.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        const data = new FormData(form);
        data.set('embedding_test', '1');
        feedback.textContent = form.dataset.working;
        setBusy(true);
        try {
            const response = await fetch(form.action, {method: 'POST', body: data});
            const result = await response.json();
            feedback.textContent = result.message || form.dataset.testError;
        } catch {
            feedback.textContent = form.dataset.testError;
        } finally {
            setBusy(false);
        }
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('knowledge-import-dialog');
    if (!dialog) return;

    const form = dialog.closest('form');
    const url = document.getElementById('knowledge-import-url');
    const start = document.getElementById('knowledge-import-start');
    const cancel = document.getElementById('knowledge-import-cancel');
    const feedback = document.getElementById('knowledge-import-feedback');

    const opener = document.getElementById('knowledge-import-open');
    const close = document.getElementById('knowledge-import-close');
    let opened = false;
    const closeModal = () => {
        modalClose(dialog.id);
        opened = false;
    };
    const dismiss = () => {
        if (start.disabled) return;
        closeModal();
        opener.focus();
    };
    opener.addEventListener('click', () => {
        feedback.textContent = '';
        modalOpen(dialog.id);
        opened = true;
        url.focus();
    });
    cancel.addEventListener('click', dismiss);
    close.addEventListener('click', dismiss);
    document.addEventListener('keydown', event => {
        if (opened && event.key === 'Escape') dismiss();
    });
    form.addEventListener('submit', event => {
        if (opened) event.preventDefault();
    });
    url.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            start.click();
        }
    });
    start.addEventListener('click', async () => {
        if (!url.value.trim() || !url.reportValidity()) {
            feedback.textContent = dialog.dataset.error;
            return;
        }
        start.disabled = true;
        cancel.disabled = true;
        close.disabled = true;
        url.disabled = true;
        feedback.textContent = dialog.dataset.loading;
        try {
            const data = new FormData();
            data.set('url', url.value.trim());
            data.set('csrf_token', form.elements.csrf_token.value);
            const response = await fetch(dialog.dataset.endpoint, {method: 'POST', body: data});
            const preview = await response.json();
            if (!response.ok || !preview.token) throw new Error(preview.error || dialog.dataset.error);

            const title = document.getElementById('knowledge-title');
            const content = document.getElementById('knowledge-content');
            if (!title.value.trim()) title.value = preview.title;
            content.value = preview.content;
            document.getElementById('knowledge-import-token').value = preview.token;
            document.getElementById('knowledge-import-source-url').textContent = preview.source;
            document.getElementById('knowledge-import-source-time').textContent = preview.fetched_at + ' UTC';
            document.getElementById('knowledge-import-source').hidden = false;
            closeModal();
            content.focus();
        } catch (error) {
            feedback.textContent = error.message || dialog.dataset.error;
        } finally {
            start.disabled = false;
            cancel.disabled = false;
            close.disabled = false;
            url.disabled = false;
        }
    });
});

// Configurable tool chips. Saved values belong to the selected character.
document.addEventListener('DOMContentLoaded', () => {
    const dataNode=document.getElementById('tool-settings-data');
    if (!dataNode) return;
    const data=JSON.parse(dataNode.textContent), list=document.getElementById('active-tools');
    const panels=document.getElementById('tool-settings-panels'), hidden=document.getElementById('tool-settings-value');
    const values=Object.assign({}, data.values || {}), built=new Map();
    function sync(){ hidden.value=JSON.stringify(values); }
    function enhance(){
        list.querySelectorAll('.model-tool-item').forEach(chip=>{
            if(chip.dataset.configured) return;
            const tool=data.tools.find(t=>t.name===chip.dataset.tool);
            if(!tool || !tool.parameters.length) return;
            chip.dataset.configured='1'; chip.classList.add('has-parameters');
            const button=document.createElement('button');button.type='button';button.className='tool-settings-toggle';
            button.textContent=tool.name;button.setAttribute('aria-expanded','false');
            chip.querySelector('span').replaceWith(button);
            let panel=built.get(tool.name);
            if(!panel){
                panel=document.createElement('fieldset');panel.hidden=true;panel.id='tool-settings-'+tool.name;
                const title=document.createElement('legend');title.textContent=tool.name;panel.append(title);
                if(!values[tool.name]) values[tool.name]={};
                tool.parameters.forEach(p=>{
                    if (p.secret) {
                        const row=document.createElement('div');row.className='tool-setting-field tool-secret-field';
                        const caption=document.createElement('label');caption.textContent=p.label;
                        const controls=document.createElement('div');controls.className='tool-secret-controls';
                        const input=document.createElement('input');input.type='password';input.autocomplete='new-password';
                        input.id='tool-secret-'+tool.name+'-'+p.name.replace(/[^a-zA-Z0-9_-]/g,'-');caption.htmlFor=input.id;
                        input.value='';
                        if(data.configured_secrets?.[tool.name]?.[p.name]) input.placeholder=p.saved_label;
                        const clearLabel=document.createElement('label');clearLabel.className='tool-secret-clear';
                        const clear=document.createElement('input');clear.type='checkbox';
                        const text=document.createElement('span');text.textContent=p.clear_label;clearLabel.append(clear,text);
                        // Never serialize an existing saved token or replace it with an empty password field.
                        delete values[tool.name][p.name];
                        const updateSecret=()=>{
                            if(input.disabled) return;
                            clear.checked=false;
                            if(input.value.trim()) values[tool.name][p.name]=input.value;else delete values[tool.name][p.name];sync();
                        };
                        input.addEventListener('input',updateSecret);input.addEventListener('change',updateSecret);
                        clear.addEventListener('change',()=>{
                            input.value='';input.disabled=clear.checked;
                            if(clear.checked) values[tool.name][p.name]=null;else delete values[tool.name][p.name];sync();
                        });
                        controls.append(input,clearLabel);row.append(caption,controls);panel.append(row);return;
                    }
                    const label=document.createElement('label');label.className='tool-setting-field';
                    const caption=document.createElement('span');caption.textContent=p.label;label.append(caption);
                    const input=document.createElement(Array.isArray(p.input)?'select':'input');
                    const value=Object.prototype.hasOwnProperty.call(values[tool.name],p.name)?values[tool.name][p.name]:p.value;
                    if(Array.isArray(p.input))p.input.forEach(v=>{const o=document.createElement('option');o.value=String(v);o.textContent=String(v);input.append(o);});
                    else input.type=p.input==='switch'?'checkbox':p.type==='string'?'text':'number';
                    if(p.min!==undefined){input.min=p.min;input.max=p.max;}
                    if(p.type==='number')input.step='any';
                    if(p.input==='switch')input.checked=value;else input.value=String(value);
                    values[tool.name][p.name]=value;
                    input.addEventListener('change',()=>{
                        let v=p.input==='switch'?input.checked:p.type==='integer'||p.type==='number'?Number(input.value):input.value;
                        if(Array.isArray(p.input))v=p.input.find(x=>String(x)===input.value);
                        values[tool.name][p.name]=v;sync();
                    });label.append(input);panel.append(label);
                }); panels.append(panel);built.set(tool.name,panel);
            }
            button.setAttribute('aria-controls',panel.id);
            button.addEventListener('click',()=>{const show=panel.hidden;built.forEach(p=>p.hidden=true);list.querySelectorAll('.tool-settings-toggle').forEach(b=>b.setAttribute('aria-expanded','false'));panel.hidden=!show;button.setAttribute('aria-expanded',String(show));});
        });
        built.forEach((p,name)=>{if(!Array.from(list.children).some(c=>c.dataset.tool===name))p.hidden=true;});sync();
    }
    new MutationObserver(enhance).observe(list,{childList:true});enhance();
});
