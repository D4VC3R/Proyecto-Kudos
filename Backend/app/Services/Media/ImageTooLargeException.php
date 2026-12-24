<?php

namespace App\Services\Media;

/**
 * La imagen supera el tope de píxeles de `media.max_pixels`.
 */
final class ImageTooLargeException extends RemoteImageException
{
    public function __construct()
    {
        parent::__construct(ImagePixelLimit::message());
    }
}
