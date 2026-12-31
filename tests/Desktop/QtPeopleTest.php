<?php

use QPalette\ColorRole;
use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Menus\Toggle;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;
use Jovian\UIToolkits\Qt\Input\EditingKeys;
use Jovian\UIToolkits\Qt\Menus\QtMenuBar;
use Jovian\UIToolkits\Qt\Menus\ShortcutKeys;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * What a person does with the widgets, as Qt's events tell it: one real window in the whole file.
 */

it('writes shortcuts as Qt reads them', function (string $spec, string $written) {
    expect(ShortcutKeys::of(Shortcut::of($spec), false)->toString())->toBe($written);
})->with([
    ['Primary+S', 'Ctrl+S'], ['Primary+Shift+[', 'Ctrl+Shift+['], ['Alt+Enter', 'Alt+Return'], ['Primary+Ctrl+Right', 'Ctrl+Right'],
    ['F5', 'F5'], ['Backspace', 'Backspace'], ['PageUp', 'PgUp'], ['Delete', 'Del'], ['Primary+,', 'Ctrl+,'],
]);

it('makes the editing commands of keys', function (Qt\Key $key, bool $shift, bool $control, ?array $command) {
    expect(EditingKeys::command($key->value, $shift, $control, $control))->toBe($command);
})->with([
    'Left' => [Qt\Key::LEFT, false, false, [TextCommand::MOVE, TextMotion::LEFT]],
    'Shift-Control-Right' => [Qt\Key::RIGHT, true, true, [TextCommand::SELECT, TextMotion::WORD_RIGHT]],
    'Control-Home' => [Qt\Key::HOME, false, true, [TextCommand::MOVE, TextMotion::DOCUMENT_START]],
    'Backspace' => [Qt\Key::BACKSPACE, false, false, [TextCommand::DELETE, TextMotion::BACKWARD]],
    'Return' => [Qt\Key::RETURN, false, false, [TextCommand::NEW_LINE, null]],
    'Shift-Tab' => [Qt\Key::BACKTAB, true, false, [TextCommand::BACK_TAB, null]],
    'Escape' => [Qt\Key::ESCAPE, false, false, [TextCommand::CANCEL, null]],
    'Control-Z' => [Qt\Key::Z, false, true, [TextCommand::UNDO, null]],
    'Shift-Control-Z' => [Qt\Key::Z, true, true, [TextCommand::REDO, null]],
    'z' => [Qt\Key::Z, false, false, null],
    'Control-S' => [Qt\Key::S, false, true, null],
]);

it('hears a person on every widget the kit makes', function () {
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]]]));
    $app->registerInstance('log', $log);
    $windows = new QtWindowBridge($app);
    $windows->bringOnline();
    $toolkit = new QtToolkitBridge($app);
    $api = $toolkit->api();

    try {
        $window = $windows->window('main');
        expect($window->open(new WindowOptions(title: 'People', width: 640, height: 520)))->toBeTrue();
        $kit = $toolkit->kit($window);
        $root = $kit->column('root', spacing: 6);
        $mail = fn (): array => array_map(fn (object $mail): string => new ReflectionClass($mail)->getShortName(), $kit->mailbox()->drain());
        $turn = function (Closure $done) use ($windows, $kit): void {
            $end = microtime(true) + 3.0;
            while (!$done() && microtime(true) < $end) {
                $windows->commit(0.005);
                $kit->settle();
            }
        };
        $texts = fn (QWidget $in): array => array_values(array_map(fn (QObject $child): string => $child->text(), array_filter($in->children(), fn (QObject $child): bool => $child instanceof QLabel)));

        // A scroll bar moves with its value, and says where a person put it.
        $bar = $root->scrollBar('bar', horizontal: true, maximum: 100.0, page: 25.0, value: 40.0);
        $mail();
        expect($bar->native()->value() / $bar->native()->maximum())->toBe(0.4);
        $bar->setValue(60.0);
        expect($bar->native()->value() / $bar->native()->maximum())->toBe(0.6)->and($mail())->toBe([]);
        $bar->native()->setValue(intdiv($bar->native()->maximum() * 3, 4));
        expect($bar->value())->toBe(75.0)->and($mail())->toBe(['ScrollBarMoved']);
        $bar->setMaximum(0.0);
        expect($bar->native()->isEnabled())->toBeFalse();

        // Radio buttons are one group: one is on.
        $radio = $root->radioGroup('radio', ['One', 'Two', 'Three'], 1);
        $on = fn (): array => array_map(fn (QAbstractButton $button): bool => $button->isChecked(), $radio->buttons());
        $mail();
        expect($on())->toBe([false, true, false]);
        $radio->buttons()[2]->click();
        expect($radio->selected())->toBe(2)->and($on())->toBe([false, false, true])->and($mail())->toBe(['SelectionChanged']);
        $radio->setDisabledOptions([0]);
        expect($radio->buttons()[0]->isEnabled())->toBeFalse();

        // Tabs the view manages have a mark, a close button and a place each.
        $tabs = $root->tabView('tabs', managed: true);
        $tabs->setClosable(true)->setReorderable(true);
        $first = $tabs->insertTab(0, 'first', new Tab('a', 'First', closable: false));
        $second = $tabs->insertTab(1, 'second', new Tab('b', 'This & that'));
        $mail();
        $tabs->setTab($second, new Tab('b', 'This & that', changed: true));
        // Qt shows what was put in a layout in the loop's next turn.
        $turn(fn (): bool => $tabs->closeButton(1)->isVisible());
        expect($tabs->native()->tabText(1))->toBe('• This && that')
            ->and($tabs->closeButton(0)->isVisible())->toBeFalse()
            ->and($tabs->closeButton(1)->isVisible())->toBeTrue()
            ->and($tabs->native()->isMovable())->toBeTrue()
            // One cross on the button, however often its tab is told what it shows; Qt's own where the theme has no such icon.
            ->and(array_filter($tabs->closeButton(1)->children(), fn (QObject $child): bool => $child instanceof QLabel))->toHaveCount(is_null(ThemeIcon::named('window-close-symbolic', ThemeIcon::ink(ColorRole::WINDOW_TEXT))) ? 0 : 1);
        $mail();
        $tabs->closeButton(1)->click();
        expect($mail())->toBe(['TabCloseRequested']);
        $tabs->native()->setCurrentIndex(1);
        expect($tabs->selected())->toBe(1)->and($mail())->toBe(['TabSelected']);
        $second->moveTo(0);
        expect($tabs->native()->indexOf($second->native()))->toBe(0)->and($tabs->selected())->toBe(0)
            ->and($tabs->closeButton(0)->isVisible())->toBeTrue();
        // Dragged back past the other, as a person does it.
        $mail();
        $tabs->native()->tabBar()->moveTab(0, 1);
        expect($mail())->toBe(['TabsReordered'])
            ->and(array_map(fn (Tab $tab): string => $tab->key, $tabs->tabs()))->toBe(['a', 'b'])
            ->and($tabs->selected())->toBe(1)
            ->and($tabs->native()->currentIndex())->toBe(1);
        $second->moveTo(0);
        $tabs->removeTab(1);
        expect($tabs->native()->count())->toBe(1);

        // An icon above its label is drawn by a face, which the button is at least as large as.
        $tool = $root->button('tool', 'Compare');
        $tool->setSymbol('folder-symbolic')->setIconPosition(IconPosition::ABOVE);
        $face = array_find($tool->native()->children(), fn (QObject $child): bool => $child instanceof QToolButton);
        expect($face->text())->toBe('Compare')->and($tool->native()->text())->toBe('')
            ->and($tool->native()->minimumWidth())->toBe($face->sizeHint()->width())
            ->and($tool->native()->minimumHeight())->toBe($face->sizeHint()->height());
        $tool->setStyle($tool->style()->withMinSize(new Size(400, 10)));
        expect($tool->native()->minimumWidth())->toBe(400)->and($tool->native()->minimumHeight())->toBe($face->sizeHint()->height());
        $tool->setIconPosition(IconPosition::LEADING);
        expect($tool->native()->text())->toBe('Compare');
        $tool->remove();

        // A flow has its children at their own widths, on as many lines as they need.
        $flow = $root->flow('flow', 4);
        foreach (['Short', 'A label that is a good deal longer', 'Mid size'] as $index => $text) {
            $flow->label("word-{$index}", $text);
        }
        $words = array_map(fn ($child): QWidget => $child->native(), $flow->children());
        $wide = array_map(fn (QWidget $word): int => $word->sizeHint()->width(), $words);
        $high = $words[0]->sizeHint()->height();
        $flow->native()->resize(array_sum($wide) + 8, 100);
        $turn(fn (): bool => $flow->native()->sizeHint()->height() === $high);
        expect($flow->native()->sizeHint()->width())->toBe(array_sum($wide) + 8)->and($flow->native()->sizeHint()->height())->toBe($high);
        $flow->remove();

        // A label that is cut asks for all of its text, and gives way to what is beside it.
        $row = $root->row('row', spacing: 0);
        $cut = $row->label('cut', 'Some words');
        $cut->setTruncated(true);
        $row->label('beside', 'and more');
        $turn(fn (): bool => $cut->native()->width() >= $cut->wholeWidth());
        expect($cut->native()->text())->toBe('Some words');
        $row->remove();

        // The canvas, once Qt has laid it out.
        $canvas = $root->canvas('stage', new PixelSurface());
        $canvas->setStyle($canvas->style()->withMinSize(new Size(200, 120)));
        $canvas->setFocusable(true)->listen(...CanvasEvent::cases());
        $canvas->setCursors([new CanvasCursor(new Rect(0, 0, 50, 50), Cursor::TEXT)])->setTooltips([new CanvasTooltip(new Rect(0, 0, 50, 50), 'Here')]);
        $turn(fn (): bool => $canvas->drawable());
        expect($canvas->drawable())->toBeTrue();
        $mail();

        $mouse = fn (QEvent\Type $type, float $x, float $y, int $button = 0): bool => QCoreApplication::sendEvent($canvas->native(),
            new QMouseEvent($type, new QPointF($x, $y), new QPointF($x, $y), $button, $button, 0, QPointingDevice::primaryPointingDevice()));
        $key = fn (QEvent\Type $type, Qt\Key $key, int $modifiers = 0, string $text = ''): bool => QCoreApplication::sendEvent($canvas->native(), new QKeyEvent($type, $key->value, $modifiers, $text));

        $mouse(QEvent\Type::MOUSE_MOVE, 10.0, 12.0);
        expect($canvas->native()->toolTip())->toBe('Here')->and($canvas->native()->cursor()->shape())->toBe(Qt\CursorShape::I_BEAM_CURSOR)
            ->and($mail())->toBe(['CanvasEntered']);
        $mouse(QEvent\Type::MOUSE_MOVE, 90.0, 12.0);
        expect($canvas->native()->toolTip())->toBe('')->and($mail())->toBe(['CanvasMoved']);

        // The second press has a name of its own to Qt, and the third is a press again.
        $presses = [];
        foreach ([QEvent\Type::MOUSE_BUTTON_PRESS, QEvent\Type::MOUSE_BUTTON_DBL_CLICK, QEvent\Type::MOUSE_BUTTON_PRESS] as $press) {
            $mouse($press, 90.0, 12.0, 1);
            $mouse(QEvent\Type::MOUSE_BUTTON_RELEASE, 90.0, 12.0, 1);
            foreach ($kit->mailbox()->drain() as $sent) {
                if ($sent instanceof Surface\Contracts\Toolkits\Mail\Views\CanvasPressed) {
                    $presses[] = $sent->clicks;
                }
            }
        }
        expect($presses)->toBe([1, 2, 3]);

        QCoreApplication::sendEvent($canvas->native(), new QWheelEvent(new QPointF(90.0, 12.0), new QPointF(90.0, 12.0), new QPoint(0, 0), new QPoint(0, -120), 0, 0,
            Qt\ScrollPhase::NO_SCROLL_PHASE, false, Qt\MouseEventSource::MOUSE_EVENT_NOT_SYNTHESIZED, QPointingDevice::primaryPointingDevice()));
        $scrolled = array_find($kit->mailbox()->drain(), fn (object $sent): bool => $sent instanceof Surface\Contracts\Toolkits\Mail\Views\CanvasScrolled);
        expect($scrolled->dy)->toBe(-1.0)->and($scrolled->precise)->toBeFalse();

        $canvas->focus();
        expect($window->nativeWindow()->focusWidget())->toBe($canvas->native());
        $turn(fn (): bool => $canvas->native()->hasFocus());
        $mail();
        expect($key(QEvent\Type::KEY_PRESS, Qt\Key::LEFT))->toBeTrue();
        $key(QEvent\Type::KEY_RELEASE, Qt\Key::LEFT);
        expect($mail())->toBe(['CanvasKeyPressed', 'CanvasCommanded', 'CanvasKeyReleased']);
        $key(QEvent\Type::KEY_PRESS, Qt\Key::A, 0, 'a');
        expect($mail())->toBe(['CanvasKeyPressed', 'CanvasTextEntered']);
        // Control with a letter has a text to Qt too, which is none a person wrote.
        $key(QEvent\Type::KEY_PRESS, Qt\Key::S, 0x04000000, "\x13");
        expect($mail())->toBe(['CanvasKeyPressed']);
        $composed = new QInputMethodEvent('', []);
        $composed->setCommitString('é');
        QCoreApplication::sendEvent($canvas->native(), $composed);
        expect($mail())->toBe(['CanvasTextEntered']);

        // A menu bar's items: their keys, their checkmarks, and an editing item for what has the keyboard.
        $ran = [];
        $menus = fn (bool $wraps, string $save): MenuBar => MenuBar::make(Menu::make('Edit',
            Item::make($save, 'file.save')->shortcut('Primary+S'),
            Toggle::make('Wrap', 'view.wrap', $wraps),
            StandardItem::make(StandardKind::SELECT_ALL),
        ));
        $run = function (string $id) use (&$ran): void {
            $ran[] = $id;
        };
        $bar = new QtMenuBar($window->nativeWindow(), false);
        $bar->sync($menus(true, 'Save'), false, fn () => null);
        $save = $bar->actionsFor('file.save')[0];
        $wrap = $bar->actionsFor('view.wrap')[0];
        expect($save->shortcut()->toString())->toBe('Ctrl+S')->and($wrap->isChecked())->toBeTrue();
        // What is on or enabled changes in the items that are there, and other items take their place.
        $bar->sync($menus(false, 'Save'), false, $run);
        expect($bar->actionsFor('file.save')[0])->toBe($save)->and($wrap->isChecked())->toBeFalse();
        $save->trigger();
        $wrap->trigger();
        expect($ran)->toBe(['file.save', 'view.wrap'])->and($wrap->isChecked())->toBeFalse();
        $bar->sync($menus(true, 'Save & Close'), false, $run);
        expect($bar->actionsFor('file.save')[0])->not->toBe($save)->and($bar->actionsFor('file.save')[0]->text())->toBe('Save && Close');
        $menusIn = fn (): int => count(array_filter($bar->bar()->children(), fn (QObject $child): bool => $child instanceof QMenu && $child->title() === 'Edit'));
        $turn(fn (): bool => $menusIn() === 1);
        expect($menusIn())->toBe(1);
        if ($canvas->native()->hasFocus()) {
            $mail();
            $bar->actionsFor(StandardItem::make(StandardKind::SELECT_ALL)->id)[0]->trigger();
            expect($mail())->toBe(['CanvasCommanded']);
        }
        $bar->release();

        // A menu on the canvas answers once, with what was chosen or with nothing.
        $answers = [];
        $menu = Menu::make('', Item::make('Copy', 'row.copy'), Item::make('Delete', 'row.delete'));
        $answered = function (?string $id, ?string $option) use (&$answers): void {
            $answers[] = [$id, $option];
        };
        expect($api->showContextMenu($canvas, $menu, 20.0, 20.0, $answered))->toBeTrue();
        $open = $api->contextMenu();
        // Qt hides the menu first and then runs what was chosen.
        $open->menu()->hide();
        new ReflectionProperty($open, 'actionsById')->getValue($open)['row.delete'][0]->trigger();
        $turn(function () use (&$answers): bool { return $answers !== []; });
        expect($answers)->toBe([['row.delete', null]])->and($api->contextMenu())->toBeNull();
        $api->showContextMenu($canvas, $menu, 20.0, 20.0, $answered);
        $api->closeContextMenu();
        $turn(function () use (&$answers): bool { return count($answers) === 2; });
        expect($answers)->toHaveCount(2)->and($answers[1])->toBe([null, null]);

        // A dialog's default and cancel buttons answer Return and Escape.
        // The column a dialog is made around is in no window yet.
        $content = new ReflectionMethod($kit, 'makeColumn')->invoke($kit, 'dialog');
        $dialog = $api->makeDialog($window, $content);
        $content->button('no', 'Cancel')->setRole(ButtonRole::CANCEL);
        $ok = $content->button('ok', 'OK');
        $ok->setRole(ButtonRole::DEFAULT);
        $ok->setEnabled(false);
        $dialog->show(null);
        $pressed = fn (): array => array_values(array_map(fn (object $sent): string => $sent->path, array_filter($kit->mailbox()->drain(), fn (object $sent): bool => $sent instanceof Surface\Contracts\Toolkits\Mail\Views\ButtonClicked)));
        $press = fn (Qt\Key $key): bool => QCoreApplication::sendEvent($dialog->window()->windowHandle(), new QKeyEvent(QEvent\Type::KEY_PRESS, $key->value, 0));
        expect($ok->native()->isDefault())->toBeTrue()
            ->and($dialog->window()->isModal())->toBeTrue()
            ->and($dialog->window()->parentWidget())->toBe($window->nativeWindow())
            ->and($dialog->window()->focusWidget())->toBe($dialog->window());
        $pressed();
        // The default button cannot be pressed yet, and Return is not the other one's for that.
        $press(Qt\Key::RETURN);
        expect($pressed())->toBe([]);
        $ok->setEnabled(true);
        $press(Qt\Key::RETURN);
        $press(Qt\Key::ESCAPE);
        $dialog->window()->close();
        expect(array_map(fn (string $path): string => substr($path, -2), $pressed()))->toBe(['ok', 'no', 'no'])
            ->and($dialog->window()->isVisible())->toBeTrue();
        $dialog->close();
        $content->remove();

        expect($log->records)->toBe([]);
    } finally {
        $windows->takeOffline();
    }
});
