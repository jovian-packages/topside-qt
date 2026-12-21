<?php

use Psr\Log\AbstractLogger;
use Surface\Input\Input;
use Surface\Input\InputManager;
use Voyager\Config\Repository;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\ResourceRegistry;
use QEvent\Type;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\Mail\KeyPressed;
use Surface\Contracts\Input\Mail\KeyReleased;
use Surface\Contracts\Input\Mail\TextEntered;
use Surface\Contracts\Input\Mail\PointerPressed;
use Surface\Contracts\Input\Mail\PointerScrolled;
use Surface\Contracts\Input\Mail\PointerReleased;
use Surface\Contracts\Windowing\WindowOptions;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Qt\Input\QtInput;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * One real window in the whole file: the first test stages it and asserts everything on it. The other
 * test opens none.
 */

/**
 * A bridge over an application with config, a logger that keeps what it is given, an event loop that
 * keeps what is posted to it, and topside's input manager holding Qt's driver.
 */
function inputQtBridge(array $input = []): QtWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([
        'ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]],
        'input' => $input,
    ]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });

    $registry = new ResourceRegistry();
    $app->registerInstance('event-loop', test()->loop = new EventLoop(
        $registry,
        new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000),
        new GuzzlePromiseEngine(),
    ));

    test()->posted = [];
    $bridge = test()->bridge = new QtWindowBridge($app);
    $bridge->bringOnline();
    Input::make($app);
    $app->registerSingleton(InputManager::class, fn () => new InputManager($app));
    $app->make(InputManager::class)->extend('qt', fn () => new QtInput($bridge));

    return $bridge;
}

/**
 * @return list<object>
 */
function qtMail(string $class): array
{
    test()->posted = [...test()->posted, ...test()->loop->registry->mail()];

    return array_values(array_filter(test()->posted, fn (object $mail): bool => $mail instanceof $class));
}

afterEach(function () {
    Input::close();
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('reads the keys, text and mouse that reach a staged Qt window, and lets each go on to Qt', function () {
    $bridge = inputQtBridge();
    $window = $bridge->window('main')->queueSurface(new PixelSurface())->stage(new WindowOptions(width: 320, height: 240));
    $bridge->commit();
    // A window staged for a pixel surface is filled by its painted widget, so its keys and mouse reach
    // the window's own QWindow.
    $stage = $window->painted()->window()->windowHandle();

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and(Input::watch($window))->toBeTrue()
        ->and(Input::textEntry('main', true))->toBeTrue();

    // An event made in PHP carries no native code: on Linux its key is named from Qt's key, and on
    // macOS from virtual key 0, which is the A key's. The A key is named the same either way.
    $shift = 0x02000000;
    QCoreApplication::sendEvent($stage, new QKeyEvent(Type::KEY_PRESS, Qt\Key::A->value, $shift, 'A'));

    expect(Input::keyboard('main')->held(Key::KEY_A))->toBeTrue()
        ->and(qtMail(KeyPressed::class))->toEqual([new KeyPressed('main', Key::KEY_A, new Modifiers(shift: true), false)])
        ->and(qtMail(TextEntered::class))->toEqual([new TextEntered('main', 'A')]);
    test()->posted = [];

    // A held key's repeat comes as a release and a press, both marked auto-repeat.
    QCoreApplication::sendEvent($stage, new QKeyEvent(Type::KEY_RELEASE, Qt\Key::A->value, $shift, 'A', true));
    QCoreApplication::sendEvent($stage, new QKeyEvent(Type::KEY_PRESS, Qt\Key::A->value, $shift, 'A', true));

    expect(qtMail(KeyReleased::class))->toBe([])
        ->and(qtMail(KeyPressed::class)[0]->repeat)->toBeTrue();

    QCoreApplication::sendEvent($stage, new QKeyEvent(Type::KEY_RELEASE, Qt\Key::A->value, 0));

    expect(qtMail(KeyReleased::class))->toEqual([new KeyReleased('main', Key::KEY_A, new Modifiers())]);

    $device = QPointingDevice::primaryPointingDevice();
    $at = new QPointF(40.5, 20.0);
    QCoreApplication::sendEvent($stage, new QMouseEvent(Type::MOUSE_BUTTON_PRESS, $at, $at, 0x08, 0x08, 0, $device));
    QCoreApplication::sendEvent($stage, new QMouseEvent(Type::MOUSE_BUTTON_RELEASE, $at, $at, 0x08, 0, 0, $device));
    QCoreApplication::sendEvent($stage, new QWheelEvent($at, $at, new QPoint(0, 0), new QPoint(120, -240), 0, 0,
        Qt\ScrollPhase::NO_SCROLL_PHASE, false, Qt\MouseEventSource::MOUSE_EVENT_NOT_SYNTHESIZED, $device));

    expect(qtMail(PointerPressed::class))->toEqual([new PointerPressed('main', PointerButton::BACK, 40.5, 20.0)])
        ->and(qtMail(PointerReleased::class))->toEqual([new PointerReleased('main', PointerButton::BACK, 40.5, 20.0)])
        ->and(qtMail(PointerScrolled::class))->toEqual([new PointerScrolled('main', -1.0, -2.0, false)]);

    // With text entry off, a press's text reaches nobody.
    expect(Input::textEntry('main', false))->toBeTrue();
    QCoreApplication::sendEvent($stage, new QKeyEvent(Type::KEY_PRESS, Qt\Key::X->value, 0, 'x'));

    expect(qtMail(TextEntered::class))->toHaveCount(1);

    $window->close();

    expect(Input::keyboard('main'))->toBeNull();
});

it('refuses to watch the machine\'s keys, which Qt reports only for its own windows', function () {
    inputQtBridge(['keyboard' => ['default' => 'qt']]);

    expect(Input::watchMachine())->toBeFalse()
        ->and($this->log->records)->toContain("Qt did not watch the machine's keys: Qt reports them only for its own windows.");
});
