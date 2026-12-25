<x-app-layout title="Realtime Usage" header="Realtime Token Usage &amp; API Key Ledger">
    <div class="space-y-6" x-data="realtimeUsageBoard()" x-init="startPolling()">
        <!-- Live Summary Cards -->
        <div class="flex items-center justify-between">
            <p class="text-xs text-zinc-400">
                Melacak total pemakaian token secara realtime per <strong>API Key Fingerprint</strong> (tanpa menyimpan API key client-side).
            </p>
            <div class="flex items-center gap-2 text-xs text-emerald-300">
                <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"></span>
                <span>Auto-refresh every 5s</span>
            </div>
        </div>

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
                byApiKey: @json($summary['by_api_key']->values()),
                recent: @json($recentUsageJson),

                startPolling() {
                    setInterval(async () => {
                        try {
                            const res = await fetch(@json(route('usage.realtime')), {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (!res.ok) return;
                            const data = await res.json();
                            this.totals = data.totals;
                            this.byApiKey = data.by_api_key;
                            this.recent = data.recent;
                        } catch {}
                    }, 5000);
                },
            };
        }
    </script>
</x-app-layout>
