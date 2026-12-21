<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QComboBox;
use Surface\Toolkits\UI\TKDropdown;

class QtDropdown extends TKDropdown
{
    use DeletesItsWidget;

    protected QComboBox $widget;

    public function native(): QComboBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QComboBox();
        $this->applyOptions($this->options);
        $this->applySelected($this->selected);
        \QObject::connect($this->widget, 'currentIndexChanged(int)', function (int $index): void { $this->changed($index); });
    }

    protected function applyOptions(array $options): void
    {
        $this->widget->clear();
        foreach ($options as $option) {
            $this->widget->addItem($option);
        }
    }

    protected function applySelected(int $index): void
    {
        if ($index >= 0) {
            $this->widget->setCurrentIndex($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
