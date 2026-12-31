<?php

namespace Jovian\UIToolkits\Qt\Windowing;

use Surface\Contracts\Windowing\WindowMode;

/**
 * A window's way over a display and back where the window system animates it, as macOS does. Qt answers
 * the state that was asked for at once, and macOS drops what is asked of a window it is still moving: one
 * asked out too soon goes on into full screen, and one asked over too soon stays out. This keeps what was
 * asked and says when to ask again. macOS also gives a window that was resized since it opened the size it opened with, so the size it
 * had is kept too. It is told what Qt says and touches no window.
 */
final class FullScreenPassage
{
    /** @var array{int, int}|null the window's size before it went over the display */
    private ?array $before = null;

    private bool $leaving = false;

    /** @var array{int, int}|null the size it was seen to have over the display since it was asked there */
    private ?array $over = null;

    /** @var array{int, int}|null */
    private ?array $restore = null;

    /** Asked over the display from this size. A window that was still on its way out keeps the size it had. */
    public function enter(int $width, int $height): void
    {
        if (!$this->leaving) {
            $this->before = [$width, $height];
        }
        [$this->leaving, $this->over] = [false, null];
    }

    /** Asked out. A window that was never asked over the display from here has nothing to wait for. */
    public function leave(): void
    {
        $this->leaving = !is_null($this->before);
    }

    /** Asked out, and still over the display. */
    public function leaving(): bool
    {
        return $this->leaving && !is_null($this->over);
    }

    /**
     * What Qt says of the window this turn.
     *
     * @return WindowMode|null what has to be asked of it again: full screen, or windowed
     */
    public function turn(bool $full, int $width, int $height): ?WindowMode
    {
        $size = [$width, $height];

        if ($full && ($size !== $this->before)) {
            $this->over = $size;
        } elseif (!$full && !$this->leaving && !is_null($this->before) && is_null($this->over)) {
            // It stopped being full screen without having been over the display: that ask was dropped.
            return WindowMode::FULL_SCREEN;
        } elseif (!$full && $this->leaving && !is_null($this->over) && ($size !== $this->over)) {
            $this->restore = $size === $this->before ? null : $this->before;
            [$this->leaving, $this->before, $this->over] = [false, null, null];
        }

        return ($this->leaving && $full) ? WindowMode::WINDOWED : null;
    }

    /**
     * The size to put the window back to, handed over once, when it came out with another.
     *
     * @return array{int, int}|null
     */
    public function sizeToRestore(): ?array
    {
        [$size, $this->restore] = [$this->restore, null];

        return $size;
    }
}
