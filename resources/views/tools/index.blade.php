<x-app-layout title="Tools Registry" header="Built-in Tools, Schema &amp; Interactive Tester">
    <div class="space-y-6">
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($tools as $tool)
                @php
                    $sampleArgs = match ($tool->name) {
                        'calculator' => '{"expression": "(150 * 4) + 25"}',
                        'date_time' => '{"timezone": "Asia/Jakarta"}',
                        'text_processing' => '{"operation": "stats", "text": "Hermes AI Agent Platform"}',
                        'web_search' => '{"query": "Laravel 13 framework", "limit": 3}',
                        'document_summarizer' => '{"text": "Hermes is an autonomous AI agent platform built with Laravel 13. It supports multi-provider adapters, client-side API keys, and modular skills.", "max_sentences": 2}',
                        default => '{}',
                    };
                @endphp
                <div
                    class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5"
                    x-data="{
                        argsJson: @js($sampleArgs),
                        testing: false,
                        testOk: null,
                        testResult: '',
                        async runTest() {
                            this.testing = true;
                            this.testResult = '';
                            try {
                                const res = await fetch('{{ route('tools.test', $tool) }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    },
                                    body: JSON.stringify({ arguments_json: this.argsJson }),
                                });
                                const data = await res.json();
                                this.testOk = !!data.ok;
                                this.testResult = JSON.stringify(data.output ?? data.error ?? data, null, 2);
                            } catch {
                                this.testOk = false;
                                this.testResult = 'Request error testing tool.';
                            } finally {
                                this.testing = false;
                            }
                        }
                    }"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-white">{{ $tool->display_name }}</h3>
                            <code class="text-[11px] text-indigo-300">{{ $tool->name }}</code>
                        </div>
                        <span class="rounded-full px-2 py-0.5 text-[10px] {{ $tool->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-800 text-zinc-400' }}">
                            {{ $tool->is_active ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <p class="mt-2.5 text-xs leading-relaxed text-zinc-400">{{ $tool->description }}</p>

                    <div class="mt-4 flex flex-wrap gap-2 border-t border-white/[0.07] pt-3">
                        <form method="POST" action="{{ route('tools.toggle', $tool) }}">
                            @csrf
                            <input type="hidden" name="field" value="is_active">
                            <button type="submit" class="rounded-lg border border-white/[0.1] px-2.5 py-1 text-[11px] text-zinc-200 hover:bg-white/[0.05]">
                                {{ $tool->is_active ? 'Disable' : 'Enable' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('tools.toggle', $tool) }}">
                            @csrf
                            <input type="hidden" name="field" value="requires_approval">
                            <button type="submit" class="rounded-lg border border-white/[0.1] px-2.5 py-1 text-[11px] {{ $tool->requires_approval ? 'text-amber-300 border-amber-400/30' : 'text-zinc-400' }}">
                                {{ $tool->requires_approval ? 'Requires Approval: ON' : 'Auto-Safe' }}
                            </button>
                        </form>
                    </div>

                    <details class="mt-3 border-t border-white/[0.06] pt-2.5">
                        <summary class="cursor-pointer text-[11px] font-medium text-indigo-300 hover:text-indigo-200">
                            Test Tool &amp; Inspect Schema
                        </summary>
                        <div class="mt-2.5 space-y-2">
                            <textarea x-model="argsJson" rows="2" class="w-full rounded-lg border border-white/[0.09] bg-[#07080d] p-2 font-mono text-[11px] text-zinc-100"></textarea>
                            <button type="button" @click="runTest()" :disabled="testing" class="rounded-lg bg-indigo-600 px-3 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500">
                                <span x-text="testing ? 'Testing...' : 'Execute Test'"></span>
                            </button>
                            <pre x-show="testResult" style="display: none;" class="max-h-36 overflow-auto rounded-lg bg-black/50 p-2 font-mono text-[10px]" :class="testOk ? 'text-emerald-300' : 'text-rose-300'" x-text="testResult"></pre>
                        </div>
                    </details>
                </div>
            @endforeach
        </section>

        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <h3 class="text-sm font-semibold text-white">Recent Tool Executions</h3>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-white/[0.08] text-zinc-500">
                            <th class="pb-2.5">Tool</th>
                            <th class="pb-2.5">Status</th>
                            <th class="pb-2.5">Duration</th>
                            <th class="pb-2.5 text-right">Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @forelse ($executions as $exec)
                            <tr>
                                <td class="py-2.5 font-mono text-zinc-200">{{ $exec->tool_name }}</td>
                                <td class="py-2.5">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] {{ $exec->status === 'completed' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                        {{ $exec->status }}
                                    </span>
                                </td>
                                <td class="py-2.5 font-mono text-zinc-400">{{ $exec->duration_ms !== null ? $exec->duration_ms.' ms' : '—' }}</td>
                                <td class="py-2.5 text-right text-zinc-400">{{ $exec->created_at?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-6 text-center text-zinc-500">No tool executions recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
