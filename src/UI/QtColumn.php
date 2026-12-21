<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use Jovian\UIToolkits\Qt\UI\Concerns\PacksChildrenFromTheStart;
use QWidget;
use QVBoxLayout;
use Surface\Toolkits\UI\TKColumn;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;

class QtColumn extends TKColumn
{
    use DeletesItsWidget;
    use PacksChildrenFromTheStart;

    protected QWidget $widget;

    protected QVBoxLayout $layout;

    public function native(): QWidget
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QVBoxLayout($this->widget);
        $this->startPacking();
        $this->applySpacing($this->spacing);
        $this->applyPadding($this->padding);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->layout->setSpacing($spacing);
    }

    protected function applyPadding(Insets $padding): void
    {
        $this->layout->setContentsMargins($padding->left, $padding->top, $padding->right, $padding->bottom);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled);
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->packChild($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->unpackChild($native);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->repackChild($native, $index);
        }
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
