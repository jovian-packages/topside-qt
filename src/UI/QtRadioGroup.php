<?php

namespace Jovian\UIToolkits\Qt\UI;

use QBoxLayout;
use QCheckBox;
use QHBoxLayout;
use QVBoxLayout;
use QWidget;
use Surface\Toolkits\UI\TKRadioGroup;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;

/**
 * Check boxes in a box of their own, of which Qt keeps one on. They are drawn round, as radio buttons are.
 */
class QtRadioGroup extends TKRadioGroup
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QBoxLayout $layout;

    /** @var list<QCheckBox> */
    protected array $buttons = [];

    public function native(): QWidget
    {
        return $this->widget;
    }

    /**
     * @return list<QCheckBox> each option's button, in order
     */
    public function buttons(): array
    {
        return $this->buttons;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWidget();
        $this->layout = $this->horizontal ? new QHBoxLayout($this->widget) : new QVBoxLayout($this->widget);
        $this->layout->setContentsMargins(0, 0, 0, 0);
        $this->layout->setSpacing($this->horizontal ? 16 : 6);
        $this->applyOptions($this->options);
        $this->applySelected($this->selected);
    }

    protected function applyOptions(array $options): void
    {
        foreach ($this->buttons as $button) {
            $this->layout->removeWidget($button);
            $this->deleteWidget($button);
        }

        $this->buttons = [];

        foreach ($options as $index => $label) {
            $button = new QCheckBox(str_replace('&', '&&', $label));
            $button->setAutoExclusive(true);
            $button->setStyleSheet(
                'QCheckBox::indicator { width: 13px; height: 13px; border: 1px solid palette(mid); border-radius: 7px; background: palette(base); }'
                .'QCheckBox::indicator:checked { border-color: palette(highlight); background: qradialgradient(cx: 0.5, cy: 0.5, radius: 0.5, fx: 0.5, fy: 0.5, stop: 0 palette(highlighted-text), stop: 0.44 palette(highlighted-text), stop: 0.52 palette(highlight), stop: 1 palette(highlight)); }',
            );
            \QObject::connect($button, 'toggled(bool)', function (bool $on) use ($index): void {
                // The button that went off says so too.
                if ($on) {
                    $this->chosen($index);
                }
            });
            $this->layout->addWidget($button);
            $this->buttons[] = $button;
        }
    }

    protected function applySelected(int $index): void
    {
        $chosen = $this->buttons[$index] ?? null;
        $chosen?->setChecked(true);

        if (is_null($chosen)) {
            // Qt turns none of them off by itself while they are exclusive.
            foreach ($this->buttons as $button) {
                $button->setAutoExclusive(false);
                $button->setChecked(false);
                $button->setAutoExclusive(true);
            }
        }
    }

    protected function applyDisabledOptions(array $indexes): void
    {
        foreach ($this->buttons as $at => $button) {
            $button->setEnabled(!in_array($at, $indexes, true));
        }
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
        $this->deleteWidget($this->widget);
    }
}
