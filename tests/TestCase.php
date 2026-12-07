<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $cachedConfig = dirname(__DIR__).'/bootstrap/cache/config.php';
        if (file_exists($cachedConfig)) {
            throw new \RuntimeException('Safety guard: clear cached config (php artisan config:clear) before running tests so phpunit.xml sqlite :memory: is not bypassed.');
        }

        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        if ($app['config']->get('database.default') !== 'sqlite' || $app['config']->get('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Safety guard: tests must only run against sqlite :memory:.');
        }

        return $app;
    }
}
