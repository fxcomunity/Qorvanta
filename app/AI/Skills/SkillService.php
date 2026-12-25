<?php

namespace App\AI\Skills;

use App\AI\Tools\ToolRegistry;
use App\Models\Skill;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Manages workspace skills, catalog installation, and GitHub skill imports.
 */
class SkillService
{
    public function __construct(
        private readonly SkillCatalog $catalog,
        private readonly GitHubSkillImporter $importer,
        private readonly ToolRegistry $toolRegistry,
    ) {}

    public function hasExtendedColumns(): bool
    {
        return Schema::hasColumn('skills', 'source_type')
            && Schema::hasColumn('skills', 'source_url')
            && Schema::hasColumn('skills', 'tags');
    }

    /**
     * @param  array{name: string, description?: ?string, instructions: string, allowed_tools?: array<int, string>, source_type?: string, source_url?: ?string, tags?: array<int, string>}  $data
     */
    public function createOrUpdate(Workspace $workspace, User $user, array $data): Skill
    {
        $name = trim($data['name']);
        $slug = $this->uniqueSlug($workspace, $data['slug'] ?? $name);
        $validTools = array_keys($this->toolRegistry->all());
        $allowedTools = array_values(array_intersect($data['allowed_tools'] ?? [], $validTools));

        $attributes = [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => $name,
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'instructions' => trim($data['instructions']),
            'allowed_tools' => $allowedTools,
            'configuration' => [],
            'is_active' => true,
        ];

        if ($this->hasExtendedColumns()) {
            $attributes['source_type'] = $data['source_type'] ?? 'manual';
            $attributes['source_url'] = $data['source_url'] ?? null;
            $attributes['tags'] = $data['tags'] ?? [];
        }

        return Skill::create($attributes);
    }

    public function installFromCatalog(Workspace $workspace, User $user, string $slug): Skill
    {
        $item = $this->catalog->find($slug);
        abort_if($item === null, 404, 'Catalog skill not found.');

        $existing = Skill::query()
            ->where('workspace_id', $workspace->id)
            ->where('slug', $item['slug'])
            ->first();

        if ($existing !== null) {
            $existing->update(['is_active' => true]);

            return $existing;
        }

        return $this->createOrUpdate($workspace, $user, [
            ...$item,
            'source_type' => 'catalog',
        ]);
    }

    public function importFromGitHub(Workspace $workspace, User $user, string $url): Skill
    {
        $parsed = $this->importer->fetchFromUrl($url);

        return $this->createOrUpdate($workspace, $user, [
            ...$parsed,
            'source_type' => 'github',
        ]);
    }

    /**
     * Search installed workspace skills, curated catalog skills, and GitHub repositories.
     *
     * @return array{workspace: Collection<int, Skill>, catalog: array<int, array<string, mixed>>, github: array<int, array<string, mixed>>}
     */
    public function searchAll(Workspace $workspace, string $query, bool $includeGithub = true): array
    {
        $trimmed = trim($query);

        $workspaceSkills = Skill::query()
            ->where('workspace_id', $workspace->id)
            ->when($trimmed !== '', function ($q) use ($trimmed): void {
                $like = '%'.mb_strtolower($trimmed).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$like]);
                });
            })
            ->latest()
            ->get();

        return [
            'workspace' => $workspaceSkills,
            'catalog' => $this->catalog->search($trimmed),
            'github' => ($includeGithub && $trimmed !== '') ? $this->importer->searchRepositories($trimmed) : [],
        ];
    }

    /**
     * Merge active skill instructions and allowed tools for a workspace.
     *
     * @return array{instructions: string, allowed_tools: ?array<int, string>}
     */
    public function activePromptPolicy(Workspace $workspace): array
    {
        $activeSkills = Skill::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->get();

        if ($activeSkills->isEmpty()) {
            return ['instructions' => '', 'allowed_tools' => null];
        }

        $instructions = $activeSkills->map(function (Skill $skill): string {
            return "### Skill: {$skill->name}\n{$skill->instructions}";
        })->implode("\n\n");

        $toolSets = $activeSkills
            ->pluck('allowed_tools')
            ->filter(fn ($list) => is_array($list) && $list !== []);

        $allowedTools = $toolSets->isNotEmpty()
            ? $toolSets->flatten()->unique()->values()->all()
            : null;

        return [
            'instructions' => $instructions,
            'allowed_tools' => $allowedTools,
        ];
    }

    private function uniqueSlug(Workspace $workspace, string $raw): string
    {
        $base = Str::slug($raw) ?: 'skill';
        $slug = $base;
        $i = 1;

        while (Skill::withTrashed()
            ->where('workspace_id', $workspace->id)
            ->where('slug', $slug)
            ->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
