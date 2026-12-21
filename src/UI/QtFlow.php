<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use QHBoxLayout;
use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKPrimitive;

class QtFlow extends TKFlow
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QHBoxLayout $layout;

    public function native(): QWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QHBoxLayout($this->widget);
        $this->applySpacing($this->spacing);
    }

    protected function applySpacing(int $spacing): void { $this->layout->setSpacing($spacing); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->layout->addWidget($native);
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
            $this->layout->removeWidget($native);
            $this->layout->insertWidget($index, $native);
        }
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
