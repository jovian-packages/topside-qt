<?php

use Jovian\UIToolkits\Qt\Menus\QtMenuBar;
use Jovian\UIToolkits\Qt\Windowing\QtWindowingAPI;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;

it('builds, updates, and releases a native Qt QMenuBar from a MenuBar DTO', function () {
    new QtWindowingAPI()->qApplication(['topside-qt']);
    $bar = MenuBar::make(
        Menu::make(
            'File',
            Item::make('New', 'file.new'),
            Separator::make(),
            Toggle::make('Wrap', 'view.wrap', true),
            Choice::make('view.theme', ['light' => 'Light', 'dark' => 'Dark'], 'dark'),
            StandardItem::quit(),
        ),
    );

    $native = new QtMenuBar(null, true);
    $native->sync($bar, true, function (string $id, bool|string|null $value = null): void {});

    expect($native->actionsFor('file.new'))->toHaveCount(1)
        ->and($native->actionsFor('view.wrap'))->toHaveCount(1)
        ->and($native->actionsFor('view.theme'))->toHaveCount(2)
        ->and($native->actionsFor('standard.quit'))->toHaveCount(1);

    $native->release();

    expect($native->actionsFor('file.new'))->toBe([]);
});

it('keeps the row above the window\'s content for a bar drawn in the window, and gives it up on release', function () {
    new QtWindowingAPI()->qApplication(['topside-qt']);
    $window = new QWidget();

    $drawn = new QtMenuBar($window, false);

    expect($window->layout())->toBeInstanceOf(QVBoxLayout::class)
        ->and($window->layout()->menuBar())->toBe($drawn->bar());

    $drawn->release();

    expect($window->layout()->menuBar())->toBeNull();

    // A native bar is drawn by the system, outside the window: the window's layout keeps no row for it.
    $other = new QWidget();
    new QtMenuBar($other, true);

    expect($other->layout())->toBeNull();
});
