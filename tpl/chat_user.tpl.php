<div class="message-row user" data-message-id="<?= (int)$id ?>">

    <div class="message-body<?php echo !empty($image) ? ' message-with-image' : ''; ?>">

        <?php if (!empty($image)): ?>

            <div class="message-image">

                <img
                    src="<?php echo htmlspecialchars((string)$image, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Feltöltött kép">

            </div>

        <?php endif; ?>

        <div class="message-content-column">

            <div class="message-text"><?php echo htmlspecialchars((string)$message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>

            <div class="message-actions">
                <button type="button" class="message-action" data-copy-message
                        title="<?= htmlspecialchars(LANG['CHAT_COPY_MESSAGE'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_COPY_MESSAGE'], ENT_QUOTES, 'UTF-8') ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V4H4v12h4"/></svg>
                </button>
                <button type="button" class="message-action message-memory" data-memory-details hidden
                        aria-label="<?= htmlspecialchars(LANG['MEM_DETAIL_TITLE'], ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars(LANG['MEM_DETAIL_TITLE'], ENT_QUOTES, 'UTF-8') ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="2"/><path d="M9 2v3m6-3v3M9 19v3m6-3v3M2 9h3m-3 6h3m14-6h3m-3 6h3"/><text x="12" y="14" text-anchor="middle" font-size="5" fill="currentColor" stroke="none">RAM</text></svg>
                </button>

                <button type="button" class="message-action" hidden disabled
                        data-message-action="retry"
                        data-csrf="<?= htmlspecialchars((string)($_SESSION['chat_turn_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        title="<?= htmlspecialchars(LANG['CHAT_TURN_RETRY'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_TURN_RETRY'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= $this->icon('regenerate') ?>
                </button>
                <button type="button"
                        class="message-action message-rating<?= !empty($has_user_rating) ? ' has-rating' : '' ?>"
                        aria-label="<?= htmlspecialchars(LANG['CHAT_USER_RATING'], ENT_QUOTES, 'UTF-8') ?>"
                        onclick="getUserRating(<?= (int)$id ?>)">
                    <?= $this->icon('star') ?>
                </button>
            </div>

        </div>

    </div>

</div>
