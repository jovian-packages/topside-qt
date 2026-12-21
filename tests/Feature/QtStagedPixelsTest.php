<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * ONE real window in the whole file, staged by its one test, which asserts everything on it.
 */

beforeEach(function () {
    $this->buffers = [];
});

/**
 * A painter's frame: $pixel in every pixel of memory ext-posi holds, at a pitch wider than its rows,
 * and the rectangles it repainted.
 */
function qtStagedPainted(SurfaceGeometry $geometry, string $pixel): PaintsMemory
{
    $pitch = ($geometry->width + 8) * 4;
    $address = posi_mem_alloc($pitch * $geometry->height);
    posi_mem_write($address, str_repeat($pixel, intdiv($pitch * $geometry->height, 4)), 0);
    test()->buffers = [...test()->buffers, $address];

    return new class ($address, $pitch, $geometry) implements PaintsMemory {
        /** @var list<Rect> */
        public array $changed = [];

        public function __construct(private int $address, private int $pitch, private SurfaceGeometry $geometry) {}

        public function memory(): ?PixelMemory
        {
            return new PixelMemory($this->address, $this->pitch);
        }

        public function geometry(): ?SurfaceGeometry
        {
            return $this->geometry;
        }

        public function formats(): array
        {
            return [PixelFormat::ARGB8888];
        }

        public function repainted(): array
        {
            return $this->changed;
        }
    };
}

it('stages a window for a pixel surface on a painted widget that fills it, shows the frames it is handed by their changed rectangles, follows a resize, and turns a close and Quit into its close request', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]]]));
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app->registerInstance('log', $log);

    $bridge = new QtWindowBridge($app);
    $bridge->bringOnline();

    try {
        $surface = new PixelSurface();
        $window = $bridge->window('main');
        $closeRequests = 0;
        $window->onCloseRequested(function () use (&$closeRequests): void {
            $closeRequests++;
        });

        expect($window->queueSurface($surface)->stage(new WindowOptions(title: 'Qt stage', width: 480, height: 360))->status())
            ->toBe(ProvisioningStatus::STAGED, implode(' ', $log->records));

        // The painted widget is the whole of the window: no stage, no margins around it.
        $painted = $window->painted();
        $native = $painted?->window();

        expect($painted)->toBeInstanceOf(QPaintWidget::class)
            ->and($native?->isVisible())->toBeTrue()
            ->and($native->layout()->count())->toBe(1)
            ->and($surface->host())->toBe($window);

        for ($turn = 0; $turn < 80 && !$window->drawable(); $turn++) {
            $bridge->commit(0.02);
        }

        $scale = $painted->devicePixelRatioF();

        expect($window->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
            ->and([$painted->width(), $painted->height()])->toBe([$native->width(), $native->height()])
            ->and($surface->geometry()->format)->toBe(PixelFormat::ARGB8888)
            ->and($surface->geometry()->scale)->toBe($scale)
            ->and([$surface->geometry()->width, $surface->geometry()->height])->toBe([(int) round($painted->width() * $scale), (int) round($painted->height() * $scale)])
            ->and($surface->backing()->memory)->toBeNull()
            ->and($surface->backing()->handle)->toBeNull();

        // A whole frame is copied into the window's own image. A frame that repainted one rectangle
        // changes only the pixels under it.
        $frame = qtStagedPainted($surface->geometry(), "\x40\x80\xC0\xFF");

        expect($surface->present($frame))->toBeTrue(implode(' ', $log->records));
        $shown = $window->frame();

        expect([$shown->width(), $shown->height()])->toBe([$surface->geometry()->width, $surface->geometry()->height])
            ->and($shown->pixel(0, 0))->toBe(0xFFC08040)
            ->and($shown->pixel($shown->width() - 1, $shown->height() - 1))->toBe(0xFFC08040);

        $patch = qtStagedPainted($surface->geometry(), "\x10\x20\x30\xFF");
        $patch->changed = [new Rect(8.5, 8.5, 32.0, 16.0)];

        expect($surface->present($patch))->toBeTrue(implode(' ', $log->records))
            ->and($window->frame())->toBe($shown)
            ->and($shown->pixel(8, 8))->toBe(0xFF302010)
            ->and($shown->pixel(40, 24))->toBe(0xFF302010)
            ->and($shown->pixel(7, 8))->toBe(0xFFC08040)
            ->and($shown->pixel(41, 25))->toBe(0xFFC08040);

        // The title can be changed once the window is staged.
        $window->setTitle('Qt stage, retitled');
        expect($native->windowTitle())->toBe('Qt stage, retitled');

        // The window grows: the surface is reshaped, a frame painted at the old size is refused, and one
        // at the new size is copied whole at the new size.
        $before = $surface->generation();
        $native->resize(640, 480);

        for ($turn = 0; $turn < 80 && $surface->generation() === $before; $turn++) {
            $bridge->commit(0.02);
        }

        expect($surface->generation())->toBeGreaterThan($before)
            ->and([$surface->geometry()->width, $surface->geometry()->height])->toBe([(int) round($painted->width() * $scale), (int) round($painted->height() * $scale)])
            ->and($surface->present($frame))->toBeFalse()
            ->and($window->frame())->toBe($shown);

        $grown = qtStagedPainted($surface->geometry(), "\x40\x80\xC0\xFF");

        expect($surface->present($grown))->toBeTrue(implode(' ', $log->records))
            ->and([$window->frame()->width(), $window->frame()->height()])->toBe([$surface->geometry()->width, $surface->geometry()->height]);

        // Closing the window from the window system raises its close request, and so does a Quit sent to
        // the application, which Qt answers by closing each window; the window stays staged for both.
        $native->close();
        $bridge->commit(0.02);

        expect($closeRequests)->toBe(1)
            ->and($window->status())->toBe(ProvisioningStatus::STAGED);

        $quit = new QEvent(QEvent\Type::QUIT);
        QCoreApplication::sendEvent(QCoreApplication::instance(), $quit);

        expect($closeRequests)->toBe(2)
            ->and($quit->isAccepted())->toBeFalse()
            ->and($window->status())->toBe(ProvisioningStatus::STAGED);

        // A close request answered by closing the window, as the stage shell answers it, closes it even
        // from inside the close a Quit makes, and with every window closed the Quit goes ahead. Events are
        // still handled after it. Closing detaches the surface, which stays queued for the next stage, and
        // lets go of the frame.
        $window->onCloseRequested(fn () => $window->close());
        $quit = new QEvent(QEvent\Type::QUIT);
        QCoreApplication::sendEvent(QCoreApplication::instance(), $quit);
        $handled = false;
        QTimer::singleShot(0, function () use (&$handled): void {
            $handled = true;
        });
        $bridge->commit(0.02);

        expect($closeRequests)->toBe(3)
            ->and($quit->isAccepted())->toBeTrue()
            ->and($handled)->toBeTrue()
            ->and($native->isVisible())->toBeFalse()
            ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
            ->and($window->painted())->toBeNull()
            ->and($window->frame())->toBeNull()
            ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
            ->and($window->drawingSurface())->toBe($surface)
            ->and(implode(' ', $log->records))->not->toContain('showed no frame');
    } finally {
        $bridge->window('main')->close();
        $bridge->takeOffline();

        foreach ($this->buffers as $address) {
            posi_mem_free($address);
        }
    }
});
