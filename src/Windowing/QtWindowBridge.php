<?php

namespace Jovian\UIToolkits\Qt\Windowing;

use QApplication;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\Contracts\IOPools\LoopResource;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\ListsDisplays;
use Surface\Contracts\Windowing\NativeWindow;
use Jovian\UIToolkits\Qt\Actions\macOS\RemoveDockIcon;
use Surface\Windowing\WindowingLibraryConnectionBridge;

class QtWindowBridge extends WindowingLibraryConnectionBridge implements ToolkitWindowFactory, ListsDisplays
{
    /**
     * @return list<Display>
     */
    public function displays(): array
    {
        return $this->occupied() ? $this->api->displays() : [];
    }

    public function displayOf(NativeWindow $window): ?Display
    {
        return ($window instanceof QtWindow) ? $window->display() : null;
    }

    protected array $qt_config;

    public function __construct(
        FrameworkCore $app
    )
    {
        $this->qt_config = $app->get('config')['ui-toolkits.libraries.qt'] ?? [
            'q_application' => ['arguments' => [PHP_BINARY]],
        ];
        parent::__construct($app);
    }
    public function bringOnline(): bool
    {
        $results = false;

        if($this->occupied())
        {
            $results = true;
        }
        else
        {
            $args = $this->qt_config['q_application']['arguments'];
            $results = $this->occupy($this->api->qApplication($args) instanceof QApplication);

            if(!$results)
            {
                $this->logFailure('Qt did not come online: no QApplication was made.', ['arguments' => $args]);
            }
            elseif(!is_null($id = $this->app['config']['app.id']))
            {
                // What the desktop knows the application's windows by, on X11 and on Wayland: the name of its launcher.
                QApplication::setApplicationName($id);
                QApplication::setDesktopFileName($id);
            }
        }

        return $results;
    }

    public function takeOffline(): bool
    {
        $results = false;

        if($this->windowsProvisioned())
        {
            $this->logFailure('Qt did not go offline: it still has a window open.');
        }
        elseif($this->released())
        {
            $this->occupy(false);
            $results = true;
            RemoveDockIcon::run();
        }
        else
        {
            $this->logFailure('Qt did not go offline: something else still holds the QApplication.');
        }

        return $results;
    }

    public function getEngine(): string
    {
        return 'qt';
    }

    protected function factoryWindow(string $name): QtWindow
    {
        return new QtWindow($name, $this);
    }

    protected function makeResource(?int $descriptor): LoopResource
    {
        return new QtSleeper($this, $this->requireDescriptor($descriptor, 'Qt'));
    }

    /**
     * Has the sleeper let go of its watch while Qt can still take them back, then lets go of the QApplication.
     */
    protected function released(): bool
    {
        $this->releaseSleeper();

        return $this->api->releaseQApplication();
    }

    protected function commitLibrary(float $wait): void
    {
        $this->api->processEvents($wait);
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new QtWindowingAPI();
    }
}