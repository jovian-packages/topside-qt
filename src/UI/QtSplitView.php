<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use QSplitter;
use Qt\Orientation;
use Surface\Toolkits\UI\TKSplitView;
use Surface\Toolkits\UI\TKPrimitive;

class QtSplitView extends TKSplitView
{
    use DeletesItsWidget;

    protected QSplitter $widget;

    public function native(): QSplitter { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QSplitter($this->horizontal ? Orientation::HORIZONTAL : Orientation::VERTICAL);
        \QObject::connect($this->widget, 'splitterMoved(int,int)', function (int $pos, int $index): void {
            $total = $this->horizontal ? $this->widget->width() : $this->widget->height();
            if ($total > 0) {
                $this->moved(max(0.0, min(1.0, $pos / $total)));
            }
        });
    }

    protected function applyPosition(float $fraction): void
    {
        $first = (int) round($fraction * 1000);
        $this->widget->setSizes([$first, max(0, 1000 - $first)]);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->widget->addWidget($native);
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
            $this->widget->insertWidget($index, $native);
        }
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
