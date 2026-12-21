<?php

use Jovian\UIToolkits\Qt\Windowing\QtWindowingAPI;

afterEach(function () {
    new QtWindowingAPI()->releaseQApplication();
});

it('returns false when calling qApplication() with no arguments before one was made', function() {
    $api = new QtWindowingAPI();

    expect($api->qApplication())->toBeFalse()
        ->and(QCoreApplication::instance())->toBeNull();
});

it('returns a QApplication when calling qApplication() with arguments', function() {
    $api = new QtWindowingAPI();

    expect($api->qApplication(['topside-qt']))->toBeInstanceOf(QApplication::class);

    $api->releaseQApplication();
});

it('returns the same QApplication when calling qApplication() a second time', function() {
    $api = new QtWindowingAPI();
    $application = $api->qApplication(['topside-qt']);

    expect($api->qApplication())->toBe($application)
        ->and($api->qApplication(['something-else']))->toBe($application);

    unset($application);
    $api->releaseQApplication();
});

it('holds one QApplication for every object of the class', function() {
    $first = new QtWindowingAPI();
    $second = new QtWindowingAPI();
    $application = $first->qApplication(['topside-qt']);

    expect($second->qApplication())->toBe($application);

    unset($application);
    expect($second->releaseQApplication())->toBeTrue()
        ->and($first->qApplication())->toBeFalse();
});

it('leaves the process with no QApplication when calling releaseQApplication()', function() {
    $api = new QtWindowingAPI();
    $api->qApplication(['topside-qt']);

    expect($api->releaseQApplication())->toBeTrue()
        ->and(QCoreApplication::instance())->toBeNull();
});
