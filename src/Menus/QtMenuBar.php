<?php

namespace Jovian\UIToolkits\Qt\Menus;

use Closure;
use QMenu;
use QAction;
use QWidget;
use QMenuBar;
use QVBoxLayout;
use QAction\MenuRole;
use Jovian\UIToolkits\Qt\Menus\Concerns\BuildsMenus;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;

class QtMenuBar implements NativeMenuBar
{
    use BuildsMenus;
    use DeletesItsWidget;

    protected QMenuBar $bar;

    /** @var list<QMenu> the menus in the bar */
    protected array $menus = [];

    /** @var list<mixed>|null what the items in the bar are; null before there are any */
    protected ?array $shape = null;

    protected bool $released = false;

    public function __construct(
        protected ?QWidget $window = null,
        protected ?bool $mac = null,
    ) {
        $this->mac ??= PHP_OS_FAMILY === 'Darwin';
        $this->bar = new QMenuBar($this->window);
        $this->bar->setNativeMenuBar($this->mac);

        // Where the bar is drawn in the window, the window's layout keeps the row above its content
        // for it, as a QMainWindow does; the root content is laid out below it.
        if (!$this->mac && $this->window) {
            ($this->window->layout() ?? new QVBoxLayout($this->window))->setMenuBar($this->bar);
        }
    }

    public function bar(): QMenuBar
    {
        return $this->bar;
    }

    /**
     * @return list<QAction>
     */
    public function actionsFor(string $id): array
    {
        return $this->actionsById[$id] ?? [];
    }

    public function sync(MenuDefinition $bar, bool $mac, Closure $onActivate): void
    {
        if ($this->released) {
            return;
        }

        // Making the menus again closes one that is open, so it is done only when their items are others.
        $shape = $this->shapeOf($bar->menus(), $mac);
        $isMaking = $shape !== $this->shape;
        $this->shape = $shape;
        $this->walked = 0;
        $this->handlers = [];

        if ($isMaking) {
            $this->empty();
        }

        $application = null;
        $first = null;

        foreach ($bar->menus() as $menu) {
            if (!$menu instanceof Menu || !$menu->shownOn($mac)) {
                continue;
            }

            // On macOS the application's own menu is the one the system already shows, named for
            // the process or its bundle: its items are merged into that menu below.
            if ($mac && $menu->application && is_null($application)) {
                $application = $menu;
                continue;
            }

            $qMenu = $isMaking ? $this->add($menu->title) : null;
            $action = $this->walk($qMenu?->menuAction());
            $action->setEnabled($menu->enabled);
            $this->populateMenu($qMenu, $menu->items, $menu->enabled, $mac, $onActivate);
            $first ??= $qMenu;

            if (!is_null($menu->id)) {
                $this->actionsById[$menu->id] = [$action];
            }
        }

        if (!is_null($application)) {
            // Qt moves an action with a role out of the menu it was added to and into the system's
            // application menu, so the first menu only carries them there. A bar with no other
            // menu has nothing to carry them, and the application's menu is then one of its own.
            $carrier = $isMaking ? $first ?? $this->add($application->title) : null;
            $this->populateApplicationMenu($carrier, $application->items, $application->enabled, $onActivate);
        }
    }

    private function add(string $title): QMenu
    {
        return $this->menus[] = $this->bar->addMenu($this->plain($title));
    }

    /** Qt takes the menus off a bar that is cleared, and keeps them. */
    private function empty(): void
    {
        $this->bar->clear();

        foreach ($this->menus as $menu) {
            $this->deleteWidgetSoon($menu);
        }

        [$this->menus, $this->actions, $this->actionsById] = [[], [], []];
    }

    /**
     * Adds the application menu's items to a menu Qt will move them out of, each with the role
     * that says where in the system's application menu it belongs.
     *
     * @param QMenu|null $carrier null when the items are there already
     * @param list<MenuNode> $nodes
     */
    protected function populateApplicationMenu(?QMenu $carrier, array $nodes, bool $enabled, Closure $onActivate): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Separator || !$node->shownOn(true)) {
                continue;
            }

            if ($node instanceof Menu || $node instanceof Choice) {
                // Neither can be moved into the application menu: they stay in the menu that carries the rest.
                $this->populateMenu($carrier, [$node], $enabled, true, $onActivate);

                continue;
            }

            // Hide, Hide Others and Show All are already in the application menu Qt makes.
            if ($node instanceof StandardItem && in_array($node->standard, [StandardKind::HIDE, StandardKind::HIDE_OTHERS, StandardKind::SHOW_ALL], true)) {
                continue;
            }

            $action = $this->item($carrier, (string) $node->label, $enabled && $node->enabled, static fn () => $onActivate($node->id, null), $node instanceof About ? null : $node->shortcut, $node instanceof Toggle ? $node->checked : null);
            $role = $node instanceof About || $node instanceof StandardItem ? $this->roleOf($node) : MenuRole::NO_ROLE;
            $action->setMenuRole($role === MenuRole::NO_ROLE ? MenuRole::APPLICATION_SPECIFIC_ROLE : $role);
            $this->actionsById[$node->id] = [$action];
        }
    }

    public function show(): void
    {
        if ($this->released) {
            return;
        }

        $this->bar->show();
    }

    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;

        // A bar with no row of its own would sit over the top of the content, so it is hidden too.
        if ($this->window?->layout()?->menuBar() === $this->bar) {
            $this->window->layout()->setMenuBar(null);
            $this->bar->hide();
        }

        $this->empty();
        [$this->handlers, $this->shape] = [[], null];
    }

    public function supports(StandardKind $kind): bool
    {
        return !$kind->isMacOnly() || $this->mac;
    }
}
