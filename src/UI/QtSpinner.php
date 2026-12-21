<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QProgressBar;
use Surface\Toolkits\UI\TKSpinner;

class QtSpinner extends TKSpinner
{
    use DeletesItsWidget;

    protected QProgressBar $widget;

    public function native(): QProgressBar { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QProgressBar();
        $this->widget->setTextVisible(false);
        $this->applySpinning($this->spinning);
    }

    protected function applySpinning(bool $spinning): void
    {
        $spinning ? $this->widget->setRange(0, 0) : $this->widget->setRange(0, 1);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
