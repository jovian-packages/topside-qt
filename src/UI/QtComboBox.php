<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QComboBox;
use Surface\Toolkits\UI\TKComboBox;

class QtComboBox extends TKComboBox
{
    use DeletesItsWidget;

    protected QComboBox $widget;

    public function native(): QComboBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QComboBox();
        $this->widget->setEditable(true);
        $this->applyOptions($this->options);
        $this->applyValue($this->value);
        \QObject::connect($this->widget, 'currentTextChanged(QString)', function (string $text): void { $this->changed($text); });
    }

    protected function applyValue(string $value): void { $this->widget->setEditText($value); }

    protected function applyOptions(array $options): void
    {
        $this->widget->clear();
        foreach ($options as $option) {
            $this->widget->addItem($option);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
