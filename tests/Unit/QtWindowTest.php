<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Qt\Windowing\QtWindow;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * One real window in the whole file: one test stages it and asserts everything on it. The other tests
 * hand out windows without making one, or are refused before one is made.
 */

/**
 * An online bridge over an application holding only config and a logger that keeps what it is given.
 */
function onlineQtBridge(): QtWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]]]));
    $app->registerInstance('log', new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
        }
    });

    $bridge = new QtWindowBridge($app);
    $bridge->bringOnline();

    return test()->bridge = $bridge;
}

/**
 * The library's own window behind one of the package's windows.
 */
function qtNative(QtWindow $window): mixed
{
    return (fn() => $this->window)->call($window);
}

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('hands out an unprovisioned mixed function window', function() {
    $window = onlineQtBridge()->window('main');

    expect($window)->toBeInstanceOf(QtWindow::class)
        ->and($window)->toBeInstanceOf(MixedFunctionWindow::class)
        ->and($window->name)->toBe('main')
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});

it('hands out the same window for the same name', function() {
    $bridge = onlineQtBridge();

    expect($bridge->window('main'))->toBe($bridge->window('main'))
        ->and($bridge->window('main'))->not->toBe($bridge->window('second'));
});

it('stages one window, keeps it staged when asked to stage or open it again, and closes it', function() {
    $bridge = onlineQtBridge();
    $window = $bridge->window('main');

    expect($window->stage(new WindowOptions(title: 'staged by test', width: 320, height: 240)))->toBe($window)
        ->and($window->status())->toBe(ProvisioningStatus::STAGED);

    $native = qtNative($window);

    expect($native->isVisible())->toBeTrue()
        ->and($native->windowTitle())->toBe('staged by test')
        ->and($native->width())->toBe(320)
        ->and($native->height())->toBe(240)
        ->and($native->windowFlags() & Qt\WindowType::FRAMELESS_WINDOW_HINT->value)->toBe(0);

    expect($window->open())->toBeFalse()
        ->and($window->stage()->status())->toBe(ProvisioningStatus::STAGED)
        ->and(qtNative($window))->toBe($native)
        ->and($bridge->takeOffline())->toBeFalse()
        ->and($bridge->online())->toBeTrue();

    expect($window->close())->toBe($window)
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and(qtNative($window))->toBeNull()
        ->and(!$native->isVisible())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue();
});

it('refuses a size that is not positive', function() {
    $window = onlineQtBridge()->window('main');

    expect($window->stage(new WindowOptions(width: 0))->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->open(new WindowOptions(height: -1)))->toBeFalse()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and(qtNative($window))->toBeNull();
});

it('refuses to stage or open a window while the library is offline', function() {
    $bridge = onlineQtBridge();
    $bridge->takeOffline();
    $window = $bridge->window('main');

    expect($window->stage()->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->open())->toBeFalse()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and(qtNative($window))->toBeNull();
});
