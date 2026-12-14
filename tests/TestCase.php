<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $bootstrap = require dirname(__DIR__).'/bootstrap/app.php';
        if ($bootstrap->configurationIsCached()) {
            throw new \RuntimeException('Tests refuse to run with cached configuration.');
        }
        $app = parent::createApplication();
        $config = $app['config'];
        if ($config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Tests require an isolated SQLite :memory: database; check cached configuration.');
        }

        return $app;
    }
}
