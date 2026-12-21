<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QLabel;
use QPixmap;
use Surface\Toolkits\UI\TKImage;

class QtImage extends TKImage
{
    use DeletesItsWidget;

    protected QLabel $widget;

    public function native(): QLabel { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QLabel('');
        $this->applyFile($this->file);
    }

    protected function applyFile(?string $file): void
    {
        if (is_null($file) || !is_file($file)) {
            $this->widget->setText('');

            return;
        }
        $this->widget->setPixmap(new QPixmap($file));
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
