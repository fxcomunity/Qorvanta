<?php

namespace App\Http\Controllers;

use App\AI\Memory\MemoryService;
use App\Models\Memory;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class MemoryController extends Controller
{
    public function __construct(
        private readonly MemoryService $memoryService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $memories = Memory::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('importance')
            ->latest()
            ->get();

        return view('memory.index', [
            'memories' => $memories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'scope' => ['required', 'in:short_term,long_term'],
            'category' => ['required', 'in:preference,project_context,knowledge,summary'],
            'key' => ['nullable', 'string', 'max:160'],
            'content' => ['required', 'string', 'max:4000'],
            'importance' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        try {
            $this->memoryService->remember($workspace, $request->user(), $validated);

            return redirect()->route('memory.index')->with('status', 'Memory saved.');
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['content' => $e->getMessage()]);
        }
    }

    public function update(Request $request, Memory $memory): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($memory->workspace_id === $workspace->id, 403);

        $validated = $request->validate([
            'category' => ['required', 'in:preference,project_context,knowledge,summary'],
            'content' => ['required', 'string', 'max:4000'],
            'importance' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        try {
            $this->memoryService->updateMemory($memory, $validated);

            return redirect()->route('memory.index')->with('status', 'Memory updated.');
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['content' => $e->getMessage()]);
        }
    }

    public function destroy(Request $request, Memory $memory): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($memory->workspace_id === $workspace->id, 403);

        $this->memoryService->deleteMemory($memory);

        return redirect()->route('memory.index')->with('status', 'Memory deleted.');
    }
}
