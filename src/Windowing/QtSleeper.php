<?php

namespace Jovian\UIToolkits\Qt\Windowing;

use QSocketNotifier;
use Surface\Windowing\LibrarySleeper;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;

class QtSleeper extends LibrarySleeper
{
    protected ?QSocketNotifier $watch = null;

    protected function watch(): void
    {
        $this->watch ??= $this->api()->watchDescriptor($this->descriptor);

        if(!$this->watch->isValid())
        {
            $this->watch = null;

            throw LoopResourceException::descriptorUnwatchable('Qt', $this->descriptor);
        }

        $this->api()->armDescriptorWatch($this->watch);
    }

    protected function unwatch(): void
    {
        if($this->watch)
        {
            $this->api()->unwatchDescriptor($this->watch);
            $this->watch = null;
        }
    }

    private function api(): QtWindowingAPI
    {
        /** @var QtWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
