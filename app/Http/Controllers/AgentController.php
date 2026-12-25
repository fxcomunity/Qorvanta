<?php

namespace App\Http\Controllers;

use App\AI\Agent\AgentLoop;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\ModelProvider;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AgentController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $runs = AgentRun::query()
            ->where('workspace_id', $workspace->id)
            ->with(['steps' => fn ($q) => $q->orderBy('step_number')])
            ->latest('id')
            ->limit(25)
            ->get();

        $providers = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('agents.index', [
            'runs' => $runs,
            'providers' => $providers,
            'stats' => [
                'total' => AgentRun::where('workspace_id', $workspace->id)->count(),
                'completed' => AgentRun::where('workspace_id', $workspace->id)->where('status', AgentRun::STATUS_COMPLETED)->count(),
                'failed' => AgentRun::where('workspace_id', $workspace->id)->where('status', AgentRun::STATUS_FAILED)->count(),
                'running' => AgentRun::where('workspace_id', $workspace->id)->whereIn('status', [AgentRun::STATUS_QUEUED, AgentRun::STATUS_RUNNING])->count(),
            ],
        ]);
    }

    public function run(Request $request, AgentLoop $agentLoop): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'goal' => ['required', 'string', 'min:3', 'max:8000'],
            'provider_id' => ['required', 'integer'],
            'model' => ['nullable', 'string', 'max:120'],
            'max_iterations' => ['nullable', 'integer', 'min:1', 'max:20'],
            'client_api_key' => ['nullable', 'string', 'max:500'],
        ]);

        $provider = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $validated['provider_id'])
            ->firstOrFail();

        if (($provider->key_storage_mode ?? 'client') === 'client' && empty($validated['client_api_key'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Client API key belum diisi di browser ini. Klik "Set Client Key" di atas atau atur di halaman Models.',
            ], 422);
        }

        $selectedModel = ! empty($validated['model']) ? $validated['model'] : $provider->default_model;

        $conversation = Conversation::create([
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'model_provider_id' => $provider->id,
            'title' => 'Agent: '.Str::limit(preg_replace('/\s+/', ' ', $validated['goal']) ?? 'Task', 50),
            'model' => $selectedModel,
            'last_message_at' => now(),
        ]);

        try {
            $run = $agentLoop->execute(
                workspace: $workspace,
                user: $request->user(),
                conversation: $conversation,
                providerModel: $provider,
                instruction: $validated['goal'],
                options: [
                    'model' => $selectedModel,
                    'client_api_key' => $validated['client_api_key'] ?? null,
                    'max_iterations' => $validated['max_iterations'] ?? null,
                ],
            );

            return response()->json([
                'ok' => true,
                'run_id' => $run->id,
                'status' => $run->status,
                'final_output' => $run->final_output,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function cancel(Request $request, AgentRun $agentRun): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($agentRun->workspace_id === $workspace->id, 403);

        if (in_array($agentRun->status, [AgentRun::STATUS_QUEUED, AgentRun::STATUS_RUNNING], true)) {
            $agentRun->update([
                'status' => AgentRun::STATUS_CANCELLED,
                'completed_at' => now(),
            ]);
        }

        return redirect()->route('agents.index')->with('status', "Agent run #{$agentRun->id} cancelled.");
    }

    public function destroy(Request $request, AgentRun $agentRun): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($agentRun->workspace_id === $workspace->id, 403);

        $id = $agentRun->id;
        $agentRun->delete();

        return redirect()->route('agents.index')->with('status', "Agent run #{$id} deleted.");
    }

    public function clearFailed(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $deleted = AgentRun::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('status', [AgentRun::STATUS_FAILED, AgentRun::STATUS_CANCELLED])
            ->delete();

        return redirect()->route('agents.index')->with('status', "Cleared {$deleted} failed/cancelled agent run(s).");
    }
}
