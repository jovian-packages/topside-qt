<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QFrame;
use QFrame\Shape;
use Surface\Toolkits\UI\TKSeparator;

class QtSeparator extends TKSeparator
{
    use DeletesItsWidget;

    protected QFrame $widget;

    public function native(): QFrame { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QFrame();
        $this->widget->setFrameShape($this->horizontal ? Shape::H_LINE : Shape::V_LINE);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
