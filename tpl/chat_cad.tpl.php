<?php
$esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$base=DIR_HOST.'/main/cadfile/'.rawurlencode($cad['id']).'/';
?>
<article class="chat-library-result chat-cad-result">
    <div class="chat-library-media"><a href="<?= $esc($base.'html') ?>" target="_blank" rel="noopener"><img loading="lazy" src="<?= $esc($base.'svg') ?>" alt="<?= $esc($cad['title']) ?>"></a></div>
    <strong><?= $esc($cad['title']) ?></strong>
    <p><?= $esc(LANG['CAD_UNITS_NOTE']) ?></p>
    <p><?= $esc(LANG['CAD_ENTITY_COUNT']) ?>: <?= (int)$cad['entity_count'] ?></p>
    <p><a href="<?= $esc($base.'html') ?>" target="_blank" rel="noopener"><?= $esc(LANG['CAD_OPEN_PREVIEW']) ?></a> · <a href="<?= $esc($base.'dxf') ?>"><?= $esc(LANG['CAD_DOWNLOAD_DXF']) ?></a> · <a href="<?= $esc($base.'json') ?>"><?= $esc(LANG['CAD_DOWNLOAD_JSON']) ?></a></p>
    <?php if (!empty($cad['has_program'])): ?><p><a href="<?= $esc($base.'program') ?>"><?= $esc(LANG['CAD_DOWNLOAD_PROGRAM']) ?></a></p><?php endif; ?>
</article>
