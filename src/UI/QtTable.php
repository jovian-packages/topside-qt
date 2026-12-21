<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QTableWidget;
use QTableWidgetItem;
use Surface\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TableColumn;

class QtTable extends TKTable
{
    use DeletesItsWidget;

    protected QTableWidget $widget;

    public function native(): QTableWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QTableWidget();
        \QObject::connect($this->widget, 'itemSelectionChanged()', function (): void {
            $row = $this->widget->currentRow();
            if ($row >= 0) {
                $this->rowSelected($row);
            }
        });
        $this->applyColumns($this->columns);
        $this->applyRows($this->rows);
    }

    protected function applyColumns(array $columns): void
    {
        $this->widget->setColumnCount(count($columns));
        $headers = [];
        foreach ($columns as $i => $col) {
            if (!$col instanceof TableColumn) {
                continue;
            }
            $headers[] = $col->title;
            if (!is_null($col->width)) {
                $this->widget->setColumnWidth($i, $col->width);
            }
        }
        $this->widget->setHorizontalHeaderLabels($headers);
    }

    protected function applyRows(array $rows): void
    {
        $this->widget->setRowCount(count($rows));
        foreach ($rows as $rowIdx => $row) {
            foreach ($this->columns as $colIdx => $col) {
                if (!$col instanceof TableColumn) {
                    continue;
                }
                $this->widget->setItem($rowIdx, $colIdx, new QTableWidgetItem((string) ($row[$col->id] ?? '')));
            }
        }
    }

    protected function applySelectedRow(?int $index): void
    {
        if (is_null($index) || $index < 0) {
            $this->widget->clearSelection();
        } else {
            $this->widget->selectRow($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
