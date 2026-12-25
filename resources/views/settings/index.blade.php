<x-app-layout title="Settings &amp; Profile" header="Account Profile, Role &amp; House Keys">
    <div class="space-y-6">
        @if ($schemaOutdated)
            <div class="flex flex-col justify-between gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 sm:flex-row sm:items-center">
                <div class="text-xs text-amber-200">
                    <strong class="font-semibold">Database Migration Pending:</strong> Beberapa tabel/kolom baru (<code class="font-mono">user_key_tokens</code>, <code class="font-mono">skills.source_type</code>, <code class="font-mono">usage_ledgers.key_fingerprint</code>) belum dimigrasi di PostgreSQL.
                </div>
                @if ($user->isAdminOrOwner())
                    <form method="POST" action="{{ route('admin.migrations.run') }}">
                        @csrf
                        <button type="submit" class="shrink-0 rounded-xl bg-amber-500 px-4 py-2 text-xs font-semibold text-zinc-950 transition hover:bg-amber-400">
                            Run Pending Migrations
                        </button>
                    </form>
                @endif
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Account Profile & Role Card -->
            <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6 lg:col-span-2">
                <div class="flex flex-wrap items-start justify-between gap-4 border-b border-white/[0.08] pb-5">
                    <div class="flex items-center gap-3.5">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl border border-indigo-400/30 bg-gradient-to-br from-indigo-500/25 to-cyan-500/15 text-lg font-bold text-indigo-200">
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        </span>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base font-semibold text-white">{{ $user->name }}</h2>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wider {{ $user->isAdmin() ? 'border border-rose-400/30 bg-rose-500/15 text-rose-300' : ($user->isOwner() ? 'border border-amber-400/30 bg-amber-500/15 text-amber-300' : 'border border-zinc-700 bg-zinc-800 text-zinc-300') }}">
                                    Role: {{ $user->role }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-zinc-400">
                                {{ $user->email }} · Last login: {{ $user->last_login_at?->diffForHumans() ?? 'Current session' }}
                            </p>
                        </div>
                    </div>

                    @if ($user->isAdminOrOwner())
                        <a href="{{ route('admin.index') }}" class="rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3.5 py-2 text-xs font-semibold text-indigo-200 transition hover:bg-indigo-500/25">
                            Open Admin &amp; Owner Panel &rarr;
                        </a>
                    @endif
                </div>

                <form method="POST" action="{{ route('settings.profile.update') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="name" class="mb-1.5 block text-xs font-medium text-zinc-300">Full Name</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name', $user->name) }}"
                            required
                            class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 outline-none transition focus:border-indigo-400/70"
                        >
                    </div>

                    <div>
                        <label for="email" class="mb-1.5 block text-xs font-medium text-zinc-300">Email Address</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email', $user->email) }}"
                            required
                            class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 outline-none transition focus:border-indigo-400/70"
                        >
                    </div>

                    <div>
                        <label for="timezone" class="mb-1.5 block text-xs font-medium text-zinc-300">Timezone</label>
                        <select
                            id="timezone"
                            name="timezone"
                            class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 outline-none transition focus:border-indigo-400/70"
                        >
                            @foreach (['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'Asia/Singapore', 'UTC', 'America/New_York', 'Europe/London'] as $tz)
                                <option value="{{ $tz }}" @selected(old('timezone', $user->timezone ?: 'Asia/Jakarta') === $tz)>{{ $tz }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-zinc-300">Assigned Role</label>
                        <div class="flex items-center justify-between rounded-xl border border-white/[0.07] bg-white/[0.02] px-3.5 py-2.5 text-xs">
                            <span class="font-mono uppercase text-zinc-200">{{ $user->role }}</span>
                            <span class="text-zinc-500">Managed by Admin Panel</span>
                        </div>
                    </div>

                    <div>
                        <label for="password" class="mb-1.5 block text-xs font-medium text-zinc-300">New Password <span class="text-zinc-500">(optional)</span></label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Leave blank to keep current"
                            class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 outline-none transition focus:border-indigo-400/70"
                        >
                    </div>

                    <div>
                        <label for="password_confirmation" class="mb-1.5 block text-xs font-medium text-zinc-300">Confirm New Password</label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Repeat new password"
                            class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 outline-none transition focus:border-indigo-400/70"
                        >
                    </div>

                    <div class="sm:col-span-2 flex justify-end pt-1">
                        <button type="submit" class="rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-5 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400">
                            Save Profile Changes
                        </button>
                    </div>
                </form>
            </section>

            <!-- Issue House Key JWT -->
            <section class="h-fit rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6 lg:col-span-1">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-indigo-400/25 bg-indigo-500/15 text-indigo-300">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-white">House Key (JWT Auto-Login)</h2>
                        <p class="text-[11px] text-zinc-400">Kunci rumah server + browser Anda.</p>
                    </div>
                </div>

                <p class="mt-3 text-xs leading-relaxed text-zinc-400">
                    Saat dibuat, JWT HS256 disimpan di browser (<code class="text-zinc-300">localStorage</code>) dan hash-nya dicatat di server untuk auto-login instan.
                </p>

                <form method="POST" action="{{ route('house-keys.store') }}" class="mt-4 space-y-3.5">
                    @csrf
                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Key Label</label>
                        <input type="text" name="name" required value="Personal Laptop Key" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Valid Days</label>
                        <input type="number" name="ttl_days" min="1" max="90" value="30" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100">
                    </div>
                    <button
                        type="submit"
                        @disabled(! $houseKeyReady)
                        class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                    >
                        Issue &amp; Sync House Key to Browser
                    </button>
                </form>
            </section>
        </div>

        <!-- Issued House Keys Table -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <h3 class="text-sm font-semibold text-white">Active &amp; Revoked House Keys</h3>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-white/[0.08] text-zinc-500">
                            <th class="pb-2.5">Name</th>
                            <th class="pb-2.5">Status</th>
                            <th class="pb-2.5">Last Used</th>
                            <th class="pb-2.5">Expires</th>
                            <th class="pb-2.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @forelse ($keyTokens as $token)
                            <tr>
                                <td class="py-2.5 font-medium text-zinc-200">{{ $token->name }}</td>
                                <td class="py-2.5">
                                    @if ($token->isActive())
                                        <span class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] text-emerald-300">Active</span>
                                    @else
                                        <span class="rounded-full bg-zinc-800 px-2 py-0.5 text-[10px] text-zinc-400">Revoked / Expired</span>
                                    @endif
                                </td>
                                <td class="py-2.5 text-zinc-400">{{ $token->last_used_at?->diffForHumans() ?? '—' }}</td>
                                <td class="py-2.5 text-zinc-400">{{ $token->expires_at->toDateString() }}</td>
                                <td class="py-2.5 text-right">
                                    @if ($token->isActive())
                                        <form method="POST" action="{{ route('house-keys.destroy', $token) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-rose-500/30 px-2.5 py-1 text-[11px] text-rose-300 hover:bg-rose-500/15">
                                                Revoke
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-zinc-500">No House Keys issued yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
