<?php

namespace App\Http\Controllers;

use App\AI\Tools\ToolRegistry;
use App\Models\Tool;
use App\Models\ToolExecution;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ToolController extends Controller
{
    public function __construct(
        private readonly ToolRegistry $toolRegistry,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $this->toolRegistry->syncBuiltIns();

        $tools = Tool::query()
            ->whereNull('workspace_id')
            ->orderBy('name')
            ->get();

        $executions = ToolExecution::query()
            ->where('workspace_id', $workspace->id)
            ->latest()
            ->limit(25)
            ->get();

        return view('tools.index', [
            'tools' => $tools,
            'executions' => $executions,
        ]);
    }

    public function toggle(Request $request, Tool $tool): RedirectResponse
    {
        $field = $request->input('field', 'is_active');
        abort_unless(in_array($field, ['is_active', 'requires_approval'], true), 422);

        $tool->update([$field => ! $tool->{$field}]);

        return redirect()->route('tools.index')->with('status', "Updated {$tool->display_name}.");
    }

    public function test(Request $request, Tool $tool): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'arguments_json' => ['nullable', 'string', 'max:4000'],
        ]);

        $args = [];
        if (! empty($validated['arguments_json'])) {
            $decoded = json_decode($validated['arguments_json'], true);
            if (! is_array($decoded)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Arguments must be valid JSON object.',
                ], 422);
            }
            $args = $decoded;
        }

        $execution = $this->toolRegistry->execute(
            name: $tool->name,
            arguments: $args,
            workspace: $workspace,
            user: $request->user(),
        );

        return response()->json([
            'ok' => $execution->status === 'completed',
            'status' => $execution->status,
            'output' => $execution->output,
            'error' => $execution->error_message,
            'duration_ms' => $execution->duration_ms,
        ], $execution->status === 'completed' ? 200 : 422);
    }
}
