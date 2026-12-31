<?php

namespace Jovian\UIToolkits\Qt\Windowing;

use QObject;
use WeakReference;
use QSocketNotifier;
use QTimer;
use QEventLoop;
use QEventLoop\ProcessEventsFlag;
use QWidget;
use QVBoxLayout;
use QWindow;
use QScreen;
use QGuiApplication;
use Surface\Contracts\Windowing\Display;
use Qt\WindowType;
use QSurface\SurfaceType;
use Surface\Contracts\Windowing\WindowOptions;
use QApplication;
use QCoreApplication;
use Surface\Drawing\ShaderSurface;
use Surface\Windowing\WindowingAPI;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Jovian\UIToolkits\Qt\Drawing\PaintedPixels;

class QtWindowingAPI extends WindowingAPI
{
    /**
     * The process's one QApplication, held for every object of this class.
     */
    protected static ?QApplication $application = null;

    public function qApplication(?array $args = null): QApplication|false
    {
        $results = false;

        if(is_null(static::$application))
        {
            $existing = QCoreApplication::instance();

            if($existing instanceof QApplication)
            {
                static::$application = $results = $existing;
            }
            elseif(!is_null($args))
            {
                $argc = count($args);
                static::$application = $results = new QApplication($argc, $args);
            }
        }
        else
        {
            $results = static::$application;
        }

        return $results;

    }

    /**
     * Lets go of the QApplication. Qt destroys it once nothing else holds it.
     *
     * @return bool whether the process is left with no QApplication
     */
    public function releaseQApplication(): bool
    {
        static::$application = null;

        return is_null(QCoreApplication::instance());
    }

    /**
     * Why Qt cannot make a window to suit the surface, or null when it can. A named graphics API is one
     * Qt has a surface type for.
     */
    public function unsuited(?DrawingSurface $surface): ?string
    {
        return (($surface instanceof ShaderSurface) && !is_null($surface->api) && is_null($this->surfaceType($surface->api)))
            ? "Qt has no surface type for [{$surface->api}]"
            : null;
    }

    /**
     * The window a surface is drawn on: a QWindow of its own, with the surface type of the graphics API
     * the surface names set before Qt makes its platform window.
     */
    public function createStage(DrawingSurface $surface): QWindow
    {
        $stage = new QWindow();

        if(($surface instanceof ShaderSurface) && !is_null($surface->api))
        {
            $stage->setSurfaceType($this->surfaceType($surface->api));
        }

        return $stage;
    }

    /**
     * A top-level window with these options, not yet shown. Given a stage, the window is a container
     * whose whole content is that stage, and which owns it.
     */
    public function createWindow(WindowOptions $options, ?QWindow $stage = null): QWidget
    {
        $flags = WindowType::WINDOW->value;

        if(!$options->bordered)
        {
            $flags |= WindowType::FRAMELESS_WINDOW_HINT->value;
        }

        $window = $stage ? QWidget::createWindowContainer($stage, null, $flags) : new QWidget(null, $flags);
        $window->setWindowTitle($options->title);
        $window->resize($options->width, $options->height);

        if(!$options->resizable)
        {
            $window->setFixedSize($options->width, $options->height);
        }

        return $window;
    }

    /**
     * Fills the window with a widget that paints a pixel surface's frames, edge to edge.
     */
    public function fillWithPaintedPixels(QWidget $window): PaintedPixels
    {
        $pixels = new PaintedPixels();
        $layout = $window->layout() ?? new QVBoxLayout($window);
        $layout->setContentsMargins(0, 0, 0, 0);
        $layout->setSpacing(0);
        $layout->addWidget($pixels->widget());

        return $pixels;
    }

    /**
     * The stage's size in pixels and its pixels per point.
     */
    public function measure(QWindow $stage): SurfaceGeometry
    {
        $scale = $stage->devicePixelRatio();

        return new SurfaceGeometry((int) round($stage->width() * $scale), (int) round($stage->height() * $scale), $scale);
    }

    /**
     * The stage's native handle on the platform Qt is running on: its view on macOS, its window id and
     * the Xlib Display on X11, its wl_surface and the wl_display on Wayland. Null on a platform with no
     * window system, and on Wayland with a Qt that has no interface to read the wl_surface from.
     */
    public function nativeHandle(QWindow $stage): ?NativeHandle
    {
        $application = $this->qApplication();

        [$kind, $address, $display] = match($application ? $application::platformName() : '') {
            'cocoa' => [NativeHandleKind::COCOA_VIEW, $stage->winId(), 0],
            'xcb' => [
                NativeHandleKind::X11_WINDOW,
                $stage->winId(),
                (int) $application->nativeInterface('QNativeInterface\\QX11Application')?->display(),
            ],
            'wayland' => [
                NativeHandleKind::WAYLAND_SURFACE,
                (int) $stage->nativeInterface('QNativeInterface\\Private\\QWaylandWindow')?->surface(),
                (int) $application->nativeInterface('QNativeInterface\\QWaylandApplication')?->display(),
            ],
            default => [null, 0, 0],
        };

        return ($kind && ($address != 0)) ? new NativeHandle($kind, $address, $display) : null;
    }

    /**
     * @return SurfaceType|null Qt's surface type for the graphics API, or null when it has none by that name
     */
    protected function surfaceType(string $api): ?SurfaceType
    {
        return match($api) {
            'opengl' => SurfaceType::OPEN_GL_SURFACE,
            'vulkan' => SurfaceType::VULKAN_SURFACE,
            'metal' => SurfaceType::METAL_SURFACE,
            default => null,
        };
    }

    /**
     * The screens Qt lists, the primary one first. A screen has no number in Qt: its name, as the
     * window system gives it, is the display's id as well.
     *
     * @return list<Display>
     */
    public function displays(): array
    {
        return array_map($this->display(...), QGuiApplication::screens());
    }

    /**
     * The display Qt has the window on; null when Qt has it on no screen.
     */
    public function displayOf(QWidget $window): ?Display
    {
        $screen = $window->screen();

        return is_null($screen) ? null : $this->display($screen);
    }

    /**
     * Moves a plain window onto a display, to its middle, keeping its size.
     */
    public function moveOnto(QWidget $window, Display $display): void
    {
        $window->move(
            $display->x + intdiv(max(0, $display->width - $window->width()), 2),
            $display->y + intdiv(max(0, $display->height - $window->height()), 2),
        );
    }

    private function display(QScreen $screen): Display
    {
        $place = $screen->geometry();

        return new Display(
            $screen->name(),
            $screen->name(),
            $place->x(),
            $place->y(),
            $place->width(),
            $place->height(),
            $screen->devicePixelRatio(),
            $screen->refreshRate(),
        );
    }

    public function showWindow(QWidget $window): bool
    {
        $window->show();
        $window->raise();
        $window->activateWindow();

        return $window->isVisible();
    }

    /**
     * Closes the window. Asked from inside a close Qt is already carrying out on it, as a Quit's
     * QWindow::close() is, close() answers true at once and leaves the window to that close, which the
     * window's refused close event would then stop; the window is hidden, as Qt's own close hides it,
     * and Qt counts it closed.
     */
    public function closeWindow(QWidget $window): bool
    {
        if($window->close() && $window->isVisible())
        {
            $window->hide();
        }

        return !$window->isVisible();
    }

    public function windowIsVisible(QWidget $window): bool
    {
        return $window->isVisible();
    }

    /** Whether the window system animates a window over a display and back, as macOS does. */
    public function animatesFullScreen(): bool
    {
        $application = $this->qApplication();

        return $application && ($application::platformName() === 'cocoa');
    }

    /**
     * Has Qt handle the events it has waiting. With $wait above 0 it first waits for one to arrive, for no
     * longer than a single-shot timer of that length, which is stopped when something else arrives sooner.
     *
     * On macOS this runs inside a running QEventLoop. Qt's application delegate answers a Quit (Cmd+Q,
     * the Dock's Quit) by ending the process at once when no event loop is running, so the app's
     * shutdown never runs; with one running it closes each window instead, which a window answers with
     * a close request.
     */
    public function processEvents(float $wait): void
    {
        $application = $this->qApplication();

        if($application && ($application::platformName() === 'cocoa'))
        {
            $this->insideARunningLoop(fn () => $this->handleEvents($wait));
        }
        else
        {
            $this->handleEvents($wait);
        }
    }

    /**
     * Runs $handle from a zero-length timer inside a QEventLoop of its own, which it quits. A loop
     * Qt will not run, as while QCoreApplication is quitting, has $handle run straight away instead.
     */
    private function insideARunningLoop(callable $handle): void
    {
        $loop = new QEventLoop();
        $ran = false;

        QTimer::singleShot(0, function () use ($loop, $handle, &$ran): void {
            if(!$ran)
            {
                $ran = true;

                try
                {
                    $handle();
                }
                finally
                {
                    $loop->quit();
                }
            }
        });

        if(($loop->exec(ProcessEventsFlag::EXCLUDE_USER_INPUT_EVENTS) < 0) && !$ran)
        {
            $ran = true;
            $handle();
        }
    }

    private function handleEvents(float $wait): void
    {
        if($wait > 0)
        {
            $timer = new QTimer();
            $timer->setSingleShot(true);
            $timer->start((int) ceil($wait * 1000));

            QCoreApplication::processEvents(ProcessEventsFlag::WAIT_FOR_MORE_EVENTS);

            $timer->stop();
        }

        QCoreApplication::processEvents(ProcessEventsFlag::ALL_EVENTS);
    }

    /**
     * Watches a descriptor: Qt ends its wait when it turns readable. The watch turns itself off as it
     * reports, so it reports once each time it is armed.
     */
    public function watchDescriptor(int $descriptor): QSocketNotifier
    {
        $notifier = new QSocketNotifier($descriptor, QSocketNotifier\Type::READ);
        $held = WeakReference::create($notifier);

        QObject::connect($notifier, 'activated(QSocketDescriptor,QSocketNotifier::Type)', static function() use ($held): void {
            $held->get()?->setEnabled(false);
        });

        return $notifier;
    }

    public function armDescriptorWatch(QSocketNotifier $watch): void
    {
        $watch->setEnabled(true);
    }

    public function unwatchDescriptor(QSocketNotifier $watch): void
    {
        $watch->setEnabled(false);
    }
}
