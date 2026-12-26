<x-app-layout title="Realtime Usage" header="Realtime Token Usage &amp; Analytics Chart">
    <div class="space-y-6" x-data="realtimeUsageBoard()" x-init="startPolling()">
        <!-- Header Bar -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs text-zinc-400">
                Melacak pemakaian token realtime per <strong>API Key Fingerprint</strong>, tren harian, dan distribusi model.
            </p>
            <div class="flex items-center gap-2 text-xs text-emerald-300">
                <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"></span>
                <span>Auto-refresh every 5s</span>
            </div>
        </div>

        <!-- KPI Summary -->
        <section class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
                <div class="text-xs text-zinc-400">Total Tokens</div>
                <div class="mt-2 font-mono text-2xl font-semibold text-white" x-text="Number(totals.total_tokens || 0).toLocaleString()"></div>
            </div>
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
                <div class="text-xs text-zinc-400">Prompt / Completion</div>
                <div class="mt-2 font-mono text-lg font-semibold text-zinc-200" x-text="Number(totals.prompt_tokens || 0).toLocaleString() + ' / ' + Number(totals.completion_tokens || 0).toLocaleString()"></div>
            </div>
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
                <div class="text-xs text-zinc-400">API Requests</div>
                <div class="mt-2 font-mono text-2xl font-semibold text-white" x-text="totals.requests_count || 0"></div>
            </div>
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
                <div class="text-xs text-zinc-400">Estimated Cost</div>
                <div class="mt-2 font-mono text-2xl font-semibold text-cyan-300" x-text="'$' + Number(totals.estimated_cost_usd || 0).toFixed(5)"></div>
            </div>
        </section>

        <!-- Charts Row: 14-Day Token Trend SVG Bar Chart + Model Breakdown -->
        <section class="grid gap-6 lg:grid-cols-12">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6 lg:col-span-7">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-white">Grafik Pemakaian Token (14 Hari Terakhir)</h3>
                        <p class="text-[11px] text-zinc-400">Perbandingan Prompt (Indigo) &amp; Completion (Cyan) per hari</p>
                    </div>
                    <span class="font-mono text-xs text-indigo-300" x-text="'Peak: ' + maxDailyTokens.toLocaleString() + ' tok'"></span>
                </div>

                <div class="mt-5">
                    <div class="grid h-52 grid-cols-14 items-end gap-1.5 sm:gap-2" style="grid-template-columns: repeat(14, minmax(0, 1fr));">
                        <template x-for="day in dailySeries" :key="day.date">
                            <div class="group relative flex h-full flex-col items-center justify-end">
                                <!-- Hover Tooltip -->
                                <div class="pointer-events-none absolute -top-9 z-10 hidden whitespace-nowrap rounded-lg border border-white/10 bg-[#07080d] px-2 py-1 font-mono text-[10px] text-white shadow-lg group-hover:block">
                                    <span x-text="day.label + ': ' + Number(day.total_tokens).toLocaleString() + ' tok'"></span>
                                </div>
                                <!-- Stacked Bar -->
                                <div class="flex w-full max-w-[22px] flex-col justify-end overflow-hidden rounded-t-md bg-white/[0.04]" :style="'height: ' + barHeightPct(day.total_tokens) + '%'">
                                    <div class="w-full bg-cyan-400/80 transition-all" :style="'height: ' + partPct(day.completion_tokens, day.total_tokens) + '%'"></div>
                                    <div class="w-full bg-indigo-500 transition-all" :style="'height: ' + partPct(day.prompt_tokens, day.total_tokens) + '%'"></div>
                                </div>
                                <span class="mt-2 origin-top-left text-[9px] text-zinc-500 sm:text-[10px]" x-text="day.label.split(' ')[0]"></span>
                            </div>
                        </template>
                    </div>
                    <div class="mt-4 flex items-center gap-4 text-[11px] text-zinc-400">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-indigo-500"></span> Prompt Tokens</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-cyan-400/80"></span> Completion Tokens</span>
                    </div>
                </div>
            </div>

            <!-- Model Distribution Horizontal Bar Chart -->
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6 lg:col-span-5">
                <h3 class="text-sm font-semibold text-white">Distribusi Token per Model AI</h3>
                <p class="text-[11px] text-zinc-400">Proporsi penggunaan antar model &amp; provider</p>

                <div class="mt-5 space-y-3.5">
                    <template x-for="m in byModel" :key="m.model + m.provider_driver">
                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="truncate font-mono text-zinc-200" x-text="m.model"></span>
                                <span class="shrink-0 font-mono text-zinc-400" x-text="Number(m.total_tokens || 0).toLocaleString() + ' tok'"></span>
                            </div>
                            <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-white/[0.06]">
                                <div class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-cyan-400 transition-all" :style="'width: ' + modelPct(m.total_tokens) + '%'"></div>
                            </div>
                        </div>
                    </template>
                    <p x-show="byModel.length === 0" class="py-10 text-center text-xs text-zinc-500">Belum ada data penggunaan model.</p>
                </div>
            </div>
        </section>

        <!-- Breakdown By API Key -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <h3 class="text-sm font-semibold text-white">Token Usage by API Key</h3>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-white/[0.08] text-zinc-500">
                            <th class="pb-2.5">API Key Hint</th>
                            <th class="pb-2.5">Provider</th>
                            <th class="pb-2.5">Requests</th>
                            <th class="pb-2.5">Total Tokens</th>
                            <th class="pb-2.5 text-right">Est. Cost</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        <template x-for="row in byApiKey" :key="(row.key_fingerprint || 'none') + row.provider_driver">
                            <tr>
                                <td class="py-2.5 font-mono text-emerald-300" x-text="row.key_hint || 'Server / Unspecified'"></td>
                                <td class="py-2.5 uppercase text-zinc-300" x-text="row.provider_driver"></td>
                                <td class="py-2.5 font-mono text-zinc-300" x-text="row.requests_count"></td>
                                <td class="py-2.5 font-mono font-semibold text-white" x-text="Number(row.total_tokens || 0).toLocaleString()"></td>
                                <td class="py-2.5 text-right font-mono text-cyan-300" x-text="'$' + Number(row.estimated_cost_usd || 0).toFixed(5)"></td>
                            </tr>
                        </template>
                        <tr x-show="byApiKey.length === 0">
                            <td colspan="5" class="py-6 text-center text-zinc-500">No API key token usage recorded yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Recent Realtime Ledger Entries -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <h3 class="text-sm font-semibold text-white">Recent Token Ledger Stream</h3>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-white/[0.08] text-zinc-500">
                            <th class="pb-2.5">Model</th>
                            <th class="pb-2.5">API Key</th>
                            <th class="pb-2.5">Prompt</th>
                            <th class="pb-2.5">Completion</th>
                            <th class="pb-2.5">Total</th>
                            <th class="pb-2.5 text-right">Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        <template x-for="item in recent" :key="item.id">
                            <tr>
                                <td class="py-2.5 font-mono text-zinc-200" x-text="item.model"></td>
                                <td class="py-2.5 font-mono text-emerald-300" x-text="item.key_hint || '—'"></td>
                                <td class="py-2.5 font-mono text-zinc-400" x-text="item.prompt_tokens"></td>
                                <td class="py-2.5 font-mono text-zinc-400" x-text="item.completion_tokens"></td>
                                <td class="py-2.5 font-mono font-semibold text-white" x-text="item.total_tokens"></td>
                                <td class="py-2.5 text-right text-zinc-400" x-text="item.created_at_human || 'just now'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @php
        $recentUsageJson = $summary['recent']->map(fn ($r) => [
            'id' => $r->id,
            'model' => $r->model,
            'key_hint' => $r->key_hint,
            'prompt_tokens' => $r->prompt_tokens,
            'completion_tokens' => $r->completion_tokens,
            'total_tokens' => $r->total_tokens,
            'created_at_human' => $r->created_at?->diffForHumans(),
        ])->values();
    @endphp

    <script>
        function realtimeUsageBoard() {
            return {
                totals: @json($summary['totals']),
                dailySeries: @json($summary['daily_series']),
                byModel: @json($summary['by_model']->values()),
                byApiKey: @json($summary['by_api_key']->values()),
                recent: @json($recentUsageJson),

                get maxDailyTokens() {
                    const max = Math.max(0, ...this.dailySeries.map((d) => Number(d.total_tokens || 0)));
                    return max;
                },

                barHeightPct(tokens) {
                    const val = Number(tokens || 0);
                    if (val <= 0 || this.maxDailyTokens <= 0) return 4;
                    return Math.max(8, Math.round((val / this.maxDailyTokens) * 100));
                },

                partPct(part, total) {
                    const t = Number(total || 0);
                    if (t <= 0) return 0;
                    return Math.round((Number(part || 0) / t) * 100);
                },

                modelPct(tokens) {
                    const max = Math.max(1, ...this.byModel.map((m) => Number(m.total_tokens || 0)));
                    return Math.max(5, Math.round((Number(tokens || 0) / max) * 100));
                },

                startPolling() {
                    setInterval(async () => {
                        try {
                            const res = await fetch(@json(route('usage.realtime')), {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (!res.ok) return;
                            const data = await res.json();
                            this.totals = data.totals;
                            if (Array.isArray(data.daily_series)) this.dailySeries = data.daily_series;
                            if (Array.isArray(data.by_model)) this.byModel = data.by_model;
                            this.byApiKey = data.by_api_key;
                            this.recent = data.recent;
                        } catch {}
                    }, 5000);
                },
            };
        }
    </script>
</x-app-layout>
