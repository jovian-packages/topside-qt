<?php

namespace Jovian\UIToolkits\Qt\Menus\Concerns;

use Closure;
use QAction;
use QAction\MenuRole;
use QMenu;
use QWidget;
use Jovian\UIToolkits\Qt\Menus\EditingAction;
use Jovian\UIToolkits\Qt\Menus\ShortcutKeys;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Menus\Toggle;

/**
 * How a menu is made of Qt's menus and actions. The same walk over the items makes them the first time, and
 * once they are there says again what each does and whether it is enabled and on: a menu that is open stays so.
 */
trait BuildsMenus
{
    /** @var array<string, list<QAction>> the actions of each item, by its id */
    protected array $actionsById = [];

    /** @var list<QAction> every action, in the order of the walk */
    protected array $actions = [];

    /** @var list<Closure> what each action runs */
    protected array $handlers = [];

    /** Where the walk is. */
    protected int $walked = 0;

    /**
     * @param QMenu|null $target null when the items are there already
     * @param list<MenuNode> $nodes
     * @param Closure(string, ?string): void $onActivate given an item's id, and the option of a choice
     */
    protected function populateMenu(?QMenu $target, array $nodes, bool $ancestorsEnabled, bool $mac, Closure $onActivate): void
    {
        foreach ($nodes as $node) {
            if (!$node->shownOn($mac)) {
                continue;
            }
            if ($node instanceof Separator) {
                $target?->addSeparator();
                continue;
            }

            $enabled = $ancestorsEnabled && $node->enabled;

            if ($node instanceof Menu) {
                $submenu = $target?->addMenu($this->plain($node->title));
                $action = $this->walk($submenu?->menuAction());
                $action->setEnabled($enabled);
                $this->populateMenu($submenu, $node->items, $enabled, $mac, $onActivate);
                if (!is_null($node->id)) {
                    $this->actionsById[$node->id] = [$action];
                }
            } elseif ($node instanceof Choice) {
                $actions = [];
                foreach ($node->options as $value => $label) {
                    $value = (string) $value;
                    $actions[] = $this->item($target, $label, $enabled, static fn () => $onActivate($node->id, $value), checked: $node->selected === $value);
                }
                $this->actionsById[$node->id] = $actions;
            } elseif ($node instanceof StandardItem && !is_null($editing = EditingAction::of($node))) {
                $this->actionsById[$node->id] = [$this->item($target, $node->label, $enabled, static fn (): bool => $editing->runOn(\QApplication::focusWidget()), $editing->shortcut)];
            } elseif ($node instanceof Toggle) {
                $this->actionsById[$node->id] = [$this->item($target, $node->label, $enabled, static fn () => $onActivate($node->id, null), $node->shortcut, $node->checked)];
            } elseif ($node instanceof Item || $node instanceof StandardItem || $node instanceof About) {
                $action = $this->item($target, (string) $node->label, $enabled, static fn () => $onActivate($node->id, null), $node instanceof About ? null : $node->shortcut);
                if ($mac && !$node instanceof Item) {
                    $action->setMenuRole($this->roleOf($node));
                }
                $this->actionsById[$node->id] = [$action];
            }
        }
    }

    /**
     * @param bool|null $checked null for an item that is neither on nor off
     */
    protected function item(?QMenu $target, string $label, bool $enabled, Closure $handler, ?Shortcut $shortcut = null, ?bool $checked = null): QAction
    {
        $at = $this->walked;
        $this->handlers[$at] = $handler;
        $action = $this->walk($target?->addAction($this->plain($label)));

        if (!is_null($target)) {
            if (!is_null($shortcut)) {
                $action->setShortcut(ShortcutKeys::of($shortcut));
            }
            $action->setCheckable(!is_null($checked));
            \QObject::connect($action, 'triggered(bool)', function () use ($at, $action): void {
                // Qt turned the mark over by itself. What is true is said by the next sync, and is what it was till then.
                if ($action->isCheckable()) {
                    $action->setChecked(!$action->isChecked());
                }
                ($this->handlers[$at] ?? static fn () => null)();
            });
        }

        $action->setEnabled($enabled);
        if (!is_null($checked)) {
            $action->setChecked($checked);
        }

        return $action;
    }

    private function walk(?QAction $made): QAction
    {
        if (!is_null($made)) {
            $this->actions[$this->walked] = $made;
        }

        return $this->actions[$this->walked++];
    }

    protected function roleOf(StandardItem|About $node): MenuRole
    {
        return match ($node instanceof About ? StandardKind::ABOUT : $node->standard) {
            StandardKind::ABOUT => MenuRole::ABOUT_ROLE,
            StandardKind::PREFERENCES => MenuRole::PREFERENCES_ROLE,
            StandardKind::QUIT => MenuRole::QUIT_ROLE,
            default => MenuRole::NO_ROLE,
        };
    }

    /**
     * What a menu's items are, apart from whether they are enabled and on: two that are the same differ only in
     * what their actions say.
     *
     * @param list<MenuNode> $nodes
     * @return list<mixed>
     */
    protected function shapeOf(array $nodes, bool $mac): array
    {
        return array_values(array_map(fn (MenuNode $node): array => match (true) {
            $node instanceof Menu => [$node->id, $node->title, $this->shapeOf($node->items, $mac)],
            $node instanceof Choice => [$node->id, $node->options],
            $node instanceof Separator => [],
            $node instanceof About => [$node->id, $node->label],
            default => [$node::class, $node->id, $node->label, $node->shortcut?->toSpec()],
        }, array_filter($nodes, static fn (MenuNode $node): bool => $node->shownOn($mac))));
    }

    /** To Qt a single & marks the letter after it, and two of them are one. */
    protected function plain(string $label): string
    {
        return str_replace('&', '&&', $label);
    }
}
