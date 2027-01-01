<?php

namespace App\Util\Media;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class ImageDriverUnavailableException extends RuntimeException
{
    public const MESSAGE = 'Image processing is unavailable on this server. Please try again later or contact the administrator.';

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(self::MESSAGE, 0, $previous);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => self::MESSAGE], 503);
    }
}
