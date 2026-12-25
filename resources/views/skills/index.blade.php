<x-app-layout title="Skills Registry" header="Agent Skills (Search, Catalog &amp; GitHub Import)">
    <div class="space-y-6">
        @unless ($skillsColumnsReady)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Kolom extended skills (<code class="font-mono">source_type</code>, <code class="font-mono">source_url</code>, <code class="font-mono">tags</code>) belum dimigrasi. Import GitHub tetap berjalan aman, dan Anda dapat menjalankan migrasi di <strong>Admin &amp; Owner Panel</strong>.
            </div>
        @endunless

        <!-- Search & GitHub Import Bar -->
        <section class="grid gap-4 lg:grid-cols-2">
            <form method="GET" action="{{ route('skills.index') }}" class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                <h2 class="text-sm font-semibold text-white">Search Skills (Workspace, Catalog &amp; GitHub)</h2>
                <p class="mt-1 text-xs text-zinc-400">Cari skill bawaan Hermes atau repositori skill publik di GitHub.</p>
                <div class="mt-3 flex gap-2">
                    <input
                        type="text"
                        name="q"
                        value="{{ $query }}"
                        placeholder="e.g. research, laravel, security, finance..."
                        class="flex-1 rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"
                    >
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
                        Search
                    </button>
                </div>
            </form>

            <form method="POST" action="{{ route('skills.import-github') }}" class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                @csrf
                <h2 class="text-sm font-semibold text-white">Import Skill via GitHub URL</h2>
                <p class="mt-1 text-xs text-zinc-400">Masukkan URL repo GitHub atau file <code class="text-zinc-300">SKILL.md</code> (aman, tanpa eksekusi kode).</p>
                <div class="mt-3 flex gap-2">
                    <input
                        type="url"
                        name="github_url"
                        value="{{ old('github_url') }}"
                        required
                        placeholder="https://github.com/owner/repo atau .../blob/main/SKILL.md"
                        class="flex-1 rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"
                    >
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500">
                        Import
                    </button>
                </div>
            </form>
        </section>

        <!-- Installed Workspace Skills -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <h3 class="text-sm font-semibold text-white">Active &amp; Installed Workspace Skills</h3>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @forelse ($workspaceSkills as $skill)
                    <div class="rounded-xl border {{ $skill->is_active ? 'border-emerald-500/30 bg-emerald-500/[0.04]' : 'border-white/[0.08] bg-white/[0.02]' }} p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-sm font-semibold text-white">{{ $skill->name }}</h4>
                                    <span class="rounded border border-white/[0.08] px-1.5 py-0.5 text-[10px] uppercase text-zinc-400">{{ $skill->source_type ?? 'manual' }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] {{ $skill->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-800 text-zinc-400' }}">
                                        {{ $skill->is_active ? 'Active' : 'Disabled' }}
                                    </span>
                                </div>
                                <p class="mt-1.5 text-xs leading-relaxed text-zinc-400">{{ $skill->description }}</p>
                                @if (! empty($skill->allowed_tools))
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($skill->allowed_tools as $t)
                                            <span class="rounded bg-white/[0.05] px-1.5 py-0.5 font-mono text-[10px] text-indigo-300">{{ $t }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="flex shrink-0 items-center gap-1.5">
                                <form method="POST" action="{{ route('skills.toggle', $skill) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-white/[0.1] px-2.5 py-1 text-[11px] text-zinc-200 hover:bg-white/[0.06]">
                                        {{ $skill->is_active ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('skills.destroy', $skill) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-500/30 px-2.5 py-1 text-[11px] text-rose-300 hover:bg-rose-500/15">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>

                        <details class="mt-3 border-t border-white/[0.06] pt-2.5">
                            <summary class="cursor-pointer text-[11px] font-medium text-indigo-300 hover:text-indigo-200">
                                View / Edit Skill Instructions
                            </summary>
                            <form method="POST" action="{{ route('skills.update', $skill) }}" class="mt-3 space-y-2.5">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="name" value="{{ $skill->name }}" required class="w-full rounded-lg border border-white/[0.09] bg-[#07080d] px-3 py-1.5 text-xs text-zinc-100">
                                <input type="text" name="description" value="{{ $skill->description }}" class="w-full rounded-lg border border-white/[0.09] bg-[#07080d] px-3 py-1.5 text-xs text-zinc-100">
                                <textarea name="instructions" rows="4" required class="w-full rounded-lg border border-white/[0.09] bg-[#07080d] px-3 py-1.5 font-mono text-[11px] text-zinc-200">{{ $skill->instructions }}</textarea>
                                <div class="flex flex-wrap gap-2.5">
                                    @foreach ($availableTools as $toolName)
                                        <label class="inline-flex items-center gap-1 text-[11px] text-zinc-300">
                                            <input type="checkbox" name="allowed_tools[]" value="{{ $toolName }}" @checked(in_array($toolName, $skill->allowed_tools ?? [], true)) class="rounded border-white/15 bg-[#07080d] text-indigo-500">
                                            <code>{{ $toolName }}</code>
                                        </label>
                                    @endforeach
                                </div>
                                <button type="submit" class="rounded-lg bg-zinc-800 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-zinc-700">Save Skill</button>
                            </form>
                        </details>
                    </div>
                @empty
                    <p class="text-xs text-zinc-500 md:col-span-2">No skills installed in this workspace yet. Install from the catalog or GitHub below.</p>
                @endforelse
            </div>
        </section>

        <!-- Curated Catalog + GitHub Search Results -->
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
                <h3 class="text-sm font-semibold text-white">Hermes Skill Catalog</h3>
                <div class="mt-4 space-y-3">
                    @foreach ($catalogSkills as $item)
                        <div class="flex items-start justify-between gap-3 rounded-xl border border-white/[0.07] bg-white/[0.02] p-3.5">
                            <div>
                                <h4 class="text-xs font-semibold text-white">{{ $item['name'] }}</h4>
                                <p class="mt-1 text-[11px] text-zinc-400">{{ $item['description'] }}</p>
                            </div>
                            <form method="POST" action="{{ route('skills.install-catalog') }}">
                                @csrf
                                <input type="hidden" name="slug" value="{{ $item['slug'] }}">
                                <button type="submit" class="shrink-0 rounded-lg bg-indigo-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-indigo-500">
                                    Install
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
                <h3 class="text-sm font-semibold text-white">GitHub Repository Matches</h3>
                <div class="mt-4 space-y-3">
                    @forelse ($githubRepos as $repo)
                        <div class="flex items-start justify-between gap-3 rounded-xl border border-white/[0.07] bg-white/[0.02] p-3.5">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="truncate text-xs font-semibold text-white">{{ $repo['full_name'] }}</span>
                                    <span class="text-[10px] text-amber-300">★ {{ $repo['stars'] }}</span>
                                </div>
                                <p class="mt-1 text-[11px] text-zinc-400">{{ $repo['description'] }}</p>
                            </div>
                            <form method="POST" action="{{ route('skills.import-github') }}">
                                @csrf
                                <input type="hidden" name="github_url" value="{{ $repo['html_url'] }}">
                                <button type="submit" class="shrink-0 rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-500">
                                    Import
                                </button>
                            </form>
                        </div>
                    @empty
                        <p class="text-xs text-zinc-500">Masukkan kata kunci di kotak Search di atas untuk mencari skill dari GitHub secara langsung.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <!-- Manual Custom Skill Creator -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <h3 class="text-sm font-semibold text-white">Create Custom Skill</h3>
            <form method="POST" action="{{ route('skills.store') }}" class="mt-4 grid gap-4 md:grid-cols-2">
                @csrf
                <input type="text" name="name" required placeholder="Skill name" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none">
                <input type="text" name="description" placeholder="Short description" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none">
                <textarea name="instructions" rows="3" required placeholder="System instructions for this skill..." class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none md:col-span-2"></textarea>
                <div class="flex flex-wrap items-center gap-3 md:col-span-2">
                    <span class="text-xs text-zinc-400">Allowed tools:</span>
                    @foreach ($availableTools as $toolName)
                        <label class="inline-flex items-center gap-1.5 text-xs text-zinc-300">
                            <input type="checkbox" name="allowed_tools[]" value="{{ $toolName }}" class="rounded border-white/15 bg-[#07080d] text-indigo-500">
                            <code>{{ $toolName }}</code>
                        </label>
                    @endforeach
                </div>
                <div class="md:col-span-2">
                    <button type="submit" class="rounded-xl bg-zinc-800 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-700">
                        Create Skill
                    </button>
                </div>
            </form>
        </section>
    </div>
</x-app-layout>
