<?php

namespace Jovian\UIToolkits\Qt\UI;

use Surface\Toolkits\UI\TKAudio;
use Jovian\UIToolkits\Qt\UI\Concerns\PlaysWithQMediaPlayer;

/**
 * A recording: a row of controls. Without controls it is hidden, which takes it out of its row or
 * column, and still plays.
 */
class QtAudio extends TKAudio
{
    use PlaysWithQMediaPlayer {
        applyControls as private applyPlayerControls;
    }

    protected function bootstrapNative(): void
    {
        $this->makePlayer(320, 0);
        $this->widget->setVisible(false);
    }

    protected function applyControls(bool $controls): void
    {
        $this->applyPlayerControls($controls);
        $this->applyVisible($this->isVisible());
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible && $this->controls);
    }
}
