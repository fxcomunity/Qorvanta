<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HermesSchema;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Aggregates Phase 1 workspace and platform health metrics for the dashboard.
 */
class DashboardStatsService
{
    public function __construct(
        private readonly PostgresSchemaService $schemaService,
    ) {}

    /**
     * Collect workspace metrics and infrastructure status.
     *
     * @return array<string, mixed>
     */
    public function forWorkspace(User $user, Workspace $workspace): array
    {
        return [
            'counts' => [
                'workspaces' => $user->workspaces()->count(),
                'conversations' => $workspace->conversations()->count(),
                'agent_runs' => $workspace->agentRuns()->count(),
                'memories' => $workspace->memories()->count(),
                'skills' => $workspace->skills()->count(),
                'tools' => $workspace->tools()->count(),
                'providers' => $workspace->modelProviders()->count(),
                'scheduled_tasks' => $workspace->scheduledTasks()->count(),
            ],
            'recent_audit_logs' => AuditLog::query()
                ->where(function ($query) use ($workspace, $user): void {
                    $query->where('workspace_id', $workspace->id)
                        ->orWhere(function ($q) use ($user): void {
                            $q->whereNull('workspace_id')->where('user_id', $user->id);
                        });
                })
                ->latest()
                ->limit(8)
                ->get(),
            'system' => $this->systemStatus(),
        ];
    }

    /**
     * Inspect database, schema, queue, and storage readiness without leaking secrets.
     *
     * @return array<string, mixed>
     */
    public function systemStatus(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $schemaReady = false;

        try {
            $schemaReady = $this->schemaService->schemaExists($connection);
        } catch (Throwable) {
            $schemaReady = false;
        }

        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'db_driver' => $driver,
            'db_schema' => $driver === 'pgsql' ? HermesSchema::name() : 'default',
            'schema_ready' => $schemaReady,
            'queue_connection' => config('queue.default'),
            'queue_fallback' => config('hermes.queue.fallback', 'sync'),
            'cache_store' => config('cache.default'),
            'storage_writable' => is_writable(storage_path()),
        ];
    }
}
