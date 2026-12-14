<?php

namespace Tests\Unit;

use Tests\TestCase;

class TestEnvironmentIsolationTest extends TestCase
{
    public function test_suite_is_forced_to_ephemeral_database_and_has_no_azure_credentials(): void
    {
        $connection = config('database.default');

        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config("database.connections.{$connection}.driver"));
        $this->assertSame(':memory:', config("database.connections.{$connection}.database"));
        $this->assertFalse((bool) config('services.azure_storage.fotos_enabled'));
        $this->assertSame('', (string) env('AZURE_STORAGE_NAME', ''));
        $this->assertSame('', (string) env('AZURE_STORAGE_KEY', ''));
    }
}
