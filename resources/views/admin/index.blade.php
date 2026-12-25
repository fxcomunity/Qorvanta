<x-app-layout title="Admin &amp; Owner Panel" header="Admin &amp; Owner Control Center">
    <div class="space-y-6">
        <!-- Platform Overview Cards -->
        <section class="grid grid-cols-2 gap-3.5 sm:grid-cols-4 lg:grid-cols-7">
            @foreach ([
                ['label' => 'Total Users', 'value' => $platformStats['users']],
                ['label' => 'Admins', 'value' => $platformStats['admins']],
                ['label' => 'Owners', 'value' => $platformStats['owners']],
                ['label' => 'Workspaces', 'value' => $platformStats['workspaces']],
                ['label' => 'Conversations', 'value' => $platformStats['conversations']],
                ['label' => 'Agent Runs', 'value' => $platformStats['agent_runs']],
                ['label' => 'Total Tokens', 'value' => $platformStats['total_tokens']],
            ] as $stat)
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-4">
                    <div class="text-[11px] text-zinc-400">{{ $stat['label'] }}</div>
                    <div class="mt-1.5 font-mono text-xl font-semibold text-white">{{ number_format($stat['value']) }}</div>
                </div>
            @endforeach
        </section>

        <!-- Schema & Migration Runner (SFTP Friendly) -->
        <section class="rounded-2xl border {{ $hasPendingSchema ? 'border-amber-500/35 bg-amber-500/[0.06]' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-6">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div>
                    <h2 class="text-sm font-semibold text-white">PostgreSQL Schema &amp; Migration Guard (<code class="text-indigo-300">{{ $system['db_schema'] }}</code>)</h2>
                    <p class="mt-1 text-xs text-zinc-400">
                        Jalankan migrasi tertunda langsung dari panel ini tanpa SSH (aman dengan <code class="text-zinc-300">migrate --force</code>, tidak pernah menghapus data).
                    </p>
                </div>
                <form method="POST" action="{{ route('admin.migrations.run') }}">
                    @csrf
                    <button type="submit" class="rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400">
                        Run Pending Migrations
                    </button>
                </form>
            </div>

            <div class="mt-4 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($schemaChecks as $key => $ok)
                    <div class="flex items-center justify-between rounded-xl border border-white/[0.07] bg-[#07080d]/70 px-3.5 py-2.5 text-xs">
                        <span class="font-mono text-zinc-300">{{ $key }}</span>
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $ok ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300' }}">
                            {{ $ok ? 'Ready' : 'Pending' }}
                        </span>
                    </div>
                @endforeach
            </div>
        </section>

        <!-- User & Role Management -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-white">User &amp; Role Management</h2>
                    <p class="mt-0.5 text-xs text-zinc-400">Kelola hak akses (<code class="text-zinc-300">admin</code>, <code class="text-zinc-300">owner</code>, <code class="text-zinc-300">member</code>) dan status aktif pengguna.</p>
                </div>
                <span class="rounded-full border border-white/[0.08] bg-white/[0.04] px-3 py-1 text-[11px] text-zinc-300">
                    Your Role: <strong class="uppercase text-indigo-300">{{ $actor->role }}</strong>
                </span>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-white/[0.08] text-zinc-500">
                            <th class="pb-2.5">User</th>
                            <th class="pb-2.5">Role</th>
                            <th class="pb-2.5">Status</th>
                            <th class="pb-2.5">Workspaces</th>
                            <th class="pb-2.5">Last Login</th>
                            <th class="pb-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @foreach ($users as $u)
                            <tr>
                                <td class="py-3">
                                    <div class="font-medium text-white">{{ $u->name }}</div>
                                    <div class="font-mono text-[11px] text-zinc-400">{{ $u->email }}</div>
                                </td>
                                <td class="py-3">
                                    <form method="POST" action="{{ route('admin.users.role', $u) }}" class="inline-flex items-center gap-1.5">
                                        @csrf
                                        @method('PATCH')
                                        <select
                                            name="role"
                                            @disabled($u->id === $actor->id || (! $actor->isAdmin() && $u->isAdmin()))
                                            class="rounded-lg border border-white/[0.1] bg-[#07080d] px-2 py-1 text-xs text-zinc-100 disabled:opacity-50"
                                        >
                                            <option value="member" @selected($u->role === 'member')>member</option>
                                            <option value="owner" @selected($u->role === 'owner')>owner</option>
                                            @if ($actor->isAdmin() || $u->isAdmin())
                                                <option value="admin" @selected($u->role === 'admin')>admin</option>
                                            @endif
                                        </select>
                                        @if ($u->id !== $actor->id && ($actor->isAdmin() || ! $u->isAdmin()))
                                            <button type="submit" class="rounded-lg bg-zinc-800 px-2.5 py-1 text-[11px] text-zinc-200 hover:bg-zinc-700">Save</button>
                                        @endif
                                    </form>
                                </td>
                                <td class="py-3">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] {{ $u->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                        {{ $u->is_active ? 'Active' : 'Suspended' }}
                                    </span>
                                </td>
                                <td class="py-3 font-mono text-zinc-300">{{ $u->workspaces_count }}</td>
                                <td class="py-3 text-zinc-400">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                                <td class="py-3 text-right">
                                    @if ($u->id !== $actor->id && ($actor->isAdmin() || ! $u->isAdmin()))
                                        <form method="POST" action="{{ route('admin.users.toggle', $u) }}">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-white/[0.1] px-2.5 py-1 text-[11px] text-zinc-300 hover:bg-white/[0.06]">
                                                {{ $u->is_active ? 'Suspend' : 'Activate' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-[11px] text-zinc-500">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Workspaces Directory -->
            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
                <h3 class="text-sm font-semibold text-white">Workspaces Overview</h3>
                <div class="mt-4 space-y-2.5 max-h-80 overflow-y-auto">
                    @foreach ($workspaces as $ws)
                        <div class="flex items-center justify-between rounded-xl border border-white/[0.07] bg-white/[0.02] px-3.5 py-2.5 text-xs">
                            <div class="min-w-0">
                                <div class="font-medium text-white truncate">{{ $ws->name }}</div>
                                <div class="text-[11px] text-zinc-400">Owner: {{ $ws->owner?->name }} · <code class="text-zinc-500">{{ $ws->slug }}</code></div>
                            </div>
                            <div class="shrink-0 text-right font-mono text-[11px] text-zinc-400">
                                {{ $ws->conversations_count }} chats · {{ $ws->agent_runs_count }} runs
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <!-- Global Security Audit Stream -->
            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
                <h3 class="text-sm font-semibold text-white">Platform Security Audit Stream</h3>
                <div class="mt-4 space-y-2 max-h-80 overflow-y-auto">
                    @foreach ($recentAudits as $log)
                        <div class="flex items-center justify-between rounded-xl border border-white/[0.06] bg-white/[0.02] px-3 py-2 text-xs">
                            <div class="min-w-0">
                                <span class="font-mono text-[11px] text-indigo-300">{{ $log->action }}</span>
                                <span class="ml-2 text-[11px] text-zinc-400">{{ $log->user?->email ?? 'system' }}</span>
                            </div>
                            <span class="shrink-0 text-[11px] text-zinc-500">{{ $log->created_at?->diffForHumans() }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
