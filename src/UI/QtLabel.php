<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QLabel;
use Surface\Toolkits\UI\TKLabel;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;
use QEvent;
use QEventFilter;
use QSizePolicy;
use QFontMetricsF;
use Qt\TextElideMode;
use Qt\TextFormat;

/**
 * A QLabel. Qt has no label that cuts its own text, so a truncated one keeps its whole text, asks
 * its layout for no width of its own, and whenever it is resized shows as much of the text as its
 * font fits in that width, ending in an ellipsis.
 */
class QtLabel extends TKLabel
{
    use DeletesItsWidget;

    protected QLabel $widget;

    protected ?QEventFilter $resized = null;

    /** Hears the font change, while the label is held to a side and wraps. */
    protected ?QEventFilter $refonted = null;

    public function native(): QLabel
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = new QLabel($this->text);
        // Text is shown as it is written: Qt would otherwise take a text with tags in it for HTML.
        $this->widget->setTextFormat(TextFormat::PLAIN_TEXT);
    }

    /** Runs of text, some bold or in a colour of their own, as Qt's rich text. */
    protected function applyRuns(array $runs): void
    {
        $html = '';
        foreach ($runs as $run) {
            $part = nl2br(htmlspecialchars($run->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
            $part = $run->bold ? "<b>{$part}</b>" : $part;
            $html .= is_null($run->color) ? $part : '<span style="color: '.$run->color->toCssRgba().'">'.$part.'</span>';
        }
        $this->widget->setTextFormat(TextFormat::RICH_TEXT);
        $this->widget->setText($html);
        $this->fitToText();
    }

    protected function applyText(string $text): void
    {
        $this->widget->setTextFormat(TextFormat::PLAIN_TEXT);
        $this->truncated ? $this->cut() : $this->widget->setText($text);
        $this->fitToText();
    }

    protected function applyTruncated(bool $truncated): void
    {
        if ($truncated && is_null($this->resized)) {
            $this->resized = new QEventFilter(function ($watched, QEvent $event): bool {
                if (in_array($event->type(), [QEvent\Type::RESIZE, QEvent\Type::FONT_CHANGE], true)) {
                    $this->cut();
                }

                return false;
            });
            $this->widget->installEventFilter($this->resized);
        } elseif (!$truncated && !is_null($this->resized)) {
            $this->widget->removeEventFilter($this->resized);
            $this->resized = null;
        }

        $this->settle();
        $api = $this->kit->api();
        if ($api instanceof QtToolkitAPI) {
            $api->place($this);
        }
        $truncated ? $this->cut() : $this->widget->setText($this->text);
    }

    /**
     * A truncated label asks for no width of its own, but for the least one its style gives it: Qt passes over a
     * least width that is more than a widget asks for, and has the next one lie on top of it.
     */
    public function settle(): void
    {
        if (is_null($this->style()->fill)) {
            $asksForNone = $this->truncated && ($this->style()->minSize?->width ?? 0) === 0;
            $this->widget->setSizePolicy($asksForNone ? QSizePolicy\Policy::IGNORED : QSizePolicy\Policy::PREFERRED, QSizePolicy\Policy::PREFERRED);
        }
    }

    /** How wide all of the text is, for a label that is cut to less than it; null for any other. */
    public function wholeWidth(): ?int
    {
        return $this->truncated ? (int) ceil(new QFontMetricsF($this->widget->font())->horizontalAdvance($this->text)) : null;
    }

    /** Shows as much of the text as fits the label's width in its font. */
    private function cut(): void
    {
        $api = $this->kit->api();
        if ($api instanceof QtToolkitAPI) {
            $api->askFor($this);
        }

        $metrics = new QFontMetricsF($this->widget->font());
        $this->widget->setText($metrics->elidedText($this->text, TextElideMode::ELIDE_RIGHT, (float) $this->widget->width()));
    }

    /**
     * Has a label that wraps, and is held to a side, be as wide as its text on one line and no wider, so it wraps
     * only where there is no room for that. Qt holds it to its size hint, a guess at a narrower width, at the
     * height its text has across all the room there is, which cuts the text.
     */
    public function hold(bool $held): void
    {
        if ($held && is_null($this->refonted)) {
            $this->refonted = new QEventFilter(function ($watched, QEvent $event): bool {
                if ($event->type() === QEvent\Type::FONT_CHANGE) {
                    $this->fitToText();
                }

                return false;
            });
            $this->widget->installEventFilter($this->refonted);
        } elseif (!$held && !is_null($this->refonted)) {
            $this->widget->removeEventFilter($this->refonted);
            $this->refonted = null;
            $this->widget->setMaximumWidth(($this->style()->maxSize?->width ?? 0) ?: 16777215);
        }

        $this->fitToText();
    }

    /** The most width a held label takes: its text on one line, or its style's most width when that is less. */
    public function fitToText(): void
    {
        if (is_null($this->refonted)) {
            return;
        }

        $this->widget->setWordWrap(false);
        $whole = $this->widget->sizeHint()->width();
        $this->widget->setWordWrap(true);

        $this->widget->setMaximumWidth(min($whole, ($this->style()->maxSize?->width ?? 0) ?: $whole));
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled);
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
