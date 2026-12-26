<?php

namespace App\Http\Controllers;

use App\Models\AgentNotification;
use App\Models\ScheduledTask;
use App\Models\Workspace;
use App\Services\NotificationDispatcherService;
use App\Services\PlatformControlService;
use Cron\CronExpression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcherService $dispatcher,
        private readonly PlatformControlService $platformControl,
    ) {}

    public function poll(Request $request): JsonResponse
    {
        $user = $request->user();
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $sinceId = max(0, (int) $request->query('since_id', 0));
        $controls = $this->platformControl->all();
        $announcement = $controls['announcement'] ?? [];

        if (! $this->dispatcher->isReady()) {
            return response()->json([
                'ready' => false,
                'pending' => [],
                'unread_count' => 0,
                'latest_id' => 0,
                'announcement' => $announcement,
            ]);
        }

        // Opportunistically dispatch due active scheduled tasks for this workspace (throttled via lock).
        $this->dispatchDueTasks($workspace);

        // Multi-device safe: deliver any notifications newer than this device's since_id OR not yet delivered anywhere.
        $pendingQuery = AgentNotification::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->limit(10);

        if ($sinceId > 0) {
            $pendingQuery->where('id', '>', $sinceId);
        } elseif ($request->has('since_id')) {
            // New device/tab (since_id=0): receive undelivered alerts + unread alerts from last 15 minutes.
            $pendingQuery->where(function ($q): void {
                $q->whereNull('delivered_at')
                    ->orWhere(function ($recent): void {
                        $recent->whereNull('read_at')->where('created_at', '>=', now()->subMinutes(15));
                    });
            });
        } else {
            // Legacy poll without since_id: return only notifications not yet marked delivered.
            $pendingQuery->whereNull('delivered_at');
        }

        $pending = $pendingQuery->get();

        $undeliveredIds = $pending->whereNull('delivered_at')->pluck('id');
        if ($undeliveredIds->isNotEmpty()) {
            AgentNotification::query()
                ->whereIn('id', $undeliveredIds)
                ->update(['delivered_at' => now()]);
        }

        $unreadCount = AgentNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        $recent = AgentNotification::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(12)
            ->get();

        $latestId = (int) ($recent->first()?->id ?? $sinceId);

        return response()->json([
            'ready' => true,
            'unread_count' => $unreadCount,
            'latest_id' => $latestId,
            'announcement' => $announcement,
            'pending' => $pending->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'body' => $n->body,
                'severity' => $n->severity,
                'action_url' => $n->action_url ?: route('tasks.index'),
                'created_at_human' => $n->created_at?->diffForHumans(),
            ])->values(),
            'recent' => $recent->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'body' => $n->body,
                'severity' => $n->severity,
                'read' => $n->read_at !== null,
                'action_url' => $n->action_url ?: route('tasks.index'),
                'created_at_human' => $n->created_at?->diffForHumans(),
            ])->values(),
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:1000'],
            'severity' => ['nullable', 'in:info,alert,urgent'],
        ]);

        $nowWib = now('Asia/Jakarta')->format('l, d F Y, H:i:s').' WIB';

        $notification = $this->dispatcher->send(
            workspace: $workspace,
            user: $request->user(),
            title: $validated['title'] ?? 'Tes Notifikasi Hermes',
            body: $validated['body'] ?? "Masuk! Notifikasi real-time Hermes aktif.\nWaktu: {$nowWib}",
            severity: $validated['severity'] ?? 'urgent',
            actionUrl: route('tasks.index'),
        );

        return response()->json([
            'ok' => $notification !== null,
            'notification' => $notification,
        ], $notification ? 200 : 422);
    }

    public function readAll(Request $request): JsonResponse
    {
        if ($this->dispatcher->isReady()) {
            AgentNotification::query()
                ->where('user_id', $request->user()->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    private function dispatchDueTasks(Workspace $workspace): void
    {
        $lockKey = "hermes_due_tasks_ws_{$workspace->id}";
        if (! Cache::add($lockKey, true, 30)) {
            return;
        }

        $dueTasks = ScheduledTask::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', 'active')
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->with('user')
            ->limit(5)
            ->get();

        foreach ($dueTasks as $task) {
            if ($task->user) {
                $this->dispatcher->send(
                    workspace: $workspace,
                    user: $task->user,
                    title: $task->name,
                    body: $task->prompt,
                    severity: 'urgent',
                    task: $task,
                    actionUrl: route('tasks.index'),
                );
            }

            $nextRun = null;
            try {
                $cron = new CronExpression($task->cron_expression);
                $nextRun = $cron->getNextRunDate('now', 0, false, $task->timezone ?: 'Asia/Jakarta');
            } catch (Throwable) {
            }

            $task->update([
                'last_run_at' => now(),
                'next_run_at' => $nextRun ?? now()->addDay(),
            ]);
        }
    }
}
