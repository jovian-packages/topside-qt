<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QPushButton;
use Surface\Toolkits\UI\TKToggleButton;

class QtToggleButton extends TKToggleButton
{
    use DeletesItsWidget;

    protected QPushButton $widget;

    public function native(): QPushButton { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPushButton($this->label);
        $this->widget->setCheckable(true);
        $this->widget->setChecked($this->pressed);
        \QObject::connect($this->widget, 'toggled(bool)', function (bool $checked): void { $this->toggled($checked); });
    }

    protected function applyLabel(string $label): void { $this->widget->setText($label); }
    protected function applyPressed(bool $pressed): void { $this->widget->setChecked($pressed); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
