<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use QDropEvent;
use QEvent;
use QEventFilter;
use QObject;
use QPlainTextEdit;
use QUrl;
use QWidget;
use Qt\DropAction;
use Qt\WidgetAttribute;
use Surface\Toolkits\UI\TKPrimitive;
use WeakMap;

/**
 * Files dragged over primitives and dropped on them, each through an event filter on its own widget. Qt finds
 * the innermost widget under the pointer that takes the drag, passing over one that is disabled or hidden.
 */
class QtFileDrops
{
    /** @var WeakMap<TKPrimitive, array{QWidget, QEventFilter}> */
    private WeakMap $targets;

    public function __construct()
    {
        $this->targets = new WeakMap();
    }

    public function accept(TKPrimitive $primitive, QWidget $widget): void
    {
        if (isset($this->targets[$primitive])) {
            return;
        }

        // A text area's text is in a widget of its own inside it, which is what is under the pointer.
        $on = $widget instanceof QPlainTextEdit ? $widget->viewport() : $widget;
        $filter = new QEventFilter(static fn (QObject $watched, QEvent $event): bool => match ($event->type()) {
            QEvent\Type::DRAG_ENTER => $event instanceof QDropEvent && self::enter($primitive, $event),
            QEvent\Type::DRAG_MOVE => $event instanceof QDropEvent && self::answer($event, $primitive->filesMoved(...self::at($event))),
            QEvent\Type::DRAG_LEAVE => self::leave($primitive),
            QEvent\Type::DROP => $event instanceof QDropEvent && self::answer($event, $primitive->filesDropped(self::paths($event), ...self::at($event))),
            default => false,
        });
        $on->setAttribute(WidgetAttribute::ACCEPT_DROPS);
        $on->installEventFilter($filter);
        $this->targets[$primitive] = [$on, $filter];
    }

    public function forget(TKPrimitive $primitive, QWidget $widget): void
    {
        if (isset($this->targets[$primitive])) {
            [$on, $filter] = $this->targets[$primitive];
            $on->removeEventFilter($filter);
            // Text takes drops of its own accord, and does so again.
            $on->setAttribute(WidgetAttribute::ACCEPT_DROPS, $on !== $widget || $widget instanceof \QLineEdit);
            unset($this->targets[$primitive]);
        }
    }

    /** What is dragged is no file of a disk: it is left to whatever else would take it. */
    private static function enter(TKPrimitive $primitive, QDropEvent $event): bool
    {
        $paths = self::paths($event);

        return $paths !== [] && self::answer($event, $primitive->filesEntered(...[...self::at($event), count($paths)]));
    }

    private static function leave(TKPrimitive $primitive): bool
    {
        $primitive->filesLeft();

        return true;
    }

    /**
     * Copying only: the files stay where they are and their paths are read. A drag that is moved, as Qt would
     * have it from the same disk, may have its files deleted by where it came from.
     */
    private static function answer(QDropEvent $event, bool $isTaken): bool
    {
        if ($isTaken) {
            $event->setDropAction(DropAction::COPY_ACTION);
            $event->accept();
        } else {
            $event->ignore();
        }

        return true;
    }

    /**
     * @return array{float, float}
     */
    private static function at(QDropEvent $event): array
    {
        $at = $event->position();

        return [$at->x(), $at->y()];
    }

    /**
     * The path of each file and folder, in the order they were dropped. One that is not on a disk has none.
     *
     * @return list<string>
     */
    private static function paths(QDropEvent $event): array
    {
        return array_values(array_map(static fn (QUrl $url): string => $url->toLocalFile(), array_filter($event->mimeData()->urls(), static fn (QUrl $url): bool => $url->isLocalFile())));
    }
}
