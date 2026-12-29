<?php

namespace Jovian\UIToolkits\Qt\UI;

use Surface\Toolkits\UI\TKSpacer;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;
use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use Jovian\UIToolkits\Qt\UI\Concerns\PacksChildrenFromTheStart;
use QWidget;
use QScrollArea;
use Surface\Toolkits\UI\TKScrollView;
use Surface\Toolkits\UI\TKPrimitive;

/**
 * A QScrollArea scrolls one widget, and deletes the one it had when it is given another. So the
 * scrolled content is a widget of the view's own that stacks every child, with the view's spacing
 * between them: down, or along when the view only scrolls sideways.
 */
class QtScrollView extends TKScrollView
{
    use DeletesItsWidget;
    use PacksChildrenFromTheStart;

    protected QScrollArea $widget;

    protected QWidget $content;

    protected \QBoxLayout $layout;

    protected \QEventFilter $resized;

    public function native(): QScrollArea { return $this->widget; }

    /** Whether the scrolled content runs down, as a column does. */
    public function runsDown(): bool
    {
        return !($this->horizontal && !$this->vertical);
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QScrollArea();
        $this->widget->setWidgetResizable(true);
        $this->widget->setFrameShape(\QFrame\Shape::NO_FRAME);
        // A view that does not scroll sideways has no bar for it, and one that does not scroll down none for that.
        $this->widget->setHorizontalScrollBarPolicy($this->horizontal ? \Qt\ScrollBarPolicy::AS_NEEDED : \Qt\ScrollBarPolicy::ALWAYS_OFF);
        $this->widget->setVerticalScrollBarPolicy($this->vertical ? \Qt\ScrollBarPolicy::AS_NEEDED : \Qt\ScrollBarPolicy::ALWAYS_OFF);

        $this->content = new QWidget();
        $this->layout = $this->runsDown() ? new \QVBoxLayout($this->content) : new \QHBoxLayout($this->content);
        $this->layout->setContentsMargins(0, 0, 0, 0);
        $this->layout->setSpacing($this->spacing);
        $this->startPacking();
        $this->widget->setWidget($this->content);
        // Qt fills a scroll area and its content with the palette's window colour; Topside's shows the page behind it.
        // A style sheet here would reach every widget inside, so the filling is turned off instead.
        $this->widget->viewport()->setAutoFillBackground(false);
        $this->content->setAutoFillBackground(false);

        $moved = function (): void {
            $vp = $this->widget->viewport();
            $this->scrolled(
                $this->widget->horizontalScrollBar()?->value() ?? 0,
                $this->widget->verticalScrollBar()?->value() ?? 0,
                $vp?->width() ?? 0,
                $vp?->height() ?? 0,
            );
        };
        // What is seen changes as the view is laid out and resized too, with nothing scrolled.
        $this->resized = new \QEventFilter(static function ($watched, \QEvent $event) use ($moved): bool {
            if ($event->type() === \QEvent\Type::RESIZE) {
                $moved();
            }

            return false;
        });
        $this->widget->viewport()->installEventFilter($this->resized);

        foreach ([$this->widget->verticalScrollBar(), $this->widget->horizontalScrollBar()] as $bar) {
            if (!is_null($bar)) {
                \QObject::connect($bar, 'valueChanged(int)', $moved);
            }
        }
    }

    protected function applySpacing(int $spacing): void { $this->layout->setSpacing($spacing); }
    /** Qt holds a bar within its range by itself. */
    protected function applyOffset(int $x, int $y): array
    {
        $across = $this->widget->horizontalScrollBar();
        $down = $this->widget->verticalScrollBar();

        if ($this->horizontal) {
            $across?->setValue($x);
        }
        if ($this->vertical) {
            $down?->setValue($y);
        }

        return [$across?->value() ?? 0, $down?->value() ?? 0];
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->packChild($native);

            // Each child is placed by its own style and by what holds it; a box that gains a spacer takes the room along its axis.
            $api = $this->kit->api();
            if ($api instanceof QtToolkitAPI) {
                $api->place($child);
                if ($child instanceof TKSpacer && !$this instanceof QtScrollView) {
                    $api->place($this);
                }
            }
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->unpackChild($native);
            $api = $this->kit->api();
            if ($api instanceof QtToolkitAPI) {
                $api->letSlotGo($child);
            }
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $this->repackChild($native, $index);
        }
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
