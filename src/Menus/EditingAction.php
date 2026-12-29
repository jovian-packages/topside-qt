<?php

namespace Jovian\UIToolkits\Qt\Menus;

use QApplication;
use QLineEdit;
use QPlainTextEdit;
use QWidget;
use Jovian\UIToolkits\Qt\UI\QtCanvas;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;

/**
 * What a standard item of an Edit menu does with Qt: it does to whatever has the keyboard what Qt's text
 * widgets have for it, and gives a canvas the command.
 */
final readonly class EditingAction
{
    private function __construct(
        public TextCommand $command,
        public Shortcut $shortcut,
    ) {}

    /**
     * The action of an item, or null when it posts its mail instead: it is not of an Edit menu, or the
     * application gave it an id of its own to hear it by.
     */
    public static function of(StandardItem $item): ?self
    {
        [$command, $keys] = match ($item->standard) {
            StandardKind::UNDO => [TextCommand::UNDO, 'Primary+Z'],
            StandardKind::REDO => [TextCommand::REDO, 'Primary+Shift+Z'],
            StandardKind::CUT => [TextCommand::CUT, 'Primary+X'],
            StandardKind::COPY => [TextCommand::COPY, 'Primary+C'],
            StandardKind::PASTE => [TextCommand::PASTE, 'Primary+V'],
            StandardKind::SELECT_ALL => [TextCommand::SELECT_ALL, 'Primary+A'],
            default => [null, null],
        };

        return is_null($command) || $item->id !== StandardItem::make($item->standard)->id
            ? null
            : new self($command, $item->shortcut ?? Shortcut::of($keys));
    }

    public function runOn(?QWidget $focused): bool
    {
        $canvas = QtCanvas::ofWidget($focused);

        if (!is_null($canvas)) {
            return $canvas->command($this->command);
        }

        if (!$focused instanceof QLineEdit && !$focused instanceof QPlainTextEdit) {
            return false;
        }

        match ($this->command) {
            TextCommand::UNDO => $focused->undo(),
            TextCommand::REDO => $focused->redo(),
            TextCommand::CUT => $focused->cut(),
            TextCommand::COPY => $focused->copy(),
            // Qt 6.4 on Linux ends the process that pastes when nothing has been copied anywhere (QtTextArea).
            TextCommand::PASTE => QApplication::clipboard()?->text() === '' ? null : $focused->paste(),
            default => $focused->selectAll(),
        };

        return true;
    }
}
