<?php
declare(strict_types=1);

namespace mara\core {
    final class User {
        public static function loggedIn(): void {}
        public static function id(): int { return 7; }
    }
    final class App {
        public static function get(string $key): string { return ''; }
    }
}

namespace mara\core\ajax {
    function file_get_contents(string $path): string {
        return json_encode($GLOBALS['testBody'], JSON_THROW_ON_ERROR);
    }
    function session_write_close(): bool { return true; }
    function header(...$args): void {}
    function set_time_limit(int $seconds): bool { return true; }
}

namespace mara\core\integration {
    final class ImageDiagnostics {
        public static function record(int $userId, string $event, array $data): void {}
        public static function memoryError(string $message): bool { return false; }
    }
    final class ImageGenerator {
        public static array $calls = [];
        public function generate(string $backend, string $prompt, array $request, ...$args): array {
            self::$calls[] = ['backend' => $backend, 'prompt' => $prompt, 'request' => $request, 'mode' => $args[5]];
            return ['image' => '/fixture.png', 'images' => ['/fixture.png']];
        }
    }
}

namespace {
    use mara\core\ajax\image_ajax;
    use mara\core\integration\ImageGenerator;
    use mara\core\integration\ImageSizes;

    $root = dirname(__DIR__, 2);
    define('DIR_ROOT', $root);
    define('LANG', parse_ini_file($root . '/public/assets/languages/en.ini', false, INI_SCANNER_RAW));
    require $root . '/core/integration/ImageSizes.php';
    require $root . '/core/integration/QwenGenerationSettings.php';
    require $root . '/core/integration/ImageRuntimeSettings.php';
    require $root . '/core/integration/ImageInput.php';
    require $root . '/core/ajax/image_ajax.php';
    $_SESSION = ['image_csrf_token' => 'fixture'];
    $_SERVER['REQUEST_METHOD'] = 'POST';

    function check(bool $ok, string $message): void {
        if (!$ok) throw new RuntimeException($message);
    }

    function request(array $changes, int $status): ?array {
        $GLOBALS['testBody'] = array_replace([
            'backend' => 'qwen2', 'prompt' => 'Fixture', 'csrf_token' => 'fixture',
            'width' => 1024, 'height' => 1024, 'steps' => 5, 'seed' => 100,
            'cfg_scale' => 1, 'sampler' => 'Euler', 'image_count' => 1,
        ], $changes);
        $before = count(ImageGenerator::$calls);
        http_response_code(200);
        ob_start();
        (new image_ajax())->generate();
        $result = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        check(http_response_code() === $status && $result['success'] === ($status === 200),
            'Unexpected API result: ' . json_encode($result));
        check(count(ImageGenerator::$calls) === $before + ($status === 200 ? 1 : 0),
            'Invalid request reached generator, or valid request was not forwarded');
        return $status === 200 ? end(ImageGenerator::$calls) : null;
    }

    function png(int $w, int $h, string $marker = ''): string {
        $chunk = static fn(string $type, string $data): string =>
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $bytes = "\x89PNG\r\n\x1a\n" .
            $chunk('IHDR', pack('NNC5', $w, $h, 8, 2, 0, 0, 0)) .
            $chunk('IDAT', gzcompress(str_repeat("\0", ($w * 3 + 1) * $h))) .
            ($marker === '' ? '' : $chunk('tEXt', "fixture\0" . $marker)) .
            $chunk('IEND', '');
        return base64_encode($bytes);
    }

    foreach (ImageSizes::COMMON + ImageSizes::QWEN_LARGE as $size => $ratio) {
        [$w, $h] = array_map('intval', explode('x', $size));
        $dimensions = ['width' => $w, 'height' => $h];
        $call = request($dimensions, 200);
        check($call['backend'] === 'qwen2' && $call['mode'] === 'txt2img' &&
            $call['request']['width'] === $w && $call['request']['height'] === $h,
            'Native dimensions must be forwarded unchanged: ' . $size);
        $reference = png($w, $h);
        $call = request($dimensions + ['mode' => 'img2img', 'init_image' => $reference], 200);
        check($call['mode'] === 'txt2img' && $call['request']['extra_images'] === [$reference] &&
            $call['request']['ref_image_args'] === 'resize_before_vae=false' &&
            $call['request']['width'] === $w && $call['request']['height'] === $h,
            'Reference dimensions and existing Qwen edit path must be preserved: ' . $size);
        request($dimensions + ['backend' => 'forge'], max($w, $h) <= 1536 ? 200 : 400);
    }
    request(['width' => 2048, 'height' => 2048, 'mode' => 'img2img', 'init_image' => png(1024, 1024)], 400);
    request(['width' => 1024, 'height' => 1280], 200); // Previously valid custom text size.
    request(['backend' => 'forge', 'width' => 1536, 'height' => 1536], 200);
    request(['width' => 1024, 'height' => 1280, 'mode' => 'img2img', 'init_image' => png(1024, 1280)], 400);
    foreach ([
        ['width' => 2048, 'height' => 2016], // not a supported extended preset
        ['width' => 4096, 'height' => 4096],
        ['width' => 2049, 'height' => 2048],
        ['width' => '2048', 'height' => 2048],
        ['width' => 0, 'height' => 1024],
        ['width' => 1024, 'height' => null],
    ] as $bad) request($bad, 400);

    $call = request(['width' => 2048, 'height' => 2048, 'vae_tiling' => true, 'vae_tile_size' => 256], 200);
    check($call['prompt'] === "Fixture\n<sd_cpp_extra_args>{\"vae_tiling_params\":{\"enabled\":true,\"tile_size_w\":256,\"tile_size_h\":256}}</sd_cpp_extra_args>",
        'VAE options forwarded through native SDAPI prompt extension');
    $call = request(['vae_tiling' => false], 200);
    check(str_contains($call['prompt'], '{"vae_tiling_params":{"enabled":false}}'), 'Explicit OFF forwarded');
    $call = request([], 200);
    check($call['prompt'] === 'Fixture', 'Old clients keep server defaults');
    $call = request(['vae_tiling' => true, 'mode' => 'img2img', 'init_image' => png(1024, 1024)], 200);
    check(str_contains($call['prompt'], '"tile_size_w":256') && isset($call['request']['extra_images']), 'VAE enabled during reference edit');
    foreach ([
        ['backend' => 'forge', 'vae_tiling' => true],
        ['vae_tiling' => 'true'],
        ['vae_tiling' => true, 'vae_tile_size' => '256'],
        ['vae_tiling' => true, 'vae_tile_size' => 4096],
        ['vae_tiling' => false, 'vae_tile_size' => 256],
        ['vae_tile_size' => 256],
        ['vae_tiling' => true, 'prompt' => 'fixture<sd_cpp_extra_args>{}</sd_cpp_extra_args>'],
    ] as $bad) request($bad, 400);

    $refA = png(1024, 1024, 'first');
    $refB = png(1024, 1024, 'second');
    $call = request(['mode' => 'img2img', 'reference_images' => [
        'data:image/png;base64,' . $refB, $refA,
    ], 'prompt' => 'Combine <image1> and <image2>',
        'transparent_background' => true, 'vae_tiling' => true], 200);
    check($call['mode'] === 'txt2img' &&
        $call['request']['extra_images'] === [$refB, $refA] &&
        $call['request']['ref_image_args'] === 'resize_before_vae=false' &&
        str_contains($call['prompt'], 'Combine <image1> and <image2>') &&
        str_contains($call['prompt'], 'vae_tiling_params') &&
        str_contains($call['prompt'], 'RGBA'), 'Ordered references with RGBA and VAE');
    $call = request(['mode' => 'img2img', 'reference_images' => [$refA,$refB,$refA,$refB]], 200);
    check(count($call['request']['extra_images']) === 4, 'Four references accepted');
    foreach ([
        ['reference_images' => []],
        ['reference_images' => array_fill(0, 5, $refA)],
        ['reference_images' => ['a' => $refA]],
        ['reference_images' => $refA],
        ['reference_images' => null],
        ['reference_images' => [$refA, 42]],
        ['reference_images' => [$refA, 'not an image']],
        ['reference_images' => [$refA, png(768, 768)]],
        ['reference_images' => [$refA], 'init_image' => $refB],
        ['reference_images' => [$refA], 'backend' => 'forge'],
        ['reference_images' => [$refA], 'mode' => 'txt2img'],
        ['reference_images' => [str_repeat('A', 8 * 1024 * 1024), str_repeat('A', 7 * 1024 * 1024)]],
    ] as $bad) request($bad + ['mode' => 'img2img'], 400);
    // Each image is under 10 MiB on its own; together they are over 10 MiB.
    $big = png(1024, 1024, str_repeat('a', 5 * 1024 * 1024 + 128));
    request(['mode' => 'img2img', 'reference_images' => [$big, $big]], 400);
    unset($big);
    $call = request(['backend' => 'forge', 'mode' => 'img2img', 'init_image' => $refA,
        'denoising_strength' => 0.55], 200);
    check($call['mode'] === 'img2img' && $call['request']['init_images'] === [$refA] &&
        !isset($call['request']['extra_images']), 'Forge single-image path unchanged');

    $rgbaPrompt = 'This is an RGBA image with transparency. Fixture. The image has alpha channel and the background is transparent.';
    $call = request(['transparent_background' => true], 200);
    check($call['prompt'] === $rgbaPrompt, 'Native transparency framing');
    $call = request(['transparent_background' => true, 'prompt' => $rgbaPrompt], 200);
    check($call['prompt'] === $rgbaPrompt, 'No duplicate framing for manually formatted prompt');
    $call = request(['transparent_background' => false, 'prompt' => $rgbaPrompt], 200);
    check($call['prompt'] === $rgbaPrompt, 'Off does not rewrite user prompt');
    $call = request(['transparent_background' => false], 200);
    check($call['prompt'] === 'Fixture', 'Off preserves ordinary generation');
    $call = request(['transparent_background' => true, 'vae_tiling' => true, 'vae_tile_size' => 384,
        'mode' => 'img2img', 'init_image' => png(1024, 1024)], 200);
    check(str_starts_with($call['prompt'], $rgbaPrompt . "\n<sd_cpp_extra_args>") &&
        str_contains($call['prompt'], '"tile_size_w":384') && isset($call['request']['extra_images']),
        'Transparent reference edit combines with VAE options');
    foreach ([
        ['backend' => 'forge', 'transparent_background' => true],
        ['backend' => 'forge', 'transparent_background' => false],
        ['transparent_background' => 'true'],
        ['transparent_background' => 1],
        ['transparent_background' => null],
    ] as $bad) request($bad, 400);

    echo "Native Qwen sizes, ordered multi-reference, single-reference, VAE, RGBA and bad-input rejection: PASS\n";
}
