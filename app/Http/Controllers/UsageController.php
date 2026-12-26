<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Services\UsageTrackerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UsageController extends Controller
{
    public function __construct(
        private readonly UsageTrackerService $usageTracker,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        return view('usage.index', [
            'summary' => $this->usageTracker->summaryForWorkspace($workspace),
        ]);
    }

    public function realtime(Request $request): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $summary = $this->usageTracker->summaryForWorkspace($workspace);

        return response()->json([
            'updated_at' => now()->toIso8601String(),
            'totals' => $summary['totals'],
            'daily_series' => $summary['daily_series'],
            'by_api_key' => $summary['by_api_key']->values(),
            'by_model' => $summary['by_model']->values(),
            'recent' => $summary['recent']->map(fn ($row) => [
                'id' => $row->id,
                'provider_driver' => $row->provider_driver,
                'model' => $row->model,
                'key_hint' => $row->key_hint,
                'key_fingerprint' => $row->key_fingerprint,
                'prompt_tokens' => $row->prompt_tokens,
                'completion_tokens' => $row->completion_tokens,
                'total_tokens' => $row->total_tokens,
                'estimated_cost_usd' => (float) $row->estimated_cost_usd,
                'created_at_human' => $row->created_at?->diffForHumans(),
            ])->values(),
        ]);
    }
}
