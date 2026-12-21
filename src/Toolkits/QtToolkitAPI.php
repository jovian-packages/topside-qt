<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use Closure;
use QCursor;
use QDesktopServices;
use QEvent;
use QEventFilter;
use QFileDialog;
use QGraphicsOpacityEffect;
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
use Jovian\UIToolkits\Qt\UI\QtColumn;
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

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeWidget = $content->native();

        if ($nativeWindow instanceof QWidget && $nativeWidget instanceof QWidget) {
            $layout = $nativeWindow->layout() ?? new QVBoxLayout($nativeWindow);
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

        if ($style->fill !== $before->fill && !is_null($style->fill)) {
            $h = ($style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL)
                ? QSizePolicy\Policy::EXPANDING
                : QSizePolicy\Policy::PREFERRED;
            $v = ($style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL)
                ? QSizePolicy\Policy::EXPANDING
                : QSizePolicy\Policy::PREFERRED;
            $widget->setSizePolicy($h, $v);
        }

        if ($style->fill !== $before->fill || $style->align !== $before->align) {
            $this->placeInBox($primitive, $widget, $style);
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

        if ($style->clip === true && !is_null($style->cornerRadius)) {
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
            $anim = new QPropertyAnimation($effect, 'opacity');
            $anim->setDuration($ms);
            $anim->setStartValue($appearing ? 0.0 : 1.0);
            $anim->setEndValue($appearing ? 1.0 : 0.0);
            $anim->start();
            $this->animations[$uuid] = $anim;
        } elseif ($transition->kind === TKTransition::SLIDE_DOWN) {
            $anim = new QPropertyAnimation($widget, 'maximumHeight');
            $anim->setDuration($ms);
            $hintH = max(1, $widget->sizeHint()->height());
            $anim->setStartValue($appearing ? 0 : $hintH);
            $anim->setEndValue($appearing ? $hintH : 0);
            $anim->start();
            $this->animations[$uuid] = $anim;
        }
    }

    public function endTransition(TKPrimitive $primitive, bool $appeared): void
    {
        unset($this->animations[$primitive->uuid()]);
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
            $decls[] = "font-size: {$style->font->size}pt; font-weight: {$w};";
        }
        if (!is_null($style->color)) {
            $decls[] = 'color: '.$style->color->toCssRgba().';';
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
     * Places a column's or a row's child: it takes the spare room along the axis when it fills
     * along it, and sits where `align` says across it unless it fills across it too.
     */
    private function placeInBox(TKPrimitive $primitive, QWidget $widget, Style $style): void
    {
        $parent = $primitive->parent();

        if ($parent instanceof QtColumn) {
            $fills = in_array($style->fill, [Fill::BOTH, Fill::VERTICAL], true);
            $spans = in_array($style->fill, [Fill::BOTH, Fill::HORIZONTAL], true);
            $alignment = $spans ? 0 : match ($style->align?->horizontal) {
                Align::START => AlignmentFlag::LEFT->value,
                Align::CENTER => AlignmentFlag::H_CENTER->value,
                Align::END => AlignmentFlag::RIGHT->value,
                default => 0,
            };

            $parent->placeChild($widget, $fills, $alignment);
        } elseif ($parent instanceof QtRow) {
            $fills = in_array($style->fill, [Fill::BOTH, Fill::HORIZONTAL], true);
            $spans = in_array($style->fill, [Fill::BOTH, Fill::VERTICAL], true);
            $alignment = $spans ? 0 : match ($style->align?->vertical) {
                Align::START => AlignmentFlag::TOP->value,
                Align::CENTER => AlignmentFlag::V_CENTER->value,
                Align::END => AlignmentFlag::BOTTOM->value,
                default => 0,
            };

            $parent->placeChild($widget, $fills, $alignment);
        }
    }
}
