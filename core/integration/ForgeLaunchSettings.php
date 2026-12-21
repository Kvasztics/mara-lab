<?php
declare(strict_types=1);

namespace mara\core\integration;

final class ForgeLaunchSettings
{
    private const CONFIG = '/etc/mara-image/forge-launch.json';
    private const DROP_IN = '/etc/systemd/system/sd-forge.service.d/90-mara-image.conf';
    public const MODES = [
        'vram_mode' => ['auto', 'high', 'normal', 'low', 'none'],
        'attention' => ['auto', 'split', 'quad', 'pytorch'],
        'upcast' => ['auto', 'force', 'disable'],
    ];
    public const SWITCHES = ['offload', 'cuda_malloc', 'cuda_stream', 'pin_shared_memory', 'disable_xformers'];

    public static function validate(mixed $value): array
    {
        if (!is_array($value) || count($value) !== 8) {
            throw new \InvalidArgumentException('Invalid Forge launch settings.');
        }
        foreach (self::MODES as $key => $modes) {
            if (!in_array($value[$key] ?? null, $modes, true)) {
                throw new \InvalidArgumentException('Invalid Forge mode.');
            }
        }
        foreach (self::SWITCHES as $key) {
            if (!is_bool($value[$key] ?? null)) {
                throw new \InvalidArgumentException('Invalid Forge toggle.');
            }
        }
        return $value;
    }

    public static function read(): ?array
    {
        if (!is_readable(self::CONFIG) || !is_readable(self::DROP_IN)) {
            return null;
        }
        try {
            $raw = @file_get_contents(self::CONFIG, false, null, 0, 65537);
            if ($raw === false || strlen($raw) > 65536) {
                return null;
            }
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            return [
                'defaults' => self::validate($data['defaults'] ?? null),
                'settings' => self::validate($data['settings'] ?? null),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    public static function helperArguments(array $value): array
    {
        $value = self::validate($value);
        $arguments = [];
        foreach (self::MODES as $key => $modes) {
            $arguments[] = $value[$key];
        }
        foreach (self::SWITCHES as $key) {
            $arguments[] = $value[$key] ? '1' : '0';
        }
        return $arguments;
    }
}
