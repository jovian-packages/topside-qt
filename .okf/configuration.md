---
type: Configuration
title: Configuration
description: q_application.arguments — the argv handed to QApplication — entry 0 names the application, the rest are Qt options.
resource: config/qt.php
tags: [qt, config, publish, provider]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
sources:
  - id: config
    resource: config/qt.php
    title: qt config
  - id: provider
    resource: src/Providers/QtServiceProvider.php
    title: QtServiceProvider
  - id: bridge
    resource: src/Windowing/QtWindowBridge.php
    title: QtWindowBridge
  - id: api
    resource: src/Windowing/QtWindowingAPI.php
    title: QtWindowingAPI
---

# Keys

`config/qt.php`, merged under `windowing.libraries.qt` and `ui-toolkits.libraries.qt`. The bridge reads the latter.[^provider]

| Key | Default | Meaning |
|---|---|---|
| `q_application.arguments` | `[PHP_BINARY]` | the `argv` list for `new QApplication`; the bridge counts it |
| `stylesheet` | `null` | a file of Qt style sheets, given to each window as its content is mounted and again when the palette changes |

The bridge reads the key in its constructor; with no config bound it falls back to `['q_application' => ['arguments' => [PHP_BINARY]]]`.[^bridge]

# Entry 0

Qt names the application after the last path part of entry 0: `[PHP_BINARY]` → `applicationName()` and the display name `php`; `['my-topside-app']` → `my-topside-app`. Qt needs this one entry.

With `app.id` configured, the bridge names the application that in its place, and its desktop file too: the class of its windows on X11 and their app id on Wayland, by which a desktop finds the launcher.

# Later entries

Options Qt reads and strips. With `['x', '-style', 'fusion', 'mine']` the count came back 2: Qt took the two it knew.

Qt reads them once, when the `QApplication` is made. A change after the bridge is online does nothing until it is offline and online again.

# Publish

`surface-config` → the application's config path.[^provider]

# Related

* [overview](/overview.md) · [connecting](/connecting.md)

[^config]: qt config
[^provider]: QtServiceProvider
[^bridge]: QtWindowBridge
[^api]: QtWindowingAPI
