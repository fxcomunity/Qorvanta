<?php

namespace App\Http\Controllers;

use App\AI\Providers\AIProviderFactory;
use App\AI\Providers\ProviderCatalog;
use App\Models\ModelProvider;
use App\Models\Workspace;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class ModelProviderController extends Controller
{
    public function __construct(
        private readonly AIProviderFactory $providerFactory,
        private readonly ProviderCatalog $providerCatalog,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $providers = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('models.index', [
            'providers' => $providers,
            'providerCatalog' => $this->providerCatalog->all(),
            'clientColumnsReady' => $this->hasClientKeyColumns(),
            'defaultBaseUrls' => AIProviderFactory::DEFAULT_BASE_URLS,
            'defaultModels' => AIProviderFactory::DEFAULT_MODELS,
        ]);
    }

    public function searchCatalog(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $allowWeb = $request->boolean('web', false);

        return response()->json([
            'query' => $query,
            'results' => $this->providerCatalog->search($query, $allowWeb),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'driver' => ['required', 'in:openai,openrouter,anthropic,compatible'],
            'base_url' => ['nullable', 'url', 'max:500'],
            'default_model' => ['required', 'string', 'max:120'],
            'key_storage_mode' => ['required', 'in:client,server'],
            'api_key' => ['nullable', 'string', 'min:8', 'max:500'],
            'key_fingerprint' => ['nullable', 'string', 'size:64'],
            'key_hint' => ['nullable', 'string', 'max:24'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $mode = $validated['key_storage_mode'];
        $rawKey = trim((string) ($validated['api_key'] ?? ''));

        if ($mode === 'server' && $rawKey === '') {
            return back()
                ->withInput()
                ->withErrors(['api_key' => 'API key is required when using encrypted server storage mode.']);
        }

        $fingerprint = $rawKey !== ''
            ? AIProviderFactory::fingerprint($rawKey)
            : ($validated['key_fingerprint'] ?? null);
        $hint = $rawKey !== ''
            ? AIProviderFactory::maskHint($rawKey)
            : ($validated['key_hint'] ?? null);

        $isDefault = $request->boolean('is_default')
            || ! ModelProvider::query()->where('workspace_id', $workspace->id)->exists();

        if ($isDefault) {
            ModelProvider::query()
                ->where('workspace_id', $workspace->id)
                ->update(['is_default' => false]);
        }

        $baseUrl = $validated['base_url']
            ?: (AIProviderFactory::DEFAULT_BASE_URLS[$validated['driver']] ?? null);

        if ($baseUrl !== null && $baseUrl !== '') {
            try {
                app(\App\Services\UrlSafetyService::class)->assertSafeExternalUrl($baseUrl, 'Provider Base URL');
            } catch (\InvalidArgumentException $e) {
                return back()->withInput()->withErrors(['base_url' => $e->getMessage()]);
            }
        }

        $attributes = [
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'name' => trim($validated['name']),
            'driver' => $validated['driver'],
            'base_url' => $baseUrl,
            // Client-side keys are intentionally NEVER stored on the server.
            'api_key_encrypted' => $mode === 'server' && $rawKey !== '' ? $rawKey : null,
            'default_model' => trim($validated['default_model']),
            'available_models' => [trim($validated['default_model'])],
            'capabilities' => ['chat' => true, 'tools' => true, 'usage' => true],
            'is_active' => true,
            'is_default' => $isDefault,
        ];

        if ($this->hasClientKeyColumns()) {
            $attributes['key_storage_mode'] = $mode;
            $attributes['key_fingerprint'] = $fingerprint;
            $attributes['key_hint'] = $hint;
        }

        $provider = ModelProvider::create($attributes);

        $this->auditLogService->record(
            action: 'provider.created',
            user: $request->user(),
            workspace: $workspace,
            auditable: $provider,
            context: [
                'driver' => $provider->driver,
                'key_storage_mode' => $mode,
                'key_hint' => $hint,
            ],
            request: $request,
        );

        return redirect()
            ->route('models.index')
            ->with('status', "Provider \"{$provider->name}\" saved ({$mode} key mode).");
    }

    public function setDefault(Request $request, ModelProvider $provider): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($provider->workspace_id === $workspace->id, 403);

        ModelProvider::query()->where('workspace_id', $workspace->id)->update(['is_default' => false]);
        $provider->update(['is_default' => true, 'is_active' => true]);

        return redirect()->route('models.index')->with('status', "\"{$provider->name}\" set as default provider.");
    }

    public function testConnection(Request $request, ModelProvider $provider): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($provider->workspace_id === $workspace->id, 403);

        $validated = $request->validate([
            'client_api_key' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $clientKey = $validated['client_api_key'] ?? null;
            $adapter = $this->providerFactory->fromModelProvider($provider, $clientKey);
            $result = $adapter->testConnection();

            $updates = [
                'available_models' => $result['models'] ?: [$provider->default_model],
            ];

            if (! empty($clientKey) && $this->hasClientKeyColumns()) {
                $updates['key_fingerprint'] = AIProviderFactory::fingerprint($clientKey);
                $updates['key_hint'] = AIProviderFactory::maskHint($clientKey);
            }

            $provider->update($updates);

            return response()->json([
                'ok' => true,
                'message' => $result['message'],
                'models' => $updates['available_models'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function destroy(Request $request, ModelProvider $provider): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($provider->workspace_id === $workspace->id, 403);

        $name = $provider->name;
        $provider->delete();

        $this->auditLogService->record(
            action: 'provider.deleted',
            user: $request->user(),
            workspace: $workspace,
            context: ['name' => $name],
            request: $request,
        );

        return redirect()->route('models.index')->with('status', "Provider \"{$name}\" removed.");
    }

    private function hasClientKeyColumns(): bool
    {
        return Schema::hasColumn('model_providers', 'key_storage_mode')
            && Schema::hasColumn('model_providers', 'key_fingerprint')
            && Schema::hasColumn('model_providers', 'key_hint');
    }
}
