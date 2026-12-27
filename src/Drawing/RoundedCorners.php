<?php

namespace Jovian\UIToolkits\Qt\Drawing;

use QPainterPath;
use Surface\Contracts\Toolkits\UI\Corners;

/**
 * The outline of a rectangle whose corners are rounded, each by its own radius, for a painter to
 * clip to: a Qt style sheet rounds a widget's background and not what is painted on it.
 */
final class RoundedCorners
{
    public static function path(int $width, int $height, Corners $corners): QPainterPath
    {
        // Two corners on a side are no larger together than the side.
        $most = min($width, $height) / 2;
        [$topLeft, $topRight, $bottomRight, $bottomLeft] = array_map(
            static fn (int $radius): float => (float) min(max(0, $radius), $most),
            [$corners->topLeft, $corners->topRight, $corners->bottomRight, $corners->bottomLeft],
        );

        $path = new QPainterPath();
        $path->moveTo($topLeft, 0.0);
        $path->lineTo($width - $topRight, 0.0);
        $path->arcTo($width - 2 * $topRight, 0.0, 2 * $topRight, 2 * $topRight, 90.0, -90.0);
        $path->lineTo((float) $width, $height - $bottomRight);
        $path->arcTo($width - 2 * $bottomRight, $height - 2 * $bottomRight, 2 * $bottomRight, 2 * $bottomRight, 0.0, -90.0);
        $path->lineTo($bottomLeft, (float) $height);
        $path->arcTo(0.0, $height - 2 * $bottomLeft, 2 * $bottomLeft, 2 * $bottomLeft, -90.0, -90.0);
        $path->lineTo(0.0, $topLeft);
        $path->arcTo(0.0, 0.0, 2 * $topLeft, 2 * $topLeft, 180.0, -90.0);
        $path->closeSubpath();

        return $path;
    }

    public static function none(?Corners $corners): bool
    {
        return is_null($corners) || max($corners->topLeft, $corners->topRight, $corners->bottomRight, $corners->bottomLeft) <= 0;
    }
}
