# Agent guidance — jovian/topside-qt

1. Read [the package index](.okf/index.md) and the relevant Topside contracts before changing behaviour. Keep the window, toolkit and image bridges and the input driver registered through [QtServiceProvider](src/Providers/QtServiceProvider.php).
2. Use the native ext-qt bindings. Keep sibling Jovian packages out of runtime, tests and CI. Optional macOS Dock cleanup calls ext-appkit directly.
3. Preserve the single process-wide QApplication. Release watches, windows and image buffers in their owning lifetimes. Keep widget windows, staged surfaces and embedded canvases distinct. Never substitute an X11 window ID for a Wayland surface.
4. Use [the testing runbook](.okf/runbooks/testing.md) in a disposable checkout. Run one file per PHP process. Ask Angel before opening windows on the Mac. Use the physical Pi through the `fnk` shell alias for local Linux verification. Do not start Docker. CI uses Xvfb for Linux window tests. Keep the real input, focus, media and pixel checks. Avoid performance assertions and assumptions tied to one machine.
5. Keep the three Ubuntu jobs on PHP 8.4, 8.5 and 8.6. Verify Qt, POSI and epoll before Composer. Preserve branch-only pushes, cancellation of superseded runs and exact-commit reuse on main.
6. Keep the README, security model and relevant knowledge notes aligned with changes to public behaviour or native resource handling.
