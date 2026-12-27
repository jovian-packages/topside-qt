<?php

namespace Jovian\UIToolkits\Qt\Drawing;

use QRect;
use QImage;
use QRegion;
use QWidget;
use QPainter;
use QPaintWidget;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * Shows pixels on a widget that paints them from its paint event, for a canvas and a staged window
 * alike.
 *
 * Pixels handed over are copied into an image this owns: all of them the first time and at a new size,
 * after that only the changed rectangles. The widget is then repainted by those rectangles alone, and
 * Qt paints any part it asks for later, on an expose or a resize, from that image, so the pixels handed
 * over are read only while they are shown.
 */
class PaintedPixels
{
    private QPaintWidget $widget;

    /** The frame the widget paints, this object's own copy; null until pixels are first shown. */
    private ?QImage $shown = null;

    private ?\Surface\Contracts\Toolkits\UI\Corners $corners = null;

    public function __construct(?QWidget $parent = null)
    {
        $this->widget = new QPaintWidget(fn (QPainter $painter, QRect $rect) => $this->paint($painter, $rect), $parent);
    }

    /**
     * The widget the pixels are shown on.
     */
    public function widget(): QPaintWidget
    {
        return $this->widget;
    }

    /**
     * The frame the widget paints, in pixels, or null until pixels are first shown.
     */
    public function frame(): ?QImage
    {
        return $this->shown;
    }

    /**
     * Copies the pixels into the frame and repaints the widget by the changed rectangles. ARGB8888 is
     * Qt's ARGB32_Premultiplied, as a painter paints it. The first frame, a frame at a new size, or one
     * with no rectangle named is copied whole and repaints all of the widget. Answers why nothing was
     * shown, or null.
     */
    public function show(SurfaceGeometry $geometry, PixelMemory $pixels, Rect ...$changed): ?string
    {
        [$width, $height] = [$geometry->width, $geometry->height];
        $frame = new QImage($pixels->address, $width, $height, $pixels->pitch, QImage\Format::ARGB32_PREMULTIPLIED);

        if ($frame->isNull()) {
            return 'Qt made no image of the pixels';
        }

        $whole = is_null($this->shown) || ($this->shown->width() !== $width) || ($this->shown->height() !== $height) || ($changed === []);
        $rects = $whole ? [new QRect(0, 0, $width, $height)] : $this->pixelRects($changed, $width, $height);

        if ($whole) {
            $this->shown = $frame->copy();
        } else {
            $painter = new QPainter($this->shown);

            foreach ($rects as $rect) {
                $painter->drawImage($rect, $frame, $rect);
            }

            $painter->end();
        }

        $this->widget->repaint($whole ? (new QRegion())->united(new QRect(0, 0, $this->widget->width(), $this->widget->height())) : $this->region($rects, $geometry->scale));

        return null;
    }

    /** Rounds the corners the frame is painted within, each by its own radius; null leaves them square. */
    public function round(?\Surface\Contracts\Toolkits\UI\Corners $corners): void
    {
        $this->corners = RoundedCorners::none($corners) ? null : $corners;
        $this->widget->repaint((new QRegion())->united(new QRect(0, 0, $this->widget->width(), $this->widget->height())));
    }

    /**
     * Lets go of the frame; the widget paints nothing of it after.
     */
    public function release(): void
    {
        $this->shown = null;
    }

    /**
     * Paints the part of the frame under the rectangle Qt asks for, which is in the widget's points;
     * the frame is in pixels. With no frame yet, Qt's background is left as it is.
     */
    private function paint(QPainter $painter, QRect $rect): void
    {
        if ($this->shown) {
            $scale = $this->widget->devicePixelRatioF();
            $source = new QRect(
                (int) floor($rect->x() * $scale),
                (int) floor($rect->y() * $scale),
                (int) ceil($rect->width() * $scale),
                (int) ceil($rect->height() * $scale),
            );

            if (!is_null($this->corners)) {
                $painter->setRenderHint(QPainter\RenderHint::ANTIALIASING);
                $painter->setClipPath(RoundedCorners::path($this->widget->width(), $this->widget->height(), $this->corners));
            }
            $painter->drawImage($rect, $this->shown, $source);
        }
    }

    /**
     * The changed rectangles as whole pixels inside the frame. A rectangle's edges are widened to the
     * pixels they touch.
     *
     * @param list<Rect> $changed
     * @return list<QRect>
     */
    private function pixelRects(array $changed, int $width, int $height): array
    {
        $rects = [];

        foreach ($changed as $rect) {
            $left = max(0, (int) floor($rect->x));
            $top = max(0, (int) floor($rect->y));
            $right = min($width, (int) ceil($rect->x + $rect->width));
            $bottom = min($height, (int) ceil($rect->y + $rect->height));

            if (($right > $left) && ($bottom > $top)) {
                $rects[] = new QRect($left, $top, $right - $left, $bottom - $top);
            }
        }

        return $rects;
    }

    /**
     * Pixel rectangles as one region of the widget's points, widened to the points they touch.
     *
     * @param list<QRect> $rects
     */
    private function region(array $rects, float $scale): QRegion
    {
        $region = new QRegion();

        foreach ($rects as $rect) {
            $left = (int) floor($rect->x() / $scale);
            $top = (int) floor($rect->y() / $scale);
            $right = (int) ceil(($rect->x() + $rect->width()) / $scale);
            $bottom = (int) ceil(($rect->y() + $rect->height()) / $scale);

            $region = $region->united(new QRect($left, $top, $right - $left, $bottom - $top));
        }

        return $region;
    }
}
