<x-app-layout title="Agent Engine" header="Autonomous AgentLoop &amp; Execution Trace">
    <div class="space-y-6" x-data="agentLauncher()">
        <!-- Stats Row -->
        <section class="grid grid-cols-2 gap-3.5 sm:grid-cols-4">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-4">
                <div class="text-xs text-zinc-400">Total Runs</div>
                <div class="mt-1.5 font-mono text-2xl font-semibold text-white">{{ $stats['total'] }}</div>
            </div>
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-4">
                <div class="text-xs text-zinc-400">Completed</div>
                <div class="mt-1.5 font-mono text-2xl font-semibold text-emerald-300">{{ $stats['completed'] }}</div>
            </div>
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-4">
                <div class="text-xs text-zinc-400">Running / Queued</div>
                <div class="mt-1.5 font-mono text-2xl font-semibold text-indigo-300">{{ $stats['running'] }}</div>
            </div>
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-4">
                <div class="text-xs text-zinc-400">Failed</div>
                <div class="mt-1.5 font-mono text-2xl font-semibold text-rose-300">{{ $stats['failed'] }}</div>
            </div>
        </section>

        <!-- Direct AgentRun Launcher -->
        <section class="rounded-2xl border border-white/[0.09] bg-gradient-to-br from-[#0f131f] via-[#0d1017] to-[#090b10] p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-white">Launch Autonomous AgentRun</h2>
                    <p class="mt-0.5 text-xs text-zinc-400">Jalankan instruksi multi-step dengan tool calling, workspace memory, dan active skills.</p>
                </div>
                <a href="{{ route('chat.index') }}" class="text-xs font-medium text-indigo-300 hover:text-indigo-200">Open Full Chat Console &rarr;</a>
            </div>

            <form @submit.prevent="launchRun()" class="mt-4 space-y-3">
                <div class="grid gap-3 sm:grid-cols-4">
                    <select x-model="providerId" @change="syncModel()" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100">
                        @forelse ($providers as $provider)
                            <option value="{{ $provider->id }}">{{ $provider->name }} ({{ $provider->driver }})</option>
                        @empty
                            <option value="">No AI Provider Configured</option>
                        @endforelse
                    </select>
                    <input type="text" x-model="model" placeholder="Model ID" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-zinc-100">
                    <input type="number" x-model="maxIterations" min="1" max="20" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100" title="Max iterations">
                    <button type="submit" :disabled="running || !providerId" class="rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400 disabled:opacity-50">
                        <span x-text="running ? 'Executing AgentLoop...' : 'Run Agent Goal'"></span>
                    </button>
                </div>

                <textarea x-model="goal" rows="2" required placeholder="Contoh: Cek waktu saat ini di Asia/Jakarta, hitung (240 * 12) / 3, dan rangkum hasilnya." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"></textarea>

                <div x-show="resultMsg" style="display: none;" class="rounded-xl border p-3.5 text-xs whitespace-pre-wrap" :class="resultOk ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-100' : 'border-rose-500/30 bg-rose-500/10 text-rose-200'" x-text="resultMsg"></div>
            </form>
        </section>

        <!-- AgentRun Execution History -->
        <section class="space-y-4">
            @forelse ($runs as $run)
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs text-zinc-400">#{{ $run->id }}</span>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $run->status === 'completed' ? 'bg-emerald-500/15 text-emerald-300' : ($run->status === 'failed' ? 'bg-rose-500/15 text-rose-300' : 'bg-indigo-500/15 text-indigo-300') }}">
                                    {{ $run->status }}
                                </span>
                                <span class="text-xs text-zinc-500">{{ $run->iteration_count }}/{{ $run->max_iterations }} iterations</span>
                                <span class="text-xs text-zinc-500">{{ $run->created_at?->diffForHumans() }}</span>
                            </div>
                            <h3 class="mt-2 text-sm font-semibold text-white">{{ \Illuminate\Support\Str::limit($run->goal, 180) }}</h3>
                            @if ($run->final_output)
                                <p class="mt-2 rounded-xl border border-white/[0.06] bg-white/[0.02] p-3 text-xs leading-relaxed text-zinc-300 whitespace-pre-wrap">{{ \Illuminate\Support\Str::limit($run->final_output, 500) }}</p>
                            @elseif ($run->error_message)
                                <p class="mt-2 rounded-xl border border-rose-500/25 bg-rose-500/10 p-3 text-xs text-rose-200">{{ $run->error_message }}</p>
                            @endif
                        </div>

                        @if (in_array($run->status, ['queued', 'running']))
                            <form method="POST" action="{{ route('agents.cancel', $run) }}">
                                @csrf
                                <button type="submit" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs text-rose-300 hover:bg-rose-500/20">Cancel</button>
                            </form>
                        @endif
                    </div>

                    @if ($run->steps->isNotEmpty())
                        <details class="mt-4 border-t border-white/[0.07] pt-3">
                            <summary class="cursor-pointer text-xs font-medium text-indigo-300 hover:text-indigo-200">
                                Inspect {{ $run->steps->count() }} Execution Steps
                            </summary>
                            <div class="mt-3 space-y-2">
                                @foreach ($run->steps as $step)
                                    <div class="rounded-xl border border-white/[0.06] bg-[#07080d]/80 p-3 text-xs">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="font-medium text-zinc-200">{{ $step->step_number }}. {{ $step->title }} <code class="ml-1 text-[10px] text-zinc-500">[{{ $step->type }}]</code></span>
                                            <span class="font-mono text-[11px] text-zinc-400">
                                                {{ $step->status }}
                                                @if ($step->duration_ms) · {{ $step->duration_ms }}ms @endif
                                                @if ($step->tokens_used) · {{ $step->tokens_used }} tok @endif
                                            </span>
                                        </div>
                                        @if (! empty($step->input))
                                            <pre class="mt-2 overflow-x-auto rounded bg-black/40 p-2 font-mono text-[11px] text-zinc-400">{{ json_encode($step->input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                        @endif
                                        @if (! empty($step->output))
                                            <pre class="mt-2 overflow-x-auto rounded bg-black/40 p-2 font-mono text-[11px] text-emerald-300/90">{{ json_encode($step->output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-white/[0.1] p-10 text-center text-xs text-zinc-500">
                    No AgentLoop runs recorded yet. Launch one above or start in <a href="{{ route('chat.index') }}" class="text-indigo-300 underline">AI Chat</a>.
                </div>
            @endforelse
        </section>
    </div>

    @php
        $agentProvidersJson = $providers->map(fn ($p) => ['id' => $p->id, 'default_model' => $p->default_model])->values();
    @endphp
    <script>
        function agentLauncher() {
            const providers = @json($agentProvidersJson);
            const first = providers[0] || null;
            return {
                providers,
                providerId: first ? String(first.id) : '',
                model: first ? first.default_model : '',
                maxIterations: 8,
                goal: '',
                running: false,
                resultOk: false,
                resultMsg: '',

                syncModel() {
                    const p = this.providers.find(i => String(i.id) === String(this.providerId));
                    if (p) this.model = p.default_model;
                },

                async launchRun() {
                    if (!this.goal.trim() || !this.providerId || this.running) return;
                    this.running = true;
                    this.resultMsg = '';
                    try {
                        const res = await fetch(@json(route('agents.run')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({
                                goal: this.goal,
                                provider_id: this.providerId,
                                model: this.model,
                                max_iterations: this.maxIterations,
                                client_api_key: window.HermesVault.getApiKey(this.providerId) || null,
                            }),
                        });
                        const data = await res.json();
                        this.resultOk = res.ok && data.ok;
                        this.resultMsg = data.final_output || data.message || 'Done.';
                        if (this.resultOk) {
                            setTimeout(() => window.location.reload(), 900);
                        }
                    } catch {
                        this.resultOk = false;
                        this.resultMsg = 'Network error launching agent.';
                    } finally {
                        this.running = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>
