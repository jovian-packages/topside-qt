<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QPushButton;
use Surface\Toolkits\UI\TKButton;

class QtButton extends TKButton
{
    use DeletesItsWidget;

    protected QPushButton $widget;

    public function native(): QPushButton
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPushButton($this->label);
        \QObject::connect($this->widget, 'clicked(bool)', function (): void {
            $this->clicked();
        });
    }

    protected function applyLabel(string $label): void
    {
        $this->widget->setText($label);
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
