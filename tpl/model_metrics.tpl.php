<?php

$metrics = $metrics ?? [];

?>

<div class="test-row">
    <span><?php echo LANG['MODEL_PROVIDER']; ?></span>
    <strong>
        <?php echo htmlspecialchars(
            ucfirst((string)($metrics['provider'] ?? ''))
        ); ?>
    </strong>
</div>

<div class="test-row">
    <span><?php echo LANG['MODEL_MODEL']; ?></span>
    <strong>
        <?php echo htmlspecialchars(
            (string)($metrics['model'] ?? '')
        ); ?>
    </strong>
</div>

<div class="test-row">
    <span><?php echo LANG['MODEL_CONTEXT']; ?></span>
    <strong>
        <?php echo (int)($metrics['context_used'] ?? 0); ?>
        /
        <?php echo (int)($metrics['context_size'] ?? 0); ?>
    </strong>
</div>

<div class="test-progress">
    <span style="width:<?php
        echo (float)($metrics['context_percent'] ?? 0);
    ?>%"></span>
</div>

<div class="test-row">
    <span><?php echo LANG['MODEL_PROMPT_TOKENS']; ?></span>
    <strong>
        <?php echo (int)($metrics['prompt_tokens'] ?? 0); ?>
    </strong>
</div>

<div class="test-row">
    <span><?php echo LANG['MODEL_OUTPUT_TOKENS']; ?></span>
    <strong>
        <?php echo (int)($metrics['output_tokens'] ?? 0); ?>
    </strong>
</div>

<?php if (!empty($metrics['external_api'])): ?>
<div class="test-row" title="<?= htmlspecialchars(LANG['MODEL_API_TIMING_HELP'], ENT_QUOTES, 'UTF-8') ?>">
    <span><?= LANG['MODEL_API_RESPONSE_TIME'] ?></span>
    <strong><?= isset($metrics['api_elapsed']) ? number_format((float)$metrics['api_elapsed'], 2).' s' : '—' ?></strong>
</div>
<?php if (isset($metrics['api_first_text'])): ?>
<div class="test-row" title="<?= htmlspecialchars(LANG['MODEL_API_FIRST_TEXT_HELP'], ENT_QUOTES, 'UTF-8') ?>">
    <span><?= LANG['MODEL_API_FIRST_TEXT'] ?></span>
    <strong><?= number_format((float)$metrics['api_first_text'], 2) ?> s</strong>
</div>
<?php endif; ?>
<div class="test-row" title="<?= htmlspecialchars(LANG['MODEL_API_SPEED_HELP'], ENT_QUOTES, 'UTF-8') ?>">
    <span><?= LANG['MODEL_API_AVERAGE_SPEED'] ?></span>
    <strong><?= isset($metrics['speed']) ? number_format((float)$metrics['speed'], 1).' tok/s' : '—' ?></strong>
</div>
<?php else: ?>
<div class="test-row">
    <span><?= LANG['MODEL_GENERATION'] ?></span>
    <strong><?= number_format((float)($metrics['generation'] ?? 0), 2) ?> s</strong>
</div>
<div class="test-row">
    <span><?= LANG['MODEL_SPEED'] ?></span>
    <strong><?= number_format((float)($metrics['speed'] ?? 0), 1) ?> tok/s</strong>
</div>
<?php endif; ?>
<?php if (is_array($metrics['memory'] ?? null)):
    $memory = $metrics['memory'];
    $escapeMemory = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<div class="test-memory" data-memory-job="<?php echo $escapeMemory(
    empty($memory['review_required']) ? ($memory['job_id'] ?? '') : ''
); ?>" data-memory-model="<?php echo (int)($memory['model_id'] ?? 0); ?>"
 data-memory-token="<?php echo $escapeMemory($_SESSION['chat_turn_csrf'] ?? ''); ?>">
    <div class="test-row">
        <span><?php echo LANG['MEM_DIAG_SEARCH']; ?></span>
        <strong><?php
            echo $memory['state'] === 'disabled' ? LANG['MEM_DIAG_DISABLED']
                : ($memory['state'] === 'error' ? LANG['MEM_DIAG_ERROR'] : (int)$memory['found']);
        ?></strong>
    </div>
    <?php if ($memory['state'] !== 'disabled'): ?>
    <div class="test-row">
        <span><?php echo LANG['MEM_DIAG_INJECTED']; ?></span>
        <strong title="<?php echo $escapeMemory(implode(', ', $memory['ids'] ?? [])); ?>" data-memory-model="<?php echo (int)($memory['model_id'] ?? 0); ?>"
 data-memory-token="<?php echo $escapeMemory($_SESSION['chat_turn_csrf'] ?? ''); ?>"><?php
            echo (int)$memory['injected'];
            if (!empty($memory['types'])) {
                echo ' · ' . $escapeMemory(implode(', ', $memory['types']));
            }
        ?></strong>
    </div>
    <div class="test-row">
        <span><?php echo LANG['MEM_DIAG_TIME']; ?></span>
        <strong><?php echo (int)$memory['search_ms']; ?> ms</strong>
    </div>
    <div class="test-row">
        <span><?php echo LANG['MEM_DIAG_USE']; ?></span>
        <strong><?php echo LANG['MEM_DIAG_UNVERIFIED']; ?></strong>
    </div>
    <?php if (empty($memory['review_required']) || ($memory['ingest'] ?? '') === 'error'): ?>
    <div class="test-row">
        <span><?php echo LANG['MEM_DIAG_MEMORY']; ?></span>
        <strong data-memory-save><?php echo ($memory['ingest'] ?? '') === 'error'
            ? LANG['MEM_DIAG_ERROR'] : LANG['MEM_DIAG_QUEUED']; ?></strong>
    </div>
    <?php endif; endif; ?>
</div>
<?php endif; ?>
