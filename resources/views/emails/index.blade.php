<x-app-layout title="Email Automation" header="Hermes Email &amp; AI Reply">
    <div class="space-y-6" x-data="{
        draftWithAi: false,
        providerId: '{{ $providers->first()?->id ?? '' }}',
        clientKey: '',
        init() {
            this.syncKey();
        },
        syncKey() {
            if (this.providerId && window.HermesVault) {
                this.clientKey = window.HermesVault.getApiKey(this.providerId) || '';
            }
        }
    }">
        @if (! $ready)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-200">
                Tabel <code>email_accounts</code> / <code>email_messages</code> belum ada di PostgreSQL. Silakan klik <strong>Run Pending Migrations</strong> di <a href="{{ route('admin.index') }}" class="underline font-semibold">Admin Panel</a>.
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-12">
            <!-- SMTP Account Setup -->
            <div class="space-y-6 lg:col-span-5">
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Hubungkan Akun Email (SMTP)</h2>
                    <p class="mt-1 text-xs text-zinc-400">
                        Dipakai oleh halaman ini dan tool agent <code>send_email</code> untuk mengirim/membalas email otomatis.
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
                                <label class="mb-1 block text-xs text-zinc-300">Port</label>
                                <input type="number" name="smtp_port" required value="587" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Enkripsi</label>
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
                            Simpan Akun SMTP
                        </button>
                    </form>

                    @if ($accounts->isNotEmpty())
                        <div class="mt-5 space-y-2 border-t border-white/[0.08] pt-4">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-400">Akun Terhubung</h3>
                            @foreach ($accounts as $acc)
                                <div class="flex items-center justify-between rounded-xl border border-white/[0.07] bg-white/[0.02] px-3 py-2 text-xs">
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-white">{{ $acc->label }} &bull; {{ $acc->from_email }}</p>
                                        <p class="truncate font-mono text-[11px] text-zinc-500">{{ $acc->smtp_host }}:{{ $acc->smtp_port }} ({{ strtoupper($acc->smtp_encryption) }})</p>
                                    </div>
                                    <form method="POST" action="{{ route('emails.accounts.destroy', $acc) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-rose-500/25 bg-rose-500/10 px-2.5 py-1 text-[11px] text-rose-200 hover:bg-rose-500/20">Hapus</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Compose / AI Reply Email + Logs -->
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
                                <input type="email" name="to_email" required value="{{ old('to_email') }}" placeholder="client@company.com" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">Subjek</label>
                                <input type="text" name="subject" required value="{{ old('subject') }}" placeholder="Re: Update Proyek" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-zinc-300">In-Reply-To Message-ID (Opsional)</label>
                                <input type="text" name="in_reply_to" value="{{ old('in_reply_to') }}" placeholder="<msg-id@domain.com>" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 font-mono text-xs text-white outline-none focus:border-indigo-400">
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs text-zinc-300">Isi Email / Poin Instruksi Balasan</label>
                            <textarea name="body" rows="5" required placeholder="Tulis isi email, atau tulis poin singkat lalu centang 'Susun Balasan dengan AI'..." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-xs text-white outline-none focus:border-indigo-400">{{ old('body') }}</textarea>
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

                <!-- Sent & Reply History -->
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-5">
                    <h2 class="text-sm font-semibold text-white">Riwayat Email Keluar &amp; Balasan</h2>
                    <div class="mt-3 space-y-2.5">
                        @forelse ($messages as $m)
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.02] p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold text-white">{{ $m->subject }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $m->status === 'sent' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                                        {{ strtoupper($m->status) }}
                                    </span>
                                </div>
                                <p class="mt-1 text-[11px] text-zinc-400">To: {{ $m->to_email }} &bull; {{ $m->created_at?->diffForHumans() }}</p>
                                <p class="mt-1.5 line-clamp-2 text-[11px] text-zinc-300 whitespace-pre-wrap">{{ $m->body }}</p>
                                @if ($m->error_message)
                                    <p class="mt-1 text-[11px] text-rose-300">{{ $m->error_message }}</p>
                                @endif
                            </div>
                        @empty
                            <p class="py-6 text-center text-xs text-zinc-500">Belum ada email dikirim dari workspace ini.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
