<?php
declare(strict_types=1);

namespace mara\core\integration;

final class QwenLaunchSettings
{
    private const CONFIG = '/etc/mara-image/qwen-launch.json';
    private const DROP_IN = '/etc/systemd/system/qwen-image.service.d/90-mara-image.conf';
    public const CACHE_TYPES = ['auto', 'f32', 'f16', 'q8_0', 'q4_0'];
    public const RNG_TYPES = ['auto', 'cuda', 'cpu', 'std_default'];
    public const SWITCHES = ['cpu_offload', 'diffusion_fa', 'prefix_cache', 'verbose'];

    public static function validate(mixed $value): array
    {
        if (!is_array($value) || count($value) !== 7 ||
            !is_int($value['vram_half_gib'] ?? null) ||
            $value['vram_half_gib'] < 2 || $value['vram_half_gib'] > 128 ||
            !in_array($value['cache_type'] ?? null, self::CACHE_TYPES, true) ||
            !in_array($value['rng'] ?? null, self::RNG_TYPES, true)) {
            throw new \InvalidArgumentException('Invalid Qwen launch settings.');
        }
        foreach (self::SWITCHES as $key) {
            if (!is_bool($value[$key] ?? null)) {
                throw new \InvalidArgumentException('Invalid Qwen toggle.');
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
            // Do not expose the original command, model paths or other arguments.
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
        return [(string)$value['vram_half_gib'],
            $value['cpu_offload'] ? '1' : '0',
            $value['diffusion_fa'] ? '1' : '0',
            $value['prefix_cache'] ? '1' : '0',
            $value['cache_type'],
            $value['verbose'] ? '1' : '0',
            $value['rng']];
    }
}
