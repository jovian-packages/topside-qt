<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QGridLayout;
use QWidget;
use Surface\Toolkits\UI\TKOverlay;
use Surface\Toolkits\UI\TKPrimitive;

class QtOverlay extends TKOverlay
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QGridLayout $layout;

    public function native(): QWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QGridLayout($this->widget);
        $this->layout->setContentsMargins(0, 0, 0, 0);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->layout->addWidget($native, 0, 0);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->layout->removeWidget($native);
            $native->setParent(null);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $native->raise();
        }
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
