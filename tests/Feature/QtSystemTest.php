<?php

use Psr\Log\NullLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * What a window asks of the system: one real window in the whole file.
 */

it('answers a window for the system it runs on', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $sheet = tempnam(sys_get_temp_dir(), 'qss');
    file_put_contents($sheet, 'QLabel { padding-left: 7px; }');
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']], 'stylesheet' => $sheet]]]]));
    $app->registerInstance('log', new NullLogger());
    $windows = new QtWindowBridge($app);
    $windows->bringOnline();
    $toolkit = new QtToolkitBridge($app);
    $api = $toolkit->api();

    try {
        $window = $windows->window('main');
        expect($window->open(new WindowOptions(title: 'System', width: 320, height: 240)))->toBeTrue();
        $kit = $toolkit->kit($window);
        $root = $kit->column('root');
        $root->label('said', 'Said');
        expect($window->nativeWindow()->styleSheet())->toBe('QLabel { padding-left: 7px; }');

        // Light and dark, heard as they change.
        $own = $api->shownAppearance($window);
        $heard = 0;
        $api->applyAppearance($window, Appearance::LIGHT);
        $api->watchAppearance($window, function () use (&$heard): void {
            $heard++;
        });
        $ink = fn (): int => QApplication::palette()->color(QPalette\ColorRole::WINDOW_TEXT)->green();
        expect($ink())->toBeLessThan(128)
            ->and($api->applyAppearance($window, Appearance::DARK))->toBeTrue()
            ->and($api->shownAppearance($window))->toBe(Appearance::DARK)
            ->and($ink())->toBeGreaterThan(128)
            ->and($heard)->toBe(1);
        $api->watchAppearance($window, null);
        $api->applyAppearance($window, Appearance::LIGHT);
        expect($api->shownAppearance($window))->toBe(Appearance::LIGHT)
            ->and($heard)->toBe(1)
            ->and($api->applyAppearance($window, Appearance::SYSTEM))->toBeTrue()
            ->and($api->shownAppearance($window))->toBe($own);

        expect($api->bringForward($window))->toBeTrue();

        // What the open dialog can be asked for.
        expect($api->canOpen(new OpenRequest()))->toBeTrue()
            ->and($api->canOpen(new OpenRequest(several: true)))->toBeTrue()
            ->and($api->canOpen(new OpenRequest(choose: OpenKind::FOLDERS)))->toBeTrue()
            ->and($api->canOpen(new OpenRequest(choose: OpenKind::FOLDERS, several: true)))->toBeFalse()
            ->and($api->canOpen(new OpenRequest(choose: OpenKind::EITHER)))->toBeFalse();

        // The fields asked for, in the order the locale has them.
        expect($api->datePattern('yMd'))->toMatch('/y/')->toMatch('/M/')->toMatch('/d/')
            ->and($api->datePattern('jm'))->toMatch('/[hH].*mm/');

        // A clipboard is the person's: written where the test has a display of its own.
        if (PHP_OS_FAMILY === 'Linux') {
            expect($api->clipboard()->writeText('größer 1'))->toBeTrue()
                ->and($api->clipboard()->readText())->toBe('größer 1');
        }

        // What goes to the trash is gone from where it was, and what cannot go says why.
        expect($api->trash()->available())->toBeTrue()
            ->and($api->trash()->put(sys_get_temp_dir().'/no-such-file-'.uniqid()))->toBeString()->not->toBe('');

        // Files reach the primitive that accepts them, are left where they are, and reach it no more once it does not.
        $area = $root->column('area');
        $area->acceptFiles();
        $kit->mailbox()->drain();
        $files = new QMimeData();
        $files->setUrls([QUrl::fromLocalFile('/tmp/left'), new QUrl('https://example.org/x'), QUrl::fromLocalFile('/tmp/right side')]);
        $all = Qt\DropAction::COPY_ACTION->value | Qt\DropAction::MOVE_ACTION->value;
        $mail = fn (): array => array_map(fn (object $mail): array => [new ReflectionClass($mail)->getShortName(), $mail->count ?? $mail->paths ?? null], $kit->mailbox()->drain());
        $send = function (QEvent $event) use ($area): QEvent {
            QCoreApplication::sendEvent($area->native(), $event);

            return $event;
        };
        $enter = $send(new QDragEnterEvent(new QPoint(4, 5), $all, $files, 0, 0));
        $move = $send(new QDragMoveEvent(new QPoint(6, 7), $all, $files, 0, 0));
        $drop = new QDropEvent(new QPointF(8.0, 9.0), $all, $files, 0, 0);
        $drop->setDropAction(Qt\DropAction::MOVE_ACTION);
        $send($drop);
        expect($enter->isAccepted())->toBeTrue()->and($move->isAccepted())->toBeTrue()->and($drop->isAccepted())->toBeTrue()
            ->and($drop->dropAction())->toBe(Qt\DropAction::COPY_ACTION)
            ->and($mail())->toBe([['FileDragEntered', 2], ['FileDragMoved', 2], ['FilesDropped', ['/tmp/left', '/tmp/right side']]]);

        $send(new QDragEnterEvent(new QPoint(4, 5), $all, $files, 0, 0));
        $send(new QDragLeaveEvent());
        expect($mail())->toBe([['FileDragEntered', 2], ['FileDragLeft', null]]);

        $words = new QMimeData();
        expect($send(new QDragEnterEvent(new QPoint(4, 5), $all, $words, 0, 0))->isAccepted())->toBeFalse();
        $area->acceptFiles(false);
        $send(new QDragEnterEvent(new QPoint(4, 5), $all, $files, 0, 0));
        expect($mail())->toBe([]);
    } finally {
        $windows->takeOffline();
        unlink($sheet);
    }
});
