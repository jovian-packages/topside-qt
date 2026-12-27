<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QLabel;
use Surface\Toolkits\UI\TKLabel;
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
    }

    protected function applyText(string $text): void
    {
        $this->widget->setTextFormat(TextFormat::PLAIN_TEXT);
        $this->truncated ? $this->cut() : $this->widget->setText($text);
    }

    protected function applyTruncated(bool $truncated): void
    {
        if ($truncated && is_null($this->resized)) {
            $this->resized = new QEventFilter(function ($watched, QEvent $event): bool {
                if ($event->type() === QEvent\Type::RESIZE) {
                    $this->cut();
                }

                return false;
            });
            $this->widget->installEventFilter($this->resized);
        } elseif (!$truncated && !is_null($this->resized)) {
            $this->widget->removeEventFilter($this->resized);
            $this->resized = null;
        }

        $this->widget->setSizePolicy($truncated ? QSizePolicy\Policy::IGNORED : QSizePolicy\Policy::PREFERRED, QSizePolicy\Policy::PREFERRED);
        $truncated ? $this->cut() : $this->widget->setText($this->text);
    }

    /** Shows as much of the text as fits the label's width in its font. */
    private function cut(): void
    {
        $metrics = new QFontMetricsF($this->widget->font());
        $this->widget->setText($metrics->elidedText($this->text, TextElideMode::ELIDE_RIGHT, (float) $this->widget->width()));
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
