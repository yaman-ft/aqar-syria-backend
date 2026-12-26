<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

trait IsolatesLegacyMigrations
{
    private ?string $migrationSchema = null;

    private mixed $previousSearchPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // TestCase has already checked the disposable database opt-in and name.
        $schema = 'aqar_migration_'.bin2hex(random_bytes(8));
        DB::statement("CREATE SCHEMA {$schema}");
        $this->migrationSchema = $schema;
        $this->previousSearchPath = config('database.connections.pgsql.search_path');
        config(['database.connections.pgsql.search_path' => $schema]);
        DB::purge('pgsql');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->migrationSchema !== null) {
                config(['database.connections.pgsql.search_path' => $this->previousSearchPath]);
                DB::purge('pgsql');
                DB::statement("DROP SCHEMA {$this->migrationSchema} CASCADE");
            }
        } finally {
            parent::tearDown();
        }
    }
}
