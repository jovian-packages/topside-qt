---
type: Package
title: jovian/topside-qt
description: Qt6 connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
resource: composer.json
tags: [qt, qt6, toolkit, package]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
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
| Composer | `jovian/topside-qt` **0.12.1**, alias `dev-main` → `0.12.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Jovian\UIToolkits\Qt\` → `src/` |
| Provider | `Providers\QtServiceProvider` (`extra.venusian.providers`) |
| Container | `QtWindowBridge` singleton (`window-bridge:qt`), `QtToolkitBridge` singleton (`toolkit-bridge:qt`), `QtImageBridge` singleton (`image-bridge:qt`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `ext-qt` ^0.12.2 | the Qt bindings every call in `QtWindowingAPI` goes to |
| `venusian-surface/contracts` ^0.12.1 | a `venusian/topside` component: the windowing and drawing contracts, value objects and states |
| `venusian-surface/drawing` ^0.12.1 | a `venusian/topside` component: `PixelSurface`, `ShaderSurface` |
| `venusian-surface/images` ^0.12.1 | the image bridge and decoded image lifecycle |
| `venusian-surface/input` ^0.12.1 | the input manager and window event sinks |
| `venusian-surface/toolkits` ^0.12.1 | a `venusian/topside` component: `ToolkitAPI`, `ToolkitLibraryConnectionBridge`, `Kit`, `ToolkitMailbox` |
| `venusian-surface/windowing` ^0.12.1 | a `venusian/topside` component: the base classes the bridge, its API, its windows and any sleeper extend |
| `venusian-voyager/contracts` ^0.12.0 | a `venusian/framework` component: `FrameworkCore`, `LoopResource` |
| `venusian-voyager/nuts-and-bolts` ^0.12.0 | a `venusian/framework` component: `ServiceProvider`, `device_os_family()` |

Tests require ext-posi 0.12 for buffer allocation and readback. The loop tests need epoll on Linux or kqueue on macOS.

The `venusian-surface/*` floor is 0.12.1, whose widget options this package uses. The `venusian-voyager/*` floor is 0.12.0.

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
