<div class="gallery-item-wrapper">
  <img src="<?= htmlspecialchars($image,ENT_QUOTES,'UTF-8') ?>" data-portrait-url="<?= htmlspecialchars($image,ENT_QUOTES,'UTF-8') ?>" tabindex="0" alt="<?= htmlspecialchars($filename ?? '',ENT_QUOTES,'UTF-8') ?>">
  <?php if (!empty($canDelete)): ?>
  <button type="button" class="gallery-delete-btn" data-portrait-delete="<?= htmlspecialchars($filename,ENT_QUOTES,'UTF-8') ?>" aria-label="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_DELETE'],ENT_QUOTES,'UTF-8') ?>" title="<?= htmlspecialchars(LANG['MODEL_PORTRAIT_DELETE'],ENT_QUOTES,'UTF-8') ?>">×</button>
  <?php endif; ?>
</div>
