<?php
declare(strict_types=1);
namespace mara\core\integration;

/** Safe local messages only: never copy upstream request bodies or credentials. */
final class ExternalImageException extends \RuntimeException
{
    public function __construct(string $reason, int $status = 502)
    {
        parent::__construct(LANG['IMG_API_ERROR_'.$reason] ?? 'External image API error ('.$reason.').', $status);
    }
}
