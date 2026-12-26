<x-app-layout title="Drive Backup" header="Backup &amp; Restore ke Drive Sendiri">
    <div class="space-y-6" x-data="hermesBackupConsole()">
        @if (session('restored_client_api_keys'))
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    try {
                        const restored = @json(session('restored_client_api_keys'));
                        const current = (window.HermesVault && window.HermesVault.getApiKeys()) || {};
                        const merged = Object.assign({}, current, restored || {});
                        localStorage.setItem(window.HermesVault.API_KEYS_KEY, JSON.stringify(merged));
                    } catch {}
                });
            </script>
        @endif

        @if (! $ready)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Tabel <code>drive_backups</code> belum ada di PostgreSQL. Jalankan migrasi melalui <a href="{{ route('admin.index') }}" class="underline font-semibold">Admin Panel</a>.
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Backup Data Pribadi ke Drive</h2>
                    <p class="mt-1 text-xs leading-relaxed text-zinc-400">
                        Mengemas <strong>session chat</strong>, pesan, memory, skills, jadwal task, dan opsional <strong>API Key pribadi</strong> dari workspace <strong>{{ $workspace->name }}</strong> ke arsip ZIP milik Anda sendiri.
                    </p>

                    <form method="POST" action="{{ route('backups.store') }}" @submit="attachClientKeys()" class="mt-4 space-y-3">
                        @csrf
                        <input type="hidden" name="client_api_keys_json" x-model="clientKeysJson">

                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Tujuan Backup</label>
                            <select name="destination" x-model="dest" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                                <option value="google_drive">Google Drive Pribadi (OAuth Access Token)</option>
                                <option value="webhook">Google Apps Script / Drive Webhook (HTTPS)</option>
                                <option value="local">Arsip ZIP Lokal (Download / Restore)</option>
                            </select>
                        </div>

                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-amber-500/25 bg-amber-500/[0.06] p-3 text-xs text-amber-100">
                            <input type="checkbox" name="include_api_keys" value="1" x-model="includeApiKeys" class="mt-0.5 rounded border-white/20 bg-[#07080d]">
                            <span>
                                <strong class="block">Sertakan API Key &amp; Provider Vault Saya</strong>
                                <span class="text-[11px] text-amber-200/80">Akan membundel API key dari browser Anda (<span class="font-mono" x-text="clientKeyCount + ' key terdeteksi'"></span>) &amp; key provider server ke dalam file backup pribadi Anda.</span>
                            </span>
                        </label>

                        <div x-show="dest === 'google_drive'" class="space-y-3">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Google Drive OAuth Access Token</label>
                                <input type="password" name="access_token" placeholder="ya29.a0..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                                <p class="mt-1 text-[11px] text-zinc-500">Token dipakai sekali saat upload (tidak disimpan ke database).</p>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Folder ID Google Drive (Opsional)</label>
                                <input type="text" name="folder_id" placeholder="1AbCDefGhI..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div x-show="dest === 'webhook'" style="display: none;">
                            <label class="mb-1 block text-xs text-zinc-300">URL Apps Script / Drive Webhook (HTTPS)</label>
                            <input type="url" name="webhook_url" placeholder="https://script.google.com/macros/s/.../exec" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                        </div>

                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-indigo-500">
                            Proses &amp; Backup Sekarang
                        </button>
                    </form>
                </div>
            </div>

            <div class="lg:col-span-7">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Riwayat Backup Workspace (Download &amp; Restore)</h2>
                    <div class="mt-4 space-y-2.5">
                        @forelse ($backups as $b)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-white/[0.07] bg-white/[0.02] p-3.5 text-xs">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono font-semibold text-white">{{ $b->file_name }}</span>
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $b->status === 'uploaded' ? 'bg-emerald-500/20 text-emerald-300' : ($b->status === 'failed' ? 'bg-rose-500/20 text-rose-300' : 'bg-amber-500/20 text-amber-300') }}">
                                            {{ strtoupper($b->status) }}
                                        </span>
                                    </div>
                                    <p class="mt-1 text-[11px] text-zinc-400">
                                        Tujuan: {{ strtoupper($b->destination) }} &bull; {{ number_format($b->size_bytes / 1024, 1) }} KB &bull; {{ $b->created_at?->diffForHumans() }}
                                    </p>
                                    @if ($b->error_message)
                                        <p class="mt-1 text-[11px] text-rose-300">{{ $b->error_message }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($b->external_url)
                                        <a href="{{ $b->external_url }}" target="_blank" rel="noopener" class="rounded-lg border border-cyan-400/30 bg-cyan-500/15 px-3 py-1.5 text-[11px] font-semibold text-cyan-200 hover:bg-cyan-500/25">
                                            Buka di Drive
                                        </a>
                                    @endif
                                    <form method="POST" action="{{ route('backups.restore', $b) }}" onsubmit="return confirm('Restore session chat, memory, skills, dan API key dari backup ini ke workspace aktif?');">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-emerald-400/30 bg-emerald-500/15 px-3 py-1.5 text-[11px] font-semibold text-emerald-200 hover:bg-emerald-500/25">
                                            Restore
                                        </button>
                                    </form>
                                    <a href="{{ route('backups.download', $b) }}" class="rounded-lg border border-white/[0.1] bg-white/[0.05] px-3 py-1.5 text-[11px] font-medium text-zinc-200 hover:bg-white/[0.1]">
                                        Download
                                    </a>
                                    <form method="POST" action="{{ route('backups.destroy', $b) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-rose-500/25 bg-rose-500/10 px-2.5 py-1.5 text-[11px] text-rose-200 hover:bg-rose-500/20">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <p class="py-8 text-center text-xs text-zinc-500">Belum ada backup dibuat. Buat backup pertama atau suruh AI Agent menjalankan tool <code>backup_to_drive</code>.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function hermesBackupConsole() {
            return {
                dest: 'google_drive',
                includeApiKeys: true,
                clientKeyCount: 0,
                clientKeysJson: '{}',

                init() {
                    this.refreshCount();
                },

                refreshCount() {
                    const keys = (window.HermesVault && window.HermesVault.getApiKeys()) || {};
                    this.clientKeyCount = Object.keys(keys).length;
                },

                attachClientKeys() {
                    if (!this.includeApiKeys) {
                        this.clientKeysJson = '{}';
                        return;
                    }
                    const keys = (window.HermesVault && window.HermesVault.getApiKeys()) || {};
                    this.clientKeysJson = JSON.stringify(keys);
                },
            };
        }
    </script>
</x-app-layout>
