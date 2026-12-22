<?php
declare(strict_types=1);
namespace mara\core {
    class App {public static function get(string $key,mixed $default=null):mixed{return $key==='system.image_backend'?'external':$default;}}
    class ToolSettings {public static function config(string $name,array $context=[]):array{return [];}}
}
namespace {
    require __DIR__.'/external_routes.php';
    require dirname(__DIR__,2).'/core/tools/ToolInterface.php';
    // The test interface lives in mara\core\tools, matching the production registry.
    $tool=require dirname(__DIR__,2).'/core/tools/GenerateImage.tool.php';
    $before=count(\mara\core\integration\ApiHttpFixture::$requests);
    reject(fn()=>$tool->execute(['prompt'=>'A canal']),400);
    check(count(\mara\core\integration\ApiHttpFixture::$requests)===$before,'Tool with no explicit default model makes no paid request.');
    \mara\core\Settings::$config['tool_model']='manual-image-model';
    \mara\core\integration\ApiHttpFixture::push(json_encode(['data'=>[['b64_json'=>base64_encode($png)]]]));
    $result=$tool->execute(['prompt'=>'A canal']);
    check(count($result['images'])===1&&str_contains($result['image'],'/genimages/user_1/'),'Real chat image tool uses configured external model and current user gallery.');
    echo "PASS external image tool: explicit model required, no paid auto-choice, shared external transport and scoped gallery.\n";
}
