<?php
declare(strict_types=1);

// Test the real generator's persistence path without a running image server.
namespace mara\core {
    final class App {
        public static function get(string $key): string {
            return $key === 'system.qwen2_url' ? 'http://127.0.0.1:7866' : '';
        }
    }
}

namespace mara\core\integration {
    final class ImageJob {
        public function __construct(...$args) {}
        public function wasCancelled(): bool { return false; }
    }
    function curl_init(string $url): object { return (object)['url' => $url]; }
    function curl_setopt_array(object $handle, array $options): bool {
        $GLOBALS['rgbaRequest'] = json_decode($options[CURLOPT_POSTFIELDS], true, 512, JSON_THROW_ON_ERROR);
        return true;
    }
    function curl_exec(object $handle): string {
        if ($handle->url !== 'http://127.0.0.1:7866/sdapi/v1/txt2img') {
            throw new \RuntimeException('Unexpected fixture endpoint.');
        }
        return json_encode(['images' => [base64_encode($GLOBALS['rgbaPng'])]], JSON_THROW_ON_ERROR);
    }
    function curl_getinfo(object $handle, int $key): int { return 200; }
    function curl_close(object $handle): void {}
}

namespace {
    use mara\core\integration\ImageGenerator;
    use mara\core\integration\ImageInput;

    // Some lightweight PHP CLI runtimes lack curl; our namespaced mocks do not
    // use real sockets. Define fixture-only option IDs if the extension is absent.
    foreach (['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER','CURLOPT_CONNECTTIMEOUT',
        'CURLOPT_TIMEOUT','CURLOPT_HTTPHEADER','CURLINFO_HTTP_CODE'] as $i => $name) {
        if (!defined($name)) define($name, 1000 + $i);
    }
    define('DIR_HOST', 'http://mara.test');
    require dirname(__DIR__, 2) . '/core/integration/ImageGenerator.php';
    require dirname(__DIR__, 2) . '/core/integration/ImageInput.php';
    require dirname(__DIR__, 2) . '/core/integration/QwenGenerationSettings.php';

    function check(bool $ok, string $message): void {
        if (!$ok) throw new RuntimeException($message);
    }

    $chunk = static fn(string $type, string $data): string =>
        pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    // Two actual RGBA pixels: transparent red and opaque green (filter = 0).
    $scanline = "\x00\xff\x00\x00\x00\x00\xff\x00\xff";
    $rgbaPng = "\x89PNG\r\n\x1a\n" .
        $chunk('IHDR', pack('NNC5', 2, 1, 8, 6, 0, 0, 0)) .
        $chunk('IDAT', gzcompress($scanline)) . $chunk('IEND', '');
    check(ImageInput::normalize(base64_encode($rgbaPng)) === base64_encode($rgbaPng),
        'Reference input preserves RGBA PNG bytes');

    $dir = sys_get_temp_dir() . '/mara-rgba-test-' . bin2hex(random_bytes(6));
    $prompt = \mara\core\integration\QwenGenerationSettings::applyTransparentBackground(
        ['transparent_background' => true], 'qwen2', 'A red sticker'
    );
    try {
        $result = (new ImageGenerator())->generate('qwen2', $prompt, ['width' => 2, 'height' => 1],
            $dir, '/genimages/user_7', 30);
        check($GLOBALS['rgbaRequest']['prompt'] === $prompt, 'RGBA prompt reaches backend');
        check(str_ends_with($result['image'], '.png'), 'Native PNG file extension');
        $file = $dir . '/' . basename($result['image']);
        check(file_get_contents($file) === $rgbaPng, 'Generated RGBA PNG saved byte-for-byte');
        echo "Native RGBA input and generated PNG alpha preservation: PASS\n";
    } finally {
        foreach (glob($dir . '/*') ?: [] as $file) unlink($file);
        if (is_dir($dir)) rmdir($dir);
    }
}
