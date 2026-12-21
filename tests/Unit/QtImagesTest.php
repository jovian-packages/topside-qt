<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Images\Testing\ImageFixtures;
use Surface\Painting\Testing\SceneLog;
use Jovian\UIToolkits\Qt\Images\QtImageBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowingAPI;

afterEach(function () {
    new QtWindowingAPI()->releaseQApplication();
});

it('decodes every fixture once the application is made', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['images' => ['libraries' => []]]));
    $app->registerInstance('log', new SceneLog());
    $images = new QtImageBridge($app);

    // Qt's memory is copied into posi's first: posi reads only memory it allocated.
    $read = function (int $address, int $bytes, int $offset): string {
        $copy = posi_mem_alloc($bytes);
        memcpy($copy, $address + $offset, $bytes);
        $results = posi_mem_read($copy, $bytes, 0);
        posi_mem_free($copy);

        return $results;
    };

    expect($images->bringOnline())->toBeFalse();

    new QtWindowingAPI()->qApplication(['topside-qt']);

    expect($images->bringOnline())->toBeTrue();

    foreach (array_keys(ImageFixtures::files()) as $file) {
        $image = $images->image(ImageFixtures::path($file));

        expect($image)->not->toBeNull("{$file} was not decoded")
            ->and(ImageFixtures::check($file, $image, $read))->toBe([]);

        $image->release();
    }

    expect($images->takeOffline())->toBeTrue();
});
