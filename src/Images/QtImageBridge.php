<?php

namespace Jovian\UIToolkits\Qt\Images;

use Surface\Images\DecodedImage;
use Surface\Images\ImagesLibraryConnectionBridge;

class QtImageBridge extends ImagesLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var QtImagesAPI $api */
        $api = $this->api;
        $results = false;

        if (!$api->available()) {
            $this->logFailure('Qt image library is not available: ext-qt is not loaded.');
        } elseif (!$api->hasApplication()) {
            $this->logFailure('Qt image library is not available: there is no QCoreApplication to load its image plugins.');
        } else {
            $results = $this->occupy(true);
        }

        return $results;
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->imagesLoaded()) {
            $this->logFailure('Qt image library refused to go offline: an image still holds its pixels.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new QtImagesAPI();
    }

    protected function factoryImage(string $path): ?DecodedImage
    {
        return new QtDecodedImage($path, $this);
    }
}
