<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QListView;
use QAbstractItemView;
use QStringListModel;
use Surface\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\ListRow;

class QtListView extends TKListView
{
    use DeletesItsWidget;

    protected QListView $widget;

    protected QStringListModel $model;

    public function native(): QListView { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QListView();
        $this->model = new QStringListModel();
        $this->widget->setModel($this->model);
        // A row is chosen, not edited: a double click or Return activates it.
        $this->widget->setEditTriggers(QAbstractItemView::NO_EDIT_TRIGGERS);
        \QObject::connect($this->widget, 'activated(QModelIndex)', function ($index): void {
            $row = method_exists($index, 'row') ? $index->row() : (int) $index;
            if (isset($this->rows[$row])) {
                $this->activated($this->rows[$row]->id);
            }
        });
        $this->applyRows($this->rows);
    }

    protected function applyRows(array $rows): void
    {
        $labels = [];
        foreach ($rows as $row) {
            if (!$row instanceof ListRow) {
                continue;
            }
            $labels[] = is_null($row->subtitle) ? $row->title : "{$row->title} — {$row->subtitle}";
        }
        $this->model->setStringList($labels);
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id)) {
            $this->widget->clearSelection();

            return;
        }

        foreach ($this->rows as $idx => $row) {
            if ($row->id === $id) {
                $this->widget->setCurrentIndex($this->model->index($idx, 0));

                return;
            }
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
