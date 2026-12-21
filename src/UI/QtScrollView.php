<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use QScrollArea;
use Surface\Toolkits\UI\TKScrollView;
use Surface\Toolkits\UI\TKPrimitive;

class QtScrollView extends TKScrollView
{
    use DeletesItsWidget;

    protected QScrollArea $widget;

    public function native(): QScrollArea { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QScrollArea();
        $this->widget->setWidgetResizable(true);
        $vbar = $this->widget->verticalScrollBar();
        if (!is_null($vbar)) {
            \QObject::connect($vbar, 'valueChanged(int)', function (int $value): void {
                $vp = $this->widget->viewport();
                $this->scrolled(0, $value, $vp?->width() ?? 0, $vp?->height() ?? 0);
            });
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->widget->setWidget($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        if ($this->widget->widget() === $child->native()) {
            $this->widget->takeWidget();
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void { $this->attachChildNative($child); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
