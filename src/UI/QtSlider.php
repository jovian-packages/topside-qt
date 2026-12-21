<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QSlider;
use Qt\Orientation;
use Surface\Toolkits\UI\TKSlider;

class QtSlider extends TKSlider
{
    use DeletesItsWidget;

    protected QSlider $widget;

    public function native(): QSlider { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QSlider(Orientation::HORIZONTAL);
        $this->widget->setRange((int) round($this->min), (int) round($this->max));
        $this->widget->setValue((int) round($this->value));
        \QObject::connect($this->widget, 'valueChanged(int)', function (int $value): void { $this->changed((float) $value); });
    }

    protected function applyValue(float $value): void { $this->widget->setValue((int) round($value)); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
