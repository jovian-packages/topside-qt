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
            $api = $this->kit->api();
            if ($api instanceof \Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI) {
                $api->place($child);
            }
        }
    }

    /** @var array<int, QWidget> what lies in the cell for each child that has a slot, by the child's object id */
    protected array $standing = [];

    private function standsFor(QWidget $native): QWidget
    {
        return $this->standing[spl_object_id($native)] ?? $native;
    }

    /**
     * Has a slot lie in the cell for a child, at the child's own height in the stack, or the child
     * itself again with null.
     */
    public function seat(QWidget $native, ?QWidget $slot): void
    {
        $this->layout->removeWidget($this->standsFor($native));
        if (is_null($slot)) {
            unset($this->standing[spl_object_id($native)]);
        } else {
            $this->standing[spl_object_id($native)] = $slot;
        }
        $this->layout->addWidget($this->standsFor($native), 0, 0);
        $this->stack();
    }

    /** Puts the children back in their order, the first lowest. */
    private function stack(): void
    {
        foreach ($this->children as $child) {
            $native = $child->native();
            if ($native instanceof QWidget) {
                $this->standsFor($native)->raise();
            }
        }
    }

    /**
     * Sets where a child lies in the overlay: Qt alignment flags, where none on an axis has the
     * child span it.
     */
    public function placeChild(QWidget $native, int $alignment): void
    {
        // A grid cell's alignment is given as the widget is added, so the child is added again with it.
        $stands = $this->standsFor($native);
        $this->layout->removeWidget($stands);
        $this->layout->addWidget($stands, 0, 0, 1, 1, $alignment);
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->layout->removeWidget($this->standsFor($native));
            unset($this->standing[spl_object_id($native)]);
            $native->setParent(null);
            $api = $this->kit->api();
            if ($api instanceof \Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI) {
                $api->letSlotGo($child);
            }
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->stack();
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
