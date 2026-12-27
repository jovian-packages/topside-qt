<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QPlainTextEdit;
use Surface\Toolkits\UI\TKTextArea;

/**
 * A QPlainTextEdit. Qt 6.4 on Linux ends the process when one is asked to paste and nothing has
 * been copied or selected anywhere, so such a paste, by its keys or by the middle button, does not
 * reach it: there is nothing to paste.
 */
class QtTextArea extends TKTextArea
{
    use DeletesItsWidget;

    protected QPlainTextEdit $widget;

    protected \QEventFilter $pastes;

    public function native(): QPlainTextEdit { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPlainTextEdit();
        $this->widget->setPlainText($this->value);
        $this->widget->setReadOnly($this->readOnly);
        $this->pastes = new \QEventFilter(static fn ($watched, \QEvent $event): bool => match (true) {
            $event instanceof \QKeyEvent => $event->type() === \QEvent\Type::KEY_PRESS
                && $event->matches(\QKeySequence\StandardKey::PASTE)
                && \QApplication::clipboard()?->text() === '',
            $event instanceof \QMouseEvent => $event->type() === \QEvent\Type::MOUSE_BUTTON_RELEASE
                && $event->button() === 4 // Qt::MiddleButton
                && \QApplication::clipboard()?->text(\QClipboard\Mode::SELECTION) === '',
            default => false,
        });
        $this->widget->installEventFilter($this->pastes);
        $this->widget->viewport()->installEventFilter($this->pastes);
        \QObject::connect($this->widget, 'textChanged()', function (): void { $this->changed($this->widget->toPlainText()); });
    }

    protected function applyValue(string $value): void { $this->widget->setPlainText($value); }
    protected function applyReadOnly(bool $readOnly): void { $this->widget->setReadOnly($readOnly); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
