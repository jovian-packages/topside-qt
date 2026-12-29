<?php

namespace Jovian\UIToolkits\Qt\UI;

use QEvent;
use QEventFilter;
use QGridLayout;
use QSize;
use QSizePolicy\Policy;
use QSpacerItem;
use QWidget;
use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;

/**
 * Children side by side at their own widths, on as many lines as they need, as words in a paragraph. Qt has no
 * such layout, so the children are put in their places as the widget is laid out. The widget's own layout holds
 * only a space as wide as all of them on one line and as high as the lines they are on.
 */
class QtFlow extends TKFlow
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QGridLayout $layout;

    protected QSpacerItem $room;

    protected QEventFilter $laidOut;

    /** @var array{int, int} */
    private array $given = [0, 0];

    public function native(): QWidget
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QGridLayout($this->widget);
        $this->layout->setContentsMargins(0, 0, 0, 0);
        $this->room = new QSpacerItem(0, 0, Policy::PREFERRED, Policy::FIXED);
        $this->layout->addItem($this->room, 0, 0);

        $this->laidOut = new QEventFilter(function ($watched, QEvent $event): bool {
            if (in_array($event->type(), [QEvent\Type::RESIZE, QEvent\Type::SHOW, QEvent\Type::LAYOUT_REQUEST], true)) {
                $this->arrange();
            }

            return false;
        });
        $this->widget->installEventFilter($this->laidOut);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->arrange();
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled);
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $native->setParent($this->widget);
            // Qt hides a widget that is given another parent.
            $native->setVisible($child->isVisible());
            $this->arrange();
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $native->setParent(null);
            $this->arrange();
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->arrange();
    }

    protected function destroyNative(): void
    {
        $this->widget->removeEventFilter($this->laidOut);
        $this->deleteWidget($this->widget);
    }

    private function arrange(): void
    {
        $width = $this->widget->width();
        [$x, $y, $line, $all] = [0, 0, 0, 0];

        foreach ($this->children as $child) {
            $native = $child->native();
            if (!$native instanceof QWidget || !$child->isVisible()) {
                continue;
            }

            $size = $this->sizeOf($native);
            $wide = min($size->width(), max($width, $native->minimumWidth()));
            $all += ($all > 0 ? $this->spacing : 0) + $size->width();

            if ($x > 0 && $x + $wide > $width) {
                [$x, $y, $line] = [0, $y + $line + $this->spacing, 0];
            }

            $native->setGeometry($x, $y, $wide, $size->height());
            $x += $wide + $this->spacing;
            $line = max($line, $size->height());
        }

        $given = [$all, $y + $line];
        if ($given !== $this->given) {
            $this->given = $given;
            $this->room->changeSize($all, $y + $line, Policy::PREFERRED, Policy::FIXED);
            $this->layout->invalidate();
        }
    }

    private function sizeOf(QWidget $widget): QSize
    {
        $hint = $widget->sizeHint();

        return new QSize(
            min($widget->maximumWidth(), max($hint->width(), $widget->minimumWidth())),
            min($widget->maximumHeight(), max($hint->height(), $widget->minimumHeight())),
        );
    }
}
