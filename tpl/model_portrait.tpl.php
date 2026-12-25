<!-- KÉP MODAL -->
<div id="modelImageModal" class="image-modal">
  <div class="image-modal-content">

    <div class="image-modal-header">
      <div class="model-portrait-heading"><span><?= htmlspecialchars(LANG['MODEL_PORTRAIT_TITLE'], ENT_QUOTES, 'UTF-8') ?></span>
      <button type="button" class="btn" id="model-portrait-upload"><?= htmlspecialchars(LANG['LIB_UPLOAD'], ENT_QUOTES, 'UTF-8') ?></button></div>
      <input type="file" id="model-portrait-file" accept="image/png,image/jpeg,image/webp" hidden>
      <button type="button" class="image-modal-close" onclick="closeImageModal('modelImageModal')">×</button>
    </div>
    <div class="image-modal-body">
      <p id="model-portrait-status" role="status" aria-live="polite"
        data-token="<?= htmlspecialchars($card_csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>" data-model-id="<?= (int)($id ?? 0) ?>"
        data-uploading="<?= htmlspecialchars(LANG['LIB_UPLOADING'], ENT_QUOTES, 'UTF-8') ?>"
        data-success="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_SAVED'], ENT_QUOTES, 'UTF-8') ?>"
        data-error="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_ERROR'], ENT_QUOTES, 'UTF-8') ?>"
        data-delete="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_DELETE'],ENT_QUOTES,'UTF-8') ?>"
        data-delete-confirm="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_DELETE_CONFIRM'],ENT_QUOTES,'UTF-8') ?>"
        data-delete-error="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_DELETE_ERROR'],ENT_QUOTES,'UTF-8') ?>"
        data-limit="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_LIMIT'], ENT_QUOTES, 'UTF-8') ?>"></p>
      <div class="main-gallery-grid">
        <?php echo $modelimages; ?>
      </div>
    </div>
    <div class="image-modal-footer">
      <input type="hidden" name="newModelImage" id="newModelImage">
      <button type="button" onclick="closeImageModal('modelImageModal')">OK</button>
    </div>

  </div>
</div>

<script src="<?= DIR_JS ?>/model-portrait.js?ver=20261225" defer></script>
