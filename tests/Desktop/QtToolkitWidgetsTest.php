<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TableColumn;
use Surface\Contracts\Toolkits\UI\TreeNode;
use Surface\Contracts\Toolkits\Mail\Views\RowSelected;
use Surface\Contracts\Toolkits\Mail\Views\TextSubmitted;
use Surface\Contracts\Toolkits\Mail\Views\SplitMoved;
use Surface\Contracts\Toolkits\Mail\Views\NodeSelected;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;
use Surface\Contracts\Toolkits\Mail\Views\DateChanged;
use Surface\Contracts\Toolkits\Mail\Views\ValueChanged;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;
use Surface\Contracts\Toolkits\Mail\Views\AudioEnded;
use Surface\Contracts\Toolkits\Mail\Views\AudioPlaying;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

it('builds every registered Qt primitive, reads values back natively, raises mail, and reports window notices', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $log = new class extends AbstractLogger {
        public array $records = [];
        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app->registerInstance('log', $log);

    $windowBridge = new QtWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new QtToolkitBridge($app);

    $recording = sys_get_temp_dir().'/qt-recording-'.bin2hex(random_bytes(12)).'.wav';

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'Qt widgets', width: 520, height: 420)))->toBeTrue();

        $kit = $toolkitBridge->kit($window)->confirmClose();
        // The widgets scroll inside the window, so the window can take any size the test asks for.
        $root = $kit->column('root', spacing: 6, padding: 8)->scrollView('scroller')->column('body', 6);

        $label = $root->label('lbl', 'Hello Qt');
        $label->setStyle(
            Style::empty()
                ->withMinSize(new Size(120, 24))
                ->withBackground(Color::hex('#223344'))
                ->withCornerRadius(Corners::parse(8)),
        );
        expect($label->native()->text())->toBe('Hello Qt')
            ->and($label->native()->styleSheet())->toContain('background-color');

        $btn = $root->button('btn', 'Tap');
        $input = $root->textInput('inp', 'abc', 'hint');
        $area = $root->textArea('area', 'body');
        $cb = $root->checkbox('cb', 'Accept', true);
        $toggle = $root->toggle('tog', true);
        $tbtn = $root->toggleButton('tbtn', 'Pin', true);
        $seg = $root->segmentedControl('seg', ['A', 'B', 'C'], 1);
        $dd = $root->dropdown('dd', ['One', 'Two'], 1);
        $combo = $root->comboBox('combo', 'val', ['val', 'other']);
        $dp = $root->datepicker('dp', new DateTimeImmutable('2026-12-11'));
        $slider = $root->slider('sl', 0.0, 100.0, 42.0);
        $prog = $root->progressBar('pb', 0.5);
        $spin = $root->spinner('sp', true);
        $sep = $root->separator('sep', true);
        $spacer = $root->spacer('gap');
        $link = $root->link('lnk', 'NASA', 'https://nasa.gov');
        $img = $root->image('img', null);

        $table = $root->table('tbl', [new TableColumn('name', 'Name')], [['name' => 'Alpha'], ['name' => 'Beta']]);
        expect($table->native())->toBeInstanceOf(QTableWidget::class)
            ->and($table->native()->rowCount())->toBe(2);
        $table->setSelectedRow(1);
        expect($table->native()->currentRow())->toBe(1);

        $tree = $root->tree('tree', [new TreeNode('root1', 'Root', [new TreeNode('child1', 'Child')], expanded: true)]);
        $tree->setSelected('root1');
        expect($tree->native())->toBeInstanceOf(QTreeWidget::class)
            ->and($tree->native()->currentItem()?->text(0))->toBe('Root');

        $list = $root->listView('list', [new ListRow('r1', 'First'), new ListRow('r2', 'Second')]);
        expect($list->native())->toBeInstanceOf(QListView::class);

        $cv = $root->collectionView('cv', [new CollectionItem('c1', 'Tile 1'), new CollectionItem('c2', 'Tile 2')]);
        expect($cv->native())->toBeInstanceOf(QListView::class);

        $wv = $root->webView('wv', null);
        expect($wv->native())->toBeInstanceOf(QWebEngineView::class);

        $row = $root->row('r', 4);
        $overlay = $root->overlay('ov');
        $scroll = $root->scrollView('sv');
        $split = $root->splitView('split', true, 0.5);
        $tabs = $root->tabView('tabs', ['First', 'Second'], 0);
        $tabs->label('t1', 'Tab 1');
        $tabs->label('t2', 'Tab 2');
        $grid = $root->grid('grid', 2, 4);
        $flow = $root->flow('flow', 4);
        $fixed = $root->fixed('fixed');

        // Each widget's value, read back from Qt itself.
        expect($btn->native())->toBeInstanceOf(QPushButton::class)
            ->and($btn->native()->text())->toBe('Tap')
            ->and($input->native()->text())->toBe('abc')
            ->and($area->native()->toPlainText())->toBe('body')
            ->and($cb->native()->text())->toBe('Accept')
            ->and($cb->native()->isChecked())->toBeTrue()
            ->and($toggle->native()->isChecked())->toBeTrue()
            ->and($tbtn->native()->isChecked())->toBeTrue()
            ->and($dd->native()->count())->toBe(2)
            ->and($dd->native()->currentIndex())->toBe(1)
            ->and($combo->native()->currentText())->toBe('val')
            ->and($slider->native()->value())->toBe(42)
            ->and($prog->native()->value())->toBe(50)
            ->and($tabs->native()->count())->toBe(2)
            ->and($overlay->native()->layout())->toBeInstanceOf(QGridLayout::class)
            ->and($spacer->native())->toBeInstanceOf(QWidget::class);

        $kit->setTitle('Renamed Qt');
        expect($window->nativeWindow()->windowTitle())->toBe('Renamed Qt');

        // A value set from PHP is not reported back as a person's change.
        $input->setValue('updated');
        $dd->setSelected(0);
        $tabs->setSelected(1);
        $windowBridge->commit(0.05);

        // Placement: a margin is kept around a child, and one that fills up to a most width is held
        // to it at the side its align gives, with its wrapped text whole.
        $placed = $root->column('placed');
        $placed->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withMinSize(new Size(400, 0)));
        $inset = $placed->label('inset', 'Inset');
        $inset->setStyle(Style::empty()->withMargin(new Insets(12, 6, 4, 10)));
        $capped = $placed->label('capped', str_repeat('Wrapped to a width of its own. ', 12));
        $capped->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withAlign(Alignment::parse('center'))->withMaxSize(new Size(200, 0))->withWrap(true));
        $shaped = $placed->overlay('shaped');
        $shaped->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withAspectRatio(4.0));
        $even = $placed->row('even')->setHomogeneous(true);
        $first = $even->label('first', 'A');
        $second = $even->label('second', 'A longer label than the first');
        $cut = $placed->label('cut', str_repeat('Cut to the width it is given. ', 12))->setTruncated(true);
        $windowBridge->commit(0.1);

        $wide = $placed->native()->width();
        $slot = $capped->native()->parentWidget();
        expect($inset->native()->geometry()->x())->toBe(10)
            ->and($inset->native()->geometry()->y())->toBe(12)
            ->and($inset->native()->parentWidget()->width())->toBe($wide)
            ->and($capped->native()->width())->toBe(200)
            ->and(abs($capped->native()->geometry()->x() - intdiv($slot->width() - 200, 2)))->toBeLessThanOrEqual(1)
            ->and($capped->native()->height())->toBeGreaterThan(5 * (int) (new QFontMetricsF($capped->native()->font()))->lineSpacing())
            ->and($shaped->native()->height())->toBe((int) round($shaped->native()->width() / 4.0))
            ->and(abs($first->native()->width() - $second->native()->width()))->toBeLessThanOrEqual(1)
            ->and($cut->text())->toEndWith('given. ')
            ->and($cut->native()->text())->toEndWith('…')
            ->and($cut->native()->width())->toBeLessThanOrEqual($wide);

        // A hidden child's slot is hidden with it, and a margin taken away takes the slot with it.
        $inset->hide();
        expect($inset->native()->parentWidget()->isVisible())->toBeFalse();
        $inset->show();
        $inset->setStyle(Style::empty());
        expect($inset->native()->parentWidget())->toBe($placed->native());

        // A paste with nothing copied leaves the text as it is; what is on the clipboard is not touched.
        if (QApplication::clipboard()->text() === '') {
            QCoreApplication::sendEvent($area->native(), new QKeyEvent(QEvent\Type::KEY_PRESS, Qt\Key::V->value, 0x04000000));
            expect($area->native()->toPlainText())->toBe('body');
        }
        $placed->remove();
        $echoed = array_map(static fn(object $m): string => $m::class, $toolkitBridge->mailbox()->drain());
        expect(array_values(array_intersect($echoed, [TextChanged::class, SelectionChanged::class, RowSelected::class, TabSelected::class])))->toBe([])
            ->and($input->native()->text())->toBe('updated')
            ->and($tabs->native()->currentIndex())->toBe(1);

        // What a person does, raised through Qt's own calls and events. The link is not clicked: that opens a browser.
        // The window's focus may have arrived with the commit above, so its mail is counted from there.
        $early = array_merge($echoed, array_map(static fn(object $m): string => $m::class, $toolkitBridge->mailbox()->drain()));
        $btn->native()->click();
        $cb->native()->click();
        $toggle->native()->click();
        $tbtn->native()->click();
        $input->native()->setText('typed');
        QCoreApplication::sendEvent($input->native(), new QKeyEvent(QEvent\Type::KEY_PRESS, 0x01000004, 0, "\r"));
        $area->native()->setPlainText('typed body');
        $combo->native()->setEditText('free text');
        $segments = array_values(array_filter($seg->native()->children(), static fn(object $c): bool => $c instanceof QPushButton));
        $segments[0]->click();
        $slider->native()->setValue(7);
        $dd->native()->setCurrentIndex(1);
        $dp->native()->setDate(new QDate(2026, 12, 25));
        $table->native()->selectRow(0);
        $tree->native()->setCurrentItem($tree->native()->currentItem()->child(0));
        // An item view is activated by the key its platform uses: Return, and on macOS Cmd+O, which Qt
        // names Ctrl there; Return edits an item on macOS (qabstractitemview.cpp, keyPressEvent).
        $activate = fn () => (PHP_OS_FAMILY === 'Darwin')
            ? new QKeyEvent(QEvent\Type::KEY_PRESS, 0x4f, 0x04000000, 'o')
            : new QKeyEvent(QEvent\Type::KEY_PRESS, 0x01000004, 0, "\r");
        $list->native()->setCurrentIndex($list->native()->model()->index(1, 0));
        QCoreApplication::sendEvent($list->native(), $activate());
        $cv->native()->setCurrentIndex($cv->native()->model()->index(0, 0));
        QCoreApplication::sendEvent($cv->native(), $activate());
        $tabs->native()->setCurrentIndex(0);
        $split->label('left', 'Left');
        $split->label('right', 'Right');
        $windowBridge->commit(0.05);
        $handle = $split->native()->handle(1);
        $device = QPointingDevice::primaryPointingDevice();
        foreach ([[QEvent\Type::MOUSE_BUTTON_PRESS, 2.0, 1, 1], [QEvent\Type::MOUSE_MOVE, 42.0, 0, 1], [QEvent\Type::MOUSE_BUTTON_RELEASE, 42.0, 1, 0]] as [$type, $x, $button, $buttons]) {
            QCoreApplication::sendEvent($handle, new QMouseEvent($type, new QPointF($x, 2.0), new QPointF($x, 2.0), $button, $buttons, 0, $device));
        }
        $window->nativeWindow()->resize(640, 500);
        $window->nativeWindow()->raise();
        $window->nativeWindow()->activateWindow();

        $byPath = [];
        $windowMail = [];
        for ($turn = 0; $turn < 60 && (!in_array(WindowResized::class, $windowMail, true) || !in_array(WindowFocused::class, array_merge($early, $windowMail), true)); $turn++) {
            $windowBridge->commit(0.05);
            foreach ($toolkitBridge->mailbox()->drain() as $m) {
                if (property_exists($m, 'path')) {
                    $byPath[$m->path][] = $m::class;
                } else {
                    $windowMail[] = $m::class;
                }
            }
        }

        expect($byPath[$btn->path()] ?? [])->toBe([ButtonClicked::class])
            ->and($byPath[$input->path()] ?? [])->toBe([TextChanged::class, TextSubmitted::class])
            ->and($input->value())->toBe('typed')
            ->and($byPath[$area->path()] ?? [])->toBe([TextChanged::class])
            ->and($area->value())->toBe('typed body')
            ->and($byPath[$combo->path()] ?? [])->toBe([TextChanged::class])
            ->and($combo->value())->toBe('free text')
            ->and($byPath[$cb->path()] ?? [])->toBe([Toggled::class])
            ->and($cb->isChecked())->toBeFalse()
            ->and($byPath[$toggle->path()] ?? [])->toBe([Toggled::class])
            ->and($byPath[$tbtn->path()] ?? [])->toBe([Toggled::class])
            ->and($byPath[$seg->path()] ?? [])->toBe([SelectionChanged::class])
            ->and($seg->selected())->toBe(0)
            ->and($byPath[$slider->path()] ?? [])->toBe([ValueChanged::class])
            ->and($slider->value())->toBe(7.0)
            ->and($byPath[$dd->path()] ?? [])->toBe([SelectionChanged::class])
            ->and($dd->selected())->toBe(1)
            ->and($byPath[$dp->path()] ?? [])->toBe([DateChanged::class])
            ->and($dp->date()->format('Y-m-d'))->toBe('2026-12-25')
            ->and($byPath[$table->path()] ?? [])->toBe([RowSelected::class])
            ->and($table->selectedRow())->toBe(0)
            ->and($byPath[$tree->path()] ?? [])->toBe([NodeSelected::class])
            ->and($tree->selected())->toBe('child1')
            ->and($byPath[$list->path()] ?? [])->toBe([ItemActivated::class])
            ->and($list->selected())->toBe('r2')
            ->and($byPath[$cv->path()] ?? [])->toBe([ItemActivated::class])
            ->and($byPath[$tabs->path()] ?? [])->toBe([TabSelected::class])
            ->and($tabs->selected())->toBe(0)
            ->and($byPath[$split->path()] ?? [])->toContain(SplitMoved::class)
            ->and($windowMail)->toContain(WindowResized::class)
            ->and($window->nativeWindow()->isActiveWindow())->toBeTrue()
            ->and($window->focused())->toBeTrue()
            ->and(array_merge($early, $windowMail))->toContain(WindowFocused::class);

        // The window is asked to close through Qt; the kit refuses and says so.
        $window->nativeWindow()->close();
        $windowBridge->commit(0.05);
        expect(array_map(static fn(object $m): string => $m::class, $toolkitBridge->mailbox()->drain()))->toContain(WindowCloseRequested::class)
            ->and($window->status())->toBe(ProvisioningStatus::HYBRID);

        // A video and a recording, muted, play with their controls to the end. The video is paused with
        // the button a person would press, and moved with the slider.
        file_put_contents($recording, 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            .'data'.pack('V', 16000).str_repeat("\0", 16000));

        $media = $root->column('media', spacing: 6);
        $video = $media->video('clip', dirname(__DIR__).'/Fixtures/red-then-blue.mp4');
        $video->setMuted(true)->setControls(true)->play();
        $audio = $media->audio('talk', $recording);
        expect($audio->native()->isVisible())->toBeFalse();
        $audio->setMuted(true)->setControls(true)->play();
        $missing = $media->video('missing', '/no/such/film.mp4');

        $heard = [];
        $until = static function (object $widget, string $class) use ($windowBridge, $toolkitBridge, &$heard): void {
            for ($turn = 0; $turn < 500 && !in_array($class, $heard[$widget->path()] ?? [], true); $turn++) {
                $windowBridge->commit(0.02);
                foreach ($toolkitBridge->mailbox()->drain() as $m) {
                    $heard[$m->path ?? ''][] = $m::class;
                }
            }
        };
        $until($video, VideoPlaying::class);
        // The length can come a moment after it begins to play.
        for ($turn = 0; $turn < 500 && is_null($video->duration()); $turn++) {
            $windowBridge->commit(0.02);
        }
        $bar = array_values(array_filter($video->native()->children(), static fn(object $c): bool => $c::class === QWidget::class))[0];
        $play = array_values(array_filter($bar->children(), static fn(object $c): bool => $c instanceof QToolButton))[0];
        $place = array_values(array_filter($bar->children(), static fn(object $c): bool => $c instanceof QSlider))[0];
        $play->click();
        $until($video, VideoPaused::class);
        expect($video->isPlaying())->toBeFalse()
            ->and($video->duration())->toBe(1.0)
            ->and($video->native()->height())->toBe(180 + $bar->height())
            ->and($audio->native()->isVisible())->toBeTrue();
        $place->setValue(500);
        $play->click();
        $until($video, VideoEnded::class);
        $until($audio, AudioEnded::class);

        expect($heard[$video->path()])->toBe([VideoPlaying::class, VideoPaused::class, VideoPlaying::class, VideoEnded::class])
            ->and($heard[$audio->path()])->toBe([AudioPlaying::class, AudioEnded::class])
            ->and($heard[$missing->path()])->toBe([VideoFailed::class]);

        $window->close();
        expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
        if (is_file($recording)) {
            unlink($recording);
        }
    }
});
