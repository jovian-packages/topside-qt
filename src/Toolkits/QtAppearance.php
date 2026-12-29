<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use Closure;
use QApplication;
use QColor;
use QEvent;
use QEventFilter;
use QPalette;
use QPalette\ColorGroup;
use QPalette\ColorRole;
use QWidget;
use Surface\Contracts\Windowing\Appearance;

/**
 * Light or dark, for every window at once: Qt draws an application in one palette, so the appearance one
 * window is given is what all of them have. The desktop's own palette is kept, and is what an application has
 * that is as the system is or that wants what the desktop is anyway.
 */
class QtAppearance
{
    /** The palette the desktop gives, as it was last seen. */
    private ?QPalette $desktop = null;

    /** Whether the application has a palette of its own in its place. */
    private bool $isOwn = false;

    /**
     * The colors of Qt's own style, Fusion, light and dark: qfusionstyle's standard palette.
     *
     * @var array<string, array<string, array{int, int, int}>>
     */
    protected array $colors = [
        'light' => [
            'window' => [239, 239, 239], 'text' => [0, 0, 0], 'faded' => [190, 190, 190], 'base' => [255, 255, 255], 'alternate' => [247, 247, 247],
            'light' => [255, 255, 255], 'midlight' => [202, 202, 202], 'mid' => [184, 184, 184], 'dark' => [159, 159, 159], 'shadow' => [118, 118, 118],
            'tip' => [255, 255, 220], 'link' => [0, 0, 255], 'off' => [145, 145, 145],
        ],
        'dark' => [
            'window' => [50, 50, 50], 'text' => [240, 240, 240], 'faded' => [130, 130, 130], 'base' => [36, 36, 36], 'alternate' => [43, 43, 43],
            'light' => [75, 75, 75], 'midlight' => [42, 42, 42], 'mid' => [38, 38, 38], 'dark' => [33, 33, 33], 'shadow' => [24, 24, 24],
            'tip' => [50, 50, 50], 'link' => [110, 170, 240], 'off' => [80, 80, 80],
        ],
    ];

    public function apply(Appearance $appearance): bool
    {
        if (!$this->isOwn) {
            $this->desktop = QApplication::palette();
        }

        $this->isOwn = $appearance !== Appearance::SYSTEM && $appearance !== $this->of($this->desktop);
        QApplication::setPalette($this->isOwn ? $this->palette($appearance) : $this->desktop);

        return true;
    }

    public function shown(): Appearance
    {
        return $this->of(QApplication::palette());
    }

    /**
     * Calls $changed each time the application begins to be drawn another way.
     *
     * @param Closure(): void $changed
     * @return Closure(): void stops it
     */
    public function watch(QWidget $window, Closure $changed): Closure
    {
        $before = $this->shown();
        $filter = new QEventFilter(function ($watched, QEvent $event) use ($changed, &$before): bool {
            if ($event->type() === QEvent\Type::PALETTE_CHANGE && $this->shown() !== $before) {
                $before = $this->shown();
                $changed();
            }

            return false;
        });
        $window->installEventFilter($filter);

        return static function () use ($window, $filter): void {
            $window->removeEventFilter($filter);
        };
    }

    private function of(QPalette $palette): Appearance
    {
        $window = $palette->color(ColorRole::WINDOW);

        // How bright the eye sees it, in 255.
        return 0.299 * $window->red() + 0.587 * $window->green() + 0.114 * $window->blue() < 128 ? Appearance::DARK : Appearance::LIGHT;
    }

    /**
     * What is selected keeps the desktop's own color.
     */
    private function palette(Appearance $appearance): QPalette
    {
        $colors = array_map(static fn (array $color): QColor => new QColor(...$color), $this->colors[$appearance === Appearance::DARK ? 'dark' : 'light']);
        $selected = $this->desktop->color(ColorRole::HIGHLIGHT);
        $palette = QApplication::palette();

        foreach ([ColorGroup::ACTIVE, ColorGroup::INACTIVE, ColorGroup::DISABLED] as $group) {
            $isOff = $group === ColorGroup::DISABLED;
            $text = $isOff ? $colors['faded'] : $colors['text'];

            foreach ([
                [ColorRole::WINDOW, $colors['window']],
                [ColorRole::WINDOW_TEXT, $text],
                [ColorRole::BUTTON, $colors['window']],
                [ColorRole::BUTTON_TEXT, $text],
                [ColorRole::BASE, $isOff ? $colors['window'] : $colors['base']],
                [ColorRole::ALTERNATE_BASE, $colors['alternate']],
                [ColorRole::TEXT, $text],
                [ColorRole::LIGHT, $colors['light']],
                [ColorRole::MIDLIGHT, $colors['midlight']],
                [ColorRole::MID, $colors['mid']],
                [ColorRole::DARK, $colors['dark']],
                [ColorRole::SHADOW, $colors['shadow']],
                [ColorRole::BRIGHT_TEXT, $colors['light']],
                [ColorRole::HIGHLIGHT, $isOff ? $colors['off'] : $selected],
                [ColorRole::HIGHLIGHTED_TEXT, new QColor(255, 255, 255)],
                [ColorRole::TOOL_TIP_BASE, $colors['tip']],
                [ColorRole::TOOL_TIP_TEXT, $colors['text']],
                [ColorRole::LINK, $colors['link']],
                [ColorRole::LINK_VISITED, $colors['link']],
                [ColorRole::PLACEHOLDER_TEXT, new QColor($colors['text']->red(), $colors['text']->green(), $colors['text']->blue(), 128)],
            ] as [$role, $color]) {
                $palette->setColor($group, $role, $color);
            }
        }

        return $palette;
    }
}
