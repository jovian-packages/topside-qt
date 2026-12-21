<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use DateTimeImmutable;
use QDate;
use QDateEdit;
use Surface\Toolkits\UI\TKDatepicker;

class QtDatepicker extends TKDatepicker
{
    use DeletesItsWidget;

    protected QDateEdit $widget;

    public function native(): QDateEdit { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QDateEdit();
        $this->applyDate($this->date);
        \QObject::connect($this->widget, 'dateChanged(QDate)', function (): void {
            $d = $this->widget->date();
            $this->changed(new DateTimeImmutable(sprintf('%04d-%02d-%02d', $d->year(), $d->month(), $d->day())));
        });
    }

    protected function applyDate(DateTimeImmutable $date): void
    {
        $this->widget->setDate(new QDate((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j')));
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
