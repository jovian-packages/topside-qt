<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QCheckBox;
use Surface\Toolkits\UI\TKToggle;

class QtToggle extends TKToggle
{
    use DeletesItsWidget;

    protected QCheckBox $widget;

    public function native(): QCheckBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QCheckBox('');
        $this->widget->setChecked($this->on);
        \QObject::connect($this->widget, 'toggled(bool)', function (bool $checked): void { $this->toggled($checked); });
    }

    protected function applyOn(bool $on): void { $this->widget->setChecked($on); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
