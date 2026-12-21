---
type: Module
title: Input
description: Qt's input driver for topside's Input component — an event filter on each QWindow a watched window's keys and mouse reach, staged or holding widgets; Qt reads no game controllers.
resource: src/Input/QtInput.php
tags: [qt, input, keyboard, mouse]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T00:30:00Z }
sources:
  - id: driver
    resource: src/Input/QtInput.php
    title: QtInput
  - id: window
    resource: src/Windowing/QtWindow.php
    title: QtWindow
  - id: test
    resource: tests/Feature/QtInputTest.php
    title: QtInputTest
---

# The driver

`QtInput` implements topside's `WatchesKeyboards` and `WatchesPointers`; Qt reads no game controllers, so an application on Qt names another driver for them. The provider adds it to `Surface\Input\InputManager` as `qt`, made with the container's `QtWindowBridge`.[^driver]

# How events are seen

`QtWindow::filterInput()` installs one `QEventFilter` on each `QWindow` the window's keys and mouse reach: the stage's own `QWindow`, which has them over a drawing surface, and the window's `windowHandle()` (ext-qt `cd72168`), which has them for its widgets before any widget does. The filter hands each key, mouse and wheel event to the sinks and always answers false, so Qt delivers it as it would.[^window][^driver]

- **Keys.** Only a press and a release are keys; a shortcut override, also a `QKeyEvent`, is not. On macOS the key is `Key::fromDarwin(nativeVirtualKey())`, always: Qt's scan code is 0 there and the A key's virtual key is 0 too (measured, Qt 6.11). On X11 and Wayland it is `Key::fromLinux(nativeScanCode() - 8)`, since Qt's native scan code is the X key code there (qtbase `qxcbkeyboard.cpp:885`, qtwayland `qwaylandinputdevice.cpp:1300`); a key event Qt made itself has scan code 0, as its on-screen keyboard's and input methods' do, and is named from Qt's key: a letter by its letter, a shifted symbol by the US key it is on, a key with the keypad modifier as a keypad key, a modifier as the left one.
- **Modifiers** are Qt's bits (`qnamespace.h:1074-1077`). On macOS Qt's Control is the Command key and its Meta the Control key, so they are swapped back. Qt gives a modifier key's own press and release the modifiers from before it; topside's keyboard sets that key's own modifier itself.
- **Repeats.** Qt sends a held key's repeats as a release and a press, both marked auto-repeat; the release is dropped and the press is a repeat. Holding a key on X11 for 1.2 s gave one press, 24 repeats and one release.
- **Text.** Qt gives each key press its text, so text entry is the driver's own: a press's text reaches the sink only while it is on.
- **Mouse.** Only a press, a double click, a release and a move are read; a mouse event on decorations Qt draws itself is not the content's. A position is in the receiving `QWindow`, which is the window's content. A double click, which Qt sends in place of the second press, is a press. Buttons are Qt's bits (`qnamespace.h:65-71`).
- **Wheel.** `angleDelta()` in notches of 120, unless the device scrolls in phases, as a touchpad does, when `pixelDelta()` is points. Qt on macOS gives a mouse wheel a pixel delta too, with no phase (`qnsview_mouse.mm:650-657`). Qt's x is AppKit's scrolling x on macOS and +120 for a wheel turned left on X11 (`qnsview_mouse.mm:639`, `qxcbwindow.cpp:1853`), so it is negated, as the other drivers turn it.

# Tested

`QtInputTest` stages one window and sends Qt-made `QKeyEvent`s, `QMouseEvent`s and a `QWheelEvent` to its stage with `QCoreApplication::sendEvent()`. A refusal opens none. 2 passed on the Mac (Qt 6.11), fnk (Qt 6.8, Wayland) and gamingpc (Qt 6.4, X11), 2026-12-14. Real keys with native codes, typing, a click and the wheel were checked on a staged window on all three with Quartz events, xdotool and a uinput device.[^test]

[^driver]: QtInput
[^window]: QtWindow
[^test]: QtInputTest
