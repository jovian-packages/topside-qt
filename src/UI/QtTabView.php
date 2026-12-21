<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QWidget;
use QTabWidget;
use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKPrimitive;

class QtTabView extends TKTabView
{
    use DeletesItsWidget;

    protected QTabWidget $widget;

    public function native(): QTabWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QTabWidget();
        \QObject::connect($this->widget, 'currentChanged(int)', function (int $index): void { $this->tabChanged($index); });
    }

    protected function applySelected(int $index): void { $this->widget->setCurrentIndex($index); }

    protected function applyTitles(array $titles): void
    {
        foreach ($titles as $index => $title) {
            $this->widget->setTabText($index, $title);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $index = count($this->children) - 1;
            $this->widget->addTab($native, $this->titles[$index] ?? $child->name());
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof QWidget) {
            $idx = $this->widget->indexOf($native);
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
            if ($idx >= 0) {
                $label = $this->widget->tabText($idx);
                $this->widget->removeTab($idx);
                $this->widget->insertTab($index, $native, $label);
            }
        }
    }

    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
