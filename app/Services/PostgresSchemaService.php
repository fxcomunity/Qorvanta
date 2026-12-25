<?php

namespace App\Services;

use App\Support\HermesSchema;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ensures the dedicated PostgreSQL schema exists and is isolated via search_path.
 */
class PostgresSchemaService
{
    /**
     * Tracks connections already initialized during this process lifecycle.
     *
     * @var array<string, bool>
     */
    private array $initializedConnections = [];

    /**
     * Ensure the configured PostgreSQL schema exists and activate it via search_path.
     */
    public function ensureSchema(Connection $connection, ?string $schemaName = null): void
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $schema = HermesSchema::validateName($schemaName ?? HermesSchema::name());
        $cacheKey = $connection->getName().':'.$schema;

        if ($this->initializedConnections[$cacheKey] ?? false) {
            return;
        }

        // Mark early to avoid recursion if statement execution triggers connection inspection.
        $this->initializedConnections[$cacheKey] = true;

        try {
            $exists = $connection->selectOne(
                'SELECT 1 AS exists FROM information_schema.schemata WHERE schema_name = ?',
                [$schema]
            );

            if ($exists === null) {
                $connection->statement("CREATE SCHEMA IF NOT EXISTS \"{$schema}\"");
            }

            $connection->statement("SET search_path TO \"{$schema}\"");
        } catch (Throwable $e) {
            $this->initializedConnections[$cacheKey] = false;
            Log::warning('Unable to initialize Hermes PostgreSQL schema automatically.', [
                'schema' => $schema,
                'connection' => $connection->getName(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Check whether the schema exists on the given connection.
     */
    public function schemaExists(Connection $connection, ?string $schemaName = null): bool
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return true;
        }

        $schema = HermesSchema::validateName($schemaName ?? HermesSchema::name());

        $exists = $connection->selectOne(
            'SELECT 1 AS exists FROM information_schema.schemata WHERE schema_name = ?',
            [$schema]
        );

        return $exists !== null;
    }
}
