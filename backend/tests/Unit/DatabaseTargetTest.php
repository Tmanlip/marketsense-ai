<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseTargetTest extends TestCase
{
    public function test_phpunit_uses_the_isolated_test_database(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $this->assertSame(
            'marketsense_test',
            DB::connection()->getDatabaseName()
        );
    }
}