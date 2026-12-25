<?php

namespace App\Console\Commands;

use App\Services\PostgresSchemaService;
use App\Support\HermesSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class HermesDoctorCommand extends Command
{
    protected $signature = 'hermes:doctor';

    protected $description = 'Audit Hermes environment, PostgreSQL hermes schema, permissions, and KiosPanel readiness';

    public function handle(PostgresSchemaService $schemaService): int
    {
        $this->info('Hermes Foundation Environment Audit');
        $this->line('------------------------------------');

        $ok = true;

        $this->line('PHP Version: '.PHP_VERSION);
        $this->line('Laravel Version: '.app()->version());
        $this->line('App Key Set: '.(config('app.key') ? 'YES' : 'NO'));
        $this->line('Queue Connection: '.config('queue.default').' (fallback: '.config('hermes.queue.fallback', 'sync').')');
        $this->line('Cache Store: '.config('cache.default'));
        $this->line('Storage Writable: '.(is_writable(storage_path()) ? 'YES' : 'NO'));
        $this->line('Bootstrap Cache Writable: '.(is_writable(base_path('bootstrap/cache')) ? 'YES' : 'NO'));

        if (! config('app.key') || ! is_writable(storage_path()) || ! is_writable(base_path('bootstrap/cache'))) {
            $ok = false;
        }

        try {
            $connection = DB::connection();
            $driver = $connection->getDriverName();
            $this->line("Database Driver: {$driver}");

            if ($driver === 'pgsql') {
                $schema = HermesSchema::name();
                $schemaService->ensureSchema($connection, $schema);
                $exists = $schemaService->schemaExists($connection, $schema);
                $this->line("PostgreSQL Schema [{$schema}]: ".($exists ? 'READY' : 'MISSING'));
                $ok = $ok && $exists;
            }

            $this->line('Users Table Ready: '.(Schema::hasTable('users') ? 'YES' : 'NO'));
            $this->line('Workspaces Table Ready: '.(Schema::hasTable('workspaces') ? 'YES' : 'NO'));
        } catch (Throwable $e) {
            $this->error('Database Check Failed: '.$e->getMessage());
            $ok = false;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
