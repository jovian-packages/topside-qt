<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use QClipboard;
use QGuiApplication;
use Surface\Contracts\Toolkits\Clipboard;

/**
 * Text on the clipboard of the application's display.
 */
class QtClipboard implements Clipboard
{
    public function __construct(
        protected QClipboard $clipboard,
    ) {}

    public static function ofApplication(): ?static
    {
        $clipboard = QGuiApplication::clipboard();

        return is_null($clipboard) ? null : new static($clipboard);
    }

    public function writeText(string $text): bool
    {
        $this->clipboard->setText($text);

        return true;
    }

    public function readText(): ?string
    {
        return $this->clipboard->mimeData()?->hasText() ? $this->clipboard->text() : null;
    }
}
