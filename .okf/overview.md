---
type: Package
title: jovian/topside-qt
description: Qt6 connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
resource: composer.json
tags: [qt, qt6, toolkit, package]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-28T00:00:00Z }
sources:
  - id: composer
    resource: composer.json
    title: Package manifest
  - id: bridge
    resource: src/Windowing/QtWindowBridge.php
    title: QtWindowBridge
  - id: api
    resource: src/Windowing/QtWindowingAPI.php
    title: QtWindowingAPI
  - id: provider
    resource: src/Providers/QtServiceProvider.php
    title: QtServiceProvider
---

# Identity

| Field | Value |
|---|---|
| Composer | `jovian/topside-qt` **0.12.2**, alias `dev-main` → `0.12.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Jovian\UIToolkits\Qt\` → `src/` |
| Provider | `Providers\QtServiceProvider` (`extra.venusian.providers`) |
| Container | `QtWindowBridge` singleton (`window-bridge:qt`), `QtToolkitBridge` singleton (`toolkit-bridge:qt`), `QtImageBridge` singleton (`image-bridge:qt`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `ext-qt` ^0.12.3 | the Qt bindings every call in `QtWindowingAPI` goes to |
| `venusian-surface/contracts` ^0.12.3 | a `venusian/topside` component: the windowing and drawing contracts, value objects and states |
| `venusian-surface/drawing` ^0.12.1 | a `venusian/topside` component: `PixelSurface`, `ShaderSurface` |
| `venusian-surface/images` ^0.12.1 | the image bridge and decoded image lifecycle |
| `venusian-surface/input` ^0.12.1 | the input manager and window event sinks |
| `venusian-surface/toolkits` ^0.12.3 | a `venusian/topside` component: `ToolkitAPI`, `ToolkitLibraryConnectionBridge`, `Kit`, `ToolkitMailbox` |
| `venusian-surface/windowing` ^0.12.1 | a `venusian/topside` component: the base classes the bridge, its API, its windows and any sleeper extend |
| `venusian-voyager/contracts` ^0.12.0 | a `venusian/framework` component: `FrameworkCore`, `LoopResource` |
| `venusian-voyager/nuts-and-bolts` ^0.12.0 | a `venusian/framework` component: `ServiceProvider`, `device_os_family()` |

Tests require ext-posi 0.12 for buffer allocation and readback. The loop tests need epoll on Linux or kqueue on macOS.

The `venusian-surface/*` floor is 0.12.1, whose widget options this package uses, and 0.12.3 for the contracts and the toolkits: a field there keeps what a person typed while the application was still rendering what they typed before. The `venusian-voyager/*` floor is 0.12.0.

# Classes

| Class | Role |
|---|---|
| `Windowing\QtWindowBridge` | extends `Surface\Windowing\WindowingLibraryConnectionBridge`; `bringOnline()` / `takeOffline()` |
| `Windowing\QtWindowingAPI` | extends `Surface\Windowing\WindowingAPI`; owns the shared QApplication and windowing calls |
| `Drawing\PaintedPixels` | shows a pixel surface's frames in a `QPaintWidget`, for the canvas and for a window staged for pixels: an image it owns, copied whole for a first frame or a new size and by rectangle after, and `repaint(QRegion)` of the rectangles |
| `UI\QtVideo`, `UI\QtAudio` | a `QMediaPlayer` with a `QAudioOutput`; the video's picture is a `QGraphicsVideoItem` in a `QGraphicsView`, 320 by 180 until its style or container gives it a size |
| `UI\Concerns\PlaysWithQMediaPlayer` | what the two share, with a row of controls, since Qt has none: play or pause, the place, the time, mute and volume. A source is paused once it is set, which shows its first picture. `setLoops()` called while Qt 6.8's FFmpeg backend plays is not heeded, so a looping source that stops at its end is started again |
| `Toolkits\QtToolkitBridge` | extends `Surface\Toolkits\ToolkitLibraryConnectionBridge`; alias `toolkit-bridge:qt` |
| `Toolkits\QtToolkitAPI` | extends `Surface\Toolkits\ToolkitAPI`; native toolkit calls separate from windowing |
| `Toolkits\QtAppearance` | light and dark, by the application's palette: the desktop's own where that is what is wanted, else Fusion's colors with the desktop's selection. Widgets drawn by a style sheet keep the colors they had until they are given it again, which `QtToolkitAPI` does |
| `Toolkits\QtDialog` | a view in a window-modal `QDialog`. Return and Escape are heard on its window, before the widget that has the focus: on GNOME Qt has Return press any button that has it |
| `Toolkits\QtClipboard`, `Toolkits\QtTrash` | text on the display's clipboard; the user's trash |
| `Toolkits\QtFileDrops` | files dragged over a primitive and dropped on it, always as a copy: a drag that is moved may have its files deleted by where it came from |
| `UI\QtTabView` | a managed tab has a mark, a close button and a place it can be dragged from. The button's cross is a label on it, in the text's color. Qt makes the buttons, so each is held with its page: PHP lets go of a wrapper nothing holds, and a `WeakMap` with it |
| `Menus\QtMenuBar`, `Menus\QtContextMenu`, `Menus\Concerns\BuildsMenus` | one walk makes the actions, and a later one with the same items only says what is enabled and on, so an open menu stays open |
| `UI\Concerns\HearsPeople` | a canvas's pointer, wheel, keys, composed text, focus, cursor areas and tooltips, through one event filter |
| `Input\QtKeys`, `Input\EditingKeys` | Topside's keys and editing commands from a `QKeyEvent` |
| `UI\QtFlow` | places its children itself, on as many lines as they need; its layout holds only the room they take |
| `Providers\QtServiceProvider` | merges and publishes the config, binds the bridges |
| `Actions\macOS\RemoveDockIcon` | takes the process out of the Dock on a Mac with ext-appkit loaded |

`QtWindowingAPI`:[^api]

| Method | Does |
|---|---|
| `qApplication(?array $args = null)` | the process's `QApplication`: the one already held, else the one `QCoreApplication::instance()` has, else a new one from `$args`; `false` when there is none and no `$args` |
| `releaseQApplication()` | lets go of it; `true` when the process is left with none |

# Container

`QtServiceProvider::register()` → `registerSingleton(QtWindowBridge::class, ...)`, `alias(QtWindowBridge::class, 'window-bridge:qt')`.[^provider] `app('window-bridge:qt')` → the bridge, built with the application.

# Config

`config/qt.php` → `windowing.libraries.qt` and `ui-toolkits.libraries.qt`. Keys: [configuration](/configuration.md). Publish tag `surface-config`.

# Errors

The bridge throws nothing of its own: `bringOnline()` and `takeOffline()` answer `bool`.[^bridge] A `false` is logged as a warning through the application's `log` service; what each one carries: [connecting](/connecting.md).

# Related

* [connecting](/connecting.md) · [configuration](/configuration.md) · [testing](/runbooks/testing.md)

[^composer]: Package manifest
[^bridge]: QtWindowBridge
[^api]: QtWindowingAPI
[^provider]: QtServiceProvider
