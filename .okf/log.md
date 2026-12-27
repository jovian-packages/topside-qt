# jovian/topside-qt Update Log

## 2026-12-26
* **0.12.1**. Requires `venusian/topside` ^0.12.1 for the suite.
* **CI** is three jobs with every PHP inside each: Sequoia, and Noble on Arm64 and x86. The code supports 32-bit systems, most of which run with no frontend, so CI does not run them. Extensions come from PIE on Sequoia and from apt on Noble. `php-config` of the `shivammathur/php` 8.4 and 8.5 ZTS kegs names its PHP binary `NONE`, which PIE refuses, so `cells.sh` gives PIE one that names it. [testing](/runbooks/testing.md)

## 2026-12-24
* **Widget options and placement of Topside 0.12.1**, by the rules topside-raven places by. A child with a margin, or one that spans its parent up to a most width, stands in a `QtSlot`: Qt has no margin on a layout item, and works out a capped child's height at its parent's whole width, which cuts wrapped text short. A slot is never shown before it has a parent: a widget shown without one is a window, which Qt goes on treating as opaque, and it then leaves what it moved over unpainted. [overview](/overview.md)
* **Aspect ratio** through ext-qt's `QHeightForWidthWidget`, an item under the widget's own content. Qt asks a widget itself for its height for a width only while it has no layout. A row or a column cannot be shaped; that is logged once.
* **Scroll view**: a content widget of its own stacks every child. A `QScrollArea` deletes the widget it had when given another. Its size is reported when it is resized as well as scrolled.
* **Transitions**: move-right animates `pos`; a slide gives the most height back at its end and a fade removes its effect.
* **Theme icons** are drawn in the text's colour when their name ends in `-symbolic` (`Drawing/ThemeIcon`), and need Qt's SVG plugin. Pictures and pixel canvases round their own corners (`Drawing/RoundedCorners`).
* **Text area**: a paste with nothing copied is stopped before Qt 6.4 on Linux, which ends the process on it.
* Requires `ext-qt` ^0.12.2 and `venusian-surface/*` ^0.12.1. All 13 test files passed on gamingpc (Ubuntu 24.04, Qt 6.4.2, PHP 8.4 ZTS). The video length in `QtToolkitWidgetsTest` is now waited for as long as playing is: Qt 6.4 with GStreamer reports it 0.4 s in.

## 2026-12-21
* **Muted playback in CI** now uses a private PulseAudio null sink and the GStreamer parser plugins. The Qt widget file passed all 75 assertions on fnk with PHP 8.4, 8.5 and 8.6. The Pi uses Qt 6.8 with FFmpeg. GStreamer separately played the same MP4 through the private sink. The Ubuntu Qt 6.4 run remains to be verified.
* **Qt test setup** now uses three Ubuntu jobs, Qt, POSI, epoll and Xvfb with Openbox. All 13 files passed on Debian 13 with PHP 8.4.29 and Qt 6.8.2 (36 tests, 332 assertions). Five windowless files passed on macOS with PHP 8.4, 8.5 and 8.6 (19 tests, 51 assertions per version). See [testing](runbooks/testing.md).
* **0.12.0**: promoted with venusian/topside and venusian/framework 0.12. Requires `ext-qt`, `venusian-surface/*` and `venusian-voyager/*` at ^0.12.0; Pest 5. The commit-wait timing test is gone and the sleeper tests assert that the pipe, not the guard timer, ends the loop's wait. The application-name assertions are gone: the process has one `QApplication`, named by whichever test made it first. [overview](/overview.md)

## 2026-12-15
* **Media**: `QtVideo` and `QtAudio`, over `QMediaPlayer` (design `designs/media.md` in venusian/topside, step 6). `Feature/QtToolkitWidgetsTest` plays both, muted, in its one window: passed on macOS with `zhp`, and on gamingpc (Qt 6.4, GStreamer) with both PHPs. The same path ran on the Pi (Qt 6.8, FFmpeg), offscreen. [overview](/overview.md)

## 2026-12-14
* **Presenting**: a window staged for a pixel surface is filled, edge to edge, by `PaintedPixels`' `QPaintWidget` instead of a `QWindow` stage; it states `ARGB8888`, is measured by the widget, and its `output()` goes through the same `PaintedPixels` the canvas now uses (design `designs/presenting.md` in venusian/topside). On macOS `processEvents()` runs inside a `QEventLoop` (ext-qt `036fff1`), because Qt 6.11's application delegate ends the process for a Quit while no loop is running; with one, a Quit closes each window, which raises its close request. A close asked from inside that close is a no-op in Qt, so `closeWindow()` hides the window then. `QtInputTest` reads a pixel stage's keys from the window's own `QWindow`. `QtStagedPixelsTest` passed on the Mac, fnk and gamingpc, and every other test file passed on all three. [overview](/overview.md)
* **Tests**: `QtToolkitWidgetsTest` failed on the Mac before this work, twice over. It activated the list with Return, which on macOS edits an item and never activates it (Qt 6.11 `qabstractitemview.cpp`, `keyPressEvent`); it now sends Cmd+O there. And it read the window's focus mail only from after a drain that could already hold it; it now counts it from that drain too.
* **Input**: `QtInput`, topside's `qt` input driver: an event filter on the stage's `QWindow` and the window's `windowHandle()`, keys named from the platform's key code or, for an event Qt made, from Qt's key. Requires `venusian-surface/input` and ext-qt's `QWidget::windowHandle()`. `QtInputTest` passed on the Mac, fnk and gamingpc. [input](/input.md)

## 2026-12-10
* **Requirements**: `composer.json` requires what `src/` imports: `venusian-surface/contracts`, `drawing` and `windowing` from 0.11.6, `venusian-voyager/contracts` and `nuts-and-bolts` from 0.11.2. `ext-appkit` is suggested for the Dock action; `ext-posi` is dropped, nothing uses it. [overview](/overview.md)
* **Drawing surface**: the window hosts a `Surface\Contracts\Drawing\DrawingSurface` queued before `stage()` (design `designs/drawing-surface.md` in venusian/topside). A stage with a surface is a `QWindow` in a window container that is the top-level window; a `ShaderSurface` naming `opengl`, `vulkan` or `metal` sets `OPEN_GL_SURFACE`, `VULKAN_SURFACE` or `METAL_SURFACE` on it before Qt makes its platform window. Any other name is refused before a window is made. The handle: `winId()` as `COCOA_VIEW` on macOS; `winId()` as `X11_WINDOW` with `QX11Application::display()` on xcb; `QWaylandWindow::surface()` as `WAYLAND_SURFACE` with `QWaylandApplication::display()` on Wayland (Qt 6.5+). Qt lends no memory. Size: `width()`, `height()` × `devicePixelRatio()`. `open()` refuses while a surface is queued. Requires `venusian-surface/drawing`. [testing](/runbooks/testing.md)

## 2026-12-09
* **Creation**: bundle seeded for the connection phase of 0.11 — [overview](/overview.md), [connecting](/connecting.md), [configuration](/configuration.md), [testing](/runbooks/testing.md). `QtWindowBridge` over `QtWindowingAPI`; 11 passed on Homebrew PHP 8.4 ZTS.
