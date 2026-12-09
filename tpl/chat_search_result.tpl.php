<?php
$esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=\mara\core\SearchResults::url($result['url'] ?? '');
$source=\mara\core\SearchResults::url($result['source_url'] ?? '');
?>
<article class="chat-library-result">
    <?php if ($result['type']==='image'): ?>
    <div class="chat-library-media"><a href="<?= $esc($url) ?>" target="_blank" rel="noopener noreferrer"><img loading="lazy" referrerpolicy="no-referrer" src="<?= $esc($url) ?>" alt="<?= $esc($result['title'] ?? '') ?>"></a></div>
    <?php endif; ?>
    <strong><a href="<?= $esc($source ?: $url) ?>" target="_blank" rel="noopener noreferrer"><?= $esc(($result['title'] ?? '') ?: $url) ?></a></strong>
    <p class="chat-library-description"><?= $esc($result['description'] ?? '') ?></p>
    <?php if ($source): ?><a href="<?= $esc($source) ?>" target="_blank" rel="noopener noreferrer"><?= $esc(LANG['SEARCH_RESULT_SOURCE']) ?></a><?php endif; ?>
</article>
