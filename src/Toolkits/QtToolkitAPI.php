<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use Closure;
use QCursor;
use QDesktopServices;
use QEvent;
use QEventFilter;
use QFileDialog;
use QGraphicsOpacityEffect;
use QGridLayout;
use QHeightForWidthWidget;
use QPoint;
use QCoreApplication;
use QLabel;
use QMessageBox;
use QPropertyAnimation;
use QSizePolicy;
use QUrl;
use QVBoxLayout;
use QWidget;
use Qt\AlignmentFlag;
use Qt\CursorShape;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Align;
use Jovian\UIToolkits\Qt\UI\QtRow;
use Jovian\UIToolkits\Qt\UI\QtScrollView;
use Jovian\UIToolkits\Qt\UI\QtColumn;
use Jovian\UIToolkits\Qt\UI\QtImage;
use Jovian\UIToolkits\Qt\UI\QtCanvas;
use Jovian\UIToolkits\Qt\UI\QtButton;
use Jovian\UIToolkits\Qt\UI\QtSlot;
use Surface\Contracts\Toolkits\UI\Insets;
use Jovian\UIToolkits\Qt\UI\QtOverlay;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKSpacer;
use Surface\Contracts\Toolkits\UI\FontWeight;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class QtToolkitAPI extends ToolkitAPI
{
    /** @var array<string, QEventFilter> */
    protected array $clickWatchers = [];

    /** @var array<string, QPropertyAnimation> */
    protected array $animations = [];

    /** @var array<string, true> */
    protected array $loggedClipRadius = [];

    /** @var array<string, QHeightForWidthWidget> the item that keeps each shaped widget's shape, by its primitive's uuid */
    protected array $shapes = [];

    /** @var array<string, true> */
    protected array $loggedShape = [];

    /** @var array<string, QtSlot> the slot each child that needs one stands in, by its primitive's uuid */
    protected array $slots = [];

    /** @var array<string, true> the widgets a transition slides, by their primitives' uuids */
    protected array $slid = [];

    /** @var array<string, true> the widgets a transition fades, by their primitives' uuids */
    protected array $faded = [];

    /** @var array<string, QPoint> where a widget moved by a transition belongs, by its primitive's uuid */
    protected array $homes = [];

    /** @var array<string, string> style sheet declarations of a widget's own look, under what its style adds, by its primitive's uuid */
    protected array $looks = [];

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeWidget = $content->native();

        if ($nativeWindow instanceof QWidget && $nativeWidget instanceof QWidget) {
            $layout = $nativeWindow->layout() ?? new QVBoxLayout($nativeWindow);
            // The page reaches the window's edges: Qt's own margin and spacing around a layout are not Topside's.
            $layout->setContentsMargins(0, 0, 0, 0);
            $layout->setSpacing(0);
            $layout->addWidget($nativeWidget);
        }
    }

    public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeWidget = $content->native();

        if ($nativeWindow instanceof QWidget && $nativeWidget instanceof QWidget) {
            $nativeWindow->layout()?->removeWidget($nativeWidget);
            $nativeWidget->setParent(null);
        }
    }

    public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void
    {
        $widget = $primitive->native();
        if (!$widget instanceof QWidget) {
            return;
        }

        if ($style->fill !== $before->fill || $style->align != $before->align || $style->maxSize != $before->maxSize || $style->wrap !== $before->wrap || $style->margin != $before->margin) {
            $this->place($primitive);
            // What holds it may now take the room along its axis, or no longer.
            $parent = $primitive->parent();
            if ($style->fill !== $before->fill && !is_null($parent)) {
                $this->place($parent);
            }
        }

        if ($style->minSize !== $before->minSize) {
            $w = $style->minSize?->width ?? 0;
            $h = $style->minSize?->height ?? 0;
            $widget->setMinimumSize($w, $h);
        }

        if ($style->maxSize !== $before->maxSize) {
            $w = ($style->maxSize?->width ?? 0) > 0 ? $style->maxSize->width : 16777215;
            $h = ($style->maxSize?->height ?? 0) > 0 ? $style->maxSize->height : 16777215;
            $widget->setMaximumSize($w, $h);
        }

        if ($style->aspectRatio !== $before->aspectRatio) {
            $this->shape($primitive, $widget, $style->aspectRatio);
        }

        if ($style->padding !== $before->padding && !is_null($style->padding)) {
            $layout = $widget->layout();
            if (!is_null($layout)) {
                $p = $style->padding;
                $layout->setContentsMargins($p->left, $p->top, $p->right, $p->bottom);
            }
        }

        if ($widget instanceof QLabel) {
            if ($style->textAlign !== $before->textAlign && !is_null($style->textAlign)) {
                $widget->setAlignment(match ($style->textAlign) {
                    TextAlign::LEFT => AlignmentFlag::LEFT->value | AlignmentFlag::V_CENTER->value,
                    TextAlign::CENTER => AlignmentFlag::H_CENTER->value | AlignmentFlag::V_CENTER->value,
                    TextAlign::RIGHT => AlignmentFlag::RIGHT->value | AlignmentFlag::V_CENTER->value,
                });
            }
            if ($style->wrap !== $before->wrap && !is_null($style->wrap)) {
                $widget->setWordWrap($style->wrap);
            }
        }

        if ($style->tooltip !== $before->tooltip) {
            $widget->setToolTip($style->tooltip ?? '');
        }

        if ($style->cursor !== $before->cursor && !is_null($style->cursor)) {
            $widget->setCursor(new QCursor(
                $style->cursor === Cursor::POINTER ? CursorShape::POINTING_HAND_CURSOR : CursorShape::ARROW_CURSOR,
            ));
        }

        if ($primitive instanceof QtImage || $primitive instanceof QtCanvas) {
            // Its picture is painted, not a background, so it rounds its own corners.
            if ($style->cornerRadius != $before->cornerRadius) {
                $primitive->round($style->cornerRadius);
            }
        } elseif ($style->clip === true && !is_null($style->cornerRadius)) {
            $uuid = $primitive->uuid();
            if (!isset($this->loggedClipRadius[$uuid])) {
                $this->loggedClipRadius[$uuid] = true;
                $bridge = $primitive->kit()->bridge();
                if ($bridge instanceof ToolkitLibraryConnectionBridge) {
                    $bridge->logFailure("Qt style sheet cornerRadius applies to background only on [{$primitive->path()}].");
                }
            }
        }

        $this->applyStyleSheet($primitive->uuid(), $widget, $style);

        if ($primitive instanceof QtButton && !($style->color?->equals($before->color) ?? is_null($before->color))) {
            $primitive->inkIcon();
        }
    }

    public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void
    {
        $widget = $primitive->native();
        if (!$widget instanceof QWidget) {
            return;
        }

        $uuid = $primitive->uuid();
        $ms = (int) round($transition->seconds * 1000);

        if ($transition->kind === TKTransition::FADE) {
            $effect = new QGraphicsOpacityEffect($widget);
            $widget->setGraphicsEffect($effect);
            $this->faded[$uuid] = true;
            $anim = new QPropertyAnimation($effect, 'opacity');
            $anim->setDuration($ms);
            $anim->setStartValue($appearing ? 0.0 : 1.0);
            $anim->setEndValue($appearing ? 1.0 : 0.0);
            $anim->start();
            $this->animations[$uuid] = $anim;
        } elseif ($transition->kind === TKTransition::SLIDE_DOWN) {
            $anim = new QPropertyAnimation($widget, 'maximumHeight');
            $this->slid[$uuid] = true;
            $anim->setDuration($ms);
            $hintH = max(1, $widget->sizeHint()->height());
            $anim->setStartValue($appearing ? 0 : $hintH);
            $anim->setEndValue($appearing ? $hintH : 0);
            $anim->start();
            $this->animations[$uuid] = $anim;
        } elseif ($transition->kind === TKTransition::MOVE_RIGHT) {
            // The layout places the widget before it is moved: one shown this moment has no place yet.
            $holder = $widget->parentWidget();
            if (!is_null($holder)) {
                QCoreApplication::sendPostedEvents($holder, QEvent\Type::LAYOUT_REQUEST->value);
            }
            $home = $this->homes[$uuid] ?? $widget->pos();
            $this->homes[$uuid] = $home;
            // It comes in from, and leaves to, its own width to the right: its holder's before it has one.
            $away = new QPoint($home->x() + max($widget->width(), $holder?->width() ?? 0), $home->y());

            $anim = new QPropertyAnimation($widget, 'pos');
            $anim->setDuration($ms);
            $anim->setStartValue($appearing ? $away : $home);
            $anim->setEndValue($appearing ? $home : $away);
            $anim->start();
            $this->animations[$uuid] = $anim;
        }
    }

    public function endTransition(TKPrimitive $primitive, bool $appeared): void
    {
        $uuid = $primitive->uuid();
        unset($this->animations[$uuid]);

        $widget = $primitive->native();
        if ($widget instanceof QWidget) {
            // A widget that was moved away is put back where it belongs, for when it is shown again.
            if (isset($this->homes[$uuid])) {
                $widget->move($this->homes[$uuid]->x(), $this->homes[$uuid]->y());
            }
            // One that slid has its style's most height again, so what it holds can grow; one that
            // faded is painted straight to the window again, without the effect.
            if (isset($this->slid[$uuid])) {
                $most = $primitive->style()->maxSize?->height ?? 0;
                $widget->setMaximumHeight($most > 0 ? $most : 16777215);
            }
            if (isset($this->faded[$uuid])) {
                $widget->setGraphicsEffect(null);
            }
        }
        unset($this->homes[$uuid], $this->slid[$uuid], $this->faded[$uuid]);
    }

    public function watchClicks(TKPrimitiveGroup $group, bool $watching): void
    {
        $widget = $group->native();
        if (!$widget instanceof QWidget) {
            return;
        }

        $uuid = $group->uuid();
        if (!$watching) {
            if (isset($this->clickWatchers[$uuid])) {
                $widget->removeEventFilter($this->clickWatchers[$uuid]);
                unset($this->clickWatchers[$uuid]);
            }

            return;
        }

        if (isset($this->clickWatchers[$uuid])) {
            return;
        }

        $filter = new QEventFilter(static function ($watched, QEvent $event) use ($group): bool {
            if ($event->type() === QEvent\Type::MOUSE_BUTTON_RELEASE) {
                $group->containerClicked();
            }

            return false;
        });
        $widget->installEventFilter($filter);
        $this->clickWatchers[$uuid] = $filter;
    }

    public function openLink(string $url): bool
    {
        return QDesktopServices::openUrl(new QUrl($url));
    }

    public function showSaveDialog(MixedFunctionWindow $window, SaveRequest $request, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        $dialog = new QFileDialog($nativeWindow instanceof QWidget ? $nativeWindow : null);
        $dialog->setAcceptMode(QFileDialog\AcceptMode::ACCEPT_SAVE);
        if (!is_null($request->title)) {
            $dialog->setWindowTitle($request->title);
        }
        if ($request->name !== '') {
            $dialog->selectFile($request->name);
        }
        \QObject::connect($dialog, 'finished(int)', static function (int $result) use ($dialog, $answered): void {
            $files = $result !== 0 ? $dialog->selectedFiles() : [];
            $answered($files[0] ?? null);
        });
        $dialog->open();
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        $box = new QMessageBox($nativeWindow instanceof QWidget ? $nativeWindow : null);
        $box->setText($alert->message);
        $box->setInformativeText($alert->detail);
        $buttons = [];
        foreach ($alert->buttons as $label) {
            $buttons[] = $box->addButton($label, QMessageBox\ButtonRole::ACTION_ROLE);
        }
        \QObject::connect($box, 'finished(int)', static function () use ($box, $buttons, $alert, $answered): void {
            $clicked = $box->clickedButton();
            foreach ($buttons as $i => $b) {
                if ($b === $clicked) {
                    $answered($i);

                    return;
                }
            }
            $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);
        });
        $box->open();
    }

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void
    {
        $nativeWindow = $window->nativeWindow();
        $box = new QMessageBox($nativeWindow instanceof QWidget ? $nativeWindow : null);
        $box->setWindowTitle("About {$name}");
        $box->setText("{$name} {$version}");
        $box->open();
    }

    private function applyStyleSheet(string $uuid, QWidget $widget, Style $style): void
    {
        $decls = [];
        if (!is_null($style->background)) {
            $decls[] = 'background-color: '.$style->background->toCssRgba().';';
        }
        if (!is_null($style->cornerRadius)) {
            $cr = $style->cornerRadius;
            $decls[] = "border-top-left-radius: {$cr->topLeft}px; border-top-right-radius: {$cr->topRight}px; border-bottom-right-radius: {$cr->bottomRight}px; border-bottom-left-radius: {$cr->bottomLeft}px;";
        }
        if (!is_null($style->border)) {
            $decls[] = "border: {$style->border->width}px solid ".$style->border->color->toCssRgba().';';
        }
        if (!is_null($style->font)) {
            $w = match ($style->font->weight) {
                FontWeight::REGULAR => 400,
                FontWeight::MEDIUM => 500,
                FontWeight::SEMIBOLD => 600,
                FontWeight::BOLD => 700,
            };
            $decls[] = "font-size: {$style->font->size}px; font-weight: {$w};";
        }
        if (!is_null($style->color)) {
            $decls[] = 'color: '.$style->color->toCssRgba().';';
        }

        if (isset($this->looks[$uuid])) {
            array_unshift($decls, $this->looks[$uuid]);
        }

        if ($decls === []) {
            $widget->setStyleSheet('');

            return;
        }

        $objName = 'ts_'.str_replace('-', '_', $uuid);
        $widget->setObjectName($objName);
        $widget->setStyleSheet("#{$objName} { ".implode(' ', $decls).' }');
    }

    /**
     * Keeps a widget to a shape, its width over its height, or lets it go with null.
     *
     * Qt gives a widget the height its width calls for through the items of its layout, so the
     * shape is an item that draws nothing and lies under whatever else the widget holds: it
     * answers the height for a width, and the widget and what holds it follow. An overlay has a
     * cell for it; a widget with no layout, such as a canvas, an image or a label, is given a
     * layout of one cell for it. A row or a column lays its items out along its axis, where such
     * an item would be one more of them: Qt has no shape for those, which is logged once.
     */
    private function shape(TKPrimitive $primitive, QWidget $widget, ?float $ratio): void
    {
        $uuid = $primitive->uuid();
        if (isset($this->shapes[$uuid])) {
            $widget->layout()?->removeWidget($this->shapes[$uuid]);
            $this->shapes[$uuid]->setParent(null);
            $this->shapes[$uuid]->deleteLater();
            unset($this->shapes[$uuid]);
        }

        if (is_null($ratio) || $ratio <= 0.0) {
            return;
        }

        $layout = $widget->layout();
        if (is_null($layout)) {
            $layout = new QGridLayout($widget);
            $layout->setContentsMargins(0, 0, 0, 0);
        }

        if (!$layout instanceof QGridLayout) {
            $bridge = $primitive->kit()->bridge();
            if ($bridge instanceof ToolkitLibraryConnectionBridge && !isset($this->loggedShape[$uuid])) {
                $this->loggedShape[$uuid] = true;
                $bridge->logFailure("Qt keeps an aspect ratio on a widget that is not a row or a column; [{$primitive->path()}] is one.");
            }

            return;
        }

        $shape = new QHeightForWidthWidget(static fn (int $width): int => (int) round($width / $ratio));
        $layout->addWidget($shape, 0, 0);
        $shape->lower();
        $this->shapes[$uuid] = $shape;
    }

    /**
     * Gives a widget a look of its own in style sheet declarations, under whatever its style adds:
     * a borderless button, a scroll view that shows the page behind it. Null takes it away.
     */
    public function look(TKPrimitive $primitive, ?string $declarations): void
    {
        $widget = $primitive->native();
        if (!$widget instanceof QWidget) {
            return;
        }

        if (is_null($declarations)) {
            unset($this->looks[$primitive->uuid()]);
        } else {
            $this->looks[$primitive->uuid()] = $declarations;
        }

        $this->applyStyleSheet($primitive->uuid(), $widget, $primitive->style());
    }

    /**
     * Places a widget in the room its parent gives it, by its own style, as Topside's other
     * toolkits do.
     *
     * In a column, a row or a scroll view's content: along the axis it takes the spare room when
     * it fills that way; across the axis it spans when it fills across or its align says so, and is
     * held at the start, the center or the end when its align says that. A column spans a child
     * that says nothing, so a label has a width to wrap to; a row centers a control, as controls
     * sit beside one another, and spans a box, so boxes side by side start level. A row or a column
     * that holds a spacer of its own takes the room there is along its axis, whatever its align
     * says. A spacer takes the spare room along its parent's axis unless its style holds it to a
     * length.
     *
     * In an overlay it spans an axis it fills and otherwise sits where its align says.
     */
    public function place(TKPrimitive $primitive): void
    {
        $widget = $primitive->native();
        $parent = $primitive->parent();
        if (!$widget instanceof QWidget) {
            return;
        }

        $style = $primitive->style();
        $down = $parent instanceof QtColumn || ($parent instanceof QtScrollView && $parent->runsDown());
        $along = $parent instanceof QtRow || ($parent instanceof QtScrollView && !$down);

        $wide = $style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL || $this->spreads($primitive, true);
        $tall = $style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL || $this->spreads($primitive, false);
        $horizontal = $style->align?->horizontal;
        $vertical = $style->align?->vertical;

        if ($primitive instanceof TKSpacer && is_null($style->fill)) {
            $wide = !$down && is_null($style->maxSize);
            $tall = !$along && is_null($style->maxSize);
        }

        // A child with a margin, or one that spans its parent up to a most width, stands in a slot.
        $margin = $style->margin ?? new Insets();
        $capped = !$along && ($style->maxSize?->width ?? 0) > 0 && ($wide || is_null($horizontal) || $horizontal === Align::FILL);
        $slot = null;
        if ($parent instanceof QtColumn || $parent instanceof QtRow || $parent instanceof QtScrollView || $parent instanceof QtOverlay) {
            $slot = $this->slot($primitive, $widget, $parent, $capped || $margin != new Insets());
            $slot?->fit($margin, is_null($horizontal) || $horizontal === Align::FILL ? Align::START : $horizontal);
        }

        if ($primitive instanceof TKSpacer || !is_null($style->fill)) {
            foreach (array_filter([$widget, $slot?->holder]) as $sized) {
                $sized->setSizePolicy(
                    $wide ? QSizePolicy\Policy::EXPANDING : QSizePolicy\Policy::PREFERRED,
                    $tall ? QSizePolicy\Policy::EXPANDING : QSizePolicy\Policy::PREFERRED,
                );
            }
        }

        $across = match (true) {
            // A capped child's slot spans; the child is held to its side inside it.
            $along, $capped => 0,
            $horizontal === Align::FILL, $wide && (is_null($horizontal) || $horizontal === Align::START) => 0,
            $horizontal === Align::START => AlignmentFlag::LEFT->value,
            $horizontal === Align::CENTER => AlignmentFlag::H_CENTER->value,
            $horizontal === Align::END => AlignmentFlag::RIGHT->value,
            default => 0,
        };
        $upright = match (true) {
            $down => 0,
            $vertical === Align::FILL, $tall && (is_null($vertical) || $vertical === Align::START) => 0,
            $vertical === Align::START => AlignmentFlag::TOP->value,
            $vertical === Align::CENTER => AlignmentFlag::V_CENTER->value,
            $vertical === Align::END => AlignmentFlag::BOTTOM->value,
            // A wrapped label spans too: held, Qt gives it its hint's height, not the height its width calls for.
            default => $along && !$primitive instanceof TKPrimitiveGroup && $style->wrap !== true ? AlignmentFlag::V_CENTER->value : 0,
        };

        if ($parent instanceof QtColumn || $parent instanceof QtRow || $parent instanceof QtScrollView) {
            $parent->placeChild($widget, $down ? $tall : $wide, $across | $upright);
        } elseif ($parent instanceof QtOverlay) {
            $parent->placeChild($widget, $across | $upright);
        }
    }

    /**
     * The slot a child stands in, made when it comes to need one and let go when it no longer does.
     */
    private function slot(TKPrimitive $primitive, QWidget $widget, QtColumn|QtRow|QtScrollView|QtOverlay $parent, bool $needed): ?QtSlot
    {
        $uuid = $primitive->uuid();
        $slot = $this->slots[$uuid] ?? null;

        if ($needed && is_null($slot)) {
            // The parent's layout gives the child up before the slot's takes it: a widget is in one layout.
            $slot = new QtSlot($primitive->isVisible());
            $this->slots[$uuid] = $slot;
            $parent->seat($widget, $slot->holder);
            $slot->take($widget);
        } elseif (!$needed && !is_null($slot)) {
            $slot->release();
            $parent->seat($widget, null);
            $slot->discard();
            unset($this->slots[$uuid]);
            $slot = null;
        }

        return $slot;
    }

    /** Lets a child's slot go as the child leaves its parent. */
    public function letSlotGo(TKPrimitive $primitive): void
    {
        $slot = $this->slots[$primitive->uuid()] ?? null;
        $slot?->release();
        $slot?->discard();
        unset($this->slots[$primitive->uuid()]);
    }

    /**
     * Whether a primitive is a row (asked about width) or a column (about height) that holds a
     * spacer no style holds to a length, or a child that fills along that axis. Either is there to
     * take spare room, so the box that holds it takes what its parent has to give along that axis.
     * Qt would otherwise hold the box to its size hint, and a wrapped label's hint is a guess at a
     * width that its text is then cut to.
     */
    private function spreads(TKPrimitive $box, bool $wide): bool
    {
        if (!($wide ? $box instanceof TKRow : $box instanceof TKColumn)) {
            return false;
        }

        foreach ($box->children() as $inside) {
            $style = $inside->style();

            if ($inside instanceof TKSpacer && is_null($style->fill) && is_null($style->maxSize)) {
                return true;
            }
            // A child that fills along the box's axis is there to take spare room too.
            if ($style->fill === Fill::BOTH || $style->fill === ($wide ? Fill::HORIZONTAL : Fill::VERTICAL)) {
                return true;
            }
        }

        return false;
    }
}
