<?php

namespace Jovian\UIToolkits\Qt\Windowing;

use QEvent;
use QImage;
use QEventFilter;
use QWidget;
use QWindow;
use QPaintWidget;
use Surface\Windowing\Window;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Jovian\UIToolkits\Qt\Drawing\PaintedPixels;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;
use Surface\Contracts\Windowing\StateMachines\WindowState;

class QtWindow extends Window implements MixedFunctionWindow, OutputsPixels, ChangesWindowMode
{
    /** The mode asked for when the window was last taken over a whole display: borderless or full screen. */
    private WindowMode $over = WindowMode::FULL_SCREEN;

    /** The window's way over a display and back, where the window system animates it; null elsewhere. */
    private ?FullScreenPassage $passage = null;

    protected ?QWidget $window = null;

    protected ?QEventFilter $closeFilter = null;

    public function toolkit(): string
    {
        return 'qt';
    }

    public function nativeWindow(): ?QWidget
    {
        return $this->status() === ProvisioningStatus::HYBRID ? $this->window : null;
    }

    /**
     * The QWindow a shader surface is drawn on, held by the container that is the staged window.
     */
    protected ?QWindow $stage = null;

    /** Shows a pixel surface's frames on a painted widget that is the whole of a window staged for one. */
    protected ?PaintedPixels $pixels = null;

    /**
     * The widget a window staged for a pixel surface shows its frames on; null for any other window.
     */
    public function painted(): ?QPaintWidget
    {
        return $this->pixels?->widget();
    }

    /**
     * The frame the painted widget paints, in pixels, or null until pixels are first shown.
     */
    public function frame(): ?QImage
    {
        return $this->pixels?->frame();
    }

    public function stage(WindowOptions $options = new WindowOptions()): static
    {
        $this->provision($options, new StagedWindowState($this->drawingSurface()), 'stage');

        return $this;
    }

    public function open(WindowOptions $options = new WindowOptions()): bool
    {
        return $this->provision($options, new HybridWindowState(), 'open');
    }

    /**
     * Makes the library's window and shows it, which staging and opening both start with.
     *
     * @param WindowState $becomes the state the window takes when it is made
     * @param string $asked what was asked of the window, for the log when it is refused
     */
    private function provision(WindowOptions $options, WindowState $becomes, string $asked): bool
    {
        $results = false;
        $surface = $becomes->surface;
        $refusal = $this->refusal($options, $asked == 'open') ?? $this->api()->unsuited($surface);

        if($refusal)
        {
            $this->bridge->logFailure("Qt did not {$asked} window [{$this->name}]: {$refusal}.");
        }
        else
        {
            $api = $this->api();
            $painted = $surface instanceof PixelSurface;
            $stage = ($surface && !$painted) ? $api->createStage($surface) : null;
            $window = $api->createWindow($options, $stage);

            if($painted)
            {
                // Qt lends a window no pixel memory, so its frames are painted by a widget it is filled with.
                $this->pixels = $api->fillWithPaintedPixels($window);
            }

            if($api->showWindow($window))
            {
                $this->window = $window;
                $this->stage = $stage;
                $this->title = $options->title;
                $this->closeFilter = new QEventFilter(function ($watched, QEvent $event): bool {
                    if ($event->type() === QEvent\Type::CLOSE) {
                        $event->ignore();
                        $this->closeRequested();

                        return true;
                    }

                    return false;
                });
                $this->window->installEventFilter($this->closeFilter);
                $results = $this->provisioned($becomes);

                if(!$results)
                {
                    $this->window->removeEventFilter($this->closeFilter);
                    $this->closeFilter = null;
                    $this->releasePixels();
                    $api->closeWindow($window);
                    $this->window = null;
                    $this->stage = null;
                }
            }
            else
            {
                $this->releasePixels();
                $api->closeWindow($window);
                $this->bridge->logFailure("Qt did not {$asked} window [{$this->name}]: it did not come on screen.");
            }
        }

        return $results;
    }

    public function close(): static
    {
        if($this->window)
        {
            $this->runBeforeClose();
            // A painter prepared on the stage lets it go before Qt destroys the window under it.
            $this->waitForPainters();
            $this->releasePixels();
            if (!is_null($this->closeFilter)) {
                $this->window->removeEventFilter($this->closeFilter);
                $this->closeFilter = null;
            }

            if($this->api()->closeWindow($this->window))
            {
                $this->window = null;
                $this->stage = null;
                $this->over = WindowMode::FULL_SCREEN;
                $this->passage = null;
                $this->unprovisioned();
            }
            else
            {
                $this->bridge->logFailure("Qt did not close window [{$this->name}]: it is still on screen.");
            }
        }

        return $this;
    }

    /**
     * Installs the filter on each QWindow the window's keys and mouse reach, or takes $last off them
     * with null: the stage's own QWindow, which has them over a drawing surface, and the window's, which
     * has them for its widgets. A filter sees each event before Qt delivers it.
     *
     * @return bool false when the window is not up or Qt has made it no QWindow
     */
    public function filterInput(?QEventFilter $filter, ?QEventFilter $last = null): bool
    {
        $handles = array_values(array_filter([$this->window?->windowHandle(), $this->stage]));

        foreach($handles as $handle)
        {
            if($last)
            {
                $handle->removeEventFilter($last);
            }

            if($filter)
            {
                $handle->installEventFilter($filter);
            }
        }

        return $handles !== [];
    }

    /**
     * The display Qt has the window on, staged or opened by a toolkit; null while it is not up, and
     * while Qt has it on no screen.
     */
    public function display(): ?Display
    {
        return is_null($this->window) ? null : $this->api()->displayOf($this->window);
    }

    /**
     * Asks Qt for the mode. Qt has one way to take a window over a whole display: its full screen,
     * which the window system carries out as a bare window over the display, and which leaves the
     * display in its own mode. So borderless and full screen are the same call here, and mode()
     * answers the one that was asked for. Laying a window bare by changing its flags is not used:
     * Qt makes the window again for it, and the window system then places it where it chooses.
     *
     * A display that is named is moved onto first, as a plain window. The window's size follows over
     * the next turns, and its surface is reshaped as it does. On macOS a window asked out while it is
     * still going over is asked again until it is out, and mode() is windowed then.
     */
    public function setMode(WindowMode $mode, ?Display $display = null): bool
    {
        if (is_null($this->window)) {
            $this->bridge->logFailure("Window [{$this->name}] was not taken to [{$mode->value}]: it is not up.");

            return false;
        }

        $over = $mode !== WindowMode::WINDOWED;
        $elsewhere = !is_null($display) && ($this->display()?->id !== $display->id);

        if ($this->window->isFullScreen() && (!$over || $elsewhere)) {
            if (!$over) {
                $this->passage?->leave();
            }
            $this->window->showNormal();
        }

        if ($elsewhere) {
            $this->api()->moveOnto($this->window, $display);
        }

        if ($over) {
            $this->over = $mode;

            if (!$this->window->isFullScreen()) {
                if ($this->api()->animatesFullScreen()) {
                    $this->passage ??= new FullScreenPassage();
                    $this->passage->enter($this->window->width(), $this->window->height());
                }
                $this->window->showFullScreen();
            }
        }

        return true;
    }

    public function resize(int $width, int $height): bool
    {
        if (is_null($this->window) || $this->window->isFullScreen() || ($width < 1) || ($height < 1)) {
            return false;
        }

        $this->window->resize($width, $height);

        return true;
    }

    /**
     * Windowed until Qt says the window is full screen; then the mode that was asked for when it was
     * taken there, and full screen when the window system took it there unasked.
     */
    protected function readMode(): ?WindowMode
    {
        if (!is_null($this->window) && !is_null($this->passage)) {
            match ($this->passage->turn($this->window->isFullScreen(), $this->window->width(), $this->window->height())) {
                WindowMode::FULL_SCREEN => $this->window->showFullScreen(),
                WindowMode::WINDOWED => $this->window->showNormal(),
                default => null,
            };

            if (!is_null($size = $this->passage->sizeToRestore())) {
                $this->window->resize(...$size);
            }
        }

        return match (true) {
            is_null($this->window) => null,
            $this->window->isFullScreen() || ($this->passage?->leaving() ?? false) => $this->over,
            default => WindowMode::WINDOWED,
        };
    }

    protected function applyTitle(string $title): void
    {
        $this->window?->setWindowTitle($title);
    }

    protected function readFocused(): bool
    {
        return $this->window?->isActiveWindow() ?? false;
    }

    /**
     * The window's size in pixels and its pixels per point. A window staged for a pixel surface is
     * measured by its painted widget, and the surface is told the format the window shows pixels in.
     */
    protected function measure(): SurfaceGeometry
    {
        if ($this->pixels) {
            $widget = $this->pixels->widget();
            $scale = $widget->devicePixelRatioF();

            return new SurfaceGeometry(
                (int) round($widget->width() * $scale),
                (int) round($widget->height() * $scale),
                $scale,
                PixelFormat::ARGB8888,
            );
        }
        if ($this->stage) {
            return $this->api()->measure($this->stage);
        }
        if ($this->window) {
            $dpr = method_exists($this->window, 'devicePixelRatioF') ? (float) $this->window->devicePixelRatioF() : 1.0;

            return new SurfaceGeometry(
                (int) round($this->window->width() * $dpr),
                (int) round($this->window->height() * $dpr),
                $dpr,
            );
        }

        return new SurfaceGeometry(0, 0);
    }

    /**
     * Qt lends no pixel memory. A pixel surface is given neither a handle nor memory: the window copies
     * the pixels it is handed. A shader surface is given the stage's native handle.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        if ($this->pixels) {
            return new SurfaceBacking();
        }

        $handle = $this->stage ? $this->api()->nativeHandle($this->stage) : null;

        return $handle ? new SurfaceBacking($handle) : null;
    }

    /**
     * Shows the changed rectangles on the window's painted widget; with no rectangle, or at a new size,
     * all of the pixels. What could not be shown is logged with its reason.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $refusal = match (true) {
            is_null($geometry) => 'it hosts no surface',
            is_null($this->pixels) => 'it was not staged for a pixel surface',
            default => $this->pixels->show($geometry, $pixels, ...$changed),
        };

        if ($refusal) {
            $this->logFailure("Window [{$this->name}] showed no frame: {$refusal}.");
        }

        return is_null($refusal);
    }

    /**
     * Lets go of the frame the painted widget shows; the widget goes with the window.
     */
    private function releasePixels(): void
    {
        $this->pixels?->release();
        $this->pixels = null;
    }

    private function api(): QtWindowingAPI
    {
        /** @var QtWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
