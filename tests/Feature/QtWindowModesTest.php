<?php

use Psr\Log\NullLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\ListsDisplays;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * ONE real window in the whole file, run alone: it is taken into Qt's full screen, which the window
 * system carries out as a bare window over a whole display. A machine whose window system does not carry out
 * a full screen, as a virtual display with no window manager does not, cannot run it.
 *
 * Nothing here assumes which displays there are: the display is the one Qt says the window is on,
 * and each size the window is expected to reach is read from Qt.
 */
it('lists the displays, takes a staged window over one borderless and full screen, and brings it back to the size it had', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]]]));
    $app->registerInstance('log', new NullLogger());
    $loop = LoopRuntime::standalone()->loop();
    $app->registerInstance('event-loop', $loop);

    $bridge = new QtWindowBridge($app);
    $bridge->bringOnline();
    $loop->resource('library', $bridge->factoryResource($loop->descriptor()));

    // The loop is turned until something is true. The seconds are only so a test that never gets there ends.
    $until = static function (Closure $met, float $seconds = 8.0) use ($loop): bool {
        $end = microtime(true) + $seconds;
        $loop->until(static fn (): bool => $met() || microtime(true) > $end);

        return $met();
    };

    try {
        $window = $bridge->window('main');
        $window->queueSurface($surface = new ShaderSurface('vulkan'))->stage(new WindowOptions(title: 'Qt modes', width: 480, height: 320));
        $changes = [];
        $window->onModeChanged(function (WindowMode $mode) use (&$changes): void {
            $changes[] = $mode;
        });

        expect($bridge)->toBeInstanceOf(ListsDisplays::class)
            ->and($window)->toBeInstanceOf(ChangesWindowMode::class)
            ->and($window->mode())->toBe(WindowMode::WINDOWED);

        $until(fn (): bool => $surface->drawable());
        $display = $bridge->displayOf($window);

        expect($display)->toBeInstanceOf(Display::class)
            ->and(array_map(fn (Display $listed) => $listed->id, $bridge->displays()))->toContain($display->id);

        $windowed = $surface->geometry();
        $whole = [(int) round($display->width * $display->scale), (int) round($display->height * $display->scale)];
        $covers = fn (): bool => [$surface->geometry()->width, $surface->geometry()->height] === $whole;
        $restored = fn (): bool => $surface->geometry() == $windowed;

        // Borderless is Qt's full screen, a bare window over the whole display: the surface is the display's size.
        expect($window->setMode(WindowMode::BORDERLESS))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::BORDERLESS && $covers()))->toBeTrue()
            ->and($window->resize(400, 300))->toBeFalse();

        // Asked for full screen from there, it is over the display already: only the mode it answers changes.
        expect($window->setMode(WindowMode::FULL_SCREEN))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::FULL_SCREEN))->toBeTrue()
            ->and($covers())->toBeTrue();

        // And a window again, as large as it was.
        expect($window->setMode(WindowMode::WINDOWED))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::WINDOWED && $restored()))->toBeTrue();

        // Asked out of full screen in the same turn it was asked in: it ends as a window, the size it was.
        expect($window->setMode(WindowMode::FULL_SCREEN))->toBeTrue()
            ->and($window->setMode(WindowMode::WINDOWED))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::WINDOWED && $restored()))->toBeTrue();

        // Resized from code while it is a window.
        expect($window->resize(400, 300))->toBeTrue()
            ->and($until(fn (): bool => $surface->geometry()->width === (int) round(400 * $display->scale)))->toBeTrue()
            ->and(array_slice($changes, 0, 3))->toBe([WindowMode::BORDERLESS, WindowMode::FULL_SCREEN, WindowMode::WINDOWED]);
    } finally {
        $loop->forget('library');
        $bridge->window('main')->close();
        $bridge->takeOffline();
    }
});
