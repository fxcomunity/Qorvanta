<x-app-layout title="Email &amp; Inbox" header="Hermes Email Inbox &amp; AI Reply">
    @php
        $messagesJson = $messages->map(fn ($m) => [
            'id' => $m->id,
            'direction' => $m->direction,
            'from_email' => $m->from_email,
            'to_email' => $m->to_email,
            'subject' => $m->subject,
            'body' => $m->body,
            'in_reply_to' => $m->in_reply_to,
            'status' => $m->status,
            'error_message' => $m->error_message,
            'created_at_human' => $m->created_at?->diffForHumans(),
        ])->values();
    @endphp

    <div class="space-y-6" x-data="hermesEmailConsole()">
        @if (! $ready)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Tabel <code>email_accounts</code> / <code>email_messages</code> belum ada di PostgreSQL. Silakan klik <strong>Run Pending Migrations</strong> di <a href="{{ route('admin.index') }}" class="underline font-semibold">Admin Panel</a>.
            </div>
        @endif

        <!-- User Email Identity Banner -->
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 px-5 py-3.5 text-xs">
            <div>
                <span class="text-zinc-400">Alamat Email Hermes Anda:</span>
                <strong class="ml-1.5 font-mono text-cyan-300">{{ auth()->user()->email }}</strong>
                <span class="ml-2 text-[11px] text-zinc-500">(Pesan dari user lain ke email ini atau akun SMTP Anda otomatis masuk ke Inbox di bawah secara real-time)</span>
            </div>
            <div class="flex items-center gap-2 text-[11px] text-emerald-300">
                <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"></span>
                <span>Live Inbox Poll (5s)</span>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-12">
            <!-- SMTP + IMAP Account Setup -->
            <div class="space-y-6 lg:col-span-5">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Akun Email Pribadi (SMTP &amp; IMAP)</h2>
                    <p class="mt-1 text-xs text-zinc-400">
                        Opsional jika ingin kirim/tarik ke email luar (Gmail/cPanel). Untuk kirim antar sesama user Hermes cukup langsung pakai email akun masing-masing!
                    </p>

                    <form method="POST" action="{{ route('emails.accounts.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Label Akun</label>
                                <input type="text" name="label" required placeholder="Work Gmail / Custom" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Nama Pengirim</label>
                                <input type="text" name="from_name" required value="{{ auth()->user()->name }}" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Alamat Email</label>
                            <input type="email" name="from_email" required placeholder="{{ auth()->user()->email }}" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs text-zinc-300">SMTP Host</label>
                                <input type="text" name="smtp_host" required placeholder="smtp.gmail.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">SMTP Port</label>
                                <input type="number" name="smtp_port" required value="587" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs text-zinc-300">IMAP Host (Tarik Inbox Eksternal)</label>
                                <input type="text" name="imap_host" placeholder="imap.gmail.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">IMAP Port</label>
                                <input type="number" name="imap_port" value="993" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Enkripsi SMTP</label>
                                <select name="smtp_encryption" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                                    <option value="tls">TLS (STARTTLS - 587)</option>
                                    <option value="ssl">SSL (SMTPS - 465)</option>
                                    <option value="none">None</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">App Password / SMTP Pass</label>
                                <input type="password" name="password" required placeholder="App Password" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-indigo-500">
                            Simpan Akun Email
                        </button>
                    </form>

                    <!-- Panduan Cara Mendapatkan SMTP & IMAP -->
                    <div class="mt-4 rounded-xl border border-cyan-500/25 bg-cyan-500/[0.05] p-3.5 text-[11px] leading-relaxed text-zinc-300" x-data="{ openGuide: false }">
                        <button type="button" @click="openGuide = !openGuide" class="flex w-full items-center justify-between font-semibold text-cyan-200">
                            <span>Cara Mendapatkan SMTP &amp; IMAP (Gmail / cPanel / Outlook)</span>
                            <span x-text="openGuide ? 'Tutup ▲' : 'Lihat Panduan ▼'"></span>
                        </button>
                        <div x-show="openGuide" style="display: none;" class="mt-2.5 space-y-2 border-t border-white/[0.08] pt-2.5 text-zinc-300">
                            <div>
                                <p class="font-semibold text-white">1. Gmail (Pribadi / Google Workspace):</p>
                                <p class="text-zinc-400">Aktifkan <strong>Verifikasi 2 Langkah</strong> di akun Google &rarr; buka <em>Google Account &gt; Security &gt; App Passwords</em> &rarr; buat password aplikasi 16 huruf (jangan pakai password login biasa).</p>
                                <p class="mt-0.5 font-mono text-[10px] text-cyan-300">SMTP: smtp.gmail.com (Port 587 TLS) &bull; IMAP: imap.gmail.com (Port 993)</p>
                            </div>
                            <div>
                                <p class="font-semibold text-white">2. Email Domain Sendiri (cPanel / KiosPanel Webmail):</p>
                                <p class="text-zinc-400">Login ke panel hosting &rarr; buka <strong>Email Accounts</strong> &rarr; klik <strong>Connect Devices</strong> &rarr; salin <em>Mail Client Manual Settings</em>.</p>
                                <p class="mt-0.5 font-mono text-[10px] text-cyan-300">SMTP: mail.domainanda.com (Port 465 SSL / 587 TLS) &bull; IMAP: mail.domainanda.com (Port 993)</p>
                            </div>
                            <div>
                                <p class="font-semibold text-white">3. Zoho / Outlook:</p>
                                <p class="font-mono text-[10px] text-cyan-300">Zoho: smtp.zoho.com:587 &amp; imap.zoho.com:993 | Outlook: smtp-mail.outlook.com:587 &amp; outlook.office365.com:993</p>
                            </div>
                        </div>
                    </div>

                    @if ($accounts->isNotEmpty())
                        <div class="mt-5 space-y-2 border-t border-white/[0.08] pt-4">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-400">Akun Terhubung</h3>
                            @foreach ($accounts as $acc)
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-white/[0.07] bg-white/[0.02] px-3 py-2.5 text-xs">
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-white">{{ $acc->label }} &bull; {{ $acc->from_email }}</p>
                                        <p class="truncate font-mono text-[11px] text-zinc-500">{{ $acc->smtp_host }}:{{ $acc->smtp_port }}</p>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        @if ($acc->imap_host)
                                            <form method="POST" action="{{ route('emails.accounts.sync', $acc) }}">
                                                @csrf
                                                <button type="submit" class="rounded-lg border border-cyan-400/30 bg-cyan-500/15 px-2.5 py-1 text-[11px] font-medium text-cyan-200 hover:bg-cyan-500/25">Sync Inbox</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('emails.accounts.destroy', $acc) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-rose-500/25 bg-rose-500/10 px-2.5 py-1 text-[11px] text-rose-200 hover:bg-rose-500/20">Hapus</button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Compose / AI Reply Email + Live Inbox & Sent -->
            <div class="space-y-6 lg:col-span-7">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Kirim / Balas Email ke User atau Eksternal</h2>
                    <form method="POST" action="{{ route('emails.send') }}" class="mt-4 space-y-3">
                        @csrf
                        <input type="hidden" name="client_api_key" :value="clientKey">

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Dari Akun</label>
                                <select name="email_account_id" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                                    @forelse ($accounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->label }} ({{ $acc->from_email }})</option>
                                    @empty
                                        <option value="">Akun Hermes Saya ({{ auth()->user()->email }})</option>
                                    @endforelse
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Kepada (Email User / Eksternal)</label>
                                <input type="email" name="to_email" x-model="toEmail" list="hermes-users-emails" required placeholder="email@tujuan.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                                <datalist id="hermes-users-emails">
                                    @foreach ($hermesUsers as $hu)
                                        <option value="{{ $hu->email }}">{{ $hu->name }} (User Hermes)</option>
                                    @endforeach
                                </datalist>
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Subjek</label>
                                <input type="text" name="subject" x-model="subject" required placeholder="Re: Halo / Update Proyek" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Thread / In-Reply-To</label>
                                <input type="text" name="in_reply_to" x-model="inReplyTo" placeholder="Otomatis terisi saat klik Balas" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Isi Pesan / Poin Instruksi Balasan AI</label>
                            <textarea name="body" x-model="body" rows="4" required placeholder="Tulis pesan email ke user tujuan..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-xs text-white outline-none focus:border-indigo-400"></textarea>
                        </div>

                        <div class="rounded-xl border border-indigo-400/20 bg-indigo-500/[0.06] p-3 space-y-2">
                            <label class="flex items-center gap-2 text-xs text-indigo-200">
                                <input type="checkbox" name="draft_with_ai" value="1" x-model="draftWithAi" class="rounded border-white/20 bg-[#07080d]">
                                <span>Susun &amp; perhalus balasan email otomatis memakai AI sebelum dikirim</span>
                            </label>
                            <div x-show="draftWithAi" style="display: none;" class="grid gap-2 sm:grid-cols-2">
                                <select name="provider_id" x-model="providerId" @change="syncKey()" class="rounded-lg border border-white/[0.1] bg-[#07080d] px-2.5 py-1.5 text-xs text-white">
                                    @forelse ($providers as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->default_model }})</option>
                                    @empty
                                        <option value="">Belum ada provider AI</option>
                                    @endforelse
                                </select>
                                <span class="self-center text-[11px] text-zinc-400" x-text="clientKey ? 'Browser API Key terdeteksi' : 'Gunakan server key atau set API key di Chat'"></span>
                            </div>
                        </div>

                        <button type="submit" class="rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 px-5 py-2.5 text-xs font-semibold text-white hover:from-indigo-500 hover:to-cyan-500">
                            Kirim Email Sekarang
                        </button>
                    </form>
                </div>

                <!-- Inbox & Sent History with Filter Tabs -->
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-white">Inbox &amp; Riwayat Email</h2>
                        <div class="flex items-center gap-1.5 text-[11px]">
                            <button type="button" @click="filter = 'all'" class="rounded-lg px-2.5 py-1 font-medium" :class="filter === 'all' ? 'bg-indigo-600 text-white' : 'bg-white/[0.05] text-zinc-400'">Semua</button>
                            <button type="button" @click="filter = 'inbound'" class="rounded-lg px-2.5 py-1 font-medium" :class="filter === 'inbound' ? 'bg-cyan-600 text-white' : 'bg-white/[0.05] text-zinc-400'">
                                Inbox (<span x-text="messages.filter(m => m.direction === 'inbound').length"></span>)
                            </button>
                            <button type="button" @click="filter = 'outbound'" class="rounded-lg px-2.5 py-1 font-medium" :class="filter === 'outbound' ? 'bg-zinc-700 text-white' : 'bg-white/[0.05] text-zinc-400'">Terkirim</button>
                        </div>
                    </div>

                    <div class="mt-3 space-y-2.5">
                        <template x-for="m in filteredMessages()" :key="m.id">
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.02] p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span
                                            class="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                                            :class="m.direction === 'inbound' ? 'bg-cyan-500/20 text-cyan-300' : 'bg-indigo-500/20 text-indigo-300'"
                                            x-text="m.direction === 'inbound' ? 'INBOX' : 'TERKIRIM'"
                                        ></span>
                                        <span class="truncate font-semibold text-white" x-text="m.subject"></span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                            :class="(m.status === 'sent' || m.status === 'received') ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'"
                                            x-text="(m.status || '').toUpperCase()"
                                        ></span>
                                        <button
                                            type="button"
                                            @click="prepareReply(m)"
                                            class="rounded-lg border border-white/15 bg-white/5 px-2.5 py-1 text-[11px] font-medium text-zinc-200 hover:bg-white/10"
                                        >
                                            Balas
                                        </button>
                                    </div>
                                </div>
                                <p class="mt-1 text-[11px] text-zinc-400">
                                    <span x-text="m.direction === 'inbound' ? ('Dari: ' + m.from_email) : ('Ke: ' + m.to_email)"></span>
                                    &bull; <span x-text="m.created_at_human || 'baru saja'"></span>
                                </p>
                                <p class="mt-1.5 text-[11px] text-zinc-200 whitespace-pre-wrap" x-text="m.body"></p>
                                <p x-show="m.error_message" class="mt-1 text-[11px] text-amber-300" x-text="m.error_message"></p>
                            </div>
                        </template>

                        <p x-show="filteredMessages().length === 0" class="py-6 text-center text-xs text-zinc-500">
                            Belum ada email di tab ini.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function hermesEmailConsole() {
            return {
                draftWithAi: false,
                providerId: '{{ $providers->first()?->id ?? '' }}',
                clientKey: '',
                toEmail: @js(old('to_email', '')),
                subject: @js(old('subject', '')),
                inReplyTo: @js(old('in_reply_to', '')),
                body: @js(old('body', '')),
                filter: 'all',
                messages: @json($messagesJson),

                init() {
                    this.syncKey();
                    setInterval(() => this.pollInbox(), 5000);
                },

                syncKey() {
                    if (this.providerId && window.HermesVault) {
                        this.clientKey = window.HermesVault.getApiKey(this.providerId) || '';
                    }
                },

                filteredMessages() {
                    if (this.filter === 'all') return this.messages;
                    return this.messages.filter((m) => m.direction === this.filter);
                },

                prepareReply(m) {
                    const target = m.direction === 'inbound' ? m.from_email : m.to_email;
                    this.toEmail = target || '';
                    const subj = m.subject || '';
                    this.subject = subj.toLowerCase().startsWith('re:') ? subj : ('Re: ' + subj);
                    this.inReplyTo = m.in_reply_to || '';
                    this.body = '';
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },

                async pollInbox() {
                    try {
                        const res = await fetch(@json(route('emails.poll')), {
                            headers: { 'Accept': 'application/json' },
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (Array.isArray(data.messages)) {
                            this.messages = data.messages;
                        }
                    } catch {}
                },
            };
        }
    </script>
</x-app-layout>
