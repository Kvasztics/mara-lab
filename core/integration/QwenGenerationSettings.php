<?php
declare(strict_types=1);

namespace mara\core\integration;

final class QwenGenerationSettings
{
    public const TILE_SIZES = [128, 256, 384, 512];
    public const DEFAULT_TILE_SIZE = 256;

    // The local sd-server chooses alpha from the model prompt, not a color_format flag.
    private const RGBA_PREFIX = 'This is an RGBA image with transparency.';
    private const RGBA_SUFFIX = 'The image has alpha channel and the background is transparent.';

    public static function applyTransparentBackground(array $data, string $backend, string $prompt): string
    {
        if (!array_key_exists('transparent_background', $data)) {
            return $prompt;
        }
        if ($backend !== 'qwen2' || !is_bool($data['transparent_background'])) {
            throw new \InvalidArgumentException('Invalid transparent background option.');
        }
        if (!$data['transparent_background']) {
            return $prompt;
        }

        // Preserve the description verbatim, and avoid duplicating the recommended
        // framing if the user has already entered it manually.
        $prompt = trim($prompt);
        if (!str_starts_with($prompt, self::RGBA_PREFIX)) {
            $prompt = self::RGBA_PREFIX . ' ' . $prompt;
        }
        if (!str_ends_with($prompt, self::RGBA_SUFFIX)) {
            $separator = preg_match('/[.!?]$/D', $prompt) ? ' ' : '. ';
            $prompt .= $separator . self::RGBA_SUFFIX;
        }
        return $prompt;
    }


    /**
     * The SDAPI compatibility route extracts native JSON from a prompt tag.
     * Only our validated VAE fields are encoded; arbitrary native JSON is not accepted
     * through these controls. Omitted fields preserve the server's original defaults.
     */
    public static function applyVaeTiling(array $data, string $backend, string $prompt): string
    {
        if (!array_key_exists('vae_tiling', $data) && !array_key_exists('vae_tile_size', $data)) {
            return $prompt;
        }
        if ($backend !== 'qwen2' || !is_bool($data['vae_tiling'] ?? null)) {
            throw new \InvalidArgumentException('Invalid VAE tiling option.');
        }

        $enabled = $data['vae_tiling'];
        $params = ['enabled' => $enabled];
        if ($enabled) {
            $size = $data['vae_tile_size'] ?? self::DEFAULT_TILE_SIZE;
            if (!in_array($size, self::TILE_SIZES, true)) {
                throw new \InvalidArgumentException('Invalid VAE tile size.');
            }
            $params['tile_size_w'] = $size;
            $params['tile_size_h'] = $size;
        } elseif (array_key_exists('vae_tile_size', $data)) {
            throw new \InvalidArgumentException('VAE tile size requires tiling.');
        }

        // Do not silently override or combine conflicting native parameter blocks.
        if (str_contains($prompt, '<sd_cpp_extra_args>') ||
            str_contains($prompt, '</sd_cpp_extra_args>')) {
            throw new \InvalidArgumentException('Conflicting native parameter block.', 460);
        }

        return $prompt . "\n<sd_cpp_extra_args>" .
            json_encode(['vae_tiling_params' => $params], JSON_THROW_ON_ERROR) .
            '</sd_cpp_extra_args>';
    }
}
