<x-app-layout title="Workspaces" header="Workspace Management">
    @php
        $waDigits = preg_replace('/\D+/', '', (string) ($billing['whatsapp'] ?? '6281234567890'));
        $waMessage = rawurlencode('Halo Admin Qorvanta Hermes, saya ingin menambah kuota Workspace berbayar untuk akun ' . auth()->user()->email);
    @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Create Workspace & Quota Card -->
        <section class="h-fit space-y-5 lg:col-span-1">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-white">Kuota Workspace Saya</span>
                    <span class="rounded-full bg-indigo-500/15 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-indigo-300">
                        {{ $ownedCount }} / {{ $workspaceLimit }} Slot
                    </span>
                </div>
                <div class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-white/[0.07]">
                    @php
                        $pct = min(100, (int) round(($ownedCount / max(1, $workspaceLimit)) * 100));
                    @endphp
                    <div class="h-full rounded-full {{ $ownedCount >= $workspaceLimit ? 'bg-amber-400' : 'bg-indigo-500' }}" style="width: {{ $pct }}%"></div>
                </div>
                <p class="mt-2 text-[11px] leading-relaxed text-zinc-400">
                    Batas default gratis adalah <strong>2 Workspace</strong>. Untuk menambah slot lebih dari kuota, hubungi Admin (berbayar: <strong class="text-cyan-300">{{ $billing['price_label'] }}</strong>).
                </p>

                <div class="mt-3 rounded-xl border border-cyan-500/25 bg-cyan-500/[0.06] p-3 text-[11px] text-zinc-200 space-y-2">
                    <p class="font-semibold text-cyan-200">Butuh Tambah Kuota Workspace?</p>
                    <p class="text-zinc-400">{{ $billing['note'] }}</p>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <a href="https://wa.me/{{ $waDigits }}?text={{ $waMessage }}" target="_blank" rel="noopener" class="rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-500">
                            Chat Admin (WhatsApp)
                        </a>
                        <a href="mailto:{{ $billing['email'] }}?subject={{ rawurlencode('Upgrade Kuota Workspace Hermes') }}" class="rounded-lg border border-white/15 bg-white/5 px-3 py-1.5 font-medium text-zinc-200 hover:bg-white/10">
                            Email Admin
                        </a>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-indigo-400/25 bg-indigo-500/15 text-indigo-300">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-white">Create Workspace</h2>
                        <p class="text-[11px] text-zinc-400">Isolate projects, keys &amp; memories.</p>
                    </div>
                </div>

                @if (! $canCreateWorkspace)
                    <div class="mt-4 rounded-xl border border-amber-500/35 bg-amber-500/10 p-3.5 text-xs text-amber-200">
                        Kuota workspace Anda sudah penuh (<strong>{{ $ownedCount }}/{{ $workspaceLimit }}</strong>). Silakan hubungi Admin melalui WhatsApp/Email di atas agar Admin menambahkan kuota Anda.
                    </div>
                @else
                    <form method="POST" action="{{ route('workspaces.store') }}" class="mt-5 space-y-4">
                        @csrf

                        <div>
                            <label for="name" class="mb-1.5 block text-xs font-medium text-zinc-300">Workspace name</label>
                            <input
                                id="name"
                                name="name"
                                type="text"
                                value="{{ old('name') }}"
                                required
                                class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                                placeholder="Production Agents"
                            >
                        </div>

                        <div>
                            <label for="description" class="mb-1.5 block text-xs font-medium text-zinc-300">Description</label>
                            <textarea
                                id="description"
                                name="description"
                                rows="3"
                                class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                                placeholder="Purpose and scope of this workspace..."
                            >{{ old('description') }}</textarea>
                        </div>

                        <button
                            type="submit"
                            class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400"
                        >
                            Create &amp; Activate Workspace
                        </button>
                    </form>
                @endif
            </div>
        </section>

        <!-- Workspace List -->
        <section class="space-y-4 lg:col-span-2">
            @foreach ($workspaces as $workspace)
                @php
                    $isCurrent = $activeWorkspace->id === $workspace->id;
                @endphp
                <div
                    x-data="{ confirmingDelete: false }"
                    class="rounded-2xl border {{ $isCurrent ? 'border-indigo-400/35 bg-[#101524]/90' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-5 transition hover:border-white/[0.15]"
                >
                    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg {{ $isCurrent ? 'bg-indigo-500/25 text-indigo-200' : 'bg-zinc-800 text-zinc-300' }} text-xs font-semibold">
                                    {{ strtoupper(substr($workspace->name, 0, 1)) }}
                                </span>
                                <h3 class="text-base font-semibold text-white">{{ $workspace->name }}</h3>
                                @if ($isCurrent)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-indigo-500/15 px-2.5 py-0.5 text-[11px] font-medium text-indigo-300">
                                        <span class="h-1.5 w-1.5 rounded-full bg-indigo-400"></span>
                                        Active
                                    </span>
                                @endif
                                @if ($workspace->is_personal)
                                    <span class="rounded-full border border-white/[0.08] bg-white/[0.03] px-2.5 py-0.5 text-[11px] text-zinc-400">Personal</span>
                                @endif
                            </div>
                            <p class="mt-2 text-xs leading-relaxed text-zinc-400">{{ $workspace->description ?: 'No description provided.' }}</p>
                            <div class="mt-3 flex flex-wrap gap-3 text-[11px] text-zinc-500">
                                <span class="rounded-md bg-white/[0.03] px-2 py-0.5 font-mono text-zinc-300">{{ $workspace->slug }}</span>
                                <span>Conversations: <strong class="text-zinc-300">{{ $workspace->conversations_count }}</strong></span>
                                <span>Agent Runs: <strong class="text-zinc-300">{{ $workspace->agent_runs_count }}</strong></span>
                                <span>Memories: <strong class="text-zinc-300">{{ $workspace->memories_count }}</strong></span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @unless ($isCurrent)
                                <form method="POST" action="{{ route('workspaces.switch', $workspace) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="rounded-xl border border-white/[0.1] bg-white/[0.05] px-3 py-1.5 text-xs font-medium text-zinc-200 transition hover:bg-white/[0.1]"
                                    >
                                        Switch
                                    </button>
                                </form>
                            @endunless

                            @can('delete', $workspace)
                                <button
                                    type="button"
                                    x-show="!confirmingDelete"
                                    @click="confirmingDelete = true"
                                    class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 transition hover:bg-rose-500/20"
                                >
                                    Delete
                                </button>

                                <div x-show="confirmingDelete" style="display: none;" class="flex items-center gap-1.5">
                                    <form method="POST" action="{{ route('workspaces.destroy', $workspace) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="rounded-xl bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-rose-500"
                                        >
                                            Confirm delete
                                        </button>
                                    </form>
                                    <button
                                        type="button"
                                        @click="confirmingDelete = false"
                                        class="rounded-xl border border-white/[0.1] px-2.5 py-1.5 text-xs text-zinc-300 hover:bg-white/[0.05]"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            @endcan
                        </div>
                    </div>

                    @can('update', $workspace)
                        <details class="mt-4 border-t border-white/[0.07] pt-3">
                            <summary class="cursor-pointer select-none text-xs font-medium text-zinc-400 transition hover:text-zinc-200">
                                Edit workspace details
                            </summary>
                            <form method="POST" action="{{ route('workspaces.update', $workspace) }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                                @csrf
                                @method('PATCH')
                                <input
                                    type="text"
                                    name="name"
                                    value="{{ $workspace->name }}"
                                    required
                                    class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                                >
                                <input
                                    type="text"
                                    name="description"
                                    value="{{ $workspace->description }}"
                                    placeholder="Description"
                                    class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                                >
                                <button
                                    type="submit"
                                    class="rounded-xl bg-zinc-800 px-3 py-2 text-xs font-medium text-zinc-100 transition hover:bg-zinc-700"
                                >
                                    Save changes
                                </button>
                            </form>
                        </details>
                    @endcan
                </div>
            @endforeach
        </section>
    </div>
</x-app-layout>
