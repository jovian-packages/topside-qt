---
type: Runbook
title: Testing
description: Run individual Qt tests against real native libraries and exercise the complete suite on X11.
resource: tests/
tags: [testing, pest, qt]
status: draft
generated: { by: codex, at: 2026-12-21T21:00:14+00:00 }
---

# Workbench

Use a disposable copy so generated dependencies and lock files stay outside the checkout. Load ext-qt and ext-posi 0.12.x. Voyager needs ext-epoll on Linux or ext-kqueue on macOS for the sleeper tests. POSI supplies pixel allocation, copying and readback. PHP's standard posix extension serves a different purpose.

```bash
workbench="$(mktemp -d)"
cp -R composer.json config src tests "$workbench/"
cd "$workbench"
composer update --prefer-stable --no-interaction --no-progress --optimize-autoloader --strict-psr-autoloader
```

Use a fresh PHP process per file. Qt shares a QApplication and native resources within a process. Discard the workbench after testing.

# Windowless checks

These files run with Qt's offscreen plugin. On the Mac, ask Angel before running any file that opens a window.

```bash
for name in QtWindowingAPI QtWindowBridge QtImages QtSleeper QtMenuBar; do
  QT_QPA_PLATFORM=offscreen php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped "tests/Unit/${name}Test.php" || break
done
```

# Full Linux run

Use the dependencies in [tests.yml](../../.github/workflows/tests.yml). Xvfb supplies an X11 display for the native handles. Openbox manages focus. Qt Multimedia needs codecs for the bundled MP4 and generated WAV. The widgets test uses a blank WebEngine view and muted players. Run as an ordinary user.

```bash
export QT_QPA_PLATFORM=xcb LIBGL_ALWAYS_SOFTWARE=1
dbus-run-session -- xvfb-run -a -s "-screen 0 1280x1024x24 -noreset" bash -e <<'BASH'
openbox --sm-disable &
for file in tests/Unit/*Test.php tests/Feature/*Test.php; do
  php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped "$file"
done
BASH
```

Keep the canvas and drawing surface checks on a native platform. The offscreen plugin has no X11, Wayland or Cocoa handle. The commit, window and window-open files in Unit also open windows.

# CI

Three Ubuntu 24.04 jobs cover PHP 8.4, 8.5 and 8.6. Each verifies the PHP series and native modules before resolving published dependencies. On main, each job skips setup and testing only after verifying the latest default-branch push for the exact commit succeeded in this workflow. An uncertain result runs tests. Tags skip the workflow. Manual runs always request the full suite.
