<?php

namespace App\Http\Controllers;

use App\AI\Agent\AgentLoop;
use App\Models\Conversation;
use App\Models\ModelProvider;
use App\Models\ScheduledTask;
use App\Models\Workspace;
use App\Services\NotificationDispatcherService;
use Cron\CronExpression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ScheduledTaskController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $tasks = ScheduledTask::query()
            ->where('workspace_id', $workspace->id)
            ->latest('id')
            ->get();

        $providers = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('tasks.index', [
            'tasks' => $tasks,
            'providers' => $providers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:400'],
            'prompt' => ['required', 'string', 'min:5', 'max:4000'],
            'cron_expression' => ['required', 'string', 'max:100'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'model_provider_id' => ['nullable', 'integer'],
        ]);

        try {
            $cron = new CronExpression($validated['cron_expression']);
            $timezone = ! empty($validated['timezone'])
                ? $validated['timezone']
                : ($request->user()->timezone ?: 'Asia/Jakarta');
            $nextRun = $cron->getNextRunDate('now', 0, false, $timezone);
        } catch (Throwable) {
            return back()->withInput()->withErrors([
                'cron_expression' => 'Invalid cron expression (example: "0 8 * * *" for daily at 08:00).',
            ]);
        }

        ScheduledTask::create([
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'prompt' => trim($validated['prompt']),
            'cron_expression' => trim($validated['cron_expression']),
            'timezone' => $timezone,
            'status' => 'active',
            'next_run_at' => $nextRun,
            'metadata' => [
                'model_provider_id' => $validated['model_provider_id'] ?? null,
            ],
        ]);

        return redirect()->route('tasks.index')->with('status', 'Scheduled task created.');
    }

    public function update(Request $request, ScheduledTask $task): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($task->workspace_id === $workspace->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'cron_expression' => ['required', 'string', 'max:100'],
            'prompt' => ['required', 'string', 'min:5', 'max:4000'],
        ]);

        try {
            $cron = new CronExpression($validated['cron_expression']);
            $nextRun = $cron->getNextRunDate('now', 0, false, $task->timezone ?: 'Asia/Jakarta');
        } catch (Throwable) {
            return back()->withErrors([
                'cron_expression' => 'Invalid cron expression.',
            ]);
        }

        $task->update([
            'name' => trim($validated['name']),
            'cron_expression' => trim($validated['cron_expression']),
            'prompt' => trim($validated['prompt']),
            'next_run_at' => $nextRun,
        ]);

        return redirect()->route('tasks.index')->with('status', "Task \"{$task->name}\" updated.");
    }

    public function runNow(
        Request $request,
        ScheduledTask $task,
        AgentLoop $agentLoop,
        NotificationDispatcherService $dispatcher,
    ): JsonResponse {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($task->workspace_id === $workspace->id, 403);

        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer'],
            'client_api_key' => ['nullable', 'string', 'max:500'],
        ]);

        $providerId = $validated['provider_id'] ?? ($task->metadata['model_provider_id'] ?? null);

        $provider = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->when($providerId, fn ($q) => $q->where('id', $providerId))
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();

        $nextRun = null;
        try {
            $cron = new CronExpression($task->cron_expression);
            $nextRun = $cron->getNextRunDate('now', 0, false, $task->timezone ?: 'Asia/Jakarta');
        } catch (Throwable) {
        }

        // If no AI provider or client key is missing, deliver direct notification from the task prompt.
        $hasKey = $provider !== null && (($provider->key_storage_mode ?? 'client') === 'server' || ! empty($validated['client_api_key']));
        if (! $hasKey) {
            $notif = $dispatcher->send(
                workspace: $workspace,
                user: $request->user(),
                title: $task->name,
                body: $task->prompt,
                severity: 'urgent',
                task: $task,
                actionUrl: route('tasks.index'),
            );

            $task->update([
                'last_run_at' => now(),
                'next_run_at' => $nextRun ?? $task->next_run_at,
            ]);

            $timeWib = now('Asia/Jakarta')->translatedFormat('l, d F Y, H:i:s').' WIB';

            return response()->json([
                'ok' => true,
                'output' => "Notifikasi terkirim & diterima ({$timeWib}):\n{$task->prompt}",
                'notification' => $notif ? [
                    'id' => $notif->id,
                    'title' => $notif->title,
                    'body' => $notif->body,
                    'severity' => $notif->severity,
                ] : [
                    'title' => $task->name,
                    'body' => $task->prompt,
                    'severity' => 'urgent',
                ],
            ]);
        }

        $conversation = Conversation::create([
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'model_provider_id' => $provider->id,
            'title' => "Task: {$task->name}",
            'model' => $provider->default_model,
            'last_message_at' => now(),
        ]);

        try {
            $run = $agentLoop->execute(
                workspace: $workspace,
                user: $request->user(),
                conversation: $conversation,
                providerModel: $provider,
                instruction: $task->prompt,
                options: [
                    'model' => $provider->default_model,
                    'client_api_key' => $validated['client_api_key'] ?? null,
                ],
            );

            $task->update([
                'last_run_at' => now(),
                'last_agent_run_id' => $run->id,
                'next_run_at' => $nextRun ?? $task->next_run_at,
            ]);

            $notif = $dispatcher->send(
                workspace: $workspace,
                user: $request->user(),
                title: $task->name,
                body: $run->final_output ?: $task->prompt,
                severity: 'urgent',
                task: $task,
                agentRun: $run,
                actionUrl: route('tasks.index'),
            );

            return response()->json([
                'ok' => true,
                'agent_run_id' => $run->id,
                'output' => $run->final_output,
                'notification' => $notif ? [
                    'id' => $notif->id,
                    'title' => $notif->title,
                    'body' => $notif->body,
                    'severity' => $notif->severity,
                ] : [
                    'title' => $task->name,
                    'body' => $run->final_output ?: $task->prompt,
                    'severity' => 'urgent',
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function toggle(Request $request, ScheduledTask $task): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($task->workspace_id === $workspace->id, 403);

        $nextStatus = $task->status === 'active' ? 'paused' : 'active';
        $task->update(['status' => $nextStatus]);

        return redirect()->route('tasks.index')->with('status', "Task \"{$task->name}\" {$nextStatus}.");
    }

    public function destroy(Request $request, ScheduledTask $task): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($task->workspace_id === $workspace->id, 403);

        $task->delete();

        return redirect()->route('tasks.index')->with('status', 'Scheduled task deleted.');
    }
}
