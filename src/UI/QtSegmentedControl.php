<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use QHBoxLayout;
use QPushButton;
use Surface\Toolkits\UI\TKSegmentedControl;

class QtSegmentedControl extends TKSegmentedControl
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QHBoxLayout $layout;

    /** @var list<QPushButton> */
    protected array $buttons = [];

    public function native(): QWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = new QHBoxLayout($this->widget);
        $this->layout->setSpacing(0);
        $this->applySegments($this->segments);
    }

    protected function applySegments(array $segments): void
    {
        foreach ($this->buttons as $btn) {
            $this->layout->removeWidget($btn);
            $btn->setParent(null);
        }
        $this->buttons = [];

        foreach ($segments as $index => $label) {
            $btn = new QPushButton($label);
            $btn->setCheckable(true);
            $btn->setChecked($index === $this->selected);
            \QObject::connect($btn, 'clicked(bool)', function () use ($index): void {
                $this->applySelected($index);
                $this->changed($index);
            });
            $this->buttons[] = $btn;
            $this->layout->addWidget($btn);
        }
    }

    protected function applySelected(int $index): void
    {
        foreach ($this->buttons as $i => $btn) {
            $btn->setChecked($i === $index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
