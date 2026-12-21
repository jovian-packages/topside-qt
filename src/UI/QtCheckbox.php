<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QCheckBox;
use Surface\Toolkits\UI\TKCheckbox;

class QtCheckbox extends TKCheckbox
{
    use DeletesItsWidget;

    protected QCheckBox $widget;

    public function native(): QCheckBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QCheckBox($this->label);
        $this->widget->setChecked($this->checked);
        \QObject::connect($this->widget, 'toggled(bool)', function (bool $checked): void { $this->toggled($checked); });
    }

    protected function applyLabel(string $label): void { $this->widget->setText($label); }
    protected function applyChecked(bool $checked): void { $this->widget->setChecked($checked); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
