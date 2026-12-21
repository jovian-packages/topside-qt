<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

function qtEventsBridge(): QtWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['ui-toolkits' => ['libraries' => ['qt' => ['q_application' => ['arguments' => ['topside-qt']]]]]]));

    return test()->bridge = new QtWindowBridge($app);
}

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('returns false from commit() while the library is offline', function() {
    expect(qtEventsBridge()->commit())->toBeFalse()
        ->and($this->bridge->commit(0.01))->toBeFalse();
});

it('returns true from commit() while the library is online', function() {
    $bridge = qtEventsBridge();
    $bridge->bringOnline();

    expect($bridge->commit())->toBeTrue()
        ->and($bridge->commit(-1.0))->toBeTrue();
});

it('processes events with a window open and after it is closed', function() {
    $bridge = qtEventsBridge();
    $bridge->bringOnline();
    $window = $bridge->window('main');
    $window->open();

    expect($bridge->commit())->toBeTrue()
        ->and($bridge->commit(0.05))->toBeTrue()
        ->and($window->status())->toBe(ProvisioningStatus::HYBRID);

    $window->close();

    expect($bridge->commit())->toBeTrue()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});
