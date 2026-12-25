<?php

namespace App\Http\Controllers;

use App\AI\Skills\SkillService;
use App\AI\Tools\ToolRegistry;
use App\Models\Skill;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class SkillController extends Controller
{
    public function __construct(
        private readonly SkillService $skillService,
        private readonly ToolRegistry $toolRegistry,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        $query = trim((string) $request->query('q', ''));
        $searchGithub = $request->boolean('github', true);

        $results = $this->skillService->searchAll($workspace, $query, $searchGithub);

        return view('skills.index', [
            'query' => $query,
            'workspaceSkills' => $results['workspace'],
            'catalogSkills' => $results['catalog'],
            'githubRepos' => $results['github'],
            'availableTools' => array_keys($this->toolRegistry->all()),
            'skillsColumnsReady' => $this->skillService->hasExtendedColumns(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:450'],
            'instructions' => ['required', 'string', 'min:10', 'max:12000'],
            'allowed_tools' => ['nullable', 'array'],
            'allowed_tools.*' => ['string', 'max:100'],
        ]);

        $skill = $this->skillService->createOrUpdate($workspace, $request->user(), $validated);

        return redirect()->route('skills.index')->with('status', "Skill \"{$skill->name}\" created.");
    }

    public function update(Request $request, Skill $skill): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($skill->workspace_id === $workspace->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:450'],
            'instructions' => ['required', 'string', 'min:10', 'max:12000'],
            'allowed_tools' => ['nullable', 'array'],
            'allowed_tools.*' => ['string', 'max:100'],
        ]);

        $validTools = array_keys($this->toolRegistry->all());
        $allowedTools = array_values(array_intersect($validated['allowed_tools'] ?? [], $validTools));

        $skill->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'instructions' => trim($validated['instructions']),
            'allowed_tools' => $allowedTools,
        ]);

        return redirect()->route('skills.index')->with('status', "Skill \"{$skill->name}\" updated.");
    }

    public function importFromGithub(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'github_url' => ['required', 'url', 'max:500'],
        ]);

        try {
            $skill = $this->skillService->importFromGitHub($workspace, $request->user(), $validated['github_url']);

            return redirect()
                ->route('skills.index')
                ->with('status', "Imported skill \"{$skill->name}\" from GitHub.");
        } catch (Throwable $e) {
            return redirect()
                ->route('skills.index')
                ->withInput()
                ->withErrors(['github_url' => $e->getMessage()]);
        }
    }

    public function installFromCatalog(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:140'],
        ]);

        $skill = $this->skillService->installFromCatalog($workspace, $request->user(), $validated['slug']);

        return redirect()
            ->route('skills.index')
            ->with('status', "Skill \"{$skill->name}\" installed to workspace.");
    }

    public function toggle(Request $request, Skill $skill): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($skill->workspace_id === $workspace->id, 403);

        $skill->update(['is_active' => ! $skill->is_active]);

        return redirect()->route('skills.index')->with('status', "Skill \"{$skill->name}\" ".($skill->is_active ? 'enabled' : 'disabled').'.');
    }

    public function destroy(Request $request, Skill $skill): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($skill->workspace_id === $workspace->id, 403);

        $name = $skill->name;
        $skill->delete();

        return redirect()->route('skills.index')->with('status', "Skill \"{$name}\" removed.");
    }
}
