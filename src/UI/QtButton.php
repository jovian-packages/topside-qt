<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QPushButton;
use QIcon;
use QColor;
use QPalette;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;
use QSize;
use QPixmap;
use Surface\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;

/**
 * A QPushButton. A borderless or link button is flat and drops Qt's frame, background and padding
 * in its style sheet, so it is its label and icon alone over whatever its style gives it. Its icon
 * is the picture file when it has one, else the icon the desktop's theme has by the symbol's name,
 * on the side its position gives.
 */
class QtButton extends TKButton
{
    use DeletesItsWidget;

    protected QPushButton $widget;

    public function native(): QPushButton
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPushButton($this->label);
        \QObject::connect($this->widget, 'clicked(bool)', function (): void {
            $this->clicked();
        });
    }

    protected function applyLabel(string $label): void
    {
        $this->widget->setText($label);
    }

    protected function applyButtonStyle(ButtonStyle $style): void
    {
        $plain = $style === ButtonStyle::BORDERLESS || $style === ButtonStyle::LINK;
        $this->widget->setFlat($plain);

        $api = $this->kit->api();
        if ($api instanceof QtToolkitAPI) {
            $api->look($this, match (true) {
                $plain => 'border: none; background: transparent; padding: 0; text-align: left;',
                $style === ButtonStyle::HELP => 'border: 1px solid palette(mid); border-radius: 12px; background: palette(button); padding: 0;'
                    .' min-width: 22px; max-width: 22px; min-height: 22px; max-height: 22px;',
                default => null,
            });
        }
    }

    protected function applyIcon(?string $symbol, ?string $file, IconPosition $position): void
    {
        $icon = null;
        if (!is_null($file) && is_file($file)) {
            $picture = new QPixmap();
            $icon = $picture->load($file) ? new QIcon($picture) : null;
        }
        if (is_null($icon) && !is_null($symbol) && $symbol !== '') {
            $color = $this->style()->color;
            $icon = ThemeIcon::named($symbol, is_null($color)
                ? ThemeIcon::ink(QPalette\ColorRole::BUTTON_TEXT)
                : new QColor($color->r, $color->g, $color->b, $color->a));
        }

        $this->widget->setIcon($icon ?? new QIcon(new QPixmap()));
        $this->widget->setIconSize(new QSize(16, 16));
        // Qt lays a button out in the direction its text reads, icon first: a trailing icon is that direction reversed.
        $this->widget->setLayoutDirection($position === IconPosition::TRAILING ? \Qt\LayoutDirection::RIGHT_TO_LEFT : \Qt\LayoutDirection::LEFT_TO_RIGHT);
    }

    /** Draws the icon again in the colour the button's style now has. */
    public function inkIcon(): void
    {
        if (!is_null($this->symbol) || !is_null($this->icon)) {
            $this->applyIcon($this->symbol, $this->icon, $this->iconPosition);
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

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
