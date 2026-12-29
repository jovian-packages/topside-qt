<?php

namespace Jovian\UIToolkits\Qt\UI;

use QScrollBar;
use Qt\Orientation;
use Surface\Toolkits\UI\TKScrollBar;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;

/**
 * A QScrollBar on its own, with no scroll area to manage it. Qt's runs over whole numbers, so each point of
 * the content is many steps of the bar's.
 */
class QtScrollBar extends TKScrollBar
{
    use DeletesItsWidget;

    protected QScrollBar $widget;

    public function native(): QScrollBar
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QScrollBar($this->horizontal ? Orientation::HORIZONTAL : Orientation::VERTICAL);
        $this->applyRange($this->maximum, $this->page);

        \QObject::connect($this->widget, 'valueChanged(int)', function (int $value): void {
            $this->moved(min($this->maximum, $value / $this->steps()));
        });
    }

    protected function applyValue(float $value): void
    {
        $this->widget->setValue((int) round($value * $this->steps()));
    }

    protected function applyRange(float $maximum, float $page): void
    {
        $steps = $this->steps();
        $this->widget->setRange(0, (int) round($maximum * $steps));
        $this->widget->setPageStep(max(1, (int) round($page * $steps)));
        $this->widget->setSingleStep(max(1, (int) round($page * $steps / 10)));
        $this->applyValue($this->value);
        $this->applyEnabled($this->isEnabled());
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled && $this->scrolls());
    }

    protected function destroyNative(): void
    {
        $this->deleteWidget($this->widget);
    }

    /**
     * The steps of the bar in a point, fewer for a content so long that they would not fit Qt's number.
     */
    private function steps(): float
    {
        return min(100.0, 1.0e9 / max(1.0, $this->maximum + $this->page));
    }
}
