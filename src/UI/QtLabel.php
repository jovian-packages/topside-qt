<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QLabel;
use Surface\Toolkits\UI\TKLabel;

class QtLabel extends TKLabel
{
    use DeletesItsWidget;

    protected QLabel $widget;

    public function native(): QLabel
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QLabel($this->text);
    }

    protected function applyText(string $text): void
    {
        $this->widget->setText($text);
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
