<?php

namespace Jovian\UIToolkits\Qt\Input;

use QKeyEvent;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;

/**
 * What a key event of Qt's says, as Topside's keys and modifiers.
 */
final class QtKeys
{
    /**
     * The key from the platform's key code. On macOS Qt's native virtual key is macOS's key code, and
     * the only code it gives: its scan code is 0 there, and the A key's virtual key is 0 too (measured,
     * Qt 6.11). On X11 and Wayland the native scan code is the X key code, the kernel's code plus 8,
     * which a real key never has as 0; a key event Qt made itself has 0, as its on-screen keyboard's and
     * input methods' do, and is named from Qt's key.
     */
    public static function key(QKeyEvent $event): ?Key
    {
        return match (true) {
            PHP_OS_FAMILY == 'Darwin' => Key::fromDarwin($event->nativeVirtualKey()),
            $event->nativeScanCode() == 0 => self::named($event->key(), $event->modifiers()),
            default => Key::fromLinux($event->nativeScanCode() - 8),
        };
    }

    /**
     * The key a Qt key names, for an event with no native code. Qt's key is what the layout puts on the
     * key, so a letter is named by its letter; a modifier is taken as the left one, and on macOS Qt's
     * Control is the Command key and its Meta the Control key.
     */
    private static function named(int $qtKey, int $modifiers): ?Key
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
    public static function modifiers(int $bits): Modifiers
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
