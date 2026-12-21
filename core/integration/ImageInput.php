<?php
declare(strict_types=1);

namespace mara\core\integration;

final class ImageInput
{
    public const MAX_REFERENCES = 4;
    public const MAX_REFERENCE_BYTES = 10 * 1024 * 1024;
    public const MAX_REFERENCE_ENCODED = 14 * 1024 * 1024;

    /** Ordered Qwen references, including the legacy single-image request. */
    public static function normalizeReferences(array $data, int $width, int $height): array
    {
        if (array_key_exists('reference_images', $data)) {
            if (array_key_exists('init_image', $data)) {
                throw new \InvalidArgumentException('Conflicting reference inputs.');
            }
            $inputs = $data['reference_images'];
        } else {
            $inputs = [$data['init_image'] ?? null];
        }
        if (!is_array($inputs) || !array_is_list($inputs) ||
            count($inputs) < 1 || count($inputs) > self::MAX_REFERENCES) {
            throw new \InvalidArgumentException('Invalid reference count.');
        }
        // Reject oversized lists before allocating any decoded image buffers.
        $encodedBytes = 0;
        foreach ($inputs as $input) {
            if (!is_string($input) || $input === '') {
                throw new \InvalidArgumentException('Invalid reference image.');
            }
            $encodedBytes += strlen($input);
            if ($encodedBytes > self::MAX_REFERENCE_ENCODED) {
                throw new \InvalidArgumentException('Reference images too large.', 461);
            }
        }

        $refs = [];
        $total = 0;
        foreach ($inputs as $input) {
            $normalized = self::normalize($input);
            $bytes = base64_decode($normalized, true);
            $total += strlen($bytes);
            if ($total > self::MAX_REFERENCE_BYTES) {
                throw new \InvalidArgumentException('Reference images too large.', 461);
            }
            $info = getimagesizefromstring($bytes);
            if ($info === false || $info[0] !== $width || $info[1] !== $height) {
                throw new \InvalidArgumentException('Reference dimensions differ from output.');
            }
            $refs[] = $normalized;
            unset($bytes);
        }
        return $refs;
    }

    public static function normalize(string $encoded): string
    {
        if (strlen($encoded) > 14 * 1024 * 1024) {
            throw new \InvalidArgumentException('Image input too large.', 413);
        }

        if (str_starts_with($encoded, 'data:')) {
            if (!preg_match(
                '~^data:image/(png|jpeg|webp);base64,(.*)$~sD',
                $encoded,
                $match
            )) {
                throw new \InvalidArgumentException('Invalid image data URI.', 422);
            }
            $encoded = $match[2];
        }

        $bytes = base64_decode($encoded, true);
        if ($bytes === false || $bytes === '') {
            throw new \InvalidArgumentException('Invalid image data.', 422);
        }
        if (strlen($bytes) > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException('Image input too large.', 413);
        }

        $info = @getimagesizefromstring($bytes);
        if (
            $info === false ||
            !in_array($info['mime'] ?? '', [
                'image/png', 'image/jpeg', 'image/webp',
            ], true) ||
            $info[0] <= 0 ||
            $info[1] <= 0
        ) {
            throw new \InvalidArgumentException('Unsupported image input.', 422);
        }

        if (
            $info[0] > 8192 ||
            $info[1] > 8192 ||
            $info[0] * $info[1] > 32000000
        ) {
            throw new \InvalidArgumentException('Image dimensions too large.', 413);
        }

        return base64_encode($bytes);
    }
}
