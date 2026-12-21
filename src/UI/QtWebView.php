<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QUrl;
use QWebEngineView;
use Surface\Toolkits\UI\TKWebView;

class QtWebView extends TKWebView
{
    use DeletesItsWidget;

    protected QWebEngineView $widget;

    public function native(): QWebEngineView { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QWebEngineView();
        \QObject::connect($this->widget, 'loadFinished(bool)', function (bool $ok): void {
            if ($ok) {
                $this->loaded($this->widget->url()->toString());
            } else {
                $this->failed('Qt WebEngine failed to load page.');
            }
        });

        if (!is_null($this->url)) {
            $this->applyUrl($this->url);
        }
    }

    protected function applyUrl(string $url): void
    {
        $this->widget->load(new QUrl($url));
    }

    protected function applyHtml(string $html, ?string $baseUrl): void
    {
        $this->widget->setHtml($html, !is_null($baseUrl) ? new QUrl($baseUrl) : new QUrl(''));
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
