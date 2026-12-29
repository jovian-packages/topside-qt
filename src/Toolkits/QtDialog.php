<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use Closure;
use QApplication;
use QDialog;
use QEvent;
use QEventFilter;
use QKeyEvent;
use QLineEdit;
use QObject;
use QPlainTextEdit;
use QPushButton;
use QVBoxLayout;
use QWidget;
use Qt\Key;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;

/**
 * A column that holds a view, in a dialog over a window that takes no input while it is open.
 */
final class QtDialog implements NativeDialog
{
    use DeletesItsWidget;

    private readonly QDialog $dialog;

    private readonly QVBoxLayout $layout;

    private readonly QEventFilter $rest;

    private readonly QEventFilter $keys;

    /**
     * @param Closure(TKPrimitive, Closure(ButtonRole): bool): bool $pressIn presses the first button of a role in a view, and answers whether there was one
     */
    public function __construct(
        QWidget $over,
        private readonly TKColumn $content,
        private readonly QWidget $widget,
        private readonly Closure $pressIn,
    ) {
        $this->dialog = new QDialog($over);
        $this->dialog->setWindowTitle($over->windowTitle());
        $this->layout = new QVBoxLayout($this->dialog);
        $this->layout->setContentsMargins(0, 0, 0, 0);
        $this->layout->addWidget($this->widget);

        // The view decides when it closes: Escape and the window's own close button press its cancel button. Qt's own
        // dialog closes by itself and presses a default button of its own finding, so no key reaches it.
        $this->rest = new QEventFilter(fn (QObject $watched, QEvent $event): bool => match ($event->type()) {
            QEvent\Type::KEY_PRESS => $event instanceof QKeyEvent && in_array(Key::tryFrom($event->key()), [Key::RETURN, Key::ENTER, Key::ESCAPE], true),
            QEvent\Type::CLOSE => $this->refuseToClose($event),
            default => false,
        });
        $this->dialog->installEventFilter($this->rest);

        // A key comes to the window first. Return is the default button's also from a widget that would take it for
        // itself, as an option does on some desktops, but not from text or from a button that has the focus.
        $this->keys = new QEventFilter(fn (QObject $watched, QEvent $event): bool => $event->type() === QEvent\Type::KEY_PRESS
            && $event instanceof QKeyEvent && match (Key::tryFrom($event->key())) {
                Key::RETURN, Key::ENTER => $this->enter(),
                Key::ESCAPE => $this->escape(),
                default => false,
            });
    }

    public function window(): QDialog
    {
        return $this->dialog;
    }

    public function show(?TKPrimitive $focus): void
    {
        $native = $focus?->native();
        $this->fit();
        $this->dialog->open();
        $this->dialog->windowHandle()?->installEventFilter($this->keys);

        $first = $this->dialog->focusWidget();

        if ($native instanceof QWidget) {
            $native->setFocus();
        } elseif (is_null($first) || $first instanceof QPushButton) {
            // Qt would give the keyboard to the first button, which can be the cancel button: Return is then that
            // button's, and is to be the default one's until the person moves to another.
            $this->dialog->setFocus();
        }
    }

    /**
     * It is not resized by hand, and has the size its content asks for.
     */
    public function fit(): void
    {
        $hint = $this->widget->sizeHint();
        $this->dialog->setFixedSize($hint->width(), $hint->height());
    }

    public function close(): void
    {
        $this->dialog->windowHandle()?->removeEventFilter($this->keys);
        $this->dialog->removeEventFilter($this->rest);
        $this->layout->removeWidget($this->widget);
        $this->widget->setParent(null);
        $this->dialog->hide();
        $this->deleteWidgetSoon($this->dialog);
    }

    /** A field posts its text and then presses the button by itself. */
    private function enter(): bool
    {
        $focused = QApplication::focusWidget();

        if ($focused instanceof QLineEdit || $focused instanceof QPlainTextEdit) {
            return false;
        }

        if ($focused instanceof QPushButton) {
            $focused->click();
        } else {
            $this->press(static fn (ButtonRole $role): bool => $role->isDefault());
        }

        return true;
    }

    private function refuseToClose(QEvent $event): bool
    {
        $event->ignore();
        $this->escape();

        return true;
    }

    private function escape(): bool
    {
        $this->press(static fn (ButtonRole $role): bool => $role->isCancel());

        return true;
    }

    /**
     * @param Closure(ButtonRole): bool $wanted
     */
    private function press(Closure $wanted): bool
    {
        return ($this->pressIn)($this->content, $wanted);
    }
}
