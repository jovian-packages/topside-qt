<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QProgressBar;
use Surface\Toolkits\UI\TKProgressBar;

class QtProgressBar extends TKProgressBar
{
    use DeletesItsWidget;

    protected QProgressBar $widget;

    public function native(): QProgressBar { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QProgressBar();
        $this->applyFraction($this->fraction);
    }

    protected function applyFraction(?float $fraction): void
    {
        if (is_null($fraction)) {
            $this->widget->setRange(0, 0);
        } else {
            $this->widget->setRange(0, 100);
            $this->widget->setValue((int) round($fraction * 100));
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
