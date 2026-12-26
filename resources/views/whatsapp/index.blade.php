<x-app-layout title="WhatsApp Alerts" header="WhatsApp Notification Bridge (QR &amp; Kode)">
    <div class="space-y-6" x-data="whatsappForm()">
        @unless ($ready)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Tabel <code class="font-mono">whatsapp_connections</code> belum tersedia. Jalankan migrasi di <a href="{{ route('admin.index') }}" class="underline font-semibold">Admin Panel</a> terlebih dahulu.
            </div>
        @endunless

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Connect WhatsApp Form -->
            <section class="h-fit rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5 sm:p-6 lg:col-span-1">
                <h2 class="text-sm font-semibold text-white">Sambungkan WhatsApp</h2>
                <p class="mt-1 text-xs text-zinc-400">
                    Pilih gateway dari <strong>Sistem</strong> atau pakai gateway WhatsApp <strong>Punya Sendiri</strong>.
                </p>

                <form method="POST" action="{{ route('whatsapp.store') }}" class="mt-4 space-y-3.5">
                    @csrf
                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Sumber Gateway</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-medium transition" :class="gatewayMode === 'system' ? 'border-emerald-400/50 bg-emerald-500/15 text-emerald-200' : 'border-white/[0.09] bg-[#07080d] text-zinc-400'">
                                <input type="radio" name="gateway_mode" value="system" x-model="gatewayMode" class="hidden">
                                <span>Dari Sistem</span>
                            </label>
                            <label class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-medium transition" :class="gatewayMode === 'custom' ? 'border-indigo-400/50 bg-indigo-500/15 text-indigo-200' : 'border-white/[0.09] bg-[#07080d] text-zinc-400'">
                                <input type="radio" name="gateway_mode" value="custom" x-model="gatewayMode" class="hidden">
                                <span>Punya Sendiri</span>
                            </label>
                        </div>
                        <p x-show="gatewayMode === 'system'" class="mt-1.5 text-[11px] {{ !empty($systemGateway['gateway_url']) ? 'text-emerald-300' : 'text-amber-300' }}">
                            @if (!empty($systemGateway['gateway_url']))
                                Gateway Sistem aktif ({{ strtoupper($systemGateway['driver'] ?? 'waha') }}). Cukup masukkan nomor WA Anda.
                            @else
                                Gateway Sistem belum diisi oleh Admin di Admin Panel.
                            @endif
                        </p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Label Perangkat</label>
                        <input type="text" name="label" required value="HP Utama" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Nomor WhatsApp</label>
                        <input type="text" name="phone_number" required placeholder="081234567890 atau 62812..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-zinc-300">Metode Sambung</label>
                        <select name="link_method" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100">
                            <option value="qr">Scan QR Code</option>
                            <option value="code">Kode Pairing / Verifikasi</option>
                            <option value="direct">Langsung via API Token (Fonnte/Wablas/Cloud API)</option>
                        </select>
                    </div>

                    <div x-show="gatewayMode === 'custom'" class="space-y-3.5">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-300">Gateway Driver</label>
                            <select name="driver" x-model="driver" @change="applyDriverDefaults()" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100">
                                <option value="waha">WAHA (QR / 8-Digit Pairing Code)</option>
                                <option value="evolution">Evolution API (QR / Pairing Code)</option>
                                <option value="fonnte">Fonnte (Indonesia WA Gateway)</option>
                                <option value="wablas">Wablas</option>
                                <option value="cloud_api">Meta WhatsApp Cloud API</option>
                                <option value="webhook">Custom HTTP Webhook</option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-300">Gateway / Endpoint URL</label>
                            <input type="url" name="gateway_url" x-model="gatewayUrl" placeholder="https://wa-gateway.domain.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2" x-show="driver === 'waha' || driver === 'evolution'">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-300">Session Name</label>
                                <input type="text" name="session_name" value="default" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-zinc-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-zinc-300">API Key (opsional)</label>
                                <input type="password" name="api_token" placeholder="Gateway API Key" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-zinc-100">
                            </div>
                        </div>

                        <div x-show="driver !== 'waha' && driver !== 'evolution'">
                            <label class="mb-1 block text-xs font-medium text-zinc-300">API Token / Secret</label>
                            <input type="password" name="api_token" placeholder="Token Fonnte / Wablas / Bearer..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100">
                        </div>
                    </div>

                    <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-emerald-950/40 transition hover:from-emerald-500 hover:to-emerald-400">
                        Buat Sambungan WhatsApp
                    </button>
                </form>
            </section>

            <!-- Connected Devices & QR / Pairing Code Panel -->
            <section class="space-y-4 lg:col-span-2">
                @forelse ($connections as $conn)
                    <div class="rounded-2xl border {{ $conn->status === 'connected' ? 'border-emerald-500/35 bg-emerald-500/[0.04]' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-5">
                        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-semibold text-white">{{ $conn->label }}</h3>
                                    <span class="rounded-md border border-white/[0.08] bg-white/[0.04] px-2 py-0.5 font-mono text-[10px] uppercase text-cyan-300">
                                        {{ ($conn->gateway_mode ?? 'custom') === 'system' ? 'SISTEM' : 'SENDIRI' }}
                                    </span>
                                    <span class="rounded-md border border-white/[0.08] bg-white/[0.04] px-2 py-0.5 font-mono text-[10px] uppercase text-zinc-300">{{ $conn->driver }}</span>
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $conn->status === 'connected' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300' }}">
                                        {{ strtoupper($conn->status) }}
                                    </span>
                                </div>
                                <div class="mt-1.5 font-mono text-xs text-zinc-300">+{{ $conn->phone_number }}</div>
                                @if ($conn->last_error)
                                    <p class="mt-1.5 text-[11px] text-rose-300">{{ $conn->last_error }}</p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('whatsapp.qr', $conn) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl border border-white/[0.1] bg-white/[0.05] px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-white/[0.1]">
                                        QR Code
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('whatsapp.code', $conn) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3 py-1.5 text-xs font-medium text-indigo-200 hover:bg-indigo-500/25">
                                        Minta Kode
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('whatsapp.test', $conn) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">
                                        Kirim Tes WA
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('whatsapp.toggle', $conn) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl border border-white/[0.1] px-2.5 py-1.5 text-xs text-zinc-300">
                                        {{ $conn->notify_enabled ? 'Auto-Notif: ON' : 'Auto-Notif: OFF' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('whatsapp.destroy', $conn) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-xl border border-rose-500/30 px-2.5 py-1.5 text-xs text-rose-300">Hapus</button>
                                </form>
                            </div>
                        </div>

                        <!-- QR / Pairing Code Box -->
                        @if ($conn->status !== 'connected' && ($conn->qr_payload || $conn->pairing_code))
                            <div class="mt-4 grid gap-4 rounded-xl border border-white/[0.08] bg-[#07080d]/90 p-4 sm:grid-cols-2 sm:items-center">
                                @if ($conn->qr_payload)
                                    @php
                                        $qrSrc = str_starts_with($conn->qr_payload, 'data:image')
                                            ? $conn->qr_payload
                                            : 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data='.rawurlencode($conn->qr_payload);
                                    @endphp
                                    <div class="flex flex-col items-center justify-center rounded-xl bg-white p-3 w-fit mx-auto">
                                        <img src="{{ $qrSrc }}" alt="WhatsApp QR Code" class="h-44 w-44 object-contain">
                                    </div>
                                @endif

                                <div class="space-y-3">
                                    @if ($conn->pairing_code)
                                        <div>
                                            <div class="text-[11px] uppercase tracking-wider text-zinc-400">Kode Pairing / Verifikasi</div>
                                            <div class="mt-1 rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3.5 py-2 font-mono text-lg font-bold tracking-widest text-indigo-200">
                                                {{ $conn->pairing_code }}
                                            </div>
                                        </div>
                                    @endif

                                    <form method="POST" action="{{ route('whatsapp.verify', $conn) }}" class="space-y-2">
                                        @csrf
                                        <input
                                            type="text"
                                            name="pairing_code"
                                            value="{{ $conn->pairing_code }}"
                                            placeholder="Masukkan kode verifikasi (atau kosongkan utk cek WAHA/Evolution)"
                                            class="w-full rounded-xl border border-white/[0.1] bg-[#0d1017] px-3 py-2 font-mono text-xs text-zinc-100"
                                        >
                                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
                                            Verifikasi &amp; Aktifkan WhatsApp
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="rounded-2xl border border-dashed border-white/[0.12] bg-[#0d1017]/50 p-10 text-center text-xs text-zinc-400">
                        Belum ada WhatsApp tersambung. Pilih gateway <strong>Dari Sistem</strong> atau <strong>Punya Sendiri</strong> di sebelah kiri.
                    </div>
                @endforelse
            </section>
        </div>
    </div>

    <script>
        function whatsappForm() {
            const hasSystem = @json(!empty($systemGateway['gateway_url']));
            return {
                gatewayMode: hasSystem ? 'system' : 'custom',
                driver: 'waha',
                gatewayUrl: '',
                applyDriverDefaults() {
                    if (this.driver === 'fonnte') {
                        this.gatewayUrl = 'https://api.fonnte.com/send';
                    } else if (this.driver === 'wablas') {
                        this.gatewayUrl = 'https://solo.wablas.com';
                    } else if (this.driver === 'cloud_api') {
                        this.gatewayUrl = 'https://graph.facebook.com/v20.0/YOUR_PHONE_NUMBER_ID/messages';
                    } else {
                        this.gatewayUrl = '';
                    }
                }
            };
        }
    </script>
</x-app-layout>
