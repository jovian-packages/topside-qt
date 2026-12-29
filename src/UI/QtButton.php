<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QApplication;
use QEvent;
use QEventFilter;
use QPushButton;
use QIcon;
use QColor;
use QPalette;
use QToolButton;
use QVBoxLayout;
use Qt\AlignmentFlag;
use Qt\FocusPolicy;
use Qt\ToolButtonStyle;
use Qt\WidgetAttribute;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;
use QSize;
use QPixmap;
use Surface\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;

/**
 * A QPushButton. A borderless or link button is flat and drops Qt's frame, background and padding
 * in its style sheet, so it is its label and icon alone over whatever its style gives it. Its icon
 * is the picture file when it has one, else the icon the desktop's theme has by the symbol's name,
 * on the side its position gives.
 *
 * Qt puts a push button's icon beside its label and nowhere else, and a tool button's above it too: a button
 * with its icon above has a tool button for its face, which draws both and takes nothing the person does.
 */
class QtButton extends TKButton
{
    use DeletesItsWidget;

    protected QPushButton $widget;

    /** Draws the icon and the label under it, for a button with its icon above. */
    protected ?QToolButton $face = null;

    /** Hears the palette change, whose colour the icon is drawn in. */
    protected QEventFilter $palette;

    /** @var array{int, int} the least size its style gives it */
    protected array $least = [0, 0];

    public function native(): QPushButton
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QPushButton($this->plain($this->label));
        // In a dialog Qt would make a default button of whichever has the focus.
        $this->widget->setAutoDefault(false);
        $this->palette = new QEventFilter(function ($watched, QEvent $event): bool {
            if ($event->type() === QEvent\Type::PALETTE_CHANGE) {
                $this->inkIcon();
            }

            return false;
        });
        $this->widget->installEventFilter($this->palette);
        \QObject::connect($this->widget, 'clicked(bool)', function (): void {
            $this->clicked();
        });
    }

    protected function applyLabel(string $label): void
    {
        $this->widget->setText(is_null($this->face) ? $this->plain($label) : '');
        $this->face?->setText($this->plain($label));
        $this->refit();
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

        $icon ??= new QIcon(new QPixmap());
        $this->face($position === IconPosition::ABOVE);
        ($this->face ?? $this->widget)->setIcon($icon);
        ($this->face ?? $this->widget)->setIconSize(new QSize(16, 16));
        $this->refit();
        // Qt lays a button out in the direction its text reads, icon first: a trailing icon is that direction reversed.
        $this->widget->setLayoutDirection($position === IconPosition::TRAILING ? \Qt\LayoutDirection::RIGHT_TO_LEFT : \Qt\LayoutDirection::LEFT_TO_RIGHT);
    }

    /** Gives the button a face, or its own icon and label back. */
    private function face(bool $wanted): void
    {
        if ($wanted === !is_null($this->face)) {
            return;
        }

        if (!$wanted) {
            $this->widget->layout()?->removeWidget($this->face);
            $this->deleteWidget($this->face);
            $this->face = null;
            $this->widget->setText($this->plain($this->label));

            return;
        }

        $this->face = new QToolButton($this->widget);
        $this->face->setAttribute(WidgetAttribute::TRANSPARENT_FOR_MOUSE_EVENTS);
        $this->face->setFocusPolicy(FocusPolicy::NO_FOCUS);
        $this->face->setToolButtonStyle(ToolButtonStyle::TOOL_BUTTON_TEXT_UNDER_ICON);
        $this->face->setText($this->plain($this->label));
        $layout = new QVBoxLayout($this->widget);
        $layout->setContentsMargins(0, 0, 0, 0);
        $layout->addWidget($this->face, 0, AlignmentFlag::CENTER->value);
        $this->widget->setText('');
        $this->widget->setIcon(new QIcon(new QPixmap()));
        $this->inkFace();
    }

    /** Qt hands a style sheet's font and colour on to no widget inside, so the face is told them. */
    private function inkFace(): void
    {
        $style = $this->style();
        $rules = 'border: none; background: transparent; padding: 0; margin: 0;'
            .(is_null($style->font) ? '' : " font-size: {$style->font->size}px;")
            .(is_null($style->color) ? '' : ' color: '.$style->color->toCssRgba().';');
        $this->face?->setStyleSheet("QToolButton { {$rules} } QToolButton:disabled { color: ".$this->faded().'; }');
    }

    private function faded(): string
    {
        $ink = QApplication::palette()->color(QPalette\ColorRole::BUTTON_TEXT);

        return "rgba({$ink->red()}, {$ink->green()}, {$ink->blue()}, 0.4)";
    }

    /**
     * Holds the button to a least size, and to the size of its face when that is larger: Qt sizes a push button
     * by its own icon and label.
     */
    public function holdSize(int $width, int $height): void
    {
        $this->least = [$width, $height];
        $this->refit();
    }

    private function refit(): void
    {
        $hint = $this->face?->sizeHint();
        $this->widget->setMinimumSize(max($this->least[0], $hint?->width() ?? 0), max($this->least[1], $hint?->height() ?? 0));
    }

    /** The default button of a dialog is drawn as one. The dialog has Return and Escape press it (QtDialog). */
    protected function applyRole(ButtonRole $role): void
    {
        $this->widget->setDefault($role->isDefault());
    }

    /** To Qt a single & marks the letter after it, and two of them are one. */
    private function plain(string $label): string
    {
        return str_replace('&', '&&', $label);
    }

    /** Draws the icon again in the colour the button now has, and the label of its face in that and its font. */
    public function inkIcon(): void
    {
        $this->inkFace();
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

    protected function destroyNative(): void
    {
        $this->widget->removeEventFilter($this->palette);
        $this->deleteWidget($this->widget);
    }
}
