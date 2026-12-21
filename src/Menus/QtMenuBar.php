<?php

namespace Jovian\UIToolkits\Qt\Menus;

use Closure;
use QMenu;
use QAction;
use QWidget;
use QMenuBar;
use QVBoxLayout;
use QAction\MenuRole;
use Surface\Toolkits\Menus\Item;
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
    protected QMenuBar $bar;

    /** @var array<string, list<QAction>> */
    protected array $actionsById = [];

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

        $this->bar->clear();
        $this->actionsById = [];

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

            $qMenu = $this->bar->addMenu($menu->title);
            $qMenu->setEnabled($menu->enabled);
            $this->populateMenu($qMenu, $menu->items, $menu->enabled, $mac, $onActivate);
            $first ??= $qMenu;

            if (!is_null($menu->id)) {
                $this->actionsById[$menu->id] = [$qMenu->menuAction()];
            }
        }

        if (!is_null($application)) {
            // Qt moves an action with a role out of the menu it was added to and into the system's
            // application menu, so the first menu only carries them there. A bar with no other
            // menu has nothing to carry them, and the application's menu is then one of its own.
            $carrier = $first ?? $this->bar->addMenu($application->title);
            $this->populateApplicationMenu($carrier, $application->items, $application->enabled, $onActivate);
        }
    }

    /**
     * Adds the application menu's items to a menu Qt will move them out of, each with the role
     * that says where in the system's application menu it belongs.
     *
     * @param list<MenuNode> $nodes
     */
    protected function populateApplicationMenu(QMenu $carrier, array $nodes, bool $enabled, Closure $onActivate): void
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

            $role = match (true) {
                $node instanceof About => MenuRole::ABOUT_ROLE,
                $node instanceof StandardItem => match ($node->standard) {
                    StandardKind::ABOUT => MenuRole::ABOUT_ROLE,
                    StandardKind::PREFERENCES => MenuRole::PREFERENCES_ROLE,
                    StandardKind::QUIT => MenuRole::QUIT_ROLE,
                    default => MenuRole::APPLICATION_SPECIFIC_ROLE,
                },
                default => MenuRole::APPLICATION_SPECIFIC_ROLE,
            };

            $action = $carrier->addAction((string) $node->label);
            $action->setEnabled($enabled && $node->enabled);
            $action->setMenuRole($role);

            if ($node instanceof Toggle) {
                $action->setCheckable(true);
                $action->setChecked($node->checked);
            }

            \QObject::connect($action, 'triggered(bool)', static fn() => $onActivate($node->id, null));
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

        $this->bar->clear();
        $this->actionsById = [];
    }

    public function supports(StandardKind $kind): bool
    {
        return !$kind->isMacOnly() || $this->mac;
    }

    /**
     * @param list<MenuNode> $nodes
     */
    protected function populateMenu(
        QMenu $target,
        array $nodes,
        bool $ancestorsEnabled,
        bool $mac,
        Closure $onActivate,
    ): void {
        foreach ($nodes as $node) {
            if (!$node->shownOn($mac)) {
                continue;
            }

            if ($node instanceof Separator) {
                $target->addSeparator();

                continue;
            }

            if ($node instanceof Menu) {
                $enabled = $ancestorsEnabled && $node->enabled;
                $submenu = $target->addMenu($node->title);
                $submenu->setEnabled($enabled);
                $this->populateMenu($submenu, $node->items, $enabled, $mac, $onActivate);

                if (!is_null($node->id)) {
                    $this->actionsById[$node->id] = [$submenu->menuAction()];
                }

                continue;
            }

            if ($node instanceof Item) {
                $action = $target->addAction($node->label);
                $action->setEnabled($ancestorsEnabled && $node->enabled);
                \QObject::connect($action, 'triggered(bool)', static fn() => $onActivate($node->id, null));
                $this->actionsById[$node->id] = [$action];

                continue;
            }

            if ($node instanceof Toggle) {
                $action = $target->addAction($node->label);
                $action->setCheckable(true);
                $action->setChecked($node->checked);
                $action->setEnabled($ancestorsEnabled && $node->enabled);
                \QObject::connect($action, 'triggered(bool)', static fn() => $onActivate($node->id, null));
                $this->actionsById[$node->id] = [$action];

                continue;
            }

            if ($node instanceof Choice) {
                $enabled = $ancestorsEnabled && $node->enabled;
                $actions = [];

                foreach ($node->options as $optionValue => $optionLabel) {
                    $value = (string) $optionValue;
                    $action = $target->addAction($optionLabel);
                    $action->setCheckable(true);
                    $action->setChecked($node->selected === $value);
                    $action->setEnabled($enabled);
                    \QObject::connect($action, 'triggered(bool)', static fn() => $onActivate($node->id, $value));
                    $actions[] = $action;
                }

                $this->actionsById[$node->id] = $actions;

                continue;
            }

            if ($node instanceof StandardItem) {
                $action = $target->addAction($node->label);
                $action->setEnabled($ancestorsEnabled && $node->enabled);

                if ($mac) {
                    $role = match ($node->standard) {
                        StandardKind::ABOUT => MenuRole::ABOUT_ROLE,
                        StandardKind::PREFERENCES => MenuRole::PREFERENCES_ROLE,
                        StandardKind::QUIT => MenuRole::QUIT_ROLE,
                        default => MenuRole::NO_ROLE,
                    };
                    $action->setMenuRole($role);
                }

                \QObject::connect($action, 'triggered(bool)', static fn() => $onActivate($node->id, null));
                $this->actionsById[$node->id] = [$action];

                continue;
            }

            if ($node instanceof About) {
                $action = $target->addAction((string) $node->label);
                $action->setEnabled($ancestorsEnabled && $node->enabled);

                if ($mac) {
                    $action->setMenuRole(MenuRole::ABOUT_ROLE);
                }

                \QObject::connect($action, 'triggered(bool)', static fn() => $onActivate($node->id, null));
                $this->actionsById[$node->id] = [$action];
            }
        }
    }
}
