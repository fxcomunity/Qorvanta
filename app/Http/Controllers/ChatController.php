<?php

namespace App\Http\Controllers;

use App\AI\Agent\AgentLoop;
use App\Models\Conversation;
use App\Models\ModelProvider;
use App\Models\UploadedFile;
use App\Models\Workspace;
use App\Services\UsageTrackerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ChatController extends Controller
{
    public function __construct(
        private readonly AgentLoop $agentLoop,
        private readonly UsageTrackerService $usageTracker,
    ) {}

    public function index(Request $request, ?Conversation $conversation = null): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $conversations = Conversation::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('last_message_at')
            ->latest('id')
            ->limit(30)
            ->get();

        if ($conversation !== null) {
            abort_unless($conversation->workspace_id === $workspace->id, 403);
        } else {
            $conversation = $conversations->first();
        }

        $providers = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $messages = $conversation
            ? $conversation->messages()->orderBy('id')->get()
            : collect();

        $latestRun = $conversation
            ? $workspace->agentRuns()->where('conversation_id', $conversation->id)->with('steps')->latest('id')->first()
            : null;

        $files = $conversation
            ? UploadedFile::query()->where('workspace_id', $workspace->id)->where('conversation_id', $conversation->id)->latest()->get()
            : collect();

        return view('chat.index', [
            'conversations' => $conversations,
            'activeConversation' => $conversation,
            'messages' => $messages,
            'providers' => $providers,
            'latestRun' => $latestRun,
            'files' => $files,
            'usageSummary' => $this->usageTracker->summaryForWorkspace($workspace),
        ]);
    }

    public function storeConversation(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'system_prompt' => ['nullable', 'string', 'max:4000'],
        ]);

        $defaultProvider = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();

        $conversation = Conversation::create([
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'model_provider_id' => $defaultProvider?->id,
            'title' => trim((string) ($validated['title'] ?? '')) ?: 'New Agent Session',
            'model' => $defaultProvider?->default_model,
            'system_prompt' => $validated['system_prompt'] ?? null,
            'last_message_at' => now(),
        ]);

        return redirect()->route('chat.show', $conversation);
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($conversation->workspace_id === $workspace->id, 403);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:12000'],
            'provider_id' => ['required', 'integer'],
            'model' => ['nullable', 'string', 'max:120'],
            'client_api_key' => ['nullable', 'string', 'max:500'],
            'max_iterations' => ['nullable', 'integer', 'min:1', 'max:20'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:txt,md,csv,json,log,php,py,js,html,xml,yaml,yml'],
        ]);

        $provider = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $validated['provider_id'])
            ->firstOrFail();

        if ($provider->key_storage_mode === 'client' && empty($validated['client_api_key'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Client API key is missing in this browser. Add your API key in the Models page or Chat key drawer.',
            ], 422);
        }

        if ($request->hasFile('attachment')) {
            $uploaded = $request->file('attachment');
            $storedName = Str::uuid().'.'.$uploaded->getClientOriginalExtension();
            $path = $uploaded->storeAs("hermes/workspaces/{$workspace->id}", $storedName, 'local');

            UploadedFile::create([
                'workspace_id' => $workspace->id,
                'user_id' => $request->user()->id,
                'conversation_id' => $conversation->id,
                'original_name' => $uploaded->getClientOriginalName(),
                'stored_name' => $storedName,
                'disk' => 'local',
                'path' => $path,
                'mime_type' => $uploaded->getMimeType() ?: 'text/plain',
                'size_bytes' => $uploaded->getSize(),
                'checksum_sha256' => hash_file('sha256', $uploaded->getRealPath()),
                'status' => 'uploaded',
            ]);
        }

        if ($conversation->title === 'New Agent Session' || $conversation->title === 'New Conversation') {
            $conversation->forceFill([
                'title' => Str::limit(preg_replace('/\s+/', ' ', $validated['message']) ?? 'Agent Session', 60),
            ])->save();
        }

        try {
            $run = $this->agentLoop->execute(
                workspace: $workspace,
                user: $request->user(),
                conversation: $conversation,
                providerModel: $provider,
                instruction: $validated['message'],
                options: [
                    'model' => ! empty($validated['model']) ? $validated['model'] : $provider->default_model,
                    'client_api_key' => $validated['client_api_key'] ?? null,
                    'max_iterations' => $validated['max_iterations'] ?? null,
                ],
            );

            $assistantMessage = $conversation->messages()->where('role', 'assistant')->latest('id')->first();

            return response()->json([
                'ok' => true,
                'conversation_title' => $conversation->fresh()->title,
                'assistant_message' => [
                    'id' => $assistantMessage?->id,
                    'content' => $assistantMessage?->content ?? $run->final_output,
                    'model' => $assistantMessage?->model,
                    'total_tokens' => $assistantMessage?->total_tokens ?? 0,
                    'created_at' => $assistantMessage?->created_at?->diffForHumans(),
                ],
                'agent_run' => [
                    'id' => $run->id,
                    'status' => $run->status,
                    'iterations' => $run->iteration_count,
                    'steps' => $run->steps->map(fn ($s) => [
                        'step_number' => $s->step_number,
                        'type' => $s->type,
                        'status' => $s->status,
                        'title' => $s->title,
                        'duration_ms' => $s->duration_ms,
                    ])->values(),
                ],
                'usage_totals' => $this->usageTracker->summaryForWorkspace($workspace)['totals'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function destroy(Request $request, Conversation $conversation): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($conversation->workspace_id === $workspace->id, 403);

        $conversation->delete();

        return redirect()->route('chat.index')->with('status', 'Conversation deleted.');
    }
}
