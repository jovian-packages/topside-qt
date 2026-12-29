<?php

namespace Jovian\UIToolkits\Qt\UI\Concerns;

use QApplication;
use QCursor;
use QEvent;
use QEventFilter;
use QInputMethodEvent;
use QKeyEvent;
use QMouseEvent;
use QObject;
use QWheelEvent;
use QWidget;
use Qt\FocusPolicy;
use Qt\ScrollPhase;
use Qt\WidgetAttribute;
use Jovian\UIToolkits\Qt\Input\EditingKeys;
use Jovian\UIToolkits\Qt\Input\QtKeys;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\UI\TextCommand;
use WeakMap;
use WeakReference;

/**
 * What a person does on a canvas, through one event filter: the pointer, the wheel, the keys, and the
 * keyboard focus. A canvas is given only what it listens for.
 */
trait HearsPeople
{
    /** @var WeakMap<QWidget, WeakReference<self>>|null the canvas of each widget */
    private static ?WeakMap $canvases = null;

    private ?QEventFilter $hearing = null;

    /** @var array{float, float} where the pointer last was */
    private array $pointerAt = [0.0, 0.0];

    /** Whether the pointer is not in the canvas: it comes in with its next move, which says where. */
    private bool $isOutside = true;

    /** The press before this one, which a further one close to it in time and place counts on from. */
    private ?PointerButton $pressed = null;

    private int $clicks = 0;

    private float $pressedAt = 0.0;

    /** @var array{float, float} */
    private array $pressedOn = [0.0, 0.0];

    /** What the pointer looks like and what its tooltip says, as Qt was last told. */
    private ?\Qt\CursorShape $shownCursor = null;

    private ?string $shownTooltip = null;

    /** Whether a press on the canvas is listened for: one that is not goes on to what holds the canvas. */
    private bool $hearsPresses = false;

    private bool $hearsKeys = false;

    /**
     * The canvas a widget is of, or null.
     */
    public static function ofWidget(?QWidget $widget): ?static
    {
        return is_null($widget) ? null : (self::$canvases[$widget] ?? null)?->get();
    }

    /**
     * Gives the canvas a command chosen from a menu.
     */
    public function command(TextCommand $command): bool
    {
        return $this->textCommanded($command);
    }

    protected function applyListening(array $events): void
    {
        $wants = static fn (CanvasEvent ...$any): bool => array_any($any, static fn (CanvasEvent $event): bool => in_array($event, $events, true));

        $this->hearsPresses = $wants(CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE);
        $this->hearsKeys = $wants(CanvasEvent::KEY_PRESS, CanvasEvent::KEY_RELEASE, CanvasEvent::TEXT, CanvasEvent::COMMAND);
        // Composed text, as of a dead key, comes only to a widget that asks for it.
        $this->widget->setAttribute(WidgetAttribute::INPUT_METHOD_ENABLED, $wants(CanvasEvent::TEXT));
        $this->hear();
    }

    /**
     * A canvas with a stage is drawn on a window of its own, which is where Qt sends what is done on it.
     */
    private function hear(): void
    {
        if (!is_null($this->hearing)) {
            return;
        }

        self::$canvases ??= new WeakMap();
        self::$canvases[$this->widget] = WeakReference::create($this);
        $this->widget->setAttribute(WidgetAttribute::MOUSE_TRACKING);
        $this->hearing = new QEventFilter(fn (QObject $watched, QEvent $event): bool => $this->heard($event));
        ($this->stage() ?? $this->widget)->installEventFilter($this->hearing);
    }

    /**
     * Whether the canvas took the event, which then goes no further.
     */
    private function heard(QEvent $event): bool
    {
        return match ($event->type()) {
            QEvent\Type::MOUSE_BUTTON_PRESS, QEvent\Type::MOUSE_BUTTON_DBL_CLICK => $event instanceof QMouseEvent && $this->press($event),
            QEvent\Type::MOUSE_BUTTON_RELEASE => $event instanceof QMouseEvent && $this->letGo($event),
            QEvent\Type::MOUSE_MOVE => $event instanceof QMouseEvent && $this->move($event),
            QEvent\Type::LEAVE => $this->leave(),
            QEvent\Type::WHEEL => $event instanceof QWheelEvent && $this->turn($event),
            QEvent\Type::KEY_PRESS => $event instanceof QKeyEvent && $this->hearsKeys && $this->keyDown($event),
            QEvent\Type::KEY_RELEASE => $event instanceof QKeyEvent && $this->hearsKeys && $this->keyUp($event),
            QEvent\Type::INPUT_METHOD => $event instanceof QInputMethodEvent && $this->hearsKeys && $this->composed($event),
            QEvent\Type::FOCUS_IN => $this->tellFocus(true),
            // A menu that opens takes the keys and leaves the focus where it is, and Qt still says it went.
            QEvent\Type::FOCUS_OUT => QApplication::focusWidget() !== $this->widget && $this->tellFocus(false),
            default => false,
        };
    }

    private function press(QMouseEvent $event): bool
    {
        $button = $this->buttonOf($event);
        [$x, $y] = $this->point($event);

        if (is_null($button)) {
            return false;
        }

        $hints = QApplication::styleHints();
        $near = $hints->mouseDoubleClickDistance();
        $now = microtime(true);
        $goesOn = $button === $this->pressed && ($now - $this->pressedAt) * 1000 <= $hints->mouseDoubleClickInterval()
            && abs($x - $this->pressedOn[0]) <= $near && abs($y - $this->pressedOn[1]) <= $near;
        // Qt has a name for the second press and none for the third.
        $this->clicks = $event->type() === QEvent\Type::MOUSE_BUTTON_DBL_CLICK ? 2 : ($goesOn ? $this->clicks + 1 : 1);
        [$this->pressed, $this->pressedAt, $this->pressedOn] = [$button, $now, [$x, $y]];

        return $this->hearsPresses && $this->pointerPressed($button, $x, $y, $this->clicks, QtKeys::modifiers($event->modifiers()));
    }

    private function letGo(QMouseEvent $event): bool
    {
        $button = $this->buttonOf($event);
        $at = $this->point($event);

        return !is_null($button) && $this->pointerReleased($button, ...[...$at, QtKeys::modifiers($event->modifiers())]) && $this->hearsPresses;
    }

    private function move(QMouseEvent $event): bool
    {
        $at = $this->point($event);
        $this->showArea(...$at);
        $modifiers = QtKeys::modifiers($event->modifiers());

        if ($this->isOutside) {
            $this->isOutside = false;
            $this->pointerEntered(...[...$at, $modifiers]);
        }

        return $this->pointerMoved(...[...$at, $modifiers]) && $this->hearsPresses;
    }

    private function leave(): bool
    {
        $this->isOutside = true;
        $this->pointerLeft(...[...$this->pointerAt, QtKeys::modifiers(0)]);

        return false;
    }

    /**
     * Qt's wheel is in eighths of a degree, 120 a notch, and a touchpad's movement in points. Qt's x is
     * negated and its y is not, as the pointer's driver has them (QtInput).
     */
    private function turn(QWheelEvent $event): bool
    {
        [$pixels, $angle, $at] = [$event->pixelDelta(), $event->angleDelta(), $event->position()];
        $modifiers = QtKeys::modifiers($event->modifiers());

        return $pixels->isNull() || $event->phase() === ScrollPhase::NO_SCROLL_PHASE
            ? $this->pointerScrolled(-$angle->x() / 120, $angle->y() / 120, false, $at->x(), $at->y(), $modifiers)
            : $this->pointerScrolled(-$pixels->x(), $pixels->y(), true, $at->x(), $at->y(), $modifiers);
    }

    /**
     * The key is posted first, then what it means: its text or a command. A key that gave nothing goes on to
     * the window, which moves the focus with Tab. The menu's shortcuts have had it before.
     */
    private function keyDown(QKeyEvent $event): bool
    {
        $modifiers = QtKeys::modifiers($event->modifiers());
        $isMac = PHP_OS_FAMILY === 'Darwin';
        $primary = $isMac ? $modifiers->meta : $modifiers->control;
        $isTab = in_array(\Qt\Key::tryFrom($event->key()), [\Qt\Key::TAB, \Qt\Key::BACKTAB], true);

        if ($isTab && !$this->takesTab()) {
            return false;
        }

        $key = QtKeys::key($event);
        $taken = !is_null($key) && $this->keyPressed($key, $modifiers, $event->isAutoRepeat());
        $command = EditingKeys::command($event->key(), $modifiers->shift, $isMac ? $modifiers->alt : $modifiers->control, $primary);

        if (!is_null($command)) {
            return $this->textCommanded(...$command) || $taken;
        }

        if ($primary || $modifiers->control || $modifiers->meta) {
            return $taken;
        }

        return $this->commit($event->text()) || $taken;
    }

    /** Qt sends a held key's repeats as a release and a press: the key is still down. */
    private function keyUp(QKeyEvent $event): bool
    {
        $key = QtKeys::key($event);

        return !is_null($key) && !$event->isAutoRepeat() && $this->keyReleased($key, QtKeys::modifiers($event->modifiers()));
    }

    private function composed(QInputMethodEvent $event): bool
    {
        return $this->commit($event->commitString());
    }

    private function commit(string $text): bool
    {
        return $text !== '' && preg_match('/^\p{Cc}/u', $text) === 0 && $this->textCommitted($text);
    }

    private function tellFocus(bool $hasFocus): bool
    {
        $this->focusChanged($hasFocus);

        return false;
    }

    protected function applyFocusable(bool $focusable): void
    {
        $this->widget->setFocusPolicy($focusable ? FocusPolicy::STRONG_FOCUS : FocusPolicy::NO_FOCUS);
        $this->hear();
    }

    protected function applyFocus(bool $focus): bool
    {
        $focus ? $this->widget->setFocus() : $this->widget->clearFocus();

        return $focus === $this->hasFocus();
    }

    /**
     * Whether the window's keyboard goes to the canvas, also while another window has it.
     */
    private function hasFocus(): bool
    {
        return $this->widget->window()->focusWidget() === $this->widget;
    }

    protected function applyCursors(array $cursors): void
    {
        $this->hear();
        $this->showArea(...$this->pointerAt);
    }

    protected function applyTooltips(array $tooltips): void
    {
        $this->hear();
        $this->showArea(...$this->pointerAt);
    }

    /**
     * Gives the widget the cursor and the tooltip of the area the pointer is in: Qt has one of each for a
     * widget. Of areas inside one another the smallest has its way, and the style's are under them all.
     */
    private function showArea(float $x, float $y): void
    {
        $in = static fn (CanvasCursor|CanvasTooltip $area): bool => $x >= $area->rect->x && $x < $area->rect->x + $area->rect->width
            && $y >= $area->rect->y && $y < $area->rect->y + $area->rect->height;

        $under = array_values(array_filter($this->cursors(), $in));
        usort($under, static fn (CanvasCursor $one, CanvasCursor $other): int => ($one->rect->width * $one->rect->height) <=> ($other->rect->width * $other->rect->height));
        $cursor = QtToolkitAPI::cursorShape(($under[0] ?? null)?->cursor ?? $this->style()->cursor);

        if ($cursor !== $this->shownCursor) {
            $this->shownCursor = $cursor;
            is_null($cursor) ? $this->widget->unsetCursor() : $this->widget->setCursor(new QCursor($cursor));
        }

        $tooltip = $this->tooltips() === [] ? $this->style()->tooltip : array_find($this->tooltips(), $in)?->text;

        if ($tooltip !== $this->shownTooltip) {
            $this->shownTooltip = $tooltip;
            $this->widget->setToolTip($tooltip ?? '');
        }
    }

    /** Qt::MouseButton, qnamespace.h. */
    private function buttonOf(QMouseEvent $event): ?PointerButton
    {
        return match ($event->button()) {
            0x01 => PointerButton::LEFT,
            0x02 => PointerButton::RIGHT,
            0x04 => PointerButton::MIDDLE,
            0x08 => PointerButton::BACK,
            0x10 => PointerButton::FORWARD,
            default => null,
        };
    }

    /**
     * @return array{float, float}
     */
    private function point(QMouseEvent $event): array
    {
        $at = $event->position();

        return $this->pointerAt = [$at->x(), $at->y()];
    }

    /**
     * The filter holds the canvas and the canvas holds the widget, so it is taken off.
     */
    private function hearNobody(): void
    {
        if (!is_null($this->hearing)) {
            ($this->stage() ?? $this->widget)->removeEventFilter($this->hearing);
            $this->hearing = null;
        }
    }
}
