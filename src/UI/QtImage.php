<?php

namespace Jovian\UIToolkits\Qt\UI;

use QRect;
use QEvent;
use QLabel;
use QPixmap;
use QWidget;
use QEventFilter;
use Qt\AspectRatioMode;
use Qt\TransformationMode;
use Surface\Toolkits\UI\TKImage;
use QColor;
use QPainter;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Jovian\UIToolkits\Qt\Drawing\RoundedCorners;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;

/**
 * A picture drawn by a QLabel inside a frame of the image's own. A QLabel asks its layout for the
 * size of its pixmap, so a small icon from a large file would take the file's room; the frame has
 * no layout and asks for nothing, so scaled into it the image is as large as its style and its
 * layout make the frame. Whenever the frame is resized the label is laid over the whole of it and
 * the picture scaled to it again: whole for FIT, cropped at the middle for FILL, reshaped for
 * STRETCH. Unscaled, the frame is no smaller than the picture.
 */
class QtImage extends TKImage
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QLabel $label;

    protected ?QPixmap $picture = null;

    protected QEventFilter $resized;

    protected ?Corners $corners = null;

    /** The frame's size the picture was last scaled to. */
    protected string $drawnAt = '';

    public function native(): QWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->label = new QLabel('', $this->widget);
        $this->resized = new QEventFilter(function ($watched, QEvent $event): bool {
            if ($event->type() === QEvent\Type::RESIZE) {
                $this->draw();
            }

            return false;
        });
        $this->widget->installEventFilter($this->resized);
        $this->applyFile($this->file);
    }

    protected function applyFile(?string $file): void
    {
        $this->picture = null;
        if (!is_null($file) && is_file($file)) {
            $picture = new QPixmap();
            $this->picture = $picture->load($file) ? $picture : null;
        }

        $this->drawnAt = '';
        $this->hold();
        $this->draw();
    }

    protected function applyScaling(ImageScaling $scaling): void
    {
        $this->drawnAt = '';
        $this->hold();
        $this->draw();
    }

    /** Unscaled, the frame is no smaller than the picture. */
    private function hold(): void
    {
        if ($this->scaling === ImageScaling::NONE && !is_null($this->picture)) {
            $this->widget->setMinimumSize($this->picture->width(), $this->picture->height());
        }
    }

    private function draw(): void
    {
        $width = $this->widget->width();
        $height = $this->widget->height();
        $this->label->setGeometry(0, 0, $width, $height);

        $ratio = $this->widget->devicePixelRatioF();
        $at = "{$width}x{$height}@{$ratio}";
        if ($at === $this->drawnAt) {
            return;
        }
        $this->drawnAt = $at;

        if (is_null($this->picture) || $width <= 0 || $height <= 0) {
            $this->label->setPixmap(new QPixmap());

            return;
        }

        $this->label->setAlignment(\Qt\AlignmentFlag::CENTER);
        // Scaled to the pixels the screen has for the frame, and shown at the frame's size in points.
        [$across, $down] = [(int) round($width * $ratio), (int) round($height * $ratio)];
        $drawn = match ($this->scaling) {
            ImageScaling::NONE => $this->picture,
            ImageScaling::FIT => $this->picture->scaled($across, $down, AspectRatioMode::KEEP_ASPECT_RATIO, TransformationMode::SMOOTH_TRANSFORMATION),
            ImageScaling::STRETCH => $this->picture->scaled($across, $down, AspectRatioMode::IGNORE_ASPECT_RATIO, TransformationMode::SMOOTH_TRANSFORMATION),
            ImageScaling::FILL => $this->cropped($across, $down),
        };
        if ($this->scaling !== ImageScaling::NONE) {
            $drawn = $this->rounded($drawn, $ratio);
            $drawn->setDevicePixelRatio($ratio);
        }
        $this->label->setPixmap($drawn);
    }

    /** Rounds the corners of the picture as it is shown, each by its own radius; null leaves them square. */
    public function round(?Corners $corners): void
    {
        $this->corners = RoundedCorners::none($corners) ? null : $corners;
        $this->drawnAt = '';
        $this->draw();
    }

    private function rounded(QPixmap $picture, float $ratio): QPixmap
    {
        if (is_null($this->corners)) {
            return $picture;
        }

        [$width, $height] = [$picture->width(), $picture->height()];
        $radius = static fn (int $points): int => (int) round($points * $ratio);
        $corners = new Corners($radius($this->corners->topLeft), $radius($this->corners->topRight), $radius($this->corners->bottomRight), $radius($this->corners->bottomLeft));

        $rounded = $picture->copy();
        $rounded->fill(new QColor(0, 0, 0, 0));
        $painter = new QPainter($rounded);
        $painter->setRenderHint(QPainter\RenderHint::ANTIALIASING);
        $painter->setClipPath(RoundedCorners::path($width, $height, $corners));
        $painter->drawPixmap(new QRect(0, 0, $width, $height), $picture);
        $painter->end();

        return $rounded;
    }

    /** The picture covering the frame at its own shape, with what hangs over cut off evenly. */
    private function cropped(int $width, int $height): QPixmap
    {
        $covering = $this->picture->scaled($width, $height, AspectRatioMode::KEEP_ASPECT_RATIO_BY_EXPANDING, TransformationMode::SMOOTH_TRANSFORMATION);

        return $covering->copy(new QRect(
            intdiv(max(0, $covering->width() - $width), 2),
            intdiv(max(0, $covering->height() - $height), 2),
            $width,
            $height,
        ));
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
