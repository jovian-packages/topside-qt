<?php

namespace Jovian\UIToolkits\Qt\Input;

use QEvent;
use QKeyEvent;
use QMouseEvent;
use QWheelEvent;
use QEventFilter;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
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

    /**
     * The key from the platform's key code. On macOS Qt's native virtual key is macOS's key code, and
     * the only code it gives: its scan code is 0 there, and the A key's virtual key is 0 too (measured,
     * Qt 6.11). On X11 and Wayland the native scan code is the X key code, the kernel's code plus 8,
     * which a real key never has as 0; a key event Qt made itself has 0, as its on-screen keyboard's and
     * input methods' do, and is named from Qt's key.
     */
    protected function key(int $id, QKeyEvent $event, KeyboardSink $keyboard): void
    {
        $down = $event->type() === QEvent\Type::KEY_PRESS;
        $key = match(true) {
            PHP_OS_FAMILY == 'Darwin' => Key::fromDarwin($event->nativeVirtualKey()),
            $event->nativeScanCode() == 0 => $this->fromQtKey($event->key(), $event->modifiers()),
            default => Key::fromLinux($event->nativeScanCode() - 8),
        };

        // Qt sends a held key's repeats as a release and a press, both marked auto-repeat: the key is
        // still down, so the release is nothing and the press a repeat.
        if($key && ($down || !$event->isAutoRepeat()))
        {
            $keyboard->key($key, $down, $this->modifiers($event->modifiers()), $event->isAutoRepeat());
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

    /**
     * The key a Qt key names, for an event with no native code. Qt's key is what the layout puts on the
     * key, so a letter is named by its letter; a modifier is taken as the left one, and on macOS Qt's
     * Control is the Command key and its Meta the Control key.
     */
    protected function fromQtKey(int $qtKey, int $modifiers): ?Key
    {
        $darwin = PHP_OS_FAMILY == 'Darwin';
        $qt = \Qt\Key::tryFrom($qtKey);

        // Qt::KeypadModifier, qnamespace.h: a key on the keypad.
        if(($modifiers & 0x20000000) != 0)
        {
            return match(true) {
                ($qtKey >= \Qt\Key::KEY_0->value) && ($qtKey <= \Qt\Key::KEY_9->value) => Key::tryFrom('Numpad'.chr($qtKey)),
                default => match($qt) {
                    \Qt\Key::SLASH => Key::NUMPAD_DIVIDE,
                    \Qt\Key::ASTERISK => Key::NUMPAD_MULTIPLY,
                    \Qt\Key::MINUS => Key::NUMPAD_SUBTRACT,
                    \Qt\Key::PLUS => Key::NUMPAD_ADD,
                    \Qt\Key::ENTER => Key::NUMPAD_ENTER,
                    \Qt\Key::PERIOD, \Qt\Key::COMMA => Key::NUMPAD_DECIMAL,
                    \Qt\Key::EQUAL => Key::NUMPAD_EQUAL,
                    default => null,
                },
            };
        }

        $letter = (($qtKey >= \Qt\Key::A->value) && ($qtKey <= \Qt\Key::Z->value)) ? Key::tryFrom('Key'.chr($qtKey)) : null;
        $digit = (($qtKey >= \Qt\Key::KEY_0->value) && ($qtKey <= \Qt\Key::KEY_9->value)) ? Key::tryFrom('Digit'.chr($qtKey)) : null;
        $function = (($qtKey >= \Qt\Key::F1->value) && ($qtKey <= \Qt\Key::F12->value)) ? Key::tryFrom('F'.($qtKey - \Qt\Key::F1->value + 1)) : null;

        return $letter ?? $digit ?? $function ?? match($qt) {
            \Qt\Key::SPACE => Key::SPACE,
            \Qt\Key::RETURN => Key::ENTER,
            \Qt\Key::ENTER => Key::NUMPAD_ENTER,
            \Qt\Key::ESCAPE => Key::ESCAPE,
            \Qt\Key::TAB, \Qt\Key::BACKTAB => Key::TAB,
            \Qt\Key::BACKSPACE => Key::BACKSPACE,
            \Qt\Key::DELETE => Key::DELETE,
            \Qt\Key::INSERT => Key::INSERT,
            \Qt\Key::HOME => Key::HOME,
            \Qt\Key::END => Key::END,
            \Qt\Key::PAGE_UP => Key::PAGE_UP,
            \Qt\Key::PAGE_DOWN => Key::PAGE_DOWN,
            \Qt\Key::LEFT => Key::ARROW_LEFT,
            \Qt\Key::RIGHT => Key::ARROW_RIGHT,
            \Qt\Key::UP => Key::ARROW_UP,
            \Qt\Key::DOWN => Key::ARROW_DOWN,
            \Qt\Key::MINUS => Key::MINUS,
            \Qt\Key::EQUAL => Key::EQUAL,
            \Qt\Key::BRACKET_LEFT => Key::BRACKET_LEFT,
            \Qt\Key::BRACKET_RIGHT => Key::BRACKET_RIGHT,
            \Qt\Key::BACKSLASH => Key::BACKSLASH,
            \Qt\Key::SEMICOLON => Key::SEMICOLON,
            \Qt\Key::APOSTROPHE => Key::QUOTE,
            \Qt\Key::QUOTE_LEFT => Key::BACKQUOTE,
            \Qt\Key::COMMA => Key::COMMA,
            \Qt\Key::PERIOD => Key::PERIOD,
            \Qt\Key::SLASH => Key::SLASH,
            \Qt\Key::CAPS_LOCK => Key::CAPS_LOCK,
            \Qt\Key::NUM_LOCK => Key::NUM_LOCK,
            \Qt\Key::SCROLL_LOCK => Key::SCROLL_LOCK,
            \Qt\Key::PAUSE => Key::PAUSE,
            \Qt\Key::PRINT => Key::PRINT_SCREEN,
            \Qt\Key::MENU => Key::CONTEXT_MENU,
            // The symbols Shift gives on a US layout are named by the key they are on.
            \Qt\Key::EXCLAM => Key::DIGIT_1,
            \Qt\Key::AT => Key::DIGIT_2,
            \Qt\Key::NUMBER_SIGN => Key::DIGIT_3,
            \Qt\Key::DOLLAR => Key::DIGIT_4,
            \Qt\Key::PERCENT => Key::DIGIT_5,
            \Qt\Key::ASCII_CIRCUM => Key::DIGIT_6,
            \Qt\Key::AMPERSAND => Key::DIGIT_7,
            \Qt\Key::ASTERISK => Key::DIGIT_8,
            \Qt\Key::PAREN_LEFT => Key::DIGIT_9,
            \Qt\Key::PAREN_RIGHT => Key::DIGIT_0,
            \Qt\Key::UNDERSCORE => Key::MINUS,
            \Qt\Key::PLUS => Key::EQUAL,
            \Qt\Key::BRACE_LEFT => Key::BRACKET_LEFT,
            \Qt\Key::BRACE_RIGHT => Key::BRACKET_RIGHT,
            \Qt\Key::BAR => Key::BACKSLASH,
            \Qt\Key::COLON => Key::SEMICOLON,
            \Qt\Key::QUOTE_DBL => Key::QUOTE,
            \Qt\Key::LESS => Key::COMMA,
            \Qt\Key::GREATER => Key::PERIOD,
            \Qt\Key::QUESTION => Key::SLASH,
            \Qt\Key::ASCII_TILDE => Key::BACKQUOTE,
            \Qt\Key::SHIFT => Key::SHIFT_LEFT,
            \Qt\Key::ALT => Key::ALT_LEFT,
            \Qt\Key::CONTROL => $darwin ? Key::META_LEFT : Key::CONTROL_LEFT,
            \Qt\Key::META => $darwin ? Key::CONTROL_LEFT : Key::META_LEFT,
            default => null,
        };
    }

    /**
     * Qt::KeyboardModifier, qnamespace.h:1074-1077. On macOS Qt's Control is the Command key and its
     * Meta the Control key.
     */
    protected function modifiers(int $bits): Modifiers
    {
        $darwin = PHP_OS_FAMILY == 'Darwin';

        return new Modifiers(
            ($bits & 0x02000000) != 0,
            ($bits & ($darwin ? 0x10000000 : 0x04000000)) != 0,
            ($bits & 0x08000000) != 0,
            ($bits & ($darwin ? 0x04000000 : 0x10000000)) != 0,
        );
    }
}
