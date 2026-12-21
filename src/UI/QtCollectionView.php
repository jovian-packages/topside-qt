<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QListView;
use QAbstractItemView;
use QStringListModel;
use Surface\Toolkits\UI\TKCollectionView;

class QtCollectionView extends TKCollectionView
{
    use DeletesItsWidget;

    protected QListView $widget;

    protected QStringListModel $model;

    public function native(): QListView { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QListView();
        $this->widget->setViewMode(QListView\ViewMode::ICON_MODE);
        $this->model = new QStringListModel();
        $this->widget->setModel($this->model);
        // A row is chosen, not edited: a double click or Return activates it.
        $this->widget->setEditTriggers(QAbstractItemView::NO_EDIT_TRIGGERS);
        \QObject::connect($this->widget, 'activated(QModelIndex)', function ($index): void {
            $row = method_exists($index, 'row') ? $index->row() : (int) $index;
            if (isset($this->items[$row])) {
                $this->activated($this->items[$row]->id);
            }
        });
        $this->applyItems($this->items);
    }

    protected function applyItems(array $items): void
    {
        $labels = [];
        foreach ($items as $item) {
            $labels[] = $item->title;
        }
        $this->model->setStringList($labels);
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id)) {
            $this->widget->clearSelection();

            return;
        }

        foreach ($this->items as $idx => $item) {
            if ($item->id === $id) {
                $this->widget->setCurrentIndex($this->model->index($idx, 0));

                return;
            }
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
