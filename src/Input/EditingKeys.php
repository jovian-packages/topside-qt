<?php

namespace Jovian\UIToolkits\Qt\Input;

use Qt\Key;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;

/**
 * The editing command a key gives. Qt's own text widgets keep theirs to themselves and tell a widget of ours
 * only the key, so the table is here.
 */
final class EditingKeys
{
    /**
     * @param int $key a Qt\Key value
     * @param bool $word whether the key that moves by words is held: Control, and Option on a Mac
     * @param bool $primary whether the key of shortcuts is held: Control, and Command on a Mac
     * @return array{0: TextCommand, 1: ?TextMotion}|null null for a key that is no command
     */
    public static function command(int $key, bool $shift, bool $word, bool $primary): ?array
    {
        $qt = Key::tryFrom($key);

        $motion = match ($qt) {
            Key::LEFT => $word ? TextMotion::WORD_LEFT : TextMotion::LEFT,
            Key::RIGHT => $word ? TextMotion::WORD_RIGHT : TextMotion::RIGHT,
            Key::UP => $word ? TextMotion::PARAGRAPH_BACKWARD : TextMotion::UP,
            Key::DOWN => $word ? TextMotion::PARAGRAPH_FORWARD : TextMotion::DOWN,
            Key::PAGE_UP => TextMotion::PAGE_UP,
            Key::PAGE_DOWN => TextMotion::PAGE_DOWN,
            Key::HOME => $primary ? TextMotion::DOCUMENT_START : TextMotion::LINE_START,
            Key::END => $primary ? TextMotion::DOCUMENT_END : TextMotion::LINE_END,
            default => null,
        };

        if (!is_null($motion)) {
            return [$shift ? TextCommand::SELECT : TextCommand::MOVE, $motion];
        }

        return match ($qt) {
            Key::BACKSPACE => [TextCommand::DELETE, match (true) {
                $word && $shift => TextMotion::PARAGRAPH_START,
                $word => TextMotion::WORD_BACKWARD,
                default => TextMotion::BACKWARD,
            }],
            Key::DELETE => match (true) {
                $word && $shift => [TextCommand::DELETE, TextMotion::PARAGRAPH_END],
                $word => [TextCommand::DELETE, TextMotion::WORD_FORWARD],
                $shift => [TextCommand::CUT, null],
                default => [TextCommand::DELETE, TextMotion::FORWARD],
            },
            Key::INSERT => match (true) {
                $primary => [TextCommand::COPY, null],
                $shift => [TextCommand::PASTE, null],
                default => null,
            },
            Key::RETURN, Key::ENTER => $primary || $word ? null : [$shift ? TextCommand::LINE_BREAK : TextCommand::NEW_LINE, null],
            // Qt names Tab with Shift a key of its own.
            Key::TAB, Key::BACKTAB => $primary ? null : [$shift ? TextCommand::BACK_TAB : TextCommand::TAB, null],
            Key::ESCAPE => [TextCommand::CANCEL, null],
            default => $primary ? self::letter($qt, $shift) : null,
        };
    }

    /**
     * @return array{0: TextCommand, 1: null}|null
     */
    private static function letter(?Key $key, bool $shift): ?array
    {
        $command = match ($key) {
            Key::A => $shift ? null : TextCommand::SELECT_ALL,
            Key::X => $shift ? null : TextCommand::CUT,
            Key::C => $shift ? null : TextCommand::COPY,
            Key::V => $shift ? null : TextCommand::PASTE,
            Key::Z => $shift ? TextCommand::REDO : TextCommand::UNDO,
            Key::Y => $shift ? null : TextCommand::REDO,
            default => null,
        };

        return is_null($command) ? null : [$command, null];
    }
}
