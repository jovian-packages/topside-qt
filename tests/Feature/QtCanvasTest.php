<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Jovian\UIToolkits\Qt\UI\QtCanvas;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it.
 */

/**
 * Pixels painted at $geometry, as a painter that paints into memory answers for them: $pixel in
 * every pixel, in memory ext-posi allocates for the test. $changed is what the last frame repainted.
 */
function paintedFrame(SurfaceGeometry $geometry, string $pixel): PaintsMemory
{
    $pitch = $geometry->width * 4;
    $address = posi_mem_alloc($pitch * $geometry->height);
    posi_mem_write($address, str_repeat($pixel, $geometry->width * $geometry->height));

    return new class ($address, $pitch, $geometry) implements PaintsMemory {
        /** @var list<Rect> */
        public array $changed = [];

        public function __construct(public readonly int $address, private readonly int $pitch, private readonly SurfaceGeometry $geometry) {}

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

it('hosts a shader surface on a QWindow in a container and a pixel surface on a painted widget that shows the pixels it is handed, keeps them in line with their widgets, and lets them go', function () {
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

    $windowBridge = new QtWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new QtToolkitBridge($app);
    $frames = [];

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'Qt canvas', width: 480, height: 360)))->toBeTrue();

        $kind = match (QGuiApplication::platformName()) {
            'cocoa' => NativeHandleKind::COCOA_VIEW,
            'wayland' => NativeHandleKind::WAYLAND_SURFACE,
            default => NativeHandleKind::X11_WINDOW,
        };

        $kit = $toolkitBridge->kit($window);
        $root = $kit->column('root');
        $fill = Style::empty()->withFill(Fill::BOTH);

        // A shader surface naming a graphics API: its stage is made with that API's surface type.
        $shader = new ShaderSurface('opengl');
        /** @var QtCanvas $canvas */
        $canvas = $root->canvas('stage', $shader);
        $canvas->setStyle($fill);

        // A pixel surface beside it, on a widget Qt paints itself.
        $pixel = new PixelSurface();
        /** @var QtCanvas $picture */
        $picture = $root->canvas('picture', $pixel);
        $picture->setStyle($fill);

        expect($canvas)->toBeInstanceOf(QtCanvas::class)
            ->and($canvas->stage())->toBeInstanceOf(QWindow::class)
            ->and($canvas->stage()->surfaceType())->toBe(QSurface\SurfaceType::OPEN_GL_SURFACE)
            ->and($shader->host())->toBe($canvas)
            ->and($shader->status())->toBe(AttachmentStatus::DETACHED)
            ->and($picture->stage())->toBeNull()
            ->and($picture->native())->toBeInstanceOf(QPaintWidget::class)
            ->and($pixel->host())->toBe($picture);

        $mail = [];
        for ($turn = 0; $turn < 80 && !($canvas->drawable() && $picture->drawable()); $turn++) {
            $windowBridge->commit(0.02);
            array_push($mail, ...$toolkitBridge->mailbox()->drain());
        }

        $stage = $canvas->stage();
        // On Wayland a window's id is not its surface: the handle is the wl_surface Qt's interface gives.
        $native = static fn (): int => ($kind == NativeHandleKind::WAYLAND_SURFACE)
            ? (int) $stage->nativeInterface('QNativeInterface\\Private\\QWaylandWindow')?->surface()
            : $stage->winId();
        $geometry = $shader->geometry();
        $handle = $shader->backing()?->handle;
        $attached = array_values(array_filter($mail, static fn (object $m): bool => $m instanceof CanvasAttached));

        expect($canvas->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($shader->status())->toBe(AttachmentStatus::ATTACHED)
            ->and($geometry->scale)->toBe($stage->devicePixelRatio())
            ->and([$geometry->width, $geometry->height])->toBe([(int) round($stage->width() * $geometry->scale), (int) round($stage->height() * $geometry->scale)])
            ->and($geometry->format)->toBeNull()
            ->and($handle->kind)->toBe($kind)
            ->and($handle->address)->not->toBe(0)
            ->and($handle->address)->toBe($native())
            ->and($handle->display != 0)->toBe($kind != NativeHandleKind::COCOA_VIEW)
            ->and($shader->backing()->memory)->toBeNull()
            ->and(array_map(static fn (CanvasAttached $m): string => $m->path, $attached))->toEqualCanonicalizing(['root.stage', 'root.picture']);

        $label = $picture->native();
        $scale = $label->devicePixelRatioF();

        expect($picture->drawable())->toBeTrue(implode(' ', $log->records))
            ->and([$pixel->geometry()->width, $pixel->geometry()->height])->toBe([(int) round($label->width() * $scale), (int) round($label->height() * $scale)])
            ->and($pixel->geometry()->format)->toBe(PixelFormat::ARGB8888)
            ->and($pixel->backing()->handle)->toBeNull()
            ->and($pixel->backing()->memory)->toBeNull()
            ->and($picture->frame())->toBeNull();

        // Painted pixels are copied whole into the canvas's frame, the size of the surface, read as
        // Qt's ARGB32_Premultiplied.
        $frames[] = $frame = paintedFrame($pixel->geometry(), "\x40\x80\xC0\xFF");

        expect($pixel->present($frame))->toBeTrue(implode(' ', $log->records));
        $shown = $picture->frame();

        expect($shown)->toBeInstanceOf(QImage::class)
            ->and([$shown->width(), $shown->height()])->toBe([$pixel->geometry()->width, $pixel->geometry()->height])
            ->and($shown->pixel(0, 0))->toBe(0xFFC08040);

        // A frame that repainted one rectangle changes the canvas's frame there alone, with the
        // rectangle widened to the pixels it touches.
        $frames[] = $next = paintedFrame($pixel->geometry(), "\x10\x20\x30\xFF");
        $next->changed = [new Rect(8.5, 8.5, 32.0, 16.0)];

        expect($pixel->present($next))->toBeTrue(implode(' ', $log->records))
            ->and($picture->frame())->toBe($shown)
            ->and($shown->pixel(8, 8))->toBe(0xFF302010)
            ->and($shown->pixel(40, 24))->toBe(0xFF302010)
            ->and($shown->pixel(7, 8))->toBe(0xFFC08040)
            ->and($shown->pixel(41, 25))->toBe(0xFFC08040);

        // The window grows: each surface is reshaped the turn its widget is, and each canvas says so.
        $before = $shader->generation();
        $window->nativeWindow()->resize(640, 500);

        $mail = [];
        for ($turn = 0; $turn < 80 && $shader->geometry()->width == $geometry->width; $turn++) {
            $windowBridge->commit(0.05);
            array_push($mail, ...$toolkitBridge->mailbox()->drain());
        }

        $resized = array_values(array_filter($mail, static fn (object $m): bool => ($m instanceof CanvasResized) && ($m->uuid == $canvas->uuid())));

        expect($shader->generation())->toBeGreaterThan($before)
            ->and($shader->geometry()->width)->toBeGreaterThan($geometry->width)
            ->and([$shader->geometry()->width, $shader->geometry()->height])->toBe([(int) round($stage->width() * $geometry->scale), (int) round($stage->height() * $geometry->scale)])
            ->and($shader->backing()->handle->address)->toBe($native())
            ->and($pixel->geometry()->width)->toBe((int) round($label->width() * $scale))
            ->and($resized)->not->toBeEmpty()
            ->and([end($resized)->width, end($resized)->height])->toBe([$shader->geometry()->width, $shader->geometry()->height]);

        // A frame painted at the old size is not shown; one painted at the new size is copied whole.
        expect($pixel->present($frame))->toBeFalse()
            ->and($picture->frame())->toBe($shown);

        $frames[] = $grown = paintedFrame($pixel->geometry(), "\x40\x80\xC0\xFF");
        $grown->changed = [new Rect(0.0, 0.0, 16.0, 16.0)];

        expect($pixel->present($grown))->toBeTrue(implode(' ', $log->records))
            ->and([$picture->frame()->width(), $picture->frame()->height()])->toBe([$pixel->geometry()->width, $pixel->geometry()->height])
            ->and($picture->frame()->pixel($pixel->geometry()->width - 1, $pixel->geometry()->height - 1))->toBe(0xFFC08040);

        // A graphics API Qt has no surface type for: the canvas is built with nothing to host.
        $named = new ShaderSurface('webgpu');
        /** @var QtCanvas $refused */
        $refused = $root->canvas('refused', $named);

        expect($refused->drawingSurface())->toBeNull()
            ->and($refused->stage())->toBeNull()
            ->and($named->host())->toBeNull()
            ->and(implode(' ', $log->records))->toContain('Canvas [root.refused] did not take its surface: Qt has no surface type for [webgpu].');

        // Removing the canvas lets the surface go before Qt deletes the container and its stage.
        $canvas->remove();

        expect($shader->status())->toBe(AttachmentStatus::DETACHED)
            ->and($shader->host())->toBeNull()
            ->and($canvas->stage())->toBeNull();

        // Closing the window removes what is in it, so the other surface is let go as well, and the
        // canvas keeps no frame.
        $window->close();

        expect($picture->isRemoved())->toBeTrue()
            ->and($picture->frame())->toBeNull()
            ->and($pixel->status())->toBe(AttachmentStatus::DETACHED)
            ->and($pixel->host())->toBeNull();
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();

        foreach ($frames as $painted) {
            posi_mem_free($painted->address);
        }
    }
});
