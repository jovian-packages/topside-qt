<?php

namespace Jovian\UIToolkits\Qt\UI;

use Surface\Toolkits\UI\TKVideo;
use Jovian\UIToolkits\Qt\UI\Concerns\PlaysWithQMediaPlayer;

/**
 * A video. Its picture is 320 by 180 until its style or its container gives it a size.
 */
class QtVideo extends TKVideo
{
    use PlaysWithQMediaPlayer;

    protected function bootstrapNative(): void
    {
        $this->makePlayer(320, 180);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }
}
