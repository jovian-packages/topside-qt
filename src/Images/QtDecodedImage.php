<?php

namespace Jovian\UIToolkits\Qt\Images;

use QImage;
use Surface\Images\DecodedImage;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\StateMachines\ImageLoaded;

/**
 * An image file read by Qt. The converted QImage owns the pixels, and Qt frees them when the last
 * reference to it goes.
 */
class QtDecodedImage extends DecodedImage
{
    protected ?QImage $native = null;

    protected function decode(): ?ImageLoaded
    {
        $results = null;
        /** @var QtImagesAPI $api */
        $api = $this->bridge->api();
        $image = $api->read($this->path);

        if (!is_null($image)) {
            $this->native = $image;
            $results = new ImageLoaded(
                $image->width(),
                $image->height(),
                new PixelMemory($image->constBits(), $image->bytesPerLine()),
            );
        }

        return $results;
    }

    protected function free(): void
    {
        $this->native = null;
    }
}
