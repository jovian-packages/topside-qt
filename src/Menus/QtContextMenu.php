<?php

namespace Jovian\UIToolkits\Qt\Menus;

use Closure;
use QMenu;
use QPoint;
use QPointF;
use QTimer;
use QWidget;
use Jovian\UIToolkits\Qt\Menus\Concerns\BuildsMenus;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use Surface\Toolkits\Menus\Menu;

/**
 * One menu that pops up at a point of a widget, from when it is asked for until it has closed.
 */
class QtContextMenu
{
    use BuildsMenus;
    use DeletesItsWidget;

    protected QMenu $menu;

    /** @var array{0: string, 1: ?string}|null the item chosen, with the option of a choice */
    protected ?array $chosen = null;

    protected bool $ended = false;

    /**
     * @param float $x points from the widget's upper-left corner, as is $y
     * @param Closure(?string, ?string): void $answered
     */
    public function __construct(
        Menu $menu,
        protected QWidget $widget,
        protected float $x,
        protected float $y,
        protected Closure $answered,
    ) {
        $this->menu = new QMenu('', $widget);
        $this->populateMenu($this->menu, $menu->items, $menu->enabled, PHP_OS_FAMILY === 'Darwin', function (string $id, ?string $option): void {
            $this->chosen = [$id, $option];
        });

        // Qt closes the menu and then runs the item's action, so the answer waits for both.
        \QObject::connect($this->menu, 'aboutToHide()', function (): void {
            QTimer::singleShot(0, fn () => $this->end());
        });
    }

    public function menu(): QMenu
    {
        return $this->menu;
    }

    public function open(): void
    {
        $at = $this->widget->mapToGlobal(new QPointF($this->x, $this->y));
        $this->menu->popup(new QPoint((int) round($at->x()), (int) round($at->y())));
    }

    /**
     * Closes the menu, with nothing chosen.
     */
    public function cancel(): void
    {
        $this->chosen = null;
        $this->end();
    }

    private function end(): void
    {
        if ($this->ended) {
            return;
        }

        $this->ended = true;
        $this->menu->hide();
        $this->deleteWidgetSoon($this->menu);
        // The menu's own handlers hold it, and it holds what they are on.
        [$this->actions, $this->actionsById, $this->handlers] = [[], [], []];
        ($this->answered)(...($this->chosen ?? [null, null]));
    }
}
