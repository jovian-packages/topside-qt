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

Use the dependencies in [linux-cells.sh](../../.github/scripts/linux-cells.sh). Xvfb supplies an X11 display for the native handles. Openbox manages focus. Qt Multimedia needs codecs for the bundled MP4 and generated WAV. Install the GStreamer base, good, bad, libav and PulseAudio plugins plus pulseaudio and pulseaudio-utils. The private null sink lets muted audio play without a sound card. The widgets test uses a blank WebEngine view and muted players. Run as an ordinary user.

```bash
export QT_QPA_PLATFORM=xcb LIBGL_ALWAYS_SOFTWARE=1
dbus-run-session -- xvfb-run -a -s "-screen 0 1280x1024x24 -noreset" bash -e <<'BASH'
# Qt Multimedia opens an audio output even for muted playback.
export PULSE_RUNTIME_PATH="$(mktemp -d)"
export PULSE_SERVER="unix:$PULSE_RUNTIME_PATH/native" PULSE_SINK=qt_ci
pulseaudio -n --daemonize=yes --fail=yes --exit-idle-time=-1 \
  --load=module-native-protocol-unix --load="module-null-sink sink_name=$PULSE_SINK"
trap 'pactl exit' EXIT
pactl get-sink-volume "$PULSE_SINK"
openbox --sm-disable &
for file in tests/Unit/*Test.php tests/Feature/*Test.php; do   # tests/Desktop too, to see the widgets work: CI does not run it
  php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped "$file"
done
BASH
```

Keep the canvas and drawing surface checks on a native platform. The offscreen plugin has no X11, Wayland or Cocoa handle. The commit, window and window-open files in Unit also open windows.

# CI

Three jobs, each running PHP 8.4, 8.5 and 8.6 in NTS and ZTS. Each verifies the PHP and the native modules before resolving published dependencies, and runs every PHP and every file even after one fails.

| Job | Script | PHP | Extensions |
|---|---|---|---|
| Sequoia | [cells.sh](../../.github/scripts/cells.sh) | Homebrew, and `shivammathur/php` for ZTS | built by PIE 1.6 or later from their releases |
| Noble Arm64, Noble x86 | [linux-cells.sh](../../.github/scripts/linux-cells.sh), in an `ubuntu:noble` container | packages.sury.org, and the php-io-extensions apt repository for ZTS | the php-io-extensions apt repository |

Sequoia runs on the runner `RUNNER_MACOS_15` names, else on GitHub's `macos-15`, where pull requests always run. On main, the jobs are skipped only after verifying the latest default-branch push for the exact commit succeeded in this workflow. An uncertain result runs tests. Tags skip the workflow. Manual runs always request the full suite.
