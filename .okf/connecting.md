---
type: Guide
title: Bringing Qt online
description: bringOnline() and takeOffline() on QtWindowBridge — what online means for Qt, the process-wide mark, the Dock icon on macOS, what is logged.
tags: [qt, online, offline, dock, logging]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
sources:
  - id: bridge
    resource: src/Windowing/QtWindowBridge.php
    title: QtWindowBridge
  - id: api
    resource: src/Windowing/QtWindowingAPI.php
    title: QtWindowingAPI
  - id: tests
    resource: tests/Unit/QtWindowBridgeTest.php
    title: bridge tests
  - id: dock
    resource: src/Actions/macOS/RemoveDockIcon.php
    title: RemoveDockIcon
---

# Online

Online = the process has a `QApplication`.

`bringOnline()`:[^bridge]

1. Already online in this process → `true`, nothing called.
2. `qApplication($arguments)` with `q_application.arguments` from [configuration](/configuration.md).[^api]
3. `true` when a `QApplication` came back; otherwise `false` and a warning.

`new QApplication(int &$argc, array $argv)`: the count goes in as a variable and Qt writes back how many entries it left. One per process: a second `new QApplication` throws `QtException` (`A QCoreApplication already exists in this process`), so `qApplication()` takes up the one that exists. The API holds it once for the class, not per object.

# Offline

`takeOffline()`:[^bridge] `releaseQApplication()` drops the held object; Qt destroys the application once nothing else holds it. `true` → online mark cleared, `RemoveDockIcon` runs. `false` (something else still holds it) → a warning.

A new `QApplication` can be made after the old one is gone: online → offline → online works.[^tests]

# One mark for the process

Qt is started once for the whole process. Whether it is online is kept by `WindowingLibraryConnectionBridge`, once per bridge class: `occupied()` reads it, `occupy()` writes it. Two `QtWindowBridge` objects give the same answer, and the second one's `bringOnline()` calls nothing.[^tests]

# Dock icon on macOS

Making the `QApplication` makes the process a Dock application on macOS; letting it go leaves the icon. `takeOffline()` removes it through `RemoveDockIcon`.[^dock] Making a `QApplication` again brings the icon back with no call from the package (watched through `lsappinfo`, Darwin 24.4).

`RemoveDockIcon::run()` acts only when `device_os_family()` is `mac` and the appkit extension is loaded: it sets the shared `NSApplication` to the `PROHIBITED` activation policy and answers whether it reads back. Anywhere else it does nothing and answers `false`. The package does not require ext-appkit.[^dock]

# Logged

`logFailure()` on the base class: a `warning` through `app('log')`, when the application has one.[^bridge]

| Call | When it answers `false` | Context |
|---|---|---|
| `bringOnline()` | no `QApplication` was made | `arguments` |
| `takeOffline()` | a window remains open or something else still holds the `QApplication` | — |

# Related

* [overview](/overview.md) · [configuration](/configuration.md)

[^bridge]: QtWindowBridge
[^api]: QtWindowingAPI
[^tests]: bridge tests
[^dock]: RemoveDockIcon
