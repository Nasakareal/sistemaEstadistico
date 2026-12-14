<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");
        if (!app()->environment('testing')
            || config("database.connections.{$connection}.driver") !== 'sqlite'
            || $database !== ':memory:') {
            throw new \RuntimeException('Pruebas bloqueadas: se exige SQLite :memory: y APP_ENV=testing.');
        }

        if ((bool) config('services.azure_storage.fotos_enabled', false)) {
            throw new \RuntimeException('Pruebas bloqueadas: Azure fotos debe estar deshabilitado.');
        }
    }
}
