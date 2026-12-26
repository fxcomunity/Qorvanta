<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\ModelProvider;
use App\Models\UploadedFile;
use App\Models\Workspace;
use App\Services\ChatService;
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
        private readonly ChatService $chatService,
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

        $files = $conversation
            ? UploadedFile::query()->where('workspace_id', $workspace->id)->where('conversation_id', $conversation->id)->latest()->get()
            : collect();

        return view('chat.index', [
            'conversations' => $conversations,
            'activeConversation' => $conversation,
            'messages' => $messages,
            'providers' => $providers,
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
            'title' => trim((string) ($validated['title'] ?? '')) ?: 'New Chat',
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

        if (in_array($conversation->title, ['New Chat', 'New Agent Session', 'New Conversation'], true)) {
            $conversation->forceFill([
                'title' => Str::limit(preg_replace('/\s+/', ' ', $validated['message']) ?? 'New Chat', 60),
            ])->save();
        }

        try {
            $result = $this->chatService->reply(
                workspace: $workspace,
                user: $request->user(),
                conversation: $conversation,
                providerModel: $provider,
                userText: $validated['message'],
                model: ! empty($validated['model']) ? $validated['model'] : $provider->default_model,
                clientApiKey: $validated['client_api_key'] ?? null,
            );

            $assistantMessage = $result['assistant_message'];

            return response()->json([
                'ok' => true,
                'mode' => 'chat',
                'conversation_title' => $conversation->fresh()->title,
                'assistant_message' => [
                    'id' => $assistantMessage->id,
                    'role' => 'assistant',
                    'content' => $assistantMessage->content,
                    'model' => $assistantMessage->model,
                    'total_tokens' => $assistantMessage->total_tokens ?? 0,
                    'created_at' => $assistantMessage->created_at?->diffForHumans(),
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
