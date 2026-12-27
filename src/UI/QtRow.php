<?php

namespace Jovian\UIToolkits\Qt\UI;

use Surface\Toolkits\UI\TKSpacer;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use Jovian\UIToolkits\Qt\UI\Concerns\PacksChildrenFromTheStart;
use QWidget;
use QHBoxLayout;
use Surface\Toolkits\UI\TKRow;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;

class QtRow extends TKRow
{
    use DeletesItsWidget;
    use PacksChildrenFromTheStart;

    protected QWidget $widget;

    protected QHBoxLayout $layout;

    public function native(): QWidget
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QHBoxLayout($this->widget);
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

    protected function applyJustify(\Surface\Contracts\Toolkits\UI\Justify $justify): void
    {
        $this->holdChildren($justify);
    }

    protected function applyHomogeneous(bool $homogeneous): void
    {
        $natives = [];
        foreach ($this->children as $child) {
            $native = $child->native();
            if ($native instanceof QWidget) {
                $natives[] = $native;
            }
        }
        $this->shareEvenly($homogeneous, $natives);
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

            // Each child is placed by its own style and by what holds it; a box that gains a spacer takes the room along its axis.
            $api = $this->kit->api();
            if ($api instanceof QtToolkitAPI) {
                $api->place($child);
                if ($child instanceof TKSpacer && !$this instanceof QtScrollView) {
                    $api->place($this);
                }
            }
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->unpackChild($native);
            $api = $this->kit->api();
            if ($api instanceof QtToolkitAPI) {
                $api->letSlotGo($child);
            }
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
