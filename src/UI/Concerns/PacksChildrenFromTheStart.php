<?php

namespace Jovian\UIToolkits\Qt\UI\Concerns;

use QWidget;

/**
 * For a column or a row over a QBoxLayout: children sit at the start of the axis at their own
 * size, and the room left over goes to the children that fill along it.
 *
 * A QBoxLayout on its own shares spare room between every child, which spreads them out. A stretch
 * kept after the last child takes that room instead, and gives it up to a child that fills: a
 * child with a stretch factor gets the spare room before an item with none.
 */
trait PacksChildrenFromTheStart
{
    /** @var array<int, array{0: int, 1: int}> each child's stretch factor and alignment flags, by object id */
    protected array $placements = [];

    protected function startPacking(): void
    {
        $this->layout->addStretch(0);
    }

    /**
     * Puts a child in the layout, before the stretch that follows the last child.
     */
    protected function packChild(QWidget $native, ?int $index = null): void
    {
        [$stretch, $alignment] = $this->placements[spl_object_id($native)] ?? [0, 0];

        $this->layout->insertWidget($index ?? max(0, $this->layout->count() - 1), $native, $stretch, $alignment);
    }

    protected function unpackChild(QWidget $native): void
    {
        unset($this->placements[spl_object_id($native)]);

        $this->layout->removeWidget($native);
        $native->setParent(null);
    }

    protected function repackChild(QWidget $native, int $index): void
    {
        $this->layout->removeWidget($native);
        $this->packChild($native, $index);
    }

    /**
     * Sets how a child takes its place: whether it takes the spare room along the axis, and where
     * it sits across it. Kept, so a child that is moved keeps its place.
     *
     * @param bool $fills whether the child takes the spare room along the layout's axis
     * @param int $alignment Qt alignment flags across the axis; 0 has the child span it
     */
    public function placeChild(QWidget $native, bool $fills, int $alignment): void
    {
        $stretch = $fills ? 1 : 0;
        $this->placements[spl_object_id($native)] = [$stretch, $alignment];

        $index = $this->layout->indexOf($native);

        if ($index >= 0) {
            $this->layout->setStretch($index, $stretch);
            $this->layout->setAlignment($native, $alignment);
        }
    }
}
