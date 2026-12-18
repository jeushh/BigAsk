<?php

namespace Tests\Unit;

use Tests\TestCase;

class DatabaseSafetyTest extends TestCase
{
    public function test_phpunit_pins_tests_to_the_isolated_postgresql_database(): void
    {
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('riceflow_test', config('database.connections.pgsql.database'));
        $this->assertSame('', config('database.connections.pgsql.url'));
    }
}
