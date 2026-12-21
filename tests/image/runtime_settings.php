<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/core/App.php';
require dirname(__DIR__, 2) . '/core/integration/ImageRuntimeSettings.php';

use mara\core\App;
use mara\core\integration\ImageRuntimeSettings as RuntimeSettings;

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

App::init([]);
check(RuntimeSettings::timeout('qwen2') === 1800, 'Qwen default');
check(RuntimeSettings::timeout('forge') === 600, 'Forge default');
App::set('system.qwen2_image_timeout', '2400');
App::set('system.forge_image_timeout', '900');
check(RuntimeSettings::timeout('qwen2') === 2400, 'Qwen stored value');
check(RuntimeSettings::timeout('forge') === 900, 'Forge independent value');
foreach ([120, 600, 1800, 3600] as $valid) {
    check(RuntimeSettings::validateTimeout($valid) === $valid, 'Valid value');
}
foreach ([null, true, '600', 600.0, 119, 121, 3660, [], -60] as $invalid) {
    $rejected = false;
    try {
        RuntimeSettings::validateTimeout($invalid);
    } catch (InvalidArgumentException) {
        $rejected = true;
    }
    check($rejected, 'Invalid timeout rejected');
}
foreach (['garbage', '900xyz', '9999', '601', '0', false, []] as $invalid) {
    App::set('system.qwen2_image_timeout', $invalid);
    check(RuntimeSettings::timeout('qwen2') === 1800, 'Invalid stored value uses default');
}
$rejected = false;
try {
    RuntimeSettings::timeoutKey('ollama');
} catch (InvalidArgumentException) {
    $rejected = true;
}
check($rejected, 'Unsupported backend rejected');
echo "Image runtime settings: PASS\n";
