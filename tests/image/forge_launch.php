<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/core/integration/ForgeLaunchSettings.php';

use mara\core\integration\ForgeLaunchSettings as Launch;
function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
$value=['vram_mode'=>'low','attention'=>'pytorch','upcast'=>'auto','offload'=>true,
    'cuda_malloc'=>false,'cuda_stream'=>true,'pin_shared_memory'=>false,'disable_xformers'=>true];
check(Launch::helperArguments($value)===['low','pytorch','auto','1','0','1','0','1'],'Correct helper argv');
foreach ([
    array_replace($value,['vram_mode'=>'low;id']),
    array_replace($value,['attention'=>'--attention-quad']),
    array_replace($value,['upcast'=>1]),
    array_replace($value,['cuda_malloc'=>1]),
    array_replace($value,['cuda_stream'=>'false']),
    $value+['command'=>'/bin/bash'],
    [],
] as $invalid) {
    $rejected=false;
    try { Launch::validate($invalid); } catch (InvalidArgumentException) { $rejected=true; }
    check($rejected,'Invalid launch settings rejected');
}
echo "Forge launch validation: PASS\n";
