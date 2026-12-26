<x-app-layout title="Email Automation" header="Hermes Email &amp; AI Reply">
    <div class="space-y-6" x-data="{
        draftWithAi: false,
        providerId: '{{ $providers->first()?->id ?? '' }}',
        clientKey: '',
        toEmail: @js(old('to_email', '')),
        subject: @js(old('subject', '')),
        inReplyTo: @js(old('in_reply_to', '')),
        body: @js(old('body', '')),
        init() {
            this.syncKey();
        },
        syncKey() {
            if (this.providerId && window.HermesVault) {
                this.clientKey = window.HermesVault.getApiKey(this.providerId) || '';
            }
        },
        prepareReply(email, subj, msgId, originalBody) {
            this.toEmail = email;
            this.subject = subj && subj.toLowerCase().startsWith('re:') ? subj : ('Re: ' + (subj || ''));
            this.inReplyTo = msgId || '';
            this.draftWithAi = true;
            this.body = 'Balas email ini dengan sopan dan profesional.\n\nKonteks email sebelumnya:\n' + (originalBody || '').slice(0, 600);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }">
        @if (! $ready)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Tabel <code>email_accounts</code> / <code>email_messages</code> belum ada di PostgreSQL. Silakan klik <strong>Run Pending Migrations</strong> di <a href="{{ route('admin.index') }}" class="underline font-semibold">Admin Panel</a>.
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12">
            <!-- SMTP + IMAP Account Setup -->
            <div class="space-y-6 lg:col-span-5">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Hubungkan Akun Email (SMTP &amp; IMAP)</h2>
                    <p class="mt-1 text-xs text-zinc-400">
                        Dipakai untuk tarik inbox IMAP, kirim/balas email AI di sini, dan tool agent <code>send_email</code>.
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
                            <input type="email" name="from_email" required placeholder="kamu@domain.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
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
                                <label class="mb-1 block text-xs text-zinc-300">IMAP Host (Opsional utk tarik inbox)</label>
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
                                <label class="mb-1 block text-xs text-zinc-300">App Password / Email Pass</label>
                                <input type="password" name="password" required placeholder="App Password" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-indigo-500">
                            Simpan Akun Email
                        </button>
                    </form>

                    @if ($accounts->isNotEmpty())
                        <div class="mt-5 space-y-2 border-t border-white/[0.08] pt-4">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-400">Akun Terhubung</h3>
                            @foreach ($accounts as $acc)
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-white/[0.07] bg-white/[0.02] px-3 py-2.5 text-xs">
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-white">{{ $acc->label }} &bull; {{ $acc->from_email }}</p>
                                        <p class="truncate font-mono text-[11px] text-zinc-500">{{ $acc->smtp_host }}:{{ $acc->smtp_port }} ({{ strtoupper($acc->smtp_encryption) }})</p>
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

            <!-- Compose / AI Reply Email + Inbox & Outbox -->
            <div class="space-y-6 lg:col-span-7">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Kirim / Balas Email (Manual atau Bantuan AI)</h2>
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
                                        <option value="">System Default Mailer</option>
                                    @endforelse
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Kepada (Email Tujuan)</label>
                                <input type="email" name="to_email" x-model="toEmail" required placeholder="client@company.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Subjek</label>
                                <input type="text" name="subject" x-model="subject" required placeholder="Re: Update Proyek" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">In-Reply-To Message-ID (Opsional)</label>
                                <input type="text" name="in_reply_to" x-model="inReplyTo" placeholder="<msg-id@domain.com>" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Isi Email / Poin Instruksi Balasan</label>
                            <textarea name="body" x-model="body" rows="5" required placeholder="Tulis isi email, atau tulis poin singkat lalu centang 'Susun Balasan dengan AI'..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-xs text-white outline-none focus:border-indigo-400"></textarea>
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

                <!-- Inbox & Sent History -->
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Inbox &amp; Riwayat Email Terkirim</h2>
                    <div class="mt-3 space-y-2.5">
                        @forelse ($messages as $m)
                            @php
                                $replyEmail = $m->direction === 'inbound' ? $m->from_email : $m->to_email;
                            @endphp
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.02] p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold {{ $m->direction === 'inbound' ? 'bg-cyan-500/20 text-cyan-300' : 'bg-indigo-500/20 text-indigo-300' }}">
                                            {{ strtoupper($m->direction) }}
                                        </span>
                                        <span class="truncate font-semibold text-white">{{ $m->subject }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ in_array($m->status, ['sent', 'received'], true) ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                                            {{ strtoupper($m->status) }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="prepareReply(@js($replyEmail), @js($m->subject), @js($m->in_reply_to), @js($m->body))"
                                            class="rounded-lg border border-white/15 bg-white/5 px-2.5 py-1 text-[11px] font-medium text-zinc-200 hover:bg-white/10"
                                        >
                                            Balas
                                        </button>
                                    </div>
                                </div>
                                <p class="mt-1 text-[11px] text-zinc-400">
                                    {{ $m->direction === 'inbound' ? 'From: ' . $m->from_email : 'To: ' . $m->to_email }} &bull; {{ $m->created_at?->diffForHumans() }}
                                </p>
                                <p class="mt-1.5 line-clamp-2 text-[11px] text-zinc-300 whitespace-pre-wrap">{{ $m->body }}</p>
                                @if ($m->error_message)
                                    <p class="mt-1 text-[11px] text-rose-300">{{ $m->error_message }}</p>
                                @endif
                            </div>
                        @empty
                            <p class="py-6 text-center text-xs text-zinc-500">Belum ada email di workspace ini.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
