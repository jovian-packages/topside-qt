<?php

namespace Jovian\UIToolkits\Qt\Images;

use QImage;
use QImageReader;
use QCoreApplication;
use Surface\Images\ImagesAPI;

/**
 * Holds every ext-qt call the image decoder makes.
 */
class QtImagesAPI extends ImagesAPI
{
    public function available(): bool
    {
        return extension_loaded('qt');
    }

    /**
     * Qt loads its image plugins from the application's library paths, so a reader needs one.
     */
    public function hasApplication(): bool
    {
        return !is_null(QCoreApplication::instance());
    }

    /**
     * The file read, turned by its EXIF tag, and converted to premultiplied ARGB32, an image of its
     * own; null when Qt cannot read it.
     */
    public function read(string $path): ?QImage
    {
        $results = null;
        $reader = new QImageReader($path);
        $reader->setAutoTransform(true);
        $image = $reader->read();

        if (!$image->isNull()) {
            $converted = $image->convertToFormat(QImage\Format::ARGB32_PREMULTIPLIED);
            $results = $converted->isNull() ? null : $converted;
        }

        return $results;
    }
}
