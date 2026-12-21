<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use Surface\Toolkits\UI\TKFixed;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;

class QtFixed extends TKFixed
{
    use DeletesItsWidget;

    protected QWidget $widget;

    public function native(): QWidget { return $this->widget; }

    protected function bootstrapNative(): void { $this->widget = new QWidget(); }

    protected function applyChildFrame(PrimitiveContract $child, int $x, int $y, ?int $width, ?int $height): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $native->move($x, $y);
            if (!is_null($width) && !is_null($height)) {
                $native->resize($width, $height);
            }
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $native->setParent($this->widget);
            $native->show();
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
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
