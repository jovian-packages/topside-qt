<?php

namespace Jovian\UIToolkits\Qt\UI\Concerns;

use QEvent;
use QTimer;
use QWidget;
use QCoreApplication;

/**
 * A removed primitive's widget is deleted at once. Left to PHP, it would live on with no parent
 * until PHP frees it, which can be after the QApplication is gone; Qt then destroys a widget
 * with no event dispatcher.
 */
trait DeletesItsWidget
{
    /**
     * For a widget that may be what called: it goes in the loop's next turn, once it has returned.
     */
    protected function deleteWidgetSoon(QWidget $widget): void
    {
        QTimer::singleShot(0, fn () => $this->deleteWidget($widget));
    }

    protected function deleteWidget(QWidget $widget): void
    {
        $widget->setParent(null);
        $widget->deleteLater();
        QCoreApplication::sendPostedEvents($widget, QEvent\Type::DEFERRED_DELETE->value);
    }
}
