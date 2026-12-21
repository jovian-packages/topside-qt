<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QPushButton;
use Surface\Toolkits\UI\TKLink;

class QtLink extends TKLink
{
    use DeletesItsWidget;

    protected QPushButton $widget;

    public function native(): QPushButton { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPushButton($this->text);
        $this->widget->setFlat(true);
        $this->widget->setToolTip($this->url);
        \QObject::connect($this->widget, 'clicked(bool)', function (): void { $this->clicked(); });
    }

    protected function applyText(string $text): void { $this->widget->setText($text); }
    protected function applyUrl(string $url): void { $this->widget->setToolTip($url); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
