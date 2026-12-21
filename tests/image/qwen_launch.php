<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/core/integration/QwenLaunchSettings.php';

use mara\core\integration\QwenLaunchSettings as Launch;
function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
$value=['vram_half_gib'=>18,'cpu_offload'=>true,'diffusion_fa'=>true,
    'prefix_cache'=>true,'cache_type'=>'auto','verbose'=>false,'rng'=>'auto'];
check(Launch::helperArguments($value)===['18','1','1','1','auto','0','auto'],'Correct helper argv');
foreach ([
    array_replace($value,['vram_half_gib'=>'18']),
    array_replace($value,['vram_half_gib'=>129]),
    array_replace($value,['cpu_offload'=>1]),
    array_replace($value,['cache_type'=>'auto;id']),
    array_replace($value,['verbose'=>'false']),
    array_replace($value,['rng'=>'cpu;id']),
    array_replace($value,['rng'=>'invalid']),
    array_replace($value,['rng'=>false]),
    $value+['command'=>'/bin/bash'],
    [],
] as $invalid) {
    $rejected=false;
    try { Launch::validate($invalid); } catch (InvalidArgumentException) { $rejected=true; }
    check($rejected,'Invalid launch settings rejected');
}
echo "Qwen launch validation: PASS\n";
