<?php

namespace Jovian\UIToolkits\Qt\UI;

use QEvent;
use QWidget;
use QHBoxLayout;
use QVBoxLayout;
use QSizePolicy;
use QEventFilter;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Insets;

/**
 * What stands in a parent's layout for a child that Qt cannot place there by itself: one with a
 * margin, which no layout item has, one that spans its parent up to a most width, or a label that is cut
 * short when there is no room for all of it.
 *
 * Qt works out how tall a capped child is at its parent's whole width and then lays it out
 * narrower, which cuts wrapped text short. Inside the slot the child is laid out in a row, between
 * stretches on the sides its align leaves free, and is asked for its height at the width it gets.
 *
 * A label that is cut asks for the width of what it shows and not of all its text. Its slot asks for that, and
 * can still be made narrower.
 *
 * The slot is hidden while its child is, so a hidden child leaves no room and no spacing behind.
 */
final class QtSlot
{
    public readonly QWidget $holder;

    private QVBoxLayout $lines;

    private QHBoxLayout $line;

    private QEventFilter $seen;

    private ?QWidget $child = null;

    private string $fitted = '';

    public function __construct(bool $shown)
    {
        $this->holder = new QWidget();
        $this->lines = new QVBoxLayout($this->holder);
        $this->lines->setSpacing(0);
        $this->lines->setContentsMargins(0, 0, 0, 0);
        $this->lines->addStretch(0);
        $this->line = new QHBoxLayout();
        $this->line->setSpacing(0);
        $this->line->setContentsMargins(0, 0, 0, 0);
        $this->line->addStretch(0);
        $this->line->addStretch(0);
        $this->lines->addLayout($this->line, 1);
        $this->ask(0);
        // Only ever hidden here: a widget shown before it has a parent is a window, and the layout
        // that takes the slot shows it.
        if (!$shown) {
            $this->holder->setVisible(false);
        }

        $this->seen = new QEventFilter(function ($watched, QEvent $event): bool {
            $type = $event->type();
            if ($type === QEvent\Type::SHOW_TO_PARENT || $type === QEvent\Type::HIDE_TO_PARENT) {
                $this->holder->setVisible($type === QEvent\Type::SHOW_TO_PARENT);
            }

            return false;
        });
    }

    /** Takes a child that no other layout holds. */
    public function take(QWidget $child): void
    {
        $this->child = $child;
        $this->line->insertWidget(1, $child, 1);
        $child->installEventFilter($this->seen);
    }

    /**
     * Sets the room kept around the child, and the side a child narrower than the slot is held to.
     */
    public function fit(Insets $margin, Align $side): void
    {
        $fitted = "{$margin->left} {$margin->top} {$margin->right} {$margin->bottom} {$side->name}";
        if ($fitted === $this->fitted) {
            return;
        }
        $this->fitted = $fitted;

        $this->line->setContentsMargins($margin->left, $margin->top, $margin->right, $margin->bottom);

        // The child has the only stretch factor, so the free sides share only what is past its most width.
        $line = $this->line;
        foreach ([0 => $side === Align::START, 2 => $side === Align::END] as $index => $closed) {
            $line->itemAt($index)?->spacerItem()?->changeSize(
                0,
                0,
                $closed ? QSizePolicy\Policy::FIXED : QSizePolicy\Policy::EXPANDING,
                QSizePolicy\Policy::MINIMUM,
            );
        }
        $line->invalidate();
    }

    /** Asks for a width, 0 for the child's own. */
    public function ask(int $width): void
    {
        $this->lines->itemAt(0)?->spacerItem()?->changeSize($width, 0, QSizePolicy\Policy::PREFERRED, QSizePolicy\Policy::FIXED);
        $this->lines->invalidate();
    }

    /** Gives the child back, held by no layout. */
    public function release(): void
    {
        if (!is_null($this->child)) {
            $this->child->removeEventFilter($this->seen);
            $this->line->removeWidget($this->child);
            $this->child->setParent(null);
            $this->child = null;
        }
    }

    /** Lets the empty slot go, once nothing holds it. */
    public function discard(): void
    {
        $this->holder->setParent(null);
        $this->holder->deleteLater();
    }
}
