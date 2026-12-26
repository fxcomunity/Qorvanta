<x-app-layout title="WhatsApp Alerts" header="WhatsApp Notification Bridge (Scan QR &amp; Kode)">
    <div class="space-y-6" x-data="whatsappForm()">
        @unless ($ready)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Tabel <code class="font-mono">whatsapp_connections</code> belum tersedia. Jalankan migrasi di <a href="{{ route('admin.index') }}" class="underline font-semibold">Admin Panel</a> terlebih dahulu.
            </div>
        @endunless

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- Connect WhatsApp Form -->
            <section class="h-fit rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5 sm:p-6 lg:col-span-1">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-white">Sambungkan WhatsApp</h2>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ ($systemHealth['reachable'] ?? false) ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300' }}">
                        {{ ($systemHealth['reachable'] ?? false) ? 'Sistem Online' : 'Sistem Offline' }}
                    </span>
                </div>
                <p class="mt-1 text-xs text-zinc-400">
                    Pilih gateway dari <strong>Sistem</strong> atau pakai gateway WhatsApp <strong>Punya Sendiri</strong> (WAHA / Evolution / Fonnte).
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

                        <div x-show="gatewayMode === 'system'" class="mt-2 rounded-xl border border-white/[0.07] bg-[#07080d]/70 p-2.5 text-[11px] space-y-1">
                            @if ($systemHealth['reachable'] ?? false)
                                <p class="text-emerald-300">
                                    Gateway Sistem siap ({{ strtoupper($systemGateway['driver'] ?? 'waha') }}). QR Code akan terhubung langsung ke WhatsApp > Perangkat Tertaut.
                                </p>
                            @elseif (!($diagnostics['node_available'] ?? false))
                                <p class="font-semibold text-amber-300">Container PHP KiosPanel ini hanya memiliki PHP (1 port) tanpa Node.js.</p>
                                <p class="text-zinc-400">
                                    <code>127.0.0.1:3001</code> membutuhkan runtime Node.js. Gunakan tab <strong>"Punya Sendiri"</strong> (pakai <strong>Fonnte / Wablas / WAHA / Evolution</strong>) atau minta Admin mengisi URL gateway Node/WAHA eksternal di <a href="{{ route('admin.index') }}" class="underline text-cyan-300">Admin Panel</a>.
                                </p>
                            @else
                                <p class="text-amber-300">
                                    {{ $systemHealth['message'] ?? 'Gateway sistem belum aktif.' }}
                                </p>
                                <p class="font-mono text-[10px] text-zinc-400">
                                    Node.js {{ $diagnostics['node_version'] ?? '' }} terdeteksi! Jalankan dengan <code>bash start-kiospanel.sh</code> atau klik tombol start di <a href="{{ route('admin.index') }}" class="underline text-cyan-300">Admin Panel</a>.
                                </p>
                            @endif
                        </div>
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
                            <option value="qr">Scan QR Code (Perangkat Tertaut)</option>
                            <option value="code">Kode Pairing 8-Digit / OTP</option>
                            <option value="direct">Langsung via API Token (Fonnte/Wablas/Cloud API)</option>
                        </select>
                    </div>

                    <div x-show="gatewayMode === 'custom'" style="display: none;" class="space-y-3.5">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-300">Gateway Driver</label>
                            <select name="driver" x-model="driver" @change="applyDriverDefaults()" :disabled="gatewayMode !== 'custom'" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100">
                                <option value="waha">Hermes wa-gateway / WAHA (QR &amp; 8-Digit)</option>
                                <option value="evolution">Evolution API (QR &amp; Pairing Code)</option>
                                <option value="fonnte">Fonnte (Indonesia WA Gateway)</option>
                                <option value="wablas">Wablas</option>
                                <option value="cloud_api">Meta WhatsApp Cloud API</option>
                                <option value="webhook">Custom HTTP Webhook</option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-300">Gateway / Endpoint URL</label>
                            <input type="url" name="gateway_url" x-model="gatewayUrl" :disabled="gatewayMode !== 'custom'" placeholder="http://127.0.0.1:3001 atau https://waha.domain.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70">
                        </div>

                        <div x-show="driver === 'waha' || driver === 'evolution'">
                            <label class="mb-1 block text-xs font-medium text-zinc-300">Session Name</label>
                            <input type="text" name="session_name" value="default" :disabled="gatewayMode !== 'custom'" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100">
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-zinc-300" x-text="(driver === 'waha' || driver === 'evolution') ? 'API Key (opsional)' : 'API Token / Secret'"></label>
                            <input type="password" name="api_token" :disabled="gatewayMode !== 'custom'" placeholder="Gateway API Key / Token Fonnte / Wablas..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100">
                        </div>
                    </div>

                    <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-emerald-950/40 transition hover:from-emerald-500 hover:to-emerald-400">
                        Buat Sambungan &amp; Tampilkan QR / Kode
                    </button>
                </form>
            </section>

            <!-- Connected Devices & Live QR / Pairing Auto-Poll -->
            <section class="space-y-4 lg:col-span-2">
                @forelse ($connections as $conn)
                    @php
                        $shouldAutoPoll = $conn->status !== 'connected' && in_array($conn->driver, ['waha', 'evolution'], true);
                    @endphp
                    <div
                        class="rounded-2xl border {{ $conn->status === 'connected' ? 'border-emerald-500/35 bg-emerald-500/[0.04]' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-5"
                        x-data="waConnectionPoller({{ $conn->id }}, @js(route('whatsapp.status', $conn)), {{ $shouldAutoPoll ? 'true' : 'false' }})"
                        x-init="start()"
                    >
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
                                <div class="mt-1.5 font-mono text-xs text-zinc-300">+{{ $conn->phone_number }} &bull; session: <span class="text-zinc-400">{{ $conn->session_name }}</span></div>
                                @if ($conn->last_error)
                                    <p class="mt-1.5 rounded-lg border border-rose-500/25 bg-rose-500/10 px-2.5 py-1.5 text-[11px] text-rose-200">{{ $conn->last_error }}</p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('whatsapp.qr', $conn) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl border border-white/[0.1] bg-white/[0.05] px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-white/[0.1]">
                                        {{ $conn->qr_payload ? 'Refresh QR' : 'Minta QR Code' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('whatsapp.code', $conn) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3 py-1.5 text-xs font-medium text-indigo-200 hover:bg-indigo-500/25">
                                        Kode Pairing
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

                        <!-- Live QR / Pairing Code Box -->
                        @if ($conn->status !== 'connected' && ($conn->qr_payload || $conn->pairing_code))
                            <div class="mt-4 grid gap-4 rounded-xl border border-white/[0.08] bg-[#07080d]/90 p-4 sm:grid-cols-2 sm:items-center">
                                @if ($conn->qr_payload)
                                    @php
                                        $isDataOrUrl = str_starts_with($conn->qr_payload, 'data:image') || str_starts_with($conn->qr_payload, 'http');
                                        $qrSrc = $isDataOrUrl
                                            ? $conn->qr_payload
                                            : 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&data='.rawurlencode($conn->qr_payload);
                                    @endphp
                                    <div class="mx-auto flex w-fit flex-col items-center justify-center rounded-2xl bg-white p-3.5 shadow-lg">
                                        <img src="{{ $qrSrc }}" alt="WhatsApp QR Code" class="h-48 w-48 object-contain">
                                        <span class="mt-2 text-[10px] font-semibold text-zinc-700">Scan di WhatsApp &rarr; Perangkat Tertaut</span>
                                    </div>
                                @endif

                                <div class="space-y-3">
                                    @if ($conn->pairing_code)
                                        <div>
                                            <div class="text-[11px] uppercase tracking-wider text-zinc-400">Kode Pairing / Verifikasi</div>
                                            <div class="mt-1 rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3.5 py-2.5 font-mono text-lg font-bold tracking-widest text-indigo-200">
                                                {{ $conn->pairing_code }}
                                            </div>
                                        </div>
                                    @endif

                                    <div class="rounded-xl border border-white/[0.07] bg-white/[0.02] p-3 text-[11px] leading-relaxed text-zinc-300">
                                        @if (in_array($conn->driver, ['waha', 'evolution'], true))
                                            <p class="font-semibold text-cyan-300">Menunggu Scan Otomatis (Live Poll 3 detik)...</p>
                                            <p class="mt-1 text-zinc-400">Buka WhatsApp di HP &rarr; menu titik tiga / Pengaturan &rarr; <strong>Perangkat Tertaut</strong> &rarr; <strong>Tautkan Perangkat</strong> lalu scan QR di samping. Status akan otomatis berubah ke <strong>CONNECTED</strong>.</p>
                                            <p x-show="liveMsg" x-text="liveMsg" class="mt-1.5 font-mono text-[10px] text-amber-300"></p>
                                        @else
                                            <p>Masukkan kode verifikasi yang dikirim ke WhatsApp Anda di bawah ini:</p>
                                        @endif
                                    </div>

                                    <form method="POST" action="{{ route('whatsapp.verify', $conn) }}" class="space-y-2">
                                        @csrf
                                        @if (!in_array($conn->driver, ['waha', 'evolution'], true))
                                            <input
                                                type="text"
                                                name="pairing_code"
                                                placeholder="Masukkan kode HRM-xxxxxx"
                                                class="w-full rounded-xl border border-white/[0.1] bg-[#0d1017] px-3 py-2 font-mono text-xs text-zinc-100"
                                            >
                                        @endif
                                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
                                            {{ in_array($conn->driver, ['waha', 'evolution'], true) ? 'Cek Status & Aktifkan Sekarang' : 'Verifikasi & Aktifkan WhatsApp' }}
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="rounded-2xl border border-dashed border-white/[0.12] bg-[#0d1017]/50 p-10 text-center text-xs text-zinc-400">
                        Belum ada WhatsApp tersambung. Pilih gateway <strong>Dari Sistem</strong> atau <strong>Punya Sendiri</strong> di sebelah kiri, lalu scan QR Code di WhatsApp Anda.
                    </div>
                @endforelse
            </section>
        </div>
    </div>

    <script>
        function whatsappForm() {
            const systemReachable = @json((bool) ($systemHealth['reachable'] ?? false));
            return {
                gatewayMode: systemReachable ? 'system' : 'custom',
                driver: 'waha',
                gatewayUrl: 'http://127.0.0.1:3001',
                applyDriverDefaults() {
                    if (this.driver === 'fonnte') {
                        this.gatewayUrl = 'https://api.fonnte.com/send';
                    } else if (this.driver === 'wablas') {
                        this.gatewayUrl = 'https://solo.wablas.com';
                    } else if (this.driver === 'cloud_api') {
                        this.gatewayUrl = 'https://graph.facebook.com/v20.0/YOUR_PHONE_NUMBER_ID/messages';
                    } else if (this.driver === 'waha') {
                        this.gatewayUrl = 'http://127.0.0.1:3001';
                    } else {
                        this.gatewayUrl = '';
                    }
                }
            };
        }

        function waConnectionPoller(connId, statusUrl, enabled) {
            return {
                liveMsg: '',
                timer: null,
                start() {
                    if (!enabled) return;
                    this.timer = setInterval(async () => {
                        try {
                            const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                            if (!res.ok) return;
                            const data = await res.json();
                            if (data.connected) {
                                clearInterval(this.timer);
                                window.location.reload();
                            } else if (data.message) {
                                this.liveMsg = data.message;
                            }
                        } catch {}
                    }, 3000);
                }
            };
        }
    </script>
</x-app-layout>
