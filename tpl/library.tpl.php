<main class="app-content">
    <section id="user-library" class="user-library"
        data-php-limit="<?= (int)$php_upload_limit ?>"
        data-token="<?= htmlspecialchars((string)$_SESSION['library_csrf'], ENT_QUOTES, 'UTF-8') ?>">
        <header class="library-heading">
            <h1><?= LANG['LIB_TITLE'] ?></h1>
            <form id="library-upload-form">
                <input id="library-files" type="file" multiple hidden
                    accept=".jpg,.jpeg,.png,.gif,.webp,.bmp,<?= htmlspecialchars(\mara\core\ChatDocument::accept(), ENT_QUOTES, 'UTF-8') ?>">
                <button class="library-icon-button library-heading-action" type="button" id="library-upload"
                    title="<?= htmlspecialchars(LANG['LIB_UPLOAD'], ENT_QUOTES, 'UTF-8') ?>"
                    aria-label="<?= htmlspecialchars(LANG['LIB_UPLOAD'], ENT_QUOTES, 'UTF-8') ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M4 16v5h16v-5"/></svg></button>
                <button class="library-icon-button library-heading-action" type="button" id="library-refresh"
                    title="<?= htmlspecialchars(LANG['LIB_REFRESH'], ENT_QUOTES, 'UTF-8') ?>"
                    aria-label="<?= htmlspecialchars(LANG['LIB_REFRESH'], ENT_QUOTES, 'UTF-8') ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14-5L3 9m0-6v6h6m-5 4a8 8 0 0 0 14 5l3-3m0 6v-6h-6"/></svg></button>
            </form>
        </header>
        <p id="library-status" role="status"></p>
        <p id="library-quota"></p>
        <ul id="library-results" class="library-results"></ul>
        <dialog id="library-preview" class="library-preview" aria-labelledby="library-preview-title">
            <h2 id="library-preview-title"></h2>
            <div id="library-preview-body"></div>
            <form method="dialog"><button class="btn"><?= LANG['LIB_CLOSE'] ?></button></form>
        </dialog>
    </section>
</main>
