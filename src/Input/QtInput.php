<?php

namespace Jovian\UIToolkits\Qt\Input;

use QEvent;
use QKeyEvent;
use QMouseEvent;
use QWheelEvent;
use QEventFilter;
use Surface\Contracts\Input\PointerSink;
use Surface\Contracts\Input\KeyboardSink;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Windowing\NativeWindow;
use Jovian\UIToolkits\Qt\Windowing\QtWindow;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/**
 * Qt's input driver. An event filter on each QWindow a watched window's keys and mouse reach sees
 * every key, mouse and wheel event before Qt delivers it, and lets each go on. Qt reads no game
 * controllers, so the driver reads none.
 */
class QtInput implements WatchesKeyboards, WatchesPointers
{
    /** @var array<int, array{window: QtWindow, keyboard: ?KeyboardSink, pointer: ?PointerSink, text: bool, filter: QEventFilter}> by window object id */
    protected array $watched = [];

    public function __construct(
        protected QtWindowBridge $bridge,
    ) {}

    public function watchKeyboard(?NativeWindow $window, KeyboardSink $sink): bool
    {
        return $this->watch($window, 'keys', 'keyboard', $sink);
    }

    public function unwatchKeyboard(?NativeWindow $window): void
    {
        $this->unwatch($window, 'keyboard');
    }

    /**
     * Qt gives each key press its text, so text entry is this driver's own: a press's text reaches the
     * sink only while it is on.
     */
    public function textEntry(?NativeWindow $window, bool $on): bool
    {
        $id = is_null($window) ? 0 : spl_object_id($window);
        $watched = isset($this->watched[$id]['keyboard']);

        if($watched)
        {
            $this->watched[$id]['text'] = $on;
        }

        return $watched;
    }

    public function watchPointer(?NativeWindow $window, PointerSink $sink): bool
    {
        return $this->watch($window, 'mouse', 'pointer', $sink);
    }

    public function unwatchPointer(?NativeWindow $window): void
    {
        $this->unwatch($window, 'pointer');
    }

    protected function watch(?NativeWindow $window, string $device, string $kind, object $sink): bool
    {
        $results = ($window instanceof QtWindow) && ($window->bridge() === $this->bridge);
        $id = $results ? spl_object_id($window) : 0;

        if($results && !isset($this->watched[$id]))
        {
            $filter = new QEventFilter(fn($watched, QEvent $event): bool => $this->take($id, $event));
            $results = $window->filterInput($filter);

            if($results)
            {
                $this->watched[$id] = ['window' => $window, 'keyboard' => null, 'pointer' => null, 'text' => false, 'filter' => $filter];
            }
        }

        if($results)
        {
            $this->watched[$id][$kind] = $sink;
        }
        else
        {
            $this->bridge->logFailure(is_null($window)
                ? "Qt did not watch the machine's {$device}: Qt reports them only for its own windows."
                : "Qt did not watch the {$device} of window [{$window->name()}]: it is not an open or staged Qt window.");
        }

        return $results;
    }

    protected function unwatch(?NativeWindow $window, string $kind): void
    {
        $id = is_null($window) ? 0 : spl_object_id($window);

        if(isset($this->watched[$id]))
        {
            $this->watched[$id][$kind] = null;

            if($kind == 'keyboard')
            {
                $this->watched[$id]['text'] = false;
            }

            if(is_null($this->watched[$id]['keyboard']) && is_null($this->watched[$id]['pointer']))
            {
                $this->watched[$id]['window']->filterInput(null, $this->watched[$id]['filter']);
                unset($this->watched[$id]);
            }
        }
    }

    /**
     * Hands a key, mouse or wheel event to the window's sinks, and always lets Qt deliver it.
     */
    protected function take(int $id, QEvent $event): bool
    {
        $keyboard = $this->watched[$id]['keyboard'] ?? null;
        $pointer = $this->watched[$id]['pointer'] ?? null;

        // A shortcut override is a QKeyEvent too; only a press and a release are keys.
        $type = $event->type();
        $keyed = in_array($type, [QEvent\Type::KEY_PRESS, QEvent\Type::KEY_RELEASE], true);

        match(true) {
            ($event instanceof QKeyEvent) && $keyed && $keyboard => $this->key($id, $event, $keyboard),
            ($event instanceof QWheelEvent) && $pointer => $this->wheel($event, $pointer),
            ($event instanceof QMouseEvent) && $pointer => $this->mouse($event, $pointer),
            default => null,
        };

        return false;
    }

    /** Hands a key on, with its text while text is entered. */
    protected function key(int $id, QKeyEvent $event, KeyboardSink $keyboard): void
    {
        $down = $event->type() === QEvent\Type::KEY_PRESS;
        $key = QtKeys::key($event);

        // Qt sends a held key's repeats as a release and a press, both marked auto-repeat: the key is
        // still down, so the release is nothing and the press a repeat.
        if($key && ($down || !$event->isAutoRepeat()))
        {
            $keyboard->key($key, $down, QtKeys::modifiers($event->modifiers()), $event->isAutoRepeat());
        }

        if($down && ($this->watched[$id]['text'] ?? false))
        {
            $keyboard->text($event->text());
        }
    }

    /**
     * A press, a double click (which Qt sends in place of the second press), a release or a move, at
     * its position in the QWindow, which is the window's content.
     */
    protected function mouse(QMouseEvent $event, PointerSink $pointer): void
    {
        $type = $event->type();
        $at = $event->position();

        // A press, a release or a move on decorations Qt draws itself is not the content's.
        if(!in_array($type, [QEvent\Type::MOUSE_BUTTON_PRESS, QEvent\Type::MOUSE_BUTTON_DBL_CLICK, QEvent\Type::MOUSE_BUTTON_RELEASE, QEvent\Type::MOUSE_MOVE], true))
        {
            return;
        }

        $pointer->moved($at->x(), $at->y());

        // Qt::MouseButton, qnamespace.h:65-71.
        $button = match($event->button()) {
            0x01 => PointerButton::LEFT,
            0x02 => PointerButton::RIGHT,
            0x04 => PointerButton::MIDDLE,
            0x08 => PointerButton::BACK,
            0x10 => PointerButton::FORWARD,
            default => null,
        };

        if($button && in_array($type, [QEvent\Type::MOUSE_BUTTON_PRESS, QEvent\Type::MOUSE_BUTTON_DBL_CLICK], true))
        {
            $pointer->button($button, true);
        }
        elseif($button && ($type === QEvent\Type::MOUSE_BUTTON_RELEASE))
        {
            $pointer->button($button, false);
        }
    }

    /**
     * Qt's wheel is in eighths of a degree, 120 a notch. A touchpad scrolls in phases, and its pixel
     * delta is points; Qt on macOS gives a mouse wheel a pixel delta too, with no phase, so a wheel is
     * read as notches whatever pixels Qt adds. Qt's x is AppKit's scrolling x on macOS and +120 for a
     * wheel turned left on X11 (qnsview_mouse.mm:639,650-657, qxcbwindow.cpp:1853), so it is negated,
     * as the other drivers turn it.
     */
    protected function wheel(QWheelEvent $event, PointerSink $pointer): void
    {
        $at = $event->position();
        $pixels = $event->pixelDelta();
        $angle = $event->angleDelta();
        $pointer->moved($at->x(), $at->y());

        if($pixels->isNull() || ($event->phase() == \Qt\ScrollPhase::NO_SCROLL_PHASE))
        {
            $pointer->scrolled(-$angle->x() / 120, $angle->y() / 120, false);
        }
        else
        {
            $pointer->scrolled(-$pixels->x(), $pixels->y(), true);
        }
    }
}
