<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QPlainTextEdit;
use Surface\Toolkits\UI\TKTextArea;

class QtTextArea extends TKTextArea
{
    use DeletesItsWidget;

    protected QPlainTextEdit $widget;

    public function native(): QPlainTextEdit { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPlainTextEdit();
        $this->widget->setPlainText($this->value);
        $this->widget->setReadOnly($this->readOnly);
        \QObject::connect($this->widget, 'textChanged()', function (): void { $this->changed($this->widget->toPlainText()); });
    }

    protected function applyValue(string $value): void { $this->widget->setPlainText($value); }
    protected function applyReadOnly(bool $readOnly): void { $this->widget->setReadOnly($readOnly); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
