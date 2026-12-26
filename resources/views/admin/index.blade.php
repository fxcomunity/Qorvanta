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

        <!-- Maintenance Mode & Pengumuman Global -->
        <section class="grid gap-6 lg:grid-cols-2">
            <!-- Maintenance Mode -->
            <div class="rounded-2xl border {{ $controls['maintenance']['enabled'] ? 'border-amber-500/40 bg-amber-500/[0.06]' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-white">Maintenance Mode</h2>
                        <p class="mt-0.5 text-xs text-zinc-400">Hentikan akses sementara untuk member/guest. Admin &amp; Owner tetap dapat masuk.</p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase {{ $controls['maintenance']['enabled'] ? 'bg-amber-500/20 text-amber-300' : 'bg-emerald-500/15 text-emerald-300' }}">
                        {{ $controls['maintenance']['enabled'] ? 'Maintenance ON' : 'Online' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('admin.maintenance.update') }}" class="mt-4 space-y-3.5">
                    @csrf
                    <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-white/[0.08] bg-[#07080d]/70 px-3.5 py-2.5 text-xs text-zinc-200">
                        <input type="checkbox" name="enabled" value="1" @checked($controls['maintenance']['enabled']) class="h-4 w-4 rounded border-white/20 bg-[#07080d] text-amber-500">
                        <span>Aktifkan Maintenance Mode (tampilkan halaman pemeliharaan)</span>
                    </label>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Pesan Maintenance</label>
                        <textarea name="message" rows="3" required class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-amber-400/70">{{ $controls['maintenance']['message'] }}</textarea>
                    </div>
                    <button type="submit" class="rounded-xl bg-amber-500 px-4 py-2 text-xs font-semibold text-zinc-950 transition hover:bg-amber-400">
                        Save Maintenance Settings
                    </button>
                </form>
            </div>

            <!-- Pengumuman Global -->
            <div class="rounded-2xl border {{ $controls['announcement']['enabled'] ? 'border-indigo-400/35 bg-indigo-500/[0.06]' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-white">Pengumuman Global &amp; Broadcast</h2>
                        <p class="mt-0.5 text-xs text-zinc-400">Tampilkan banner di seluruh halaman dan opsional kirim notifikasi langsung ke HP/Browser semua user.</p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase {{ $controls['announcement']['enabled'] ? 'bg-indigo-500/20 text-indigo-200' : 'bg-zinc-800 text-zinc-400' }}">
                        {{ $controls['announcement']['enabled'] ? 'Active' : 'Hidden' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('admin.announcement.update') }}" class="mt-4 space-y-3">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        <input type="text" name="title" value="{{ $controls['announcement']['title'] }}" placeholder="Judul (mis. Peringatan Cuaca / Update)" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                        <select name="level" class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none">
                            <option value="info" @selected($controls['announcement']['level'] === 'info')>Info (Biru/Indigo)</option>
                            <option value="warning" @selected($controls['announcement']['level'] === 'warning')>Peringatan (Kuning/Oranye)</option>
                            <option value="urgent" @selected($controls['announcement']['level'] === 'urgent')>Darurat / Badai (Merah)</option>
                        </select>
                    </div>
                    <textarea name="message" rows="2" placeholder="Isi pengumuman global..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70">{{ $controls['announcement']['message'] }}</textarea>

                    <div class="flex flex-wrap gap-4 text-xs text-zinc-300">
                        <label class="inline-flex cursor-pointer items-center gap-2">
                            <input type="checkbox" name="enabled" value="1" @checked($controls['announcement']['enabled']) class="rounded border-white/20 bg-[#07080d] text-indigo-500">
                            <span>Tampilkan Banner Global</span>
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-2 text-cyan-300">
                            <input type="checkbox" name="broadcast_push" value="1" checked class="rounded border-white/20 bg-[#07080d] text-cyan-500">
                            <span>Kirim juga ke Notif HP / Browser semua user</span>
                        </label>
                    </div>

                    <button type="submit" class="rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400">
                        Save &amp; Publish Announcement
                    </button>
                </form>
            </div>
        </section>

        <!-- System WhatsApp Gateway & Paid Workspace Billing Config -->
        <section class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-white">System WhatsApp Gateway (Mode "Dari Sistem")</h2>
                        <p class="mt-0.5 text-xs text-zinc-400">Terhubung ke <code>wa-gateway</code> bawaan (<code>http://127.0.0.1:3001</code>) atau WAHA/Evolution/Fonnte eksternal.</p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase {{ ($waGatewayHealth['reachable'] ?? false) ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                        {{ ($waGatewayHealth['reachable'] ?? false) ? 'Gateway Online' : 'Gateway Offline' }}
                    </span>
                </div>
                <p class="mt-2 text-[11px] {{ ($waGatewayHealth['reachable'] ?? false) ? 'text-emerald-300' : 'text-amber-200' }}">
                    {{ $waGatewayHealth['message'] ?? '' }}
                </p>

                <form method="POST" action="{{ route('admin.whatsapp-gateway.update') }}" class="mt-4 space-y-3">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Driver Gateway</label>
                            <select name="driver" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none">
                                @foreach (['waha' => 'Hermes wa-gateway / WAHA (Scan QR)', 'evolution' => 'Evolution API (Scan QR)', 'fonnte' => 'Fonnte', 'wablas' => 'Wablas', 'webhook' => 'Custom Webhook'] as $drv => $lbl)
                                    <option value="{{ $drv }}" @selected(($controls['whatsapp_system_gateway']['driver'] ?? 'waha') === $drv)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Mode Session</label>
                            <input type="text" name="session_name" value="{{ $controls['whatsapp_system_gateway']['session_name'] ?? 'auto' }}" placeholder="auto (per-user) atau default" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-zinc-300">Gateway URL Sistem</label>
                        <input type="url" name="gateway_url" value="{{ $controls['whatsapp_system_gateway']['gateway_url'] }}" placeholder="http://127.0.0.1:3001" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-zinc-300">API Key / Bearer Token (Opsional)</label>
                        <input type="password" name="bearer_token" value="{{ $controls['whatsapp_system_gateway']['bearer_token'] }}" placeholder="Kosongkan jika wa-gateway tanpa key" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                    </div>
                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-zinc-300">
                        <input type="checkbox" name="enabled" value="1" @checked($controls['whatsapp_system_gateway']['enabled']) class="rounded border-white/20 bg-[#07080d]">
                        <span>Aktifkan Gateway Sistem untuk User</span>
                    </label>
                    <div class="rounded-xl border border-white/[0.07] bg-[#07080d]/70 p-3 text-[11px] space-y-1.5">
                        <div class="flex flex-wrap items-center gap-3">
                            <span>Node.js: <strong class="{{ ($waDiagnostics['node_available'] ?? false) ? 'text-emerald-300' : 'text-rose-300' }}">{{ ($waDiagnostics['node_available'] ?? false) ? $waDiagnostics['node_version'] : 'Tidak Terpasang di Container PHP' }}</strong></span>
                            <span>Baileys Deps: <strong class="{{ ($waDiagnostics['deps_installed'] ?? false) ? 'text-emerald-300' : 'text-amber-300' }}">{{ ($waDiagnostics['deps_installed'] ?? false) ? 'Ready' : 'Belum di-install' }}</strong></span>
                        </div>
                        @if (!($waDiagnostics['node_available'] ?? false))
                            <p class="text-amber-200">
                                Panel PHP KiosPanel ini hanya menyediakan PHP (1 port) tanpa Node.js, sehingga <code>http://127.0.0.1:3001</code> tidak bisa berjalan di container ini. Jalankan folder <code>wa-gateway/</code> di panel Node.js terpisah/VPS atau isi URL Fonnte/Wablas/WAHA di kolom Gateway URL di atas.
                            </p>
                        @else
                            <p class="font-mono text-[10px] text-zinc-400">
                                Startup 1-baris KiosPanel: <span class="text-cyan-300">bash start-kiospanel.sh</span>
                            </p>
                        @endif
                        @if (!empty($waDiagnostics['log_tail']))
                            <pre class="max-h-24 overflow-auto rounded-lg bg-black/40 p-2 font-mono text-[10px] text-zinc-300">{{ $waDiagnostics['log_tail'] }}</pre>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500">
                            Simpan Gateway Sistem
                        </button>
                    </div>
                </form>

                @if ($waDiagnostics['node_available'] ?? false)
                    <form method="POST" action="{{ route('admin.whatsapp-gateway.start') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="rounded-xl border border-cyan-400/30 bg-cyan-500/15 px-4 py-2 text-xs font-semibold text-cyan-200 hover:bg-cyan-500/25">
                            Jalankan / Cek wa-gateway Lokal (127.0.0.1:3001)
                        </button>
                    </form>
                @endif
            </div>

            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
                <h2 class="text-sm font-semibold text-white">Kontak Pembayaran &amp; Tambah Kuota Workspace</h2>
                <p class="mt-0.5 text-xs text-zinc-400">Ditampilkan ke user ketika kuota gratis 2 workspace mereka penuh.</p>
                <form method="POST" action="{{ route('admin.billing-contact.update') }}" class="mt-4 space-y-3">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Nomor WhatsApp Admin</label>
                            <input type="text" name="whatsapp" required value="{{ $controls['billing']['whatsapp'] }}" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-white outline-none">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Email Admin</label>
                            <input type="email" name="email" required value="{{ $controls['billing']['email'] }}" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-white outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-zinc-300">Label Harga Tambahan</label>
                        <input type="text" name="price_label" required value="{{ $controls['billing']['price_label'] }}" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-white outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-zinc-300">Catatan Pembayaran</label>
                        <input type="text" name="note" required value="{{ $controls['billing']['note'] }}" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-white outline-none">
                    </div>
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
                        Simpan Info Pembayaran
                    </button>
                </form>
            </div>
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

            <div class="mt-4 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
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

        <!-- Owner Role Approval Queue & Log -->
        <section class="rounded-2xl border border-indigo-400/25 bg-[#0d1017]/90 p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-white">Log &amp; Persetujuan Perubahan Role (Wajib ACC Owner)</h2>
                    <p class="mt-0.5 text-xs text-zinc-400">
                        Role <strong>Owner</strong> dapat menaikkan/menurunkan Admin secara langsung. Jika <strong>Admin</strong> mengajukan kenaikan/penurunan role user, permohonan tercatat di log ini dan menunggu konfirmasi (ACC) dari Owner.
                    </p>
                </div>
                <span class="rounded-full bg-indigo-500/20 px-3 py-1 text-[11px] font-semibold text-indigo-200">
                    Pending: {{ $roleRequests->where('status', 'pending')->count() }}
                </span>
            </div>

            <div class="mt-4 space-y-2.5">
                @forelse ($roleRequests as $req)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border {{ $req->status === 'pending' ? 'border-amber-400/35 bg-amber-500/[0.06]' : 'border-white/[0.07] bg-white/[0.02]' }} p-3.5 text-xs">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase {{ $req->status === 'approved' ? 'bg-emerald-500/20 text-emerald-300' : ($req->status === 'rejected' ? 'bg-rose-500/20 text-rose-300' : 'bg-amber-500/20 text-amber-200') }}">
                                    {{ $req->status }}
                                </span>
                                <span class="font-semibold text-white">{{ $req->targetUser?->name ?? 'User' }}</span>
                                <span class="font-mono text-[11px] text-zinc-400">({{ $req->targetUser?->email }})</span>
                                <span class="rounded bg-white/[0.06] px-2 py-0.5 font-mono text-[11px] text-cyan-300">
                                    {{ $req->from_role }} &rarr; {{ $req->to_role }}
                                </span>
                            </div>
                            <p class="text-[11px] text-zinc-400">
                                Diajukan oleh <strong class="text-zinc-200">{{ $req->requester?->name }}</strong> ({{ $req->requester?->role }}) &bull; {{ $req->created_at?->diffForHumans() }}
                                @if ($req->reviewer)
                                    &bull; Diputuskan oleh <strong class="text-zinc-200">{{ $req->reviewer->name }}</strong> ({{ $req->reviewed_at?->diffForHumans() }})
                                @endif
                            </p>
                        </div>

                        @if ($req->status === 'pending' && $actor->isOwner())
                            <div class="flex items-center gap-2">
                                <form method="POST" action="{{ route('admin.role-requests.approve', $req) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-500">
                                        ACC (Setujui)
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.role-requests.reject', $req) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-rose-500/35 bg-rose-500/15 px-3 py-1.5 text-[11px] font-semibold text-rose-200 hover:bg-rose-500/25">
                                        Tolak
                                    </button>
                                </form>
                            </div>
                        @elseif ($req->status === 'pending')
                            <span class="text-[11px] font-medium text-amber-300">Menunggu ACC Owner</span>
                        @endif
                    </div>
                @empty
                    <p class="py-4 text-center text-xs text-zinc-500">Belum ada log pengajuan perubahan role.</p>
                @endforelse
            </div>
        </section>

        <!-- User & Role Management -->
        <section class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-white">User &amp; Role Management</h2>
                    <p class="mt-0.5 text-xs text-zinc-400">
                        Hierarki: <code class="text-amber-300">owner</code> &gt; <code class="text-indigo-300">admin</code> &gt; <code class="text-zinc-300">member</code>.
                        @if ($actor->isOwner())
                            Sebagai <strong>Owner</strong>, perubahan role langsung aktif.
                        @else
                            Sebagai <strong>Admin</strong>, menaikkan/menurunkan role memerlukan ACC dari <strong>Owner</strong>.
                        @endif
                    </p>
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
                                    @php
                                        $canEditRole = $u->id !== $actor->id && ($actor->isOwner() || ! $u->isOwner());
                                    @endphp
                                    <form method="POST" action="{{ route('admin.users.role', $u) }}" class="inline-flex items-center gap-1.5">
                                        @csrf
                                        @method('PATCH')
                                        <select
                                            name="role"
                                            @disabled(! $canEditRole)
                                            class="rounded-lg border border-white/[0.1] bg-[#07080d] px-2 py-1 text-xs text-zinc-100 disabled:opacity-50"
                                        >
                                            <option value="member" @selected($u->role === 'member')>member</option>
                                            <option value="admin" @selected($u->role === 'admin')>admin</option>
                                            @if ($actor->isOwner() || $u->isOwner())
                                                <option value="owner" @selected($u->role === 'owner')>owner</option>
                                            @endif
                                        </select>
                                        @if ($canEditRole)
                                            <button type="submit" class="rounded-lg bg-zinc-800 px-2.5 py-1 text-[11px] text-zinc-200 hover:bg-zinc-700">
                                                {{ $actor->isOwner() ? 'Save' : 'Ajukan ACC' }}
                                            </button>
                                        @endif
                                    </form>
                                </td>
                                <td class="py-3">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] {{ $u->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                        {{ $u->is_active ? 'Active' : 'Suspended' }}
                                    </span>
                                </td>
                                <td class="py-3 font-mono text-zinc-300">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span>{{ $u->owned_workspaces_count }} /</span>
                                        <form method="POST" action="{{ route('admin.users.workspace-limit', $u) }}" class="inline-flex items-center gap-1">
                                            @csrf
                                            @method('PATCH')
                                            <input type="number" name="workspace_limit" min="1" max="100" value="{{ $u->workspace_limit ?? 2 }}" class="w-14 rounded-lg border border-white/[0.1] bg-[#07080d] px-2 py-1 text-xs text-white">
                                            <button type="submit" class="rounded-lg bg-indigo-600/80 px-2 py-1 text-[10px] font-semibold text-white hover:bg-indigo-500">Set</button>
                                        </form>
                                    </div>
                                </td>
                                <td class="py-3 text-zinc-400">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                                <td class="py-3 text-right">
                                    @if ($u->id !== $actor->id && ($actor->isOwner() || ! ($u->isOwner() || $u->isAdmin())))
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
