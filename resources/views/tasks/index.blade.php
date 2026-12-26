<x-app-layout title="Scheduled Tasks" header="Scheduled &amp; Background Agent Tasks">
    <div class="grid gap-6 lg:grid-cols-3" x-data="scheduledTasksManager()">
        <section class="h-fit rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6 lg:col-span-1">
            <h2 class="text-sm font-semibold text-white">Schedule Agent Task</h2>
            <p class="mt-1 text-xs text-zinc-400">Otomatisasi tugas agent berkala (database queue &amp; sync ready).</p>

            <form method="POST" action="{{ route('tasks.store') }}" class="mt-4 space-y-3.5">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-zinc-300">Task Name</label>
                    <input type="text" name="name" required placeholder="Daily Workspace Digest" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-zinc-300">Cron Schedule</label>
                    <input type="text" name="cron_expression" x-model="cronExpr" required class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <button type="button" @click="cronExpr = '0 * * * *'" class="rounded-md border border-white/[0.08] px-2 py-0.5 text-[10px] text-zinc-400 hover:text-zinc-200">Hourly</button>
                        <button type="button" @click="cronExpr = '0 8 * * *'" class="rounded-md border border-white/[0.08] px-2 py-0.5 text-[10px] text-zinc-400 hover:text-zinc-200">Daily 08:00</button>
                        <button type="button" @click="cronExpr = '0 9 * * 1'" class="rounded-md border border-white/[0.08] px-2 py-0.5 text-[10px] text-zinc-400 hover:text-zinc-200">Weekly Mon</button>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-zinc-300">AI Provider</label>
                    <select name="model_provider_id" x-model="selectedProviderId" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none">
                        @forelse ($providers as $provider)
                            <option value="{{ $provider->id }}">{{ $provider->name }} ({{ $provider->default_model }})</option>
                        @empty
                            <option value="">Default workspace provider</option>
                        @endforelse
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-zinc-300">Agent Prompt</label>
                    <textarea name="prompt" rows="4" required placeholder="Ringkas catatan terbaru dan cek waktu lokal saat ini..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70"></textarea>
                </div>

                <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400">
                    Create Schedule
                </button>
            </form>
        </section>

        <section class="space-y-3.5 lg:col-span-2">
            @forelse ($tasks as $task)
                <div
                    class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5"
                    x-data="{ running: false, runOutput: '', runOk: null }"
                >
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-semibold text-white">{{ $task->name }}</h3>
                                <code class="rounded-md bg-white/[0.05] px-2 py-0.5 text-[11px] text-indigo-300">{{ $task->cron_expression }}</code>
                                <span class="rounded-full px-2.5 py-0.5 text-[10px] font-medium {{ $task->status === 'active' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-800 text-zinc-400' }}">
                                    {{ $task->status }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs leading-relaxed text-zinc-300">{{ $task->prompt }}</p>
                            <div class="mt-2.5 flex flex-wrap gap-3 text-[11px] text-zinc-500">
                                <span>Next: <strong class="text-zinc-300">{{ $task->next_run_at?->toDateTimeString() ?? '—' }}</strong></span>
                                <span>Last Run: <strong class="text-zinc-300">{{ $task->last_run_at?->diffForHumans() ?? 'Never' }}</strong></span>
                                @if ($task->last_agent_run_id)
                                    <a href="{{ route('agents.index') }}" class="text-indigo-300 hover:underline">Run #{{ $task->last_agent_run_id }}</a>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                :disabled="running"
                                @click="
                                    running = true; runOutput = '';
                                    const pid = selectedProviderId || '{{ $task->metadata['model_provider_id'] ?? ($providers->first()?->id ?? '') }}';
                                    const key = pid ? window.HermesVault.getApiKey(pid) : '';
                                    fetch('{{ route('tasks.run', $task) }}', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                        },
                                        body: JSON.stringify({ provider_id: pid || null, client_api_key: key || null }),
                                    })
                                    .then(r => r.json().then(d => ({ ok: r.ok, d })))
                                    .then(({ ok, d }) => {
                                        runOk = ok && d.ok;
                                        runOutput = d.output || d.message || 'Done.';
                                        if (runOk && d.notification && window.HermesNotifier) {
                                            window.HermesNotifier.showHeadsUp(d.notification);
                                        }
                                    })
                                    .catch(() => { runOk = false; runOutput = 'Network error running task.'; })
                                    .finally(() => running = false);
                                "
                                class="rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                            >
                                <span x-text="running ? 'Running...' : 'Run Now'"></span>
                            </button>

                            <form method="POST" action="{{ route('tasks.toggle', $task) }}">
                                @csrf
                                <button type="submit" class="rounded-xl border border-white/[0.1] px-3 py-1.5 text-xs text-zinc-200 hover:bg-white/[0.06]">
                                    {{ $task->status === 'active' ? 'Pause' : 'Resume' }}
                                </button>
                            </form>

                            <form method="POST" action="{{ route('tasks.destroy', $task) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-xl border border-rose-500/30 px-3 py-1.5 text-xs text-rose-300 hover:bg-rose-500/15">
                                    Delete
                                </button>
                            </form>
                        </div>
                    </div>

                    <div
                        x-show="runOutput"
                        style="display: none;"
                        class="mt-3 rounded-xl border p-3 text-xs whitespace-pre-wrap"
                        :class="runOk ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-100' : 'border-rose-500/30 bg-rose-500/10 text-rose-200'"
                        x-text="runOutput"
                    ></div>

                    <details class="mt-3 border-t border-white/[0.06] pt-3">
                        <summary class="cursor-pointer text-[11px] font-medium text-zinc-400 hover:text-zinc-200">Edit schedule &amp; prompt</summary>
                        <form method="POST" action="{{ route('tasks.update', $task) }}" class="mt-3 grid gap-2.5 sm:grid-cols-3">
                            @csrf
                            @method('PATCH')
                            <input type="text" name="name" value="{{ $task->name }}" required class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 text-xs text-zinc-100">
                            <input type="text" name="cron_expression" value="{{ $task->cron_expression }}" required class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 font-mono text-xs text-zinc-100">
                            <button type="submit" class="rounded-xl bg-zinc-800 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-700">Save Changes</button>
                            <textarea name="prompt" rows="2" required class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 text-xs text-zinc-100 sm:col-span-3">{{ $task->prompt }}</textarea>
                        </form>
                    </details>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-white/[0.1] p-10 text-center text-xs text-zinc-500">
                    No scheduled tasks configured yet. Create one on the left and test it immediately with <strong>Run Now</strong>.
                </div>
            @endforelse
        </section>
    </div>

    <script>
        function scheduledTasksManager() {
            return {
                cronExpr: '0 8 * * *',
                selectedProviderId: @json((string) ($providers->first()?->id ?? '')),
            };
        }
    </script>
</x-app-layout>
