<main class="app-content">
    <section id="user-library" class="user-library"
        data-php-limit="<?= (int)$php_upload_limit ?>"
        data-token="<?= htmlspecialchars((string)$_SESSION['library_csrf'], ENT_QUOTES, 'UTF-8') ?>">
        <header class="library-heading">
            <h1><?= LANG['LIB_TITLE'] ?></h1>
            <form id="library-upload-form">
                <input id="library-files" type="file" multiple hidden
                    accept=".mp4,.webm,.mov,.m4v,.mkv,.avi,.ogv,.mpeg,.mpg,.3gp,.jpg,.jpeg,.png,.gif,.webp,.bmp,<?= htmlspecialchars(\mara\core\ChatDocument::accept(), ENT_QUOTES, 'UTF-8') ?>">
                <button class="library-icon-button library-heading-action" type="button" id="library-upload"
                    title="<?= htmlspecialchars(LANG['LIB_UPLOAD'], ENT_QUOTES, 'UTF-8') ?>"
                    aria-label="<?= htmlspecialchars(LANG['LIB_UPLOAD'], ENT_QUOTES, 'UTF-8') ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M4 16v5h16v-5"/></svg></button>
                <button class="library-icon-button library-heading-action" type="button" id="library-refresh"
                    title="<?= htmlspecialchars(LANG['LIB_REFRESH'], ENT_QUOTES, 'UTF-8') ?>"
                    aria-label="<?= htmlspecialchars(LANG['LIB_REFRESH'], ENT_QUOTES, 'UTF-8') ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14-5L3 9m0-6v6h6m-5 4a8 8 0 0 0 14 5l3-3m0 6v-6h-6"/></svg></button>
                <select id="library-tag-filter" class="library-tag-filter" aria-label="<?= htmlspecialchars(LANG['LIB_TAG_FILTER'], ENT_QUOTES, 'UTF-8') ?>">
                    <option value=""><?= LANG['LIB_TAG_ALL'] ?></option>
                </select>
            </form>
        </header>
        <?php if (!\mara\core\Memgine::enabled()): ?>
        <p class="library-storage-note"><?= htmlspecialchars(LANG['LIB_LOCAL_NOTE'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <p id="library-status" role="status"></p>
        <p id="library-quota"></p>
        <ul id="library-results" class="library-results"></ul>
        <dialog id="library-description-dialog" class="chat-notes-dialog" aria-labelledby="library-description-title">
            <form>
                <h2 id="library-description-title"><?= LANG['LIB_DESCRIPTION_TITLE'] ?></h2>
                <p data-description-name></p>
                <label for="library-tags"><?= LANG['LIB_TAGS'] ?></label>
                <input id="library-tags" class="library-tags-input" type="text" maxlength="2000" list="library-tag-suggestions" autocomplete="off" disabled
                    placeholder="<?= htmlspecialchars(LANG['LIB_TAGS_PLACEHOLDER'], ENT_QUOTES, 'UTF-8') ?>" aria-describedby="library-tags-help">
                <datalist id="library-tag-suggestions"></datalist>
                <small id="library-tags-help"><?= LANG['LIB_TAGS_HELP'] ?></small>
                <label for="library-description-text"><?= LANG['LIB_DESCRIPTION_HELP'] ?></label>
                <textarea id="library-description-text" rows="12" maxlength="16000" disabled></textarea>
                <p data-description-status role="status"></p>
                <div class="chat-notes-actions">
                    <button type="button" class="btn" data-description-cancel><?= LANG['CANCEL'] ?></button>
                    <button type="submit" class="btn btn-primary" data-description-save disabled><?= LANG['SAVE'] ?></button>
                </div>
            </form>
        </dialog>
        <dialog id="library-preview" class="library-preview" aria-labelledby="library-preview-title">
            <h2 id="library-preview-title"></h2>
            <div id="library-preview-body"></div>
            <form method="dialog"><button class="btn"><?= LANG['LIB_CLOSE'] ?></button></form>
        </dialog>
    </section>
</main>
