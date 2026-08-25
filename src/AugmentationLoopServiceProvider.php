<?php

namespace Rushing\AugmentationLoop;

use Illuminate\Support\ServiceProvider;
use Rushing\Popcorn\Laravel\PopcornManager;

/**
 * Wires the kernel: an {@see AugmentationLoop} that resolves its stages by key through the popcorn index ({@see PopcornManager})
 * singleton. The kernel carries no config and registers no stages of its own — a domain consumer
 * populates the registry and assembles its own {@see LoopPlan}.
 */
class AugmentationLoopServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AugmentationLoop::class, fn ($app) => new AugmentationLoop(
            $app->make(PopcornManager::class),
        ));
    }

    public function boot(): void {}
}
