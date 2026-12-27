<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QComboBox;
use Surface\Toolkits\UI\TKDropdown;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;

class QtDropdown extends TKDropdown
{
    use DeletesItsWidget;

    protected QComboBox $widget;

    public function native(): QComboBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QComboBox();
        $this->applyOptions($this->options);
        $this->applySelected($this->selected);
        \QObject::connect($this->widget, 'currentIndexChanged(int)', function (int $index): void { $this->changed($index); });
    }

    protected function applyOptions(array $options): void
    {
        $this->widget->clear();
        foreach ($options as $option) {
            $this->widget->addItem($option);
        }
    }

    /**
     * Each option's icon beside its text: the picture file when it has one, else the icon the
     * desktop's theme has by the symbol's name. A QComboBox shows the selected option closed as it
     * shows it open, icon and text.
     */
    protected function applyIcons(array $icons, bool $iconOnly): void
    {
        foreach (array_keys($this->options) as $index) {
            $option = $icons[$index] ?? null;
            $icon = null;
            if (!is_null($option?->file) && is_file($option->file)) {
                $picture = new \QPixmap();
                $icon = $picture->load($option->file) ? new \QIcon($picture) : null;
            }
            if (is_null($icon) && !is_null($option?->symbol) && $option->symbol !== '') {
                $icon = ThemeIcon::named($option->symbol, ThemeIcon::ink(\QPalette\ColorRole::BUTTON_TEXT));
            }
            $this->widget->setItemIcon($index, $icon ?? new \QIcon(new \QPixmap()));
        }
    }

    protected function applySelected(int $index): void
    {
        if ($index >= 0) {
            $this->widget->setCurrentIndex($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
