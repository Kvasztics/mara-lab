<?php
declare(strict_types=1);

namespace mara\core\integration;

use mara\core\App;

final class ImageRuntimeSettings
{
    public const MIN_TIMEOUT = 120;
    public const MAX_TIMEOUT = 3600;
    public const TIMEOUT_STEP = 60;

    public static function defaultTimeout(string $backend): int
    {
        return match ($backend) {
            'qwen2' => 1800,
            'forge' => 600,
            default => throw new \InvalidArgumentException('Invalid image backend.'),
        };
    }

    public static function timeoutKey(string $backend): string
    {
        self::defaultTimeout($backend);
        return $backend . '_image_timeout';
    }

    public static function validateTimeout(mixed $value): int
    {
        if (!is_int($value) || $value < self::MIN_TIMEOUT ||
            $value > self::MAX_TIMEOUT || $value % self::TIMEOUT_STEP !== 0) {
            throw new \InvalidArgumentException('Invalid generation timeout.');
        }
        return $value;
    }

    public static function timeout(string $backend): int
    {
        $default = self::defaultTimeout($backend);
        $stored = App::get('system.' . self::timeoutKey($backend));
        // Database settings are strings; reject malformed values instead of coercing.
        if (is_string($stored) && preg_match('/^[0-9]{1,4}$/D', $stored)) {
            $stored = (int)$stored;
        }
        try {
            return self::validateTimeout($stored);
        } catch (\InvalidArgumentException) {
            return $default;
        }
    }
}
