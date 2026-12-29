<?php

namespace Jovian\UIToolkits\Qt\UI;

use QImage;
use QWidget;
use QWindow;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Jovian\UIToolkits\Qt\Drawing\PaintedPixels;
use Jovian\UIToolkits\Qt\Windowing\QtWindowingAPI;
use Jovian\UIToolkits\Qt\UI\Concerns\HearsPeople;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;

/**
 * A widget hosting a drawing surface, made to suit the surface.
 *
 * A pixel surface gets a widget that paints its own frame from its paint event. Qt paints it with the
 * rest of the window, so it is clipped by a scroll area and drawn over by what is above it, and there
 * is no handle to give.
 *
 * A shader surface gets a QWindow of its own in a window container, as a stage does, with the surface
 * type of the graphics API it names. Qt stacks that window above the widgets around it as an opaque
 * box, and inside a scroll area makes a native window of every widget in its parent chain.
 *
 * Pixels a pixel surface is handed are copied into an image of the canvas's own and repainted by the
 * changed rectangles, as a staged window shows them (PaintedPixels).
 */
class QtCanvas extends TKCanvas implements OutputsPixels
{
    use DeletesItsWidget;
    use HearsPeople;

    protected QWidget $widget;

    /**
     * The QWindow a shader surface is drawn on, owned by the container that is this canvas's widget.
     */
    protected ?QWindow $stage = null;

    /** Shows the pixels a pixel surface is handed on the painted widget; null for any other canvas. */
    private ?PaintedPixels $pixels = null;

    private ?QtWindowingAPI $api = null;

    public function native(): QWidget
    {
        return $this->widget;
    }

    /**
     * The window a shader surface is drawn on, or null for any other canvas.
     */
    public function stage(): ?QWindow
    {
        return $this->stage;
    }

    /**
     * The frame the widget paints, in pixels, or null until pixels are first shown.
     */
    public function frame(): ?QImage
    {
        return $this->pixels?->frame();
    }

    /**
     * Rounds the corners the pixels are painted within. A shader surface is a window of its own,
     * whose corners Qt has no way to round.
     */
    public function round(?\Surface\Contracts\Toolkits\UI\Corners $corners): void
    {
        $this->pixels?->round($corners);
    }

    protected function bootstrapNative(): void
    {
        $surface = $this->hosted();

        if ($surface instanceof ShaderSurface) {
            $this->stage = $this->api()->createStage($surface);
            $this->widget = QWidget::createWindowContainer($this->stage);
        } elseif ($surface instanceof PixelSurface) {
            $this->pixels = new PaintedPixels();
            $this->widget = $this->pixels->widget();
        } else {
            $this->widget = new QWidget();
        }
    }

    /**
     * A named graphics API is one Qt has a surface type for.
     */
    protected function unsuited(DrawingSurface $surface): ?string
    {
        return $this->api()->unsuited($surface);
    }

    /**
     * A shader surface's window has its native handle once Qt has put it on screen; a painted widget
     * is measured once it is shown.
     */
    protected function realized(): bool
    {
        return $this->stage ? $this->stage->isExposed() : $this->widget->isVisible();
    }

    /**
     * The size in pixels and the pixels per point of what is drawn on: the stage for a shader surface,
     * the widget for any other. A pixel surface is told the format the canvas shows pixels in.
     */
    protected function measure(): SurfaceGeometry
    {
        if ($this->stage) {
            return $this->api()->measure($this->stage);
        }

        $scale = $this->widget->devicePixelRatioF();

        return new SurfaceGeometry(
            (int) round($this->widget->width() * $scale),
            (int) round($this->widget->height() * $scale),
            $scale,
            ($this->drawingSurface() ?? $this->hosted()) instanceof PixelSurface ? PixelFormat::ARGB8888 : null,
        );
    }

    /**
     * Shows the changed rectangles on the painted widget; with no rectangle, or at a new size, all of
     * the pixels. What could not be shown is logged with its reason.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $refusal = match (true) {
            is_null($geometry) => 'it hosts no surface',
            is_null($this->pixels) => 'it was not made for a pixel surface',
            default => $this->pixels->show($geometry, $pixels, ...$changed),
        };

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] showed no frame: {$refusal}.");
        }

        return is_null($refusal);
    }

    /**
     * A shader surface is given its stage's native handle, which Qt has none of on Wayland before 6.5.
     * A pixel surface is given neither a handle nor memory: the canvas copies the pixels it is handed.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        if (is_null($this->stage)) {
            return new SurfaceBacking();
        }

        $handle = $this->api()->nativeHandle($this->stage);

        return $handle ? new SurfaceBacking($handle) : null;
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled);
    }

    protected function destroyNative(): void
    {
        $this->hearNobody();
        $this->stage = null;
        $this->pixels?->release();
        $this->pixels = null;
        $this->deleteWidget($this->widget);
    }

    /**
     * Qt's calls for making a stage, measuring it and reading its native handle, which a staged window
     * uses too.
     */
    private function api(): QtWindowingAPI
    {
        return $this->api ??= new QtWindowingAPI();
    }
}
