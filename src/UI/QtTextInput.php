<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QLineEdit;
use Surface\Toolkits\UI\TKTextInput;

class QtTextInput extends TKTextInput
{
    use DeletesItsWidget;

    protected QLineEdit $widget;

    public function native(): QLineEdit { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QLineEdit($this->value);
        if (!is_null($this->placeholder)) {
            $this->widget->setPlaceholderText($this->placeholder);
        }
        \QObject::connect($this->widget, 'textChanged(QString)', function (string $text): void { $this->changed($text); });
        \QObject::connect($this->widget, 'returnPressed()', function (): void { $this->submitted($this->widget->text()); });
    }

    protected function applyValue(string $value): void { $this->widget->setText($value); }
    protected function applyPlaceholder(?string $placeholder): void { $this->widget->setPlaceholderText($placeholder ?? ''); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
