<div class="message-row model" data-message-id="<?= (int)($id ?? 0) ?>"
     data-message-version="<?= hash('sha256', (string)$message) ?>">

    <div class="message-body<?php echo !empty($image) ? ' message-with-image' : ''; ?>">

        <?php if (!empty($image)): ?>

            <a class="message-image" href="<?= htmlspecialchars((string)$image, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">

                <img
                    src="<?php echo $image; ?>"
                    alt="Generált kép">

            </a>

        <?php endif; ?>

        <?= \mara\core\CadDrawing::render(is_array($cad_drawings ?? null) ? $cad_drawings : []) ?>
        <?= \mara\core\SearchResults::render(is_array($shown_results ?? null) ? $shown_results : []) ?>
        <?= \mara\core\LibraryResults::render(is_array($library_results ?? null) ? $library_results : []) ?>
        <div class="message-content-column">

            <div class="model-message-content"><?= htmlspecialchars((string)$message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>

            <?= \mara\core\ToolResponses::render(is_array($tool_responses ?? null) ? $tool_responses : []) ?>

            <div class="message-actions">
                <button type="button" class="message-action" data-copy-message
                        title="<?= htmlspecialchars(LANG['CHAT_COPY_MESSAGE'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_COPY_MESSAGE'], ENT_QUOTES, 'UTF-8') ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V4H4v12h4"/></svg>
                </button>
                <?php if (!empty($memory_diagnostics['trace_id']) ||
                    filter_var(\mara\core\App::get('model.parameters.memory_enabled', false), FILTER_VALIDATE_BOOLEAN)): ?>
                <button type="button" class="message-action message-memory" data-memory-details
                        aria-label="<?= htmlspecialchars(LANG['MEM_DETAIL_TITLE'], ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars(LANG['MEM_DETAIL_TITLE'], ENT_QUOTES, 'UTF-8') ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="2"/><path d="M9 2v3m6-3v3M9 19v3m6-3v3M2 9h3m-3 6h3m14-6h3m-3 6h3"/><text x="12" y="14" text-anchor="middle" font-size="5" fill="currentColor" stroke="none">RAM</text></svg>
                </button>
                <?php endif; ?>
                <button type="button" class="message-action" disabled
                        data-message-action="regenerate"
                        data-csrf="<?= htmlspecialchars((string)($_SESSION['chat_turn_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars(LANG['CHAT_TURN_REGENERATE'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_TURN_REGENERATE'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= $this->icon('regenerate') ?>
                </button>
                <button type="button" class="message-action" hidden disabled
                        data-message-action="edit"
                        data-csrf="<?= htmlspecialchars((string)($_SESSION['chat_turn_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars(LANG['CHAT_TURN_EDIT'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_TURN_EDIT'], ENT_QUOTES, 'UTF-8') ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path d="m13.5 6.5 4 4M4 20l4.5-1 11-11a2.8 2.8 0 0 0-4-4l-11 11L4 20Z"/>
                    </svg>
                </button>
                <button type="button" class="message-action" disabled
                        data-message-action="delete-turn"
                        data-csrf="<?= htmlspecialchars((string)($_SESSION['chat_turn_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        data-confirm="<?= htmlspecialchars(LANG['CHAT_TURN_DELETE_CONFIRM'], ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars(LANG['CHAT_TURN_DELETE'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_TURN_DELETE'], ENT_QUOTES, 'UTF-8') ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>
                    </svg>
                </button>
                <button
                    type="button"
                    class="message-action"
                    data-message-action="speak"
                    data-voice-text="<?php echo htmlspecialchars((string)($voice_text ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                    aria-label="Meghallgatás">
                    <?= $this->icon('speaker') ?>
                </button>

                <button type="button" class="message-action" aria-label="Értékelés">
                    <?= $this->icon('star') ?>
                </button>
            </div>

        </div>

    </div>

</div>
