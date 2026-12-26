<x-app-layout title="Chat AI" header="Hermes Chat AI">
    <div class="grid gap-4 sm:gap-5 lg:grid-cols-12" x-data="hermesChatGptConsole()">
        <!-- ChatGPT-style History Sidebar (Collapsible on Android/Mobile) -->
        <aside class="space-y-4 lg:col-span-3" x-data="{ mobileHistoryOpen: false }">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0b0e15] p-3.5">
                <div class="flex items-center gap-2">
                    <form method="POST" action="{{ route('chat.conversations.store') }}" class="flex-1">
                        @csrf
                        <button
                            type="submit"
                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-white px-3.5 py-2.5 text-xs font-semibold text-zinc-950 transition hover:bg-zinc-200"
                        >
                            <span>+ New Chat</span>
                        </button>
                    </form>
                    <button
                        type="button"
                        @click="mobileHistoryOpen = !mobileHistoryOpen"
                        class="rounded-xl border border-white/[0.1] bg-white/[0.04] px-3 py-2.5 text-xs font-medium text-zinc-200 lg:hidden"
                    >
                        <span x-text="mobileHistoryOpen ? 'Hide' : 'Chats ({{ $conversations->count() }})'"></span>
                    </button>
                </div>

                <div class="mt-3 max-h-[420px] space-y-1 overflow-y-auto" :class="mobileHistoryOpen ? 'block' : 'hidden lg:block'">
                    @forelse ($conversations as $conv)
                        @php $isCurrent = $activeConversation && $activeConversation->id === $conv->id; @endphp
                        <div class="group flex items-center justify-between gap-1.5 rounded-xl px-2.5 py-2 {{ $isCurrent ? 'bg-white/[0.1] text-white' : 'text-zinc-400 hover:bg-white/[0.04] hover:text-zinc-100' }}">
                            <a href="{{ route('chat.show', $conv) }}" class="min-w-0 flex-1 truncate text-xs font-medium">
                                {{ $conv->title }}
                            </a>
                            <form method="POST" action="{{ route('chat.conversations.destroy', $conv) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="opacity-60 transition hover:text-rose-300 group-hover:opacity-100 text-xs" title="Delete">&times;</button>
                            </form>
                        </div>
                    @empty
                        <p class="py-4 text-center text-xs text-zinc-500">Belum ada riwayat chat.</p>
                    @endforelse
                </div>
            </div>

            <!-- Agent Mode Switch Card -->
            <div class="rounded-2xl border border-indigo-400/20 bg-indigo-500/[0.06] p-4">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-500/20 px-2.5 py-0.5 text-[10px] font-semibold text-indigo-200">
                    Autonomous Mode Terpisah
                </span>
                <p class="mt-2 text-xs leading-relaxed text-zinc-300">
                    Halaman <strong>Chat AI</strong> ini khusus percakapan cepat bergaya ChatGPT tanpa tool-loop.
                </p>
                <a href="{{ route('agents.index') }}" class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-indigo-300 hover:text-indigo-200">
                    Jalankan Autonomous Agent (Tools, Email, Drive, Jadwal) &rarr;
                </a>
            </div>

            <!-- Realtime Token Counter -->
            <div class="rounded-2xl border border-white/[0.08] bg-[#0b0e15] p-4">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-white">Token Usage</span>
                    <span class="inline-flex items-center gap-1 text-[10px] text-emerald-300">
                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-400"></span>
                        Live
                    </span>
                </div>
                <dl class="mt-2.5 space-y-1.5 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-zinc-400">Total Tokens</dt>
                        <dd class="font-mono font-semibold text-white" x-text="Number(usageTotals.total_tokens || 0).toLocaleString()"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-zinc-400">Est. Cost</dt>
                        <dd class="font-mono text-cyan-300" x-text="'$' + Number(usageTotals.estimated_cost_usd || 0).toFixed(5)"></dd>
                    </div>
                </dl>
                <a href="{{ route('usage.index') }}" class="mt-2.5 block text-[11px] font-medium text-indigo-300 hover:text-indigo-200">
                    Lihat Grafik Usage &rarr;
                </a>
            </div>
        </aside>

        <!-- ChatGPT-Style Centered Conversation Canvas -->
        <section class="flex min-h-[74dvh] flex-col rounded-2xl border border-white/[0.08] bg-[#0b0e15] lg:col-span-9">
            @if (! $activeConversation)
                <div class="flex flex-1 flex-col items-center justify-center p-8 text-center sm:p-12">
                    <img src="{{ asset('images/qh-favicon.png') }}" alt="Qorvanta Hermes" class="h-14 w-14 rounded-2xl shadow-lg shadow-indigo-500/20" />
                    <h2 class="mt-4 text-xl font-bold text-white">Apa yang bisa Hermes bantu hari ini?</h2>
                    <p class="mt-2 max-w-md text-xs leading-relaxed text-zinc-400">
                        Mulai obrolan AI bergaya ChatGPT untuk menulis, coding, brainstorming, meringkas dokumen, atau tanya jawab instan.
                    </p>
                    <form method="POST" action="{{ route('chat.conversations.store') }}" class="mt-5">
                        @csrf
                        <button type="submit" class="rounded-xl bg-white px-5 py-2.5 text-xs font-semibold text-zinc-950 hover:bg-zinc-200">
                            Mulai Chat Baru
                        </button>
                    </form>
                </div>
            @else
                <!-- ChatGPT Top Model Bar -->
                <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-white/[0.08] px-4 py-3 sm:px-6">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <img src="{{ asset('images/qh-favicon.png') }}" alt="QH" class="h-7 w-7 rounded-lg" />
                        <div class="min-w-0">
                            <h2 class="truncate text-sm font-semibold text-white" x-text="conversationTitle">{{ $activeConversation->title }}</h2>
                            <p class="text-[11px] text-zinc-500">Direct ChatGPT Mode &bull; Short-term history &amp; file context</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            x-model="selectedProviderId"
                            @change="syncSelectedProvider()"
                            class="rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                        >
                            @forelse ($providers as $provider)
                                <option value="{{ $provider->id }}">
                                    {{ $provider->name }} ({{ $provider->driver }})
                                </option>
                            @empty
                                <option value="">No Provider</option>
                            @endforelse
                        </select>

                        <input
                            type="text"
                            x-model="selectedModel"
                            placeholder="Model ID"
                            class="w-36 sm:w-44 rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                        >

                        <button
                            type="button"
                            @click="showKeyDrawer = !showKeyDrawer"
                            class="rounded-xl border border-white/[0.09] bg-white/[0.04] px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-white/[0.08]"
                        >
                            <span x-text="clientKey ? 'Key: ' + window.HermesVault.maskKey(clientKey) : 'API Key'"></span>
                        </button>
                    </div>
                </div>

                <!-- Client Key Drawer -->
                <div x-show="showKeyDrawer" style="display: none;" class="border-b border-white/[0.08] bg-[#07090f] px-4 py-3 sm:px-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <span class="text-xs text-zinc-400">API Key Browser (localStorage):</span>
                        <input
                            type="password"
                            x-model="clientKey"
                            placeholder="sk-... / or-..."
                            class="flex-1 rounded-xl border border-white/[0.09] bg-[#0b0e15] px-3 py-1.5 font-mono text-xs text-zinc-100 outline-none"
                        >
                        <button
                            type="button"
                            @click="saveClientKey()"
                            class="rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500"
                        >
                            Simpan Key
                        </button>
                    </div>
                </div>

                <!-- Conversation Stream -->
                <div id="chat-messages" class="flex-1 overflow-y-auto px-4 py-6 sm:px-8">
                    <div class="mx-auto max-w-3xl space-y-5">
                        <!-- Empty State Starter Prompts -->
                        <div x-show="messages.length === 0" class="py-10 text-center">
                            <img src="{{ asset('images/qh-favicon.png') }}" alt="QH" class="mx-auto h-12 w-12 rounded-2xl shadow-lg shadow-indigo-500/20" />
                            <h3 class="mt-4 text-lg font-semibold text-white">Mau ngobrolin apa hari ini?</h3>
                            <p class="mt-1 text-xs text-zinc-400">Pilih prompt cepat atau tulis pesan langsung di bawah.</p>
                            <div class="mt-6 grid gap-2.5 text-left sm:grid-cols-2">
                                <button type="button" @click="useStarter('Buatkan outline strategi konten dan jadwal kerja mingguan yang efektif.')" class="rounded-2xl border border-white/[0.08] bg-white/[0.02] p-3.5 text-xs text-zinc-300 transition hover:border-white/20 hover:bg-white/[0.05]">
                                    <span class="block font-semibold text-white">Strategi &amp; Produktivitas</span>
                                    <span class="mt-1 block text-[11px] text-zinc-400">Susun jadwal kerja mingguan &amp; prioritas.</span>
                                </button>
                                <button type="button" @click="useStarter('Tolong review dan jelaskan best practice arsitektur Laravel & PostgreSQL untuk skala produksi.')" class="rounded-2xl border border-white/[0.08] bg-white/[0.02] p-3.5 text-xs text-zinc-300 transition hover:border-white/20 hover:bg-white/[0.05]">
                                    <span class="block font-semibold text-white">Coding &amp; Arsitektur</span>
                                    <span class="mt-1 block text-[11px] text-zinc-400">Review code, query database, atau debugging.</span>
                                </button>
                                <button type="button" @click="useStarter('Buatkan draft balasan email profesional untuk klien yang menanyakan progres proyek.')" class="rounded-2xl border border-white/[0.08] bg-white/[0.02] p-3.5 text-xs text-zinc-300 transition hover:border-white/20 hover:bg-white/[0.05]">
                                    <span class="block font-semibold text-white">Draft Email &amp; Komunikasi</span>
                                    <span class="mt-1 block text-[11px] text-zinc-400">Susun balasan email rapi &amp; sopan.</span>
                                </button>
                                <button type="button" @click="useStarter('Ringkas poin-poin penting dari file yang saya lampirkan menjadi daftar tindakan.')" class="rounded-2xl border border-white/[0.08] bg-white/[0.02] p-3.5 text-xs text-zinc-300 transition hover:border-white/20 hover:bg-white/[0.05]">
                                    <span class="block font-semibold text-white">Ringkas Dokumen</span>
                                    <span class="mt-1 block text-[11px] text-zinc-400">Ekstrak inti informasi dari lampiran teks.</span>
                                </button>
                            </div>
                        </div>

                        <template x-for="msg in messages" :key="msg.id || msg.tempId">
                            <div class="flex gap-3" :class="msg.role === 'user' ? 'justify-end' : 'justify-start'">
                                <template x-if="msg.role !== 'user'">
                                    <img src="{{ asset('images/qh-favicon.png') }}" alt="H" class="mt-1 h-7 w-7 shrink-0 rounded-lg" />
                                </template>

                                <div
                                    class="group relative max-w-[88%] rounded-2xl px-4 py-3 text-sm leading-relaxed sm:max-w-[80%]"
                                    :class="msg.role === 'user'
                                        ? 'bg-zinc-800 text-zinc-100 border border-white/[0.08]'
                                        : 'bg-transparent text-zinc-200 px-1 py-1'"
                                >
                                    <div class="whitespace-pre-wrap break-words" x-text="msg.content"></div>
                                    <div class="mt-1.5 flex items-center gap-3 text-[10px] text-zinc-500">
                                        <span x-show="msg.model" x-text="msg.model"></span>
                                        <span x-show="msg.total_tokens" class="font-mono" x-text="msg.total_tokens + ' tok'"></span>
                                        <button
                                            type="button"
                                            x-show="msg.role !== 'user'"
                                            @click="copyText(msg.content)"
                                            class="opacity-70 transition hover:text-zinc-200"
                                        >
                                            Copy
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div x-show="sending" style="display: none;" class="flex items-center gap-3 text-xs text-zinc-400">
                            <img src="{{ asset('images/qh-favicon.png') }}" alt="H" class="h-7 w-7 animate-pulse rounded-lg" />
                            <div class="flex items-center gap-1.5 rounded-2xl border border-white/[0.08] bg-white/[0.03] px-4 py-2.5">
                                <span class="h-2 w-2 animate-bounce rounded-full bg-indigo-400"></span>
                                <span>Mengetik jawaban...</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ChatGPT-Style Floating Rounded Composer -->
                <div class="border-t border-white/[0.08] px-4 py-3 sm:px-8 sm:py-4">
                    <form @submit.prevent="sendMessage()" class="mx-auto max-w-3xl">
                        <div x-show="errorMsg" style="display: none;" class="mb-2.5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs text-rose-200" x-text="errorMsg"></div>

                        @if ($providers->isEmpty())
                            <div class="mb-2.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2 text-xs text-amber-200">
                                Belum ada AI Provider. <a href="{{ route('models.index') }}" class="font-semibold underline">Tambahkan Provider &amp; API Key dulu &rarr;</a>
                            </div>
                        @endif

                        <div class="rounded-2xl border border-white/[0.12] bg-[#121622] p-2.5 shadow-lg shadow-black/40 focus-within:border-indigo-400/50">
                            <textarea
                                x-model="draft"
                                @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage(); }"
                                rows="2"
                                placeholder="Message Qorvanta Hermes... (Enter kirim, Shift+Enter baris baru)"
                                class="w-full resize-none bg-transparent px-2 py-1 text-sm text-zinc-100 placeholder-zinc-500 outline-none"
                            ></textarea>

                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.06] pt-2">
                                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-[11px] text-zinc-400 hover:bg-white/[0.05] hover:text-zinc-200">
                                    <input type="file" x-ref="attachmentInput" class="hidden" @change="attachmentName = $event.target.files[0]?.name || ''">
                                    <span x-text="attachmentName ? 'Lampiran: ' + attachmentName : '+ Lampirkan file konteks'"></span>
                                </label>

                                <div class="flex items-center gap-2">
                                    <span x-show="copiedNotice" style="display: none;" class="text-[11px] text-emerald-300">Disalin!</span>
                                    <button
                                        type="submit"
                                        :disabled="sending || !selectedProviderId || !draft.trim()"
                                        class="inline-flex h-8 items-center gap-1.5 rounded-xl bg-white px-4 text-xs font-semibold text-zinc-950 transition hover:bg-zinc-200 disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <span x-text="sending ? 'Mengirim...' : 'Kirim'"></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            @endif
        </section>
    </div>

    @php
        $providersJson = $providers->map(fn ($p) => [
            'id' => $p->id,
            'driver' => $p->driver,
            'default_model' => $p->default_model,
            'key_storage_mode' => $p->key_storage_mode,
        ])->values();

        $messagesJson = $messages->map(fn ($m) => [
            'id' => $m->id,
            'role' => $m->role,
            'content' => $m->content,
            'model' => $m->model,
            'total_tokens' => $m->total_tokens,
        ])->values();
    @endphp

    <script>
        function hermesChatGptConsole() {
            const providers = @json($providersJson);
            const firstProvider = providers[0] || null;

            return {
                conversationTitle: @json($activeConversation?->title ?? 'New Chat'),
                providers,
                selectedProviderId: firstProvider ? String(firstProvider.id) : '',
                selectedModel: @json($activeConversation?->model ?? '') || (firstProvider ? firstProvider.default_model : ''),
                clientKey: '',
                showKeyDrawer: false,
                messages: @json($messagesJson),
                usageTotals: @json($usageSummary['totals']),
                draft: '',
                attachmentName: '',
                sending: false,
                errorMsg: '',
                copiedNotice: false,

                init() {
                    this.syncSelectedProvider();
                    this.scrollToBottom();
                },

                useStarter(text) {
                    this.draft = text;
                },

                async copyText(text) {
                    try {
                        await navigator.clipboard.writeText(text || '');
                        this.copiedNotice = true;
                        setTimeout(() => { this.copiedNotice = false; }, 1800);
                    } catch {}
                },

                syncSelectedProvider() {
                    if (!this.selectedProviderId) return;
                    const p = this.providers.find((item) => String(item.id) === String(this.selectedProviderId));
                    if (p) {
                        this.selectedModel = p.default_model || this.selectedModel;
                    }
                    this.clientKey = window.HermesVault.getApiKey(this.selectedProviderId);
                },

                saveClientKey() {
                    if (!this.selectedProviderId) return;
                    window.HermesVault.setApiKey(this.selectedProviderId, this.clientKey);
                    this.showKeyDrawer = false;
                },

                scrollToBottom() {
                    this.$nextTick(() => {
                        const el = document.getElementById('chat-messages');
                        if (el) el.scrollTop = el.scrollHeight;
                    });
                },

                async sendMessage() {
                    const text = this.draft.trim();
                    if (!text || this.sending || !this.selectedProviderId) return;

                    this.errorMsg = '';
                    this.sending = true;
                    this.messages.push({
                        tempId: 'u-' + Date.now(),
                        role: 'user',
                        content: text,
                        total_tokens: 0,
                    });
                    this.draft = '';
                    this.scrollToBottom();

                    try {
                        const formData = new FormData();
                        formData.append('message', text);
                        formData.append('provider_id', this.selectedProviderId);
                        formData.append('model', this.selectedModel);
                        if (this.clientKey) {
                            formData.append('client_api_key', this.clientKey);
                        }
                        if (this.$refs.attachmentInput?.files[0]) {
                            formData.append('attachment', this.$refs.attachmentInput.files[0]);
                        }

                        const res = await fetch(@json($activeConversation ? route('chat.send', $activeConversation) : ''), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: formData,
                        });

                        const data = await res.json();
                        if (!res.ok || !data.ok) {
                            this.errorMsg = data.message || 'Gagal mengirim pesan.';
                        } else {
                            this.conversationTitle = data.conversation_title || this.conversationTitle;
                            this.messages.push(data.assistant_message);
                            if (data.usage_totals) {
                                this.usageTotals = data.usage_totals;
                            }
                            if (this.$refs.attachmentInput) {
                                this.$refs.attachmentInput.value = '';
                                this.attachmentName = '';
                            }
                        }
                    } catch (e) {
                        this.errorMsg = 'Koneksi gagal saat menghubungi AI provider.';
                    } finally {
                        this.sending = false;
                        this.scrollToBottom();
                    }
                },
            };
        }
    </script>
</x-app-layout>
