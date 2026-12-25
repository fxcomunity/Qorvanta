<x-app-layout title="Overview" header="Workspace Overview">
    <div class="space-y-6">
        <!-- Active Workspace Hero -->
        <section class="relative overflow-hidden rounded-2xl border border-white/[0.09] bg-gradient-to-br from-[#0f131f] via-[#0d1017] to-[#090b10] p-6 sm:p-7">
            <div class="pointer-events-none absolute -right-12 -top-12 h-48 w-48 rounded-full bg-indigo-500/15 blur-3xl"></div>

            <div class="relative flex flex-col justify-between gap-5 sm:flex-row sm:items-center">
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-400/25 bg-indigo-500/15 px-2.5 py-0.5 text-[11px] font-medium text-indigo-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-indigo-400"></span>
                            Active Workspace
                        </span>
                        @if ($activeWorkspace->is_personal)
                            <span class="inline-flex items-center rounded-full border border-white/[0.08] bg-white/[0.04] px-2.5 py-0.5 text-[11px] text-zinc-300">
                                Personal
                            </span>
                        @endif
                        <span class="font-mono text-[11px] text-zinc-500">{{ $activeWorkspace->slug }}</span>
                    </div>
                    <h2 class="text-2xl font-semibold tracking-tight text-white">{{ $activeWorkspace->name }}</h2>
                    <p class="max-w-2xl text-sm text-zinc-400">
                        {{ $activeWorkspace->description ?: 'Isolated workspace for conversations, memories, skills, tools, and agent runs.' }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <a
                        href="{{ route('workspaces.index') }}"
                        class="inline-flex items-center gap-2 rounded-xl border border-white/[0.1] bg-white/[0.04] px-4 py-2 text-xs font-medium text-zinc-200 transition hover:border-white/[0.18] hover:bg-white/[0.08]"
                    >
                        Manage Workspaces
                    </a>
                    <a
                        href="{{ route('models.index') }}"
                        class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400"
                    >
                        Roadmap: Phase 2 Models &rarr;
                    </a>
                </div>
            </div>
        </section>

        <!-- Workspace Resource Metrics -->
        <section class="grid grid-cols-2 gap-3.5 sm:grid-cols-4">
            @php
                $cards = [
                    ['label' => 'Workspaces', 'value' => $stats['counts']['workspaces'], 'hint' => 'Accessible', 'route' => 'workspaces.index'],
                    ['label' => 'Conversations', 'value' => $stats['counts']['conversations'], 'hint' => 'Phase 2', 'route' => 'chat.index'],
                    ['label' => 'Agent Runs', 'value' => $stats['counts']['agent_runs'], 'hint' => 'Phase 3', 'route' => 'agents.index'],
                    ['label' => 'Memories', 'value' => $stats['counts']['memories'], 'hint' => 'Phase 4', 'route' => 'memory.index'],
                    ['label' => 'Skills', 'value' => $stats['counts']['skills'], 'hint' => 'Phase 5', 'route' => 'skills.index'],
                    ['label' => 'Tools', 'value' => $stats['counts']['tools'], 'hint' => 'Phase 5', 'route' => 'tools.index'],
                    ['label' => 'Model Providers', 'value' => $stats['counts']['providers'], 'hint' => 'Phase 2', 'route' => 'models.index'],
                    ['label' => 'Scheduled Tasks', 'value' => $stats['counts']['scheduled_tasks'], 'hint' => 'Phase 6', 'route' => 'tasks.index'],
                ];
            @endphp

            @foreach ($cards as $card)
                <a
                    href="{{ route($card['route']) }}"
                    class="group rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-4 transition hover:border-indigo-400/30 hover:bg-[#101420]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-zinc-400 group-hover:text-zinc-300">{{ $card['label'] }}</span>
                        <span class="rounded-md bg-white/[0.04] px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wider text-zinc-500">
                            {{ $card['hint'] }}
                        </span>
                    </div>
                    <div class="mt-3 flex items-baseline justify-between">
                        <span class="text-2xl font-semibold tracking-tight text-white">
                            {{ number_format($card['value']) }}
                        </span>
                        <span class="text-xs text-zinc-600 transition group-hover:translate-x-0.5 group-hover:text-indigo-300">&rarr;</span>
                    </div>
                </a>
            @endforeach
        </section>

        <!-- Phase Roadmap Strip -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                <div>
                    <h3 class="text-sm font-semibold text-white">Platform Delivery Roadmap</h3>
                    <p class="text-xs text-zinc-400">Incremental architecture roll-out from Foundation to Production.</p>
                </div>
                <span class="text-xs font-medium text-indigo-300">Phase 1 of 7 Complete</span>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
                @foreach ([
                    ['p' => 'P1', 'name' => 'Foundation', 'active' => true],
                    ['p' => 'P2', 'name' => 'AI Chat', 'active' => false],
                    ['p' => 'P3', 'name' => 'Agent Engine', 'active' => false],
                    ['p' => 'P4', 'name' => 'Memory', 'active' => false],
                    ['p' => 'P5', 'name' => 'Tools & Skills', 'active' => false],
                    ['p' => 'P6', 'name' => 'Automation', 'active' => false],
                    ['p' => 'P7', 'name' => 'Production', 'active' => false],
                ] as $step)
                    <div class="rounded-xl border {{ $step['active'] ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-white/[0.06] bg-white/[0.02]' }} px-3 py-2.5">
                        <div class="flex items-center justify-between text-[10px] font-semibold uppercase tracking-wider">
                            <span class="{{ $step['active'] ? 'text-emerald-300' : 'text-zinc-500' }}">{{ $step['p'] }}</span>
                            <span class="h-1.5 w-1.5 rounded-full {{ $step['active'] ? 'bg-emerald-400' : 'bg-zinc-700' }}"></span>
                        </div>
                        <div class="mt-1 text-xs font-medium {{ $step['active'] ? 'text-emerald-100' : 'text-zinc-400' }}">{{ $step['name'] }}</div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-5">
            <!-- System & KiosPanel Health -->
            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6 lg:col-span-2">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-white">Foundation &amp; Runtime Status</h3>
                        <p class="mt-1 text-xs text-zinc-400">KiosPanel-compatible PHP &amp; PostgreSQL diagnostics.</p>
                    </div>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-white/[0.08] bg-white/[0.03] text-emerald-400">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                </div>

                <dl class="mt-5 space-y-3 text-xs">
                    <div class="flex items-center justify-between border-b border-white/[0.06] pb-2.5">
                        <dt class="text-zinc-400">PHP / Laravel</dt>
                        <dd class="font-mono text-zinc-200">{{ $stats['system']['php_version'] }} / {{ $stats['system']['laravel_version'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-white/[0.06] pb-2.5">
                        <dt class="text-zinc-400">Database Driver</dt>
                        <dd class="font-mono text-zinc-200">{{ $stats['system']['db_driver'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-white/[0.06] pb-2.5">
                        <dt class="text-zinc-400">Schema Isolation</dt>
                        <dd class="flex items-center gap-2 font-mono text-zinc-200">
                            <span>{{ $stats['system']['db_schema'] }}</span>
                            <span class="h-2 w-2 rounded-full {{ $stats['system']['schema_ready'] ? 'bg-emerald-400' : 'bg-amber-400' }}"></span>
                        </dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-white/[0.06] pb-2.5">
                        <dt class="text-zinc-400">Queue Driver</dt>
                        <dd class="font-mono text-zinc-200">{{ $stats['system']['queue_connection'] }} (fallback: {{ $stats['system']['queue_fallback'] }})</dd>
                    </div>
                    <div class="flex items-center justify-between border-b border-white/[0.06] pb-2.5">
                        <dt class="text-zinc-400">Cache Store</dt>
                        <dd class="font-mono text-zinc-200">{{ $stats['system']['cache_store'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-zinc-400">Storage Writable</dt>
                        <dd class="inline-flex items-center gap-1.5 font-medium {{ $stats['system']['storage_writable'] ? 'text-emerald-400' : 'text-rose-400' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $stats['system']['storage_writable'] ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>
                            {{ $stats['system']['storage_writable'] ? 'Writable' : 'Read-only' }}
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Recent Audit Log -->
            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6 lg:col-span-3">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-white">Recent Security &amp; Workspace Activity</h3>
                        <p class="mt-1 text-xs text-zinc-400">Isolated audit trail for your active workspace.</p>
                    </div>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-white/[0.08] text-zinc-500">
                                <th class="pb-2.5 font-medium">Event</th>
                                <th class="pb-2.5 font-medium">IP Address</th>
                                <th class="pb-2.5 text-right font-medium">Timestamp</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.05]">
                            @forelse ($stats['recent_audit_logs'] as $log)
                                <tr class="transition hover:bg-white/[0.02]">
                                    <td class="py-2.5">
                                        <span class="inline-flex items-center rounded-md border border-white/[0.08] bg-white/[0.03] px-2 py-0.5 font-mono text-[11px] text-zinc-200">
                                            {{ $log->action }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 font-mono text-zinc-400">{{ $log->ip_address ?? '—' }}</td>
                                    <td class="py-2.5 text-right text-zinc-400">{{ $log->created_at?->diffForHumans() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="py-8 text-center text-zinc-500">No audit events recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
