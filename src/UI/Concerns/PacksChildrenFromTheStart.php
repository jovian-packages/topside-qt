<?php

namespace Jovian\UIToolkits\Qt\UI\Concerns;

use QWidget;
use QSizePolicy;
use Surface\Contracts\Toolkits\UI\Justify;

/**
 * For a column, a row or a scroll view's content over a QBoxLayout: children sit together along
 * the axis at their own size, and the room left over goes to the children that fill along it.
 *
 * A QBoxLayout on its own shares spare room between every child, which spreads them out. A stretch
 * is kept before the first child and another after the last, and the spare room goes to them by
 * their factors: all of it after the children when they are held at the start, before them at the
 * end, half each side in the middle. A child that fills has a factor of its own and the two
 * stretches none, so it takes the room instead.
 */
trait PacksChildrenFromTheStart
{
    /** @var array<int, array{0: int, 1: int}> each child's stretch factor and alignment flags, by object id */
    protected array $placements = [];

    /** @var array<int, QWidget> what stands in the layout for each child that has a slot, by the child's object id */
    protected array $standing = [];

    /** Where the children are held along the axis when there is room to spare. */
    protected Justify $held = Justify::START;

    /** Whether every child is given the same length along the axis. */
    protected bool $evenly = false;

    protected function startPacking(): void
    {
        $this->layout->addStretch(0);
        $this->layout->addStretch(0);
        $this->shareSpareRoom();
    }

    /** What is in the layout for a child: its slot, or the child itself. */
    protected function standsFor(QWidget $native): QWidget
    {
        return $this->standing[spl_object_id($native)] ?? $native;
    }

    /**
     * Has a slot stand in the layout for a child, in the child's own place, or the child itself
     * again with null.
     */
    public function seat(QWidget $native, ?QWidget $slot): void
    {
        $id = spl_object_id($native);
        $index = $this->layout->indexOf($this->standsFor($native));
        if ($index >= 0) {
            $this->layout->removeWidget($this->standsFor($native));
        }

        if (is_null($slot)) {
            unset($this->standing[$id]);
        } else {
            $this->standing[$id] = $slot;
        }

        if ($index >= 0) {
            [$stretch, $alignment] = $this->placements[$id] ?? [$this->evenly ? 1 : 0, 0];
            $this->layout->insertWidget($index, $this->standsFor($native), $stretch, $alignment);
        }
    }

    /**
     * Puts a child in the layout: at $index among the children, or after the last of them.
     */
    protected function packChild(QWidget $native, ?int $index = null): void
    {
        [$stretch, $alignment] = $this->placements[spl_object_id($native)] ?? [$this->evenly ? 1 : 0, 0];

        $stands = $this->standsFor($native);
        if ($this->evenly) {
            $stands->setSizePolicy(QSizePolicy\Policy::IGNORED, QSizePolicy\Policy::PREFERRED);
        }

        $this->layout->insertWidget(is_null($index) ? max(1, $this->layout->count() - 1) : $index + 1, $stands, $stretch, $alignment);
        $this->shareSpareRoom();
    }

    protected function unpackChild(QWidget $native): void
    {
        $this->layout->removeWidget($this->standsFor($native));
        unset($this->placements[spl_object_id($native)], $this->standing[spl_object_id($native)]);
        $native->setParent(null);
        $this->shareSpareRoom();
    }

    protected function repackChild(QWidget $native, int $index): void
    {
        $this->layout->removeWidget($this->standsFor($native));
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
        $stretch = $fills || $this->evenly ? 1 : 0;
        $this->placements[spl_object_id($native)] = [$stretch, $alignment];

        $stands = $this->standsFor($native);
        $index = $this->layout->indexOf($stands);

        if ($index >= 0) {
            $this->layout->setStretch($index, $stretch);
            $this->layout->setAlignment($stands, $alignment);
        }
        if ($this->evenly) {
            $stands->setSizePolicy(QSizePolicy\Policy::IGNORED, QSizePolicy\Policy::PREFERRED);
        }
        $this->shareSpareRoom();
    }

    /** Holds the children at the start, the middle or the end of the axis. */
    protected function holdChildren(Justify $justify): void
    {
        $this->held = $justify;
        $this->shareSpareRoom();
    }

    /**
     * Gives every child of a row the same width, or lets each keep its own. A child's own
     * wish for a length is ignored while they share, so equal factors make equal lengths.
     *
     * @param list<QWidget> $children
     */
    protected function shareEvenly(bool $evenly, array $children): void
    {
        $this->evenly = $evenly;
        foreach ($children as $native) {
            $stands = $this->standsFor($native);
            $stands->setSizePolicy($evenly ? QSizePolicy\Policy::IGNORED : QSizePolicy\Policy::PREFERRED, QSizePolicy\Policy::PREFERRED);
            $index = $this->layout->indexOf($stands);
            [$stretch] = $this->placements[spl_object_id($native)] ?? [0];
            if ($index >= 0) {
                $this->layout->setStretch($index, $evenly ? 1 : $stretch);
            }
        }
        $this->shareSpareRoom();
    }

    /** Gives the stretch before the children and the one after them their share of the spare room. */
    private function shareSpareRoom(): void
    {
        $last = $this->layout->count() - 1;
        if ($last < 1) {
            return;
        }

        $taken = $this->evenly;
        foreach ($this->placements as [$stretch]) {
            $taken = $taken || $stretch > 0;
        }

        $this->layout->setStretch(0, !$taken && $this->held !== Justify::START ? 1 : 0);
        $this->layout->setStretch($last, !$taken && $this->held !== Justify::END ? 1 : 0);
    }
}
