<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QLineEdit;
use Surface\Toolkits\UI\TKTextInput;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitAPI;

class QtTextInput extends TKTextInput
{
    use DeletesItsWidget;

    protected QLineEdit $widget;

    /** The search icon's action, while the field is a search field. */
    protected ?\QAction $searching = null;

    public function native(): QLineEdit { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QLineEdit($this->value);
        if (!is_null($this->placeholder)) {
            $this->widget->setPlaceholderText($this->placeholder);
        }
        \QObject::connect($this->widget, 'textChanged(QString)', function (string $text): void { $this->changed($text); });
        \QObject::connect($this->widget, 'returnPressed()', function (): void { $this->submitted($this->widget->text()); });
    }

    protected function applyValue(string $value): void { $this->widget->setText($value); }
    protected function applyPlaceholder(?string $placeholder): void { $this->widget->setPlaceholderText($placeholder ?? ''); }
    protected function applySecret(bool $secret): void { $this->widget->setEchoMode($secret ? QLineEdit\EchoMode::PASSWORD : QLineEdit\EchoMode::NORMAL); }

    /** Without its frame the field is its text alone, over whatever it sits in: Qt would go on filling its box. */
    protected function applyBorderless(bool $borderless): void
    {
        $this->widget->setFrame(!$borderless);

        $api = $this->kit->api();
        if ($api instanceof QtToolkitAPI) {
            $api->look($this, $borderless ? 'border: none; background: transparent;' : null);
        }
    }

    /** A search field has the theme's search icon at its leading end and a button that clears it. */
    protected function applySearch(bool $search): void
    {
        $this->widget->setClearButtonEnabled($search);
        if ($search && is_null($this->searching)) {
            $icon = ThemeIcon::named('system-search-symbolic', ThemeIcon::ink(\QPalette\ColorRole::PLACEHOLDER_TEXT)) ?? \QIcon::fromTheme('system-search');
            $this->searching = $this->widget->addAction($icon, QLineEdit\ActionPosition::LEADING_POSITION);
        } elseif (!$search && !is_null($this->searching)) {
            $this->widget->removeAction($this->searching);
            $this->searching = null;
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
