# jovian/topside-qt

Build Qt 6 interfaces with [Venusian Topside](https://github.com/VenusianPHP/topside) on Linux and macOS. Open a window for native widgets and menus, stage one for a drawing surface, or embed a canvas in a widget layout. Qt also supplies window input, image decoding, audio and video playback, and web views.

## Requirements

- PHP `~8.4.27 || ^8.5.12`, including PHP 8.6, and Topside 0.12.3 or later in 0.12.
- [ext-qt](https://github.com/php-io-extensions/qt) `^0.12.3` with Qt 6.4 or later, including Multimedia and WebEngine.
- On Linux, Qt's SVG plugin (`libqt6svg6` on Debian and Ubuntu), for the icons a button, a dropdown, a search field and the media controls name from the desktop's theme. Most themes are SVG; without the plugin those icons are blank.
- On GNOME, a PHP without `ext-gtk`. Qt reads the desktop's colours through GTK 3, which cannot share a process with the GTK 4 that extension loads.
- A desktop session for windows. Voyager uses `ext-epoll` on Linux or `ext-kqueue` on macOS to give Qt a loop descriptor. Optional `ext-appkit` removes the Dock icon on shutdown.

## Install

Match the native packages to your PHP version and thread mode. The examples use PHP 8.4 NTS.

On Debian or Ubuntu with the [APT repository](https://github.com/php-io-extensions/apt) configured, install the native packages.

```bash
sudo apt install php8.4-qt php8.4-epoll
```

On macOS, install the build dependencies with Homebrew and the [Qt extension](https://github.com/php-io-extensions/qt/tree/0.12.x) with PIE for the same PHP.

```bash
brew install qt pkgconf vulkan-headers php-io-extensions/tap/php8.4-kqueue
pie install php-io-extensions/qt
```

Check that the application CLI loads Qt 0.12.3 or later in 0.12. Once the package is available through Composer, install it in the Topside application.

```bash
php --ri qt
composer require jovian/topside-qt:^0.12.2
```

## Use

Venusian discovers [QtServiceProvider](src/Providers/QtServiceProvider.php) through Composer. Select Qt for a toolkit application in its environment.

```dotenv
UI_TOOLKITS_DEFAULT_LIBRARY=qt
```

With the application's Qt window bridge online, open a widget window and use the toolkit bridge to populate it.

```php
use Surface\Contracts\Windowing\WindowOptions;

$window = $app['window-bridge:qt']->window('preview');
if (!$window->open(new WindowOptions(title: 'Preview', width: 480, height: 320))) {
    throw new RuntimeException('Could not open the Qt preview.');
}

$kit = $app['toolkit-bridge:qt']->kit($window);
$body = $kit->column('body', spacing: 8, padding: 12);
$body->label('heading', 'Preview');
$body->button('refresh', 'Refresh');
```

Topside drives the Qt event loop. Close each window before taking the bridge offline. The process shares one `QApplication`.

## Config

| Setting | Behaviour |
|---|---|
| `WINDOW_STAGES_DEFAULT_LIBRARY=qt` | Queue a pixel or shader surface before calling `stage()`. A shader surface receives a Cocoa, X11 or Wayland handle from Qt. |
| `INPUT_KEYBOARD=qt` and `INPUT_POINTER=qt` | Receive input for watched Qt windows. The driver leaves normal Qt event delivery intact. |
| `DEFAULT_IMAGES_ENGINE=qt` | Decode files with Qt's image plugins once the application exists. Release decoded images before shutting down the image bridge. |

`ui-toolkits.libraries.qt.stylesheet` names a file of Qt style sheets for the application's own widgets, over the style the person has. A window takes the light or dark appearance it is asked for; Qt draws an application in one palette, so all its windows have it. The application's `app.id` is what the desktop knows its windows by.

[config/qt.php](config/qt.php) supplies `q_application.arguments` under both `windowing.libraries.qt` and `ui-toolkits.libraries.qt`. The bridge reads the toolkit settings when it constructs the application. The first argument names the application and defaults to `PHP_BINARY`.

## Testing

The [testing runbook](.okf/runbooks/testing.md) covers the native dependencies and individual test files. [CI](.github/workflows/tests.yml) runs PHP 8.4, 8.5 and 8.6, both NTS and ZTS, on macOS Sequoia and on Ubuntu 24.04 for x86 and Arm64. Ubuntu uses Xvfb and Openbox. The tests use POSI for pixel buffers, and epoll or kqueue for loop wakeups.

See [SECURITY.md](SECURITY.md) for private reporting and [LICENSE](LICENSE) for the MIT license.
