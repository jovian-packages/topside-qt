<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use QGridLayout;
use Surface\Toolkits\UI\TKGrid;
use Surface\Toolkits\UI\TKPrimitive;

class QtGrid extends TKGrid
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QGridLayout $layout;

    public function native(): QWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QGridLayout($this->widget);
        $this->applySpacing($this->spacing);
    }

    protected function applySpacing(int $spacing): void { $this->layout->setSpacing($spacing); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $index = count($this->children) - 1;
            $row = intdiv($index, $this->columns);
            $col = $index % $this->columns;
            $this->layout->addWidget($native, $row, $col);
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
        $this->detachChildNative($child);
        $this->attachChildNative($child);
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
