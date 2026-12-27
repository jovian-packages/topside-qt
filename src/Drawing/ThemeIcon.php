<?php

namespace Jovian\UIToolkits\Qt\Drawing;

use QIcon;
use QRect;
use QSize;
use QColor;
use QPainter;
use QPalette;
use QApplication;

/**
 * An icon of the desktop's theme by its name. A theme's symbolic icons, whose names end in
 * -symbolic, are one colour meant to be drawn in the colour of the text beside them. Qt draws them
 * in the colour of the file, so here the icon's own shape is painted over in the colour asked for.
 * Drawing a theme of SVG icons, as most are, takes Qt's SVG plugin.
 */
final class ThemeIcon
{
    /** Null when the theme has no such icon, or Qt cannot draw the file it has. */
    public static function named(string $name, QColor $color, int $size = 16): ?QIcon
    {
        $icon = QIcon::fromTheme($name);
        if ($icon->isNull()) {
            return null;
        }

        $picture = $icon->pixmap(new QSize($size, $size));
        if ($picture->isNull()) {
            return null;
        }

        if (!str_ends_with($name, '-symbolic')) {
            return $icon;
        }

        $painter = new QPainter($picture);
        $painter->setCompositionMode(QPainter\CompositionMode::SOURCE_IN);
        $painter->fillRect(new QRect(0, 0, $size, $size), $color);
        $painter->end();

        return new QIcon($picture);
    }

    /** The colour the application's palette gives a role: what text on a button or in a field is drawn in. */
    public static function ink(QPalette\ColorRole $role): QColor
    {
        return QApplication::palette()->color($role);
    }
}
