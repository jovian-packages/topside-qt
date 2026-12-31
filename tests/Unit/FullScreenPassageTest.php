<?php

use Surface\Contracts\Windowing\WindowMode;
use Jovian\UIToolkits\Qt\Windowing\FullScreenPassage;

/** The way over a display and back, told turn by turn what Qt says of the window. No window is made. */
function passageFrom(int $width, int $height): FullScreenPassage
{
    $passage = new FullScreenPassage();
    $passage->enter($width, $height);

    return $passage;
}

it('leaves a window that is over the display alone', function () {
    $passage = passageFrom(480, 320);

    expect($passage->turn(true, 1024, 768))->toBeNull()->and($passage->leaving())->toBeFalse();
});

it('is out once the window is no longer as large as the display', function () {
    $passage = passageFrom(480, 320);
    $passage->turn(true, 1024, 768);
    $passage->leave();

    expect($passage->turn(false, 1024, 768))->toBeNull()
        ->and($passage->leaving())->toBeTrue()
        ->and($passage->turn(false, 480, 320))->toBeNull()
        ->and($passage->leaving())->toBeFalse();
});

it('asks again when the window went over the display after it was asked out', function () {
    $passage = passageFrom(480, 320);
    $passage->leave();

    // Qt says it is a window at once, at the size it had: the window system has yet to move it.
    expect($passage->turn(false, 480, 320))->toBeNull()
        ->and($passage->turn(true, 1024, 768))->toBe(WindowMode::WINDOWED)
        ->and($passage->leaving())->toBeTrue()
        ->and($passage->turn(false, 480, 320))->toBeNull()
        ->and($passage->leaving())->toBeFalse();
});

it('gives back the size the window had when it comes out with another, once', function () {
    $passage = passageFrom(400, 300);
    $passage->turn(true, 1024, 768);
    $passage->leave();
    $passage->turn(false, 1024, 768);
    $going = $passage->sizeToRestore();
    $passage->turn(false, 480, 320);

    expect($going)->toBeNull()
        ->and($passage->leaving())->toBeFalse()
        ->and($passage->sizeToRestore())->toBe([400, 300])
        ->and($passage->sizeToRestore())->toBeNull();
});

it('comes back to the first size when it is asked over again on its way out', function () {
    $passage = passageFrom(480, 320);
    $passage->turn(true, 1024, 768);
    $passage->leave();
    $passage->enter(1024, 768);
    $passage->turn(true, 1024, 768);
    $passage->leave();
    $passage->turn(false, 480, 320);

    expect($passage->leaving())->toBeFalse()->and($passage->sizeToRestore())->toBeNull();
});

it('asks again when the window was not taken over the display it was asked over', function () {
    $passage = passageFrom(400, 300);

    expect($passage->turn(true, 400, 300))->toBeNull()
        ->and($passage->turn(false, 480, 320))->toBe(WindowMode::FULL_SCREEN)
        ->and($passage->turn(true, 1024, 768))->toBeNull();
});

it('lets a person take the window out themselves', function () {
    $passage = passageFrom(480, 320);
    $passage->turn(true, 1024, 768);

    expect($passage->turn(false, 480, 320))->toBeNull();
});

it('waits for nothing when it was not asked over the display from here', function () {
    $passage = new FullScreenPassage();
    $passage->leave();

    expect($passage->leaving())->toBeFalse()->and($passage->turn(true, 1024, 768))->toBeNull();
});

it('lets a person take the window over the display again once it is out', function () {
    $passage = passageFrom(480, 320);
    $passage->turn(true, 1024, 768);
    $passage->leave();
    $passage->turn(false, 480, 320);

    expect($passage->turn(true, 1024, 768))->toBeNull();
});
