<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QEvent;
use QEventFilter;
use QLabel;
use QObject;
use QPalette\ColorRole;
use QWidget;
use QSize;
use QTabWidget;
use QTabBar\ButtonPosition;
use Qt\AlignmentFlag;
use Qt\WidgetAttribute;
use WeakMap;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;
use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Tab;

/**
 * A QTabWidget. A tab the view manages has a mark before its title while it is changed, and the bar's own close
 * button while it can be closed.
 */
class QtTabView extends TKTabView
{
    use DeletesItsWidget;

    protected QTabWidget $widget;

    /** @var WeakMap<TKPrimitive, array{QWidget, QLabel}> each page's close button with the cross on it, held here since Qt made the button */
    protected WeakMap $crosses;

    protected QEventFilter $drawing;

    public function native(): QTabWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QTabWidget();
        $this->crosses = new WeakMap();
        $this->drawing = new QEventFilter(function (QObject $watched, QEvent $event): bool {
            // Under a style sheet a new palette comes as a new style.
            if ($watched === $this->widget && in_array($event->type(), [QEvent\Type::PALETTE_CHANGE, QEvent\Type::STYLE_CHANGE], true)) {
                foreach ($this->crosses as $page => $cross) {
                    $this->inkCross($page);
                }
            }

            // The cross is a widget of its own on the button, which draws none itself.
            return $event->type() === QEvent\Type::PAINT && $watched !== $this->widget;
        });
        $this->widget->installEventFilter($this->drawing);
        \QObject::connect($this->widget, 'currentChanged(int)', function (int $index): void { $this->tabChanged($index); });
        \QObject::connect($this->widget, 'tabCloseRequested(int)', function (int $index): void {
            $page = $this->pageAt($index);
            if (!is_null($page)) {
                $this->closePressed($page);
            }
        });
        // Said each time the dragged tab changes places with another, once the pages have too.
        \QObject::connect($this->widget->tabBar(), 'tabMoved(int,int)', function (int $from, int $to): void {
            $page = $this->pageAt($to);
            if (!is_null($page)) {
                $this->tabDropped($page, $to);
            }
        });
    }

    protected function applySelected(int $index): void { $this->widget->setCurrentIndex($index); }

    protected function applyTitles(array $titles): void
    {
        foreach ($titles as $index => $title) {
            if (!$this->managed) {
                $this->widget->setTabText($index, $this->plain($title));
            }
        }
    }

    protected function applyTab(TKPrimitive $page, Tab $tab): bool
    {
        $native = $page->native();
        $index = $native instanceof QWidget ? $this->widget->indexOf($native) : -1;

        if ($index < 0) {
            return false;
        }

        $button = $this->closeButton($index);

        if (!is_null($button)) {
            // Qt keeps the room of a button that is hidden, so it is given none. The tab is laid out as its text is set.
            $isShown = $this->isClosable() && $tab->closable;
            $size = $isShown ? $button->sizeHint() : new QSize(0, 0);
            $button->resize($size->width(), $size->height());
            $button->setVisible($isShown);
            $this->cross($page, $button);
        }

        $this->widget->setTabText($index, $this->plain(($tab->changed ? '• ' : '').$tab->title));

        return true;
    }

    protected function applyClosable(bool $closable): bool
    {
        $this->crosses = new WeakMap();
        $this->widget->setTabsClosable($closable);
        foreach ($this->children as $page) {
            $this->applyTab($page, $this->tabOf($page));
        }

        return true;
    }

    protected function applyReorderable(bool $reorderable): bool
    {
        $this->widget->setMovable($reorderable);

        return true;
    }

    /**
     * Draws a close button's cross in the color of the text beside it. Qt's own is a red box in some icon themes
     * and in none follows a dark palette. With no such icon in the theme, Qt's own stays.
     */
    private function cross(TKPrimitive $page, QWidget $button): void
    {
        if (($this->crosses[$page][0] ?? null) !== $button) {
            if (is_null(ThemeIcon::named('window-close-symbolic', ThemeIcon::ink(ColorRole::WINDOW_TEXT)))) {
                return;
            }

            $cross = new QLabel('', $button);
            $cross->setAttribute(WidgetAttribute::TRANSPARENT_FOR_MOUSE_EVENTS);
            $cross->setAlignment(AlignmentFlag::CENTER);
            $size = $button->sizeHint();
            $cross->setGeometry(0, 0, $size->width(), $size->height());
            $cross->show();
            $button->installEventFilter($this->drawing);
            $this->crosses[$page] = [$button, $cross];
        }

        $this->inkCross($page);
    }

    private function inkCross(TKPrimitive $page): void
    {
        $icon = ThemeIcon::named('window-close-symbolic', ThemeIcon::ink(ColorRole::WINDOW_TEXT));

        if (!is_null($icon)) {
            $this->crosses[$page][1]->setPixmap($icon->pixmap(new QSize(16, 16)));
        }
    }

    /** The style says which side of a tab its close button is on. */
    public function closeButton(int $index): ?QWidget
    {
        $bar = $this->widget->tabBar();

        return $bar->tabButton($index, ButtonPosition::LEFT_SIDE) ?? $bar->tabButton($index, ButtonPosition::RIGHT_SIDE);
    }

    private function pageAt(int $index): ?TKPrimitive
    {
        $native = $this->widget->widget($index);

        return is_null($native) ? null : array_find($this->children, static fn (TKPrimitive $child): bool => $child->native() === $native);
    }

    /** To Qt a single & marks the letter after it, and two of them are one. */
    private function plain(string $label): string
    {
        return str_replace('&', '&&', $label);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $index = (int) array_search($child, array_values($this->children), true);
            $this->widget->insertTab($index, $native, $this->plain($this->titles[$index] ?? $child->name()));
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $idx = $this->widget->indexOf($native);
            // Qt deletes the close button with its tab.
            unset($this->crosses[$child]);
            if ($idx >= 0) {
                $this->widget->removeTab($idx);
            }
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $idx = $this->widget->indexOf($native);
            if ($idx >= 0 && $idx !== $index) {
                unset($this->crosses[$child]);
                $label = $this->widget->tabText($idx);
                $this->widget->removeTab($idx);
                $this->widget->insertTab($index, $native, $label);
                if ($this->managed) {
                    $this->applyTab($child, $this->tabOf($child));
                }
            }
        }
    }

    protected function destroyNative(): void
    {
        $this->widget->removeEventFilter($this->drawing);
        $this->deleteWidget($this->widget);
    }
}
