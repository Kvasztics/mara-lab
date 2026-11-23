<?php if (!$file): ?>
<p class="library-result-missing"><?= htmlspecialchars(LANG['LIB_RESULT_MISSING']) ?></p>
<?php else:
$url=DIR_HOST.'/main/libraryfile/'.rawurlencode($file['id']);
$esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<article class="chat-library-result">
    <div class="chat-library-media">
    <?php if ($file['preview']==='video'): ?>
        <video controls playsinline preload="metadata" <?= !empty($playback['autoplay'])?'autoplay muted':'' ?> <?= !empty($playback['loop'])?'loop':'' ?> src="<?= $esc($url) ?>"></video>
    <?php elseif ($file['preview']==='image'): ?>
        <a href="<?= $esc($url) ?>" target="_blank" rel="noopener"><img loading="lazy" src="<?= $esc($url) ?>" alt="<?= $esc($file['name']) ?>"></a>
    <?php else: ?>
        <a class="chat-library-document" href="<?= $esc($url) ?>" target="_blank" rel="noopener"><?= $esc(strtoupper($file['extension'])) ?> · <?= $esc(LANG['LIB_RESULT_OPEN']) ?></a>
    <?php endif; ?>
    </div>
    <strong><a href="<?= $esc($url) ?>" target="_blank" rel="noopener"><?= $esc($file['name']) ?></a></strong>
    <p class="chat-library-description"><?= $esc($file['description']['text'] ?? '') ?></p>
    <a href="<?= $esc($url) ?>?download=1"><?= $esc(LANG['LIB_RESULT_DOWNLOAD']) ?></a>
</article>
<?php endif; ?>
