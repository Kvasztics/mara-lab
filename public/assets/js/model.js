document.addEventListener('DOMContentLoaded', () =>
  {
    const provider = document.getElementById('model-provider');
    const baseModel = document.getElementById('base-model');
    const modelinfo = document.getElementById('modelinfo');
    const mmproj = document.getElementById('model-mmproj');
    const mmprojField = document.getElementById('model-mmproj-field');
    const remoteInput = document.getElementById('remote-model-id');
    const metadataPanel = document.getElementById('modelinfo-provider-details');
    const metadataLabels = metadataPanel ? JSON.parse(metadataPanel.dataset.labels || '{}') : {};

    if (!provider || !baseModel || !modelinfo)
      {
        return;
      }

    const capabilityNames = {
      vision: 'Vision',
      video: 'Video',
      audio: 'Audio',
      tools: 'Tools',
      thinking: 'Thinking'
    };

    let modelInfoRequest = 0;
    const modelSelections = new Map();

    const renderModelInfo = (info) =>
      {
        const size = document.getElementById('modelinfo-size');
        const quantization = document.getElementById(
            'modelinfo-quantization'
        );
        const context = document.getElementById('modelinfo-context');
        const capabilities = document.getElementById(
            'modelinfo-capabilities'
        );
        if (metadataPanel) {
            metadataPanel.replaceChildren();
            for (const [key, label] of Object.entries(metadataLabels.fields || {})) {
                const value = info[key];
                if (value === undefined || value === null || value === '' || (key === 'context' && !value)) continue;
                const row = document.createElement('div');
                const title = document.createElement('dt'); title.textContent = label;
                const detail = document.createElement('dd');
                detail.textContent = typeof value === 'boolean' ? (value ? metadataLabels.yes : metadataLabels.no) : String(value);
                row.append(title, detail); metadataPanel.append(row);
            }
            metadataPanel.closest('details').hidden = provider.value !== 'openai';
            if (!metadataPanel.childElementCount) {
                const text = document.createElement('p'); text.textContent = metadataLabels.unknown || '-'; metadataPanel.append(text);
            }
        }

        if (size)
          {
            size.textContent = info.size || '-';
          }

        if (quantization)
          {
            quantization.textContent = info.quantization || '-';
          }

        if (context)
          {
            context.textContent = info.context
              ? Number(info.context).toLocaleString('hu-HU')
              : '-';
          }

        if (capabilities)
          {
            capabilities.replaceChildren();

            Object.entries(capabilityNames).forEach(([key, label]) =>
              {
                if (!info[key])
                  {
                    return;
                  }

                const badge = document.createElement('span');
                badge.textContent = label;
                capabilities.appendChild(badge);
              });
          }

        const unknown = info.capabilities_known === false ||
            (provider.value === 'llamacpp' && info.capabilities_known === undefined);
        for (const [id, key] of [['cap-thinking', 'thinking'], ['cap-tools', 'tools']]) {
            const control = document.getElementById(id);
            if (control) {
                control.disabled = provider.value === 'openai' ? info[key] === false : !unknown && !info[key];
                if (control.disabled) control.checked = false;
            }
        }
        if (unknown && capabilities && !capabilities.childNodes.length) {
            const label = document.createElement('span');
            label.textContent = metadataLabels.unknown || 'Capabilities not detected';
            capabilities.appendChild(label);
        }
        modelinfo.value = JSON.stringify(info);
        const nativeSearch = document.getElementById('cap-web-search');
        if (nativeSearch) {
            if (provider.value !== 'openai' || nativeSearch.dataset.nativeService !== 'venice' || info.native_web_search_available === false) {
                nativeSearch.disabled = true; nativeSearch.checked = false;
            } else {
                nativeSearch.disabled = false;
            }
        }
      };

    const loadModelInfo = async () =>
      {
        const selectedProvider = provider.value;
        const selectedModel = baseModel.value;
        const requestId = ++modelInfoRequest;

        if (!selectedProvider || !selectedModel)
          {
            return;
          }

        // Keep database discoveries instead of replacing them with static GGUF info.
        let savedInfo;
        try { savedInfo = JSON.parse(modelinfo.value || '{}'); } catch { savedInfo = {}; }
        const source = savedInfo._capability_source;
        if (savedInfo.capabilities_known === true && source &&
            source.provider === selectedProvider && source.basemodel === selectedModel &&
            source.mmproj === (mmproj?.value || '')) {
            renderModelInfo(savedInfo);
            return;
        }
        if (selectedProvider === 'openai') renderModelInfo({capabilities_known: false});
        try
          {
            const data = new FormData();
            data.append('provider', selectedProvider);
            data.append('basemodel', selectedModel);

            const response = await fetch(
                '/model_ajax/modelinfo',
                {
                  method: 'POST',
                  body: data
                }
            );
            const result = await response.json();

            if (
                requestId !== modelInfoRequest ||
                !result.success ||
                !result.modelinfo ||
                typeof result.modelinfo !== 'object'
            )
              {
                return;
              }

            renderModelInfo(result.modelinfo);
          }
        catch (error)
          {
            console.error('Provider model info error:', error);
          }
      };

    const loadModels = async (selectedProvider, previousProvider) =>
      {
        // A filename/model ID only belongs to the provider that supplied it.
        const previousOptions = [...baseModel.options].map(option => option.cloneNode(true));
        const previousSelection = baseModel.value;
        modelSelections.set(previousProvider, previousSelection);
        const previousValue = selectedProvider === previousProvider
          ? previousSelection : (modelSelections.get(selectedProvider) || '');
        ++modelInfoRequest;
        if (selectedProvider !== previousProvider) {
            baseModel.replaceChildren();
            if (remoteInput) remoteInput.value = selectedProvider === 'openai' ? previousValue : '';
            renderModelInfo({capabilities_known: false});
        }
        if (selectedProvider === 'openai' && previousValue && !baseModel.options.length)
            baseModel.add(new Option(previousValue, previousValue));
        if (selectedProvider === 'openai') renderModelInfo({capabilities_known: false});

        const restorePreviousProvider = () => {
            provider.value = previousProvider;
            baseModel.replaceChildren(...previousOptions);
            baseModel.value = previousSelection;
            if (remoteInput) remoteInput.value = previousProvider === 'openai' ? previousSelection : '';
        };

        provider.disabled = true;
        baseModel.disabled = true;

        try
          {
            const data = new FormData();
            data.append('provider', selectedProvider);

            const response = await fetch(
                '/model_ajax/providermodels',
                {
                  method: 'POST',
                  body: data
                }
            );
            const result = await response.json();

            if (!response.ok || !result.success || !Array.isArray(result.models))
              {
                if (selectedProvider === 'openai') {
                    await loadModelInfo();return;
                }
                restorePreviousProvider();
                await loadModelInfo();
                return;
              }

            baseModel.replaceChildren();

            if (selectedProvider === 'openai' && previousValue && !result.models.includes(previousValue)) result.models.unshift(previousValue);

            result.models.forEach((model) =>
              {
                const option = document.createElement('option');
                option.value = model;
                option.textContent = model;
                option.selected = model === previousValue;
                baseModel.appendChild(option);
              });

            if (selectedProvider === 'llamacpp' && mmproj && Array.isArray(result.mmproj_options)) {
                const selected = mmproj.value;
                const options = result.mmproj_options;
                // Keep a saved filename even if it is outside the current listing.
                if (selected && !options.includes(selected)) {
                    options.push(selected);
                }
                mmproj.replaceChildren(
                    mmproj.options[0],
                    ...options.map(filename => new Option(filename, filename))
                );
                mmproj.value = selected;
            }

            if (selectedProvider === 'openai' && remoteInput) remoteInput.value = baseModel.value;
            provider.dataset.previousValue = selectedProvider;
            await loadModelInfo();
          }
        catch (error)
          {
            console.error('Provider model list error:', error);
            if (selectedProvider !== 'openai') {
                restorePreviousProvider();
                await loadModelInfo();
            }
          }
        finally
          {
            if (provider.value === 'openai') provider.dataset.previousValue = 'openai';
            if (mmprojField) mmprojField.hidden = provider.value !== 'llamacpp';
            updateProviderControls();
            provider.disabled = false;
            baseModel.disabled = false;
          }
      };

    // Runtime tab: currently supported by llama.cpp.
    const runtimeTab = document.querySelector('[data-model-tab="runtime"]');
    const runtimePanel = document.querySelector('[data-model-panel="runtime"]');
    const generalTab = document.querySelector('[data-model-tab="general"]');

    const samplingFields = document.querySelectorAll('[data-llamacpp-sampler]');
    const updateProviderControls = () => {
      const supported = provider.value === 'llamacpp';
      const remote = document.getElementById('remote-model-field');
      if (remote) remote.hidden = provider.value !== 'openai';
      samplingFields.forEach(field => {
        field.hidden = !supported;
        field.querySelectorAll('input').forEach(input => { input.disabled = !supported; });
      });
      if (!runtimeTab || !runtimePanel) return;
      runtimeTab.hidden = !supported;

      if (!supported && runtimeTab.classList.contains('active')) {
        if (generalTab) generalTab.click();
      }

      if (!supported) runtimePanel.hidden = true;
    };

    updateProviderControls();
    provider.addEventListener('change', updateProviderControls);

    provider.addEventListener('change', async () =>
      {
        const selectedProvider = provider.value;
        const previousProvider = provider.dataset.previousValue
            || provider.value;

        await loadModels(selectedProvider, previousProvider);
      });

    const applyRemoteModel = () => {
      if (provider.value !== 'openai' || !remoteInput?.value.trim()) return;
      const value=remoteInput.value.trim();
      if (![...baseModel.options].some(option=>option.value===value)) baseModel.add(new Option(value,value));
      baseModel.value=value;
      loadModelInfo();
    };
    document.getElementById('remote-model-apply')?.addEventListener('click',applyRemoteModel);
    remoteInput?.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();applyRemoteModel();}});
    baseModel.closest('form')?.addEventListener('submit',()=>{
      if (provider.value==='openai' && remoteInput?.value.trim()) {
        const value=remoteInput.value.trim();
        if (![...baseModel.options].some(option=>option.value===value)) baseModel.add(new Option(value,value));
        baseModel.value=value;
      }
    });
    baseModel.addEventListener('change',()=>{if(provider.value==='openai' && remoteInput)remoteInput.value=baseModel.value;});
    baseModel.addEventListener('change', loadModelInfo);
    mmproj?.addEventListener('change', loadModelInfo);

    provider.dataset.previousValue = provider.value;
    loadModels(provider.value, provider.value);
  });
