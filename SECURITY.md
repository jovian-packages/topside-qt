# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories. Fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Use **Report a vulnerability** on this repository's **Security** tab to report it privately. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development. Before 1.0 there is no response-time commitment.

## Security model

- **Application arguments and plugins.** Keep Qt startup arguments, library paths and environment settings under application control. They affect the process-wide application and the native plugins it loads.
- **Web and media content.** Validate URLs, schemes and file paths before passing them to web views, media players or image readers. Keep Qt and its codecs updated. Keep the WebEngine sandbox enabled in applications.
- **Input.** The Qt input driver watches events delivered to application windows. Exclude typed text and private widget values from logs and reports.
- **Drawing surfaces.** Treat native handles and pixel addresses as process-local resources. Keep buffers valid until presentation completes. Release images and detach surfaces before their native owners go away.
- **Reports.** Include the PHP version and thread mode, OS, Qt and ext-qt versions, platform plugin and affected widget or surface. Use synthetic input and shareable media in reproducers.
