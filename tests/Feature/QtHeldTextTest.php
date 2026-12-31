<?php

use Psr\Log\NullLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

it('holds a label that wraps to a side with all of its text in view, and fills no box behind a borderless field', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', new NullLogger());

    $windows = new QtWindowBridge($app);
    $windows->bringOnline();
    $toolkit = new QtToolkitBridge($app);

    try {
        $window = $windows->window('main');
        expect($window->open(new WindowOptions(title: 'Held text', width: 640, height: 300)))->toBeTrue();
        $root = $toolkit->kit($window)->column('root');

        $held = Style::empty()->withWrap(true)->withAlign(new Alignment(Align::CENTER, Align::START));
        $label = $root->label('short', 'No image, video or audio matches this.')->setStyle($held);
        $short = $label->native();
        $long = $root->label('long', str_repeat('More words than one line has room for. ', 8))->setStyle($held)->native();

        // What Qt has put off is done now: the widgets are shown and laid out, with no wait on the window system.
        $line = $root->label('line', 'One line')->native()->sizeHint()->height();
        QCoreApplication::sendPostedEvents();

        // One line where there is room for one, and as many as it takes where there is not: none of the text is cut.
        $fits = function (QLabel $label) use ($line): bool {
            $lines = (int) ceil(new QFontMetricsF($label->font())->horizontalAdvance($label->text()) / $label->width());

            return $label->height() >= $lines * $line;
        };
        expect($fits($short))->toBeTrue()
            ->and($short->height())->toBeLessThan(2 * $line)
            ->and($fits($long))->toBeTrue()
            ->and($long->height())->toBeGreaterThanOrEqual(2 * $line);

        // The most width follows the text, and goes when the label is no longer held.
        $before = $short->maximumWidth();
        $label->setText('None.');
        expect($short->maximumWidth())->toBeLessThan($before);
        $label->setStyle(Style::empty()->withWrap(true));
        expect($short->maximumWidth())->toBe(16777215);

        $field = $root->textInput('field', '', 'Search');
        $field->setBorderless(true);
        expect($field->native()->hasFrame())->toBeFalse()
            ->and($field->native()->styleSheet())->toContain('background: transparent');
        $field->setBorderless(false);
        expect($field->native()->hasFrame())->toBeTrue()
            ->and($field->native()->styleSheet())->toBe('');
    } finally {
        $windows->window('main')->close();
        $windows->takeOffline();
    }
});
