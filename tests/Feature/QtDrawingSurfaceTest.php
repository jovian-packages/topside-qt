<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

/*
 * One real window in the whole file: the first test stages it and asserts everything on it. The other
 * tests are refusals, which open none.
 */

/**
 * An online bridge over an application holding only config and a logger that keeps what it is given.
 */
function surfaceQtBridge(): QtWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]]]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });

    $bridge = new QtWindowBridge($app);
    $bridge->bringOnline();

    return test()->bridge = $bridge;
}

/**
 * The kind of handle the platform Qt is running on gives.
 */
function qtHandleKind(): NativeHandleKind
{
    return match(QGuiApplication::platformName()) {
        'cocoa' => NativeHandleKind::COCOA_VIEW,
        'wayland' => NativeHandleKind::WAYLAND_SURFACE,
        default => NativeHandleKind::X11_WINDOW,
    };
}

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('stages a QWindow of the named API\'s surface type as the window\'s whole content, gives it the handle, and detaches it at close()', function() {
    $bridge = surfaceQtBridge();
    $surface = new ShaderSurface('opengl');
    $window = $bridge->window('main')->queueSurface($surface)->stage(new WindowOptions(width: 320, height: 240));
    $bridge->commit();

    $stage = (fn() => $this->stage)->call($window);
    $geometry = $surface->geometry();
    $handle = $surface->backing()->handle;

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->host())->toBe($window)
        ->and($window->drawable())->toBeTrue()
        ->and($stage)->toBeInstanceOf(QWindow::class)
        ->and($stage->surfaceType())->toBe(QSurface\SurfaceType::OPEN_GL_SURFACE)
        ->and($geometry->scale)->toBe($stage->devicePixelRatio())
        ->and([$geometry->width, $geometry->height])->toBe([(int) round(320 * $geometry->scale), (int) round(240 * $geometry->scale)])
        ->and($geometry->format)->toBeNull()
        ->and($handle->kind)->toBe(qtHandleKind())
        ->and($handle->address)->not->toBe(0)
        ->and($handle->display != 0)->toBe($handle->kind != NativeHandleKind::COCOA_VIEW)
        ->and($surface->backing()->memory)->toBeNull();

    $attached = $surface->generation();
    $window->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBeGreaterThan($attached)
        ->and($window->drawingSurface())->toBe($surface)
        ->and((fn() => $this->stage)->call($window))->toBeNull();
});

it('refuses a graphics API it has no surface type for, before making a window, and keeps the surface queued', function() {
    $bridge = surfaceQtBridge();
    $surface = new ShaderSurface('webgpu');
    $window = $bridge->window('main')->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and((fn() => $this->window)->call($window))->toBeNull()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(implode(' ', $this->log->records))->toContain('Qt has no surface type for [webgpu]');
});

it('refuses to open a window while a surface is queued for a stage, before making one', function() {
    $bridge = surfaceQtBridge();
    $surface = new PixelSurface();
    $window = $bridge->window('main')->queueSurface($surface);

    expect($window->open())->toBeFalse()
        ->and((fn() => $this->window)->call($window))->toBeNull()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(implode(' ', $this->log->records))->toContain('a surface is queued for a stage');
});
