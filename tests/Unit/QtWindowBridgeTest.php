<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/**
 * An application holding only config and a logger that keeps what it is given.
 */
function qtApp(array $config = []): RenderedInstance
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('log', new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
        }
    });

    return $app;
}

function qtBridge(): QtWindowBridge
{
    return new QtWindowBridge(qtApp([
        'ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]],
    ]));
}

afterEach(function () {
    qtBridge()->takeOffline();
});

it('brings the qt library online with bringOnline()', function() {
    $bridge = qtBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and(QCoreApplication::instance())->toBeInstanceOf(QApplication::class);

    $bridge->takeOffline();
});

it('takes the qt library offline with takeOffline()', function() {
    $bridge = qtBridge();
    $bridge->bringOnline();

    expect($bridge->takeOffline())->toBeTrue()
        ->and(QCoreApplication::instance())->toBeNull();
});

it('returns true when calling bringOnline() when calling it a second time after the first bringOnline() returns true.', function() {
    $bridge = qtBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->bringOnline())->toBeTrue();

    $bridge->takeOffline();
});

it('returns true when calling takeOffline() when calling it a second time after the first takeOffline() returns true.', function() {
    $bridge = qtBridge();
    $bridge->bringOnline();

    expect($bridge->takeOffline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue();
});

it('returns true when going online, coming offline then back online.', function() {
    $bridge = qtBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue()
        ->and($bridge->bringOnline())->toBeTrue()
        ->and(QCoreApplication::instance())->toBeInstanceOf(QApplication::class);

    $bridge->takeOffline();
});

it('answers online from a second bridge once the first brought the library online', function() {
    $first = qtBridge();
    $second = qtBridge();
    $first->bringOnline();

    expect($second->bringOnline())->toBeTrue()
        ->and($second->takeOffline())->toBeTrue()
        ->and($first->takeOffline())->toBeTrue();
});

it('tells the desktop the application\'s own id, by which it finds the launcher of its windows', function() {
    $bridge = new QtWindowBridge(qtApp([
        'app' => ['id' => 'org.example.preview'],
        'ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]],
    ]));

    expect($bridge->bringOnline())->toBeTrue()
        ->and(QApplication::applicationName())->toBe('org.example.preview')
        ->and(QApplication::desktopFileName())->toBe('org.example.preview');
});
