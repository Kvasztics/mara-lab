<?php
declare(strict_types=1);

namespace mara\core\integration;

final class ImageSizes
{
    // One source of truth for the dropdown and Qwen reference-edit validation.
    public const COMMON = [
        '512x512' => '1:1',
        '768x768' => '1:1',
        '1024x1024' => '1:1',
        '992x992' => '1:1',
        '1152x864' => '4:3',
        '832x1216' => '13:19',
        '1216x832' => '19:13',
        '1024x576' => '16:9',
        '576x1024' => '9:16',
    ];

    public const QWEN_LARGE = [
        '1536x1536' => '1:1',
        '2048x2048' => '1:1',
        '2048x1536' => '4:3',
        '1536x2048' => '3:4',
        '2048x1152' => '16:9',
        '1152x2048' => '9:16',
    ];

    public static function valid(string $backend, mixed $width, mixed $height): bool
    {
        if (!in_array($backend, ['forge', 'qwen2'], true) ||
            !is_int($width) || !is_int($height) ||
            $width < 256 || $height < 256 ||
            $width % 32 || $height % 32) {
            return false;
        }

        // Preserve the existing custom-size API range for both backends.
        if ($width <= 1536 && $height <= 1536) {
            return true;
        }

        // Only the explicit, bounded native high-resolution presets extend it.
        return $backend === 'qwen2' && isset(self::QWEN_LARGE[$width . 'x' . $height]);
    }

    public static function validQwenReference(int $width, int $height): bool
    {
        return isset((self::COMMON + self::QWEN_LARGE)[$width . 'x' . $height]);
    }
}
