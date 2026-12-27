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
        // Placed as it is attached: along a row it takes spare width, down a column spare height.
        $this->widget->setSizePolicy(QSizePolicy\Policy::PREFERRED, QSizePolicy\Policy::PREFERRED);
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
