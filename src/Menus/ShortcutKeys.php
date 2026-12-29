<?php

namespace Jovian\UIToolkits\Qt\Menus;

use QKeySequence;
use Surface\Contracts\Toolkits\Menus\ShortcutKey;
use Surface\Toolkits\Menus\Shortcut;

/**
 * A shortcut as Qt writes it: "Ctrl+Shift+S".
 */
final class ShortcutKeys
{
    /**
     * On a Mac Qt's Ctrl is the Command key, and its Meta the Control key.
     */
    public static function of(Shortcut $shortcut, ?bool $mac = null): QKeySequence
    {
        $modifiers = array_unique(array_filter([
            $shortcut->primary ? 'Ctrl' : null,
            $shortcut->ctrl ? (($mac ?? PHP_OS_FAMILY === 'Darwin') ? 'Meta' : 'Ctrl') : null,
            $shortcut->alt ? 'Alt' : null,
            $shortcut->shift ? 'Shift' : null,
        ]));

        return QKeySequence::fromString(implode('+', [...$modifiers, self::key($shortcut->key)]));
    }

    private static function key(ShortcutKey $key): string
    {
        return match ($key) {
            ShortcutKey::ENTER => 'Return',
            ShortcutKey::ESCAPE => 'Esc',
            ShortcutKey::DELETE => 'Del',
            ShortcutKey::PAGE_UP => 'PgUp',
            ShortcutKey::PAGE_DOWN => 'PgDown',
            default => $key->value,
        };
    }
}
