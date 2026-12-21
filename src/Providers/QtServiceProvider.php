<?php

namespace Jovian\UIToolkits\Qt\Providers;

use ReflectionException;
use Surface\Input\InputManager;
use Jovian\UIToolkits\Qt\Input\QtInput;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\UIToolkits\Qt\Images\QtImageBridge;
use Jovian\UIToolkits\Qt\Toolkits\QtToolkitBridge;
use Jovian\UIToolkits\Qt\Windowing\QtWindowBridge;

class QtServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->mergeConfigs();
        $this->registerSingletons();
        $this->registerInput();
    }

    public function boot(): void
    {
        $this->publishConfigs();
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 2).'/config';

        return array_map(fn($path) => "{$dir}/{$path}.php", [
            'windowing.libraries.qt' => 'qt',
            'ui-toolkits.libraries.qt' => 'qt',
        ]);
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {

            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton(QtWindowBridge::class, fn(FrameworkCore $app) => new QtWindowBridge($app));
        $this->app->alias(QtWindowBridge::class, 'window-bridge:qt');

        $this->app->registerSingleton(QtToolkitBridge::class, fn(FrameworkCore $app) => new QtToolkitBridge($app));
        $this->app->alias(QtToolkitBridge::class, 'toolkit-bridge:qt');

        $this->app->registerSingleton(QtImageBridge::class, fn(FrameworkCore $app) => new QtImageBridge($app));
        $this->app->alias(QtImageBridge::class, 'image-bridge:qt');
    }

    /**
     * Adds Qt's input driver to topside's manager, for the keys and mouse of Qt's windows, staged or
     * holding widgets.
     */
    protected function registerInput(): void
    {
        $this->callAfterResolving(
            InputManager::class,
            fn(InputManager $drivers) => $drivers->extend(
                'qt',
                fn(FrameworkCore $app) => new QtInput($app->make(QtWindowBridge::class)),
            ),
        );
    }
}
