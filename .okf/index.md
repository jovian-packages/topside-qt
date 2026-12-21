---
okf_version: "0.2"
---

# jovian/topside-qt

Qt 6 for `venusian/topside` 0.12. The provider registers windows, widgets, menus, drawing surfaces, image decoding and input. The toolkit includes web views and native media playback.

Read this index first, open only concepts task needs. Every concept `status: draft` until human verifies.

# Concepts

* [Package](overview.md) - Qt6 connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
* [Connecting](connecting.md) - bringOnline() and takeOffline(): what online means for Qt, the process-wide mark, the Dock icon on macOS, what is logged.
* [Configuration](configuration.md) - q_application.arguments — the argv handed to QApplication: entry 0 names the application, the rest are Qt options.

* [Input](input.md) - Qt's input driver: an event filter on each QWindow a window's keys and mouse reach.

# Runbooks

* [Testing](runbooks/testing.md) - Native extensions, windowless checks and a full X11 run with a separate process per file.

# Log

* [log.md](log.md)
