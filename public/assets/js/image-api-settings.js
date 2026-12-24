document.addEventListener('DOMContentLoaded', () => {
    const backend = document.getElementById('image-backend');
    const fields = document.getElementById('settings-image-api');
    if (!backend || !fields) return;
    const update = () => {
        const external = backend.value === 'external';
        fields.hidden = fields.disabled = !external;
        for (const id of ['qwen2-url', 'forge-url']) {
            const input = document.getElementById(id);
            if (input) {
                input.closest('.settings-field').hidden = external;
                // Existing local values stay submitted and are preserved.
                input.required = !external;
            }
        }
    };
    backend.addEventListener('change', update);
    update();
});
