<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QSizePolicy;
use QWidget;
use Surface\Toolkits\UI\TKSpacer;

class QtSpacer extends TKSpacer
{
    use DeletesItsWidget;

    protected QWidget $widget;

    public function native(): QWidget
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->widget->setSizePolicy(QSizePolicy\Policy::EXPANDING, QSizePolicy\Policy::EXPANDING);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled);
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
