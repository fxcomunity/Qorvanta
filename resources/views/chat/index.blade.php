<x-app-layout title="AI Chat &amp; Agent" header="Hermes AI Agent Console">
    <div class="grid gap-4 sm:gap-6 lg:grid-cols-12" x-data="hermesChatConsole()">
        <!-- Conversations Sidebar (Collapsible on Android/Mobile) -->
        <aside class="space-y-4 lg:col-span-3" x-data="{ mobileSessionsOpen: false }">
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-4">
                <div class="flex items-center gap-2">
                    <form method="POST" action="{{ route('chat.conversations.store') }}" class="flex-1">
                        @csrf
                        <button
                            type="submit"
                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-3.5 py-2 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400"
                        >
                            <span>+ New Agent Session</span>
                        </button>
                    </form>
                    <button
                        type="button"
                        @click="mobileSessionsOpen = !mobileSessionsOpen"
                        class="rounded-xl border border-white/[0.1] bg-white/[0.04] px-3 py-2 text-xs font-medium text-zinc-200 lg:hidden"
                    >
                        <span x-text="mobileSessionsOpen ? 'Hide' : 'Sessions ({{ $conversations->count() }})'"></span>
                    </button>
                </div>

                <div class="mt-4 space-y-1 max-h-[380px] overflow-y-auto" :class="mobileSessionsOpen ? 'block' : 'hidden lg:block'">
                    @forelse ($conversations as $conv)
                        @php $isCurrent = $activeConversation && $activeConversation->id === $conv->id; @endphp
                        <div class="group flex items-center justify-between gap-1 rounded-xl px-2.5 py-2 {{ $isCurrent ? 'bg-indigo-500/15 text-indigo-200 ring-1 ring-inset ring-indigo-400/25' : 'text-zinc-400 hover:bg-white/[0.04] hover:text-zinc-100' }}">
                            <a href="{{ route('chat.show', $conv) }}" class="min-w-0 flex-1 truncate text-xs font-medium">
                                {{ $conv->title }}
                            </a>
                            <form method="POST" action="{{ route('chat.conversations.destroy', $conv) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="opacity-0 transition group-hover:opacity-100 text-[11px] text-zinc-500 hover:text-rose-300" title="Delete">&times;</button>
                            </form>
                        </div>
                    @empty
                        <p class="py-4 text-center text-xs text-zinc-500">No conversations yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Realtime Token Usage Widget -->
            <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-4">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-white">Realtime Token Usage</span>
                    <span class="inline-flex items-center gap-1 text-[10px] text-emerald-300">
                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-400"></span>
                        Live
                    </span>
                </div>
                <dl class="mt-3 space-y-2 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-zinc-400">Total Tokens</dt>
                        <dd class="font-mono font-semibold text-white" x-text="Number(usageTotals.total_tokens || 0).toLocaleString()"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-zinc-400">Requests</dt>
                        <dd class="font-mono text-zinc-200" x-text="usageTotals.requests_count || 0"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-zinc-400">Est. Cost</dt>
                        <dd class="font-mono text-cyan-300" x-text="'$' + Number(usageTotals.estimated_cost_usd || 0).toFixed(5)"></dd>
                    </div>
                </dl>
                <a href="{{ route('usage.index') }}" class="mt-3 block text-[11px] font-medium text-indigo-300 hover:text-indigo-200">
                    Detailed usage by API Key &rarr;
                </a>
            </div>
        </aside>

        <!-- Main Chat & Agent Activity Area -->
        <section class="flex flex-col rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 lg:col-span-9">
            @if (! $activeConversation)
                <div class="flex flex-1 flex-col items-center justify-center p-12 text-center">
                    <div class="flex h-12 w-12 items-center justify-center rounded-2xl border border-indigo-400/25 bg-indigo-500/15 text-lg font-bold text-indigo-300">H</div>
                    <h2 class="mt-4 text-lg font-semibold text-white">Start your Hermes Agent Session</h2>
                    <p class="mt-1.5 max-w-md text-xs leading-relaxed text-zinc-400">
                        Create a session to converse with your AI agent using active Skills, Tools, Workspace Memory, and your client-side API key.
                    </p>
                    <form method="POST" action="{{ route('chat.conversations.store') }}" class="mt-5">
                        @csrf
                        <button type="submit" class="rounded-xl bg-indigo-600 px-5 py-2.5 text-xs font-semibold text-white hover:bg-indigo-500">
                            Create First Session
                        </button>
                    </form>
                </div>
            @else
                <!-- Chat Top Controls -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/[0.08] px-5 py-3.5">
                    <div>
                        <h2 class="text-sm font-semibold text-white" x-text="conversationTitle">{{ $activeConversation->title }}</h2>
                        <p class="text-[11px] text-zinc-400">
                            AgentLoop with Tool Calling, Memory &amp; Active Skills
                        </p>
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
                                <option value="">No Provider Configured</option>
                            @endforelse
                        </select>

                        <input
                            type="text"
                            x-model="selectedModel"
                            placeholder="Model ID"
                            class="w-full sm:w-44 rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                        >

                        <button
                            type="button"
                            @click="showKeyDrawer = !showKeyDrawer"
                            class="rounded-xl border border-white/[0.09] bg-white/[0.04] px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-white/[0.08]"
                        >
                            <span x-text="clientKey ? 'Key: ' + window.HermesVault.maskKey(clientKey) : 'Set Client Key'"></span>
                        </button>
                    </div>
                </div>

                <!-- Client API Key Inline Drawer -->
                <div x-show="showKeyDrawer" style="display: none;" class="border-b border-white/[0.08] bg-[#090b11] px-5 py-3">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <span class="text-xs text-zinc-400">Browser API Key (saved only in localStorage):</span>
                        <input
                            type="password"
                            x-model="clientKey"
                            placeholder="sk-... / or-..."
                            class="flex-1 rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 font-mono text-xs text-zinc-100 outline-none"
                        >
                        <button
                            type="button"
                            @click="saveClientKey()"
                            class="rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500"
                        >
                            Save Key
                        </button>
                    </div>
                </div>

                <!-- Messages Thread -->
                <div id="chat-messages" class="flex-1 space-y-4 overflow-y-auto p-5 max-h-[520px]">
                    <template x-for="msg in messages" :key="msg.id || msg.tempId">
                        <div class="flex" :class="msg.role === 'user' ? 'justify-end' : 'justify-start'">
                            <div
                                class="max-w-3xl rounded-2xl px-4 py-3 text-sm leading-relaxed"
                                :class="msg.role === 'user'
                                    ? 'bg-indigo-600/25 border border-indigo-400/30 text-zinc-100'
                                    : 'bg-white/[0.04] border border-white/[0.08] text-zinc-200'"
                            >
                                <div class="mb-1 flex items-center justify-between gap-4 text-[10px] uppercase tracking-wider text-zinc-400">
                                    <span x-text="msg.role === 'user' ? 'You' : 'Hermes Agent'"></span>
                                    <span x-show="msg.total_tokens" class="font-mono text-zinc-500" x-text="msg.total_tokens + ' tok'"></span>
                                </div>
                                <div class="whitespace-pre-wrap break-words" x-text="msg.content"></div>
                            </div>
                        </div>
                    </template>

                    <div x-show="sending" style="display: none;" class="flex items-center gap-2.5 rounded-xl border border-indigo-400/25 bg-indigo-500/10 px-4 py-3 text-xs text-indigo-200">
                        <span class="h-2 w-2 animate-ping rounded-full bg-indigo-400"></span>
                        <span>Hermes AgentLoop sedang merencanakan langkah, memanggil tools, dan menyusun jawaban...</span>
                    </div>
                </div>

                <!-- Latest Agent Activity Trace -->
                <div x-show="lastSteps.length > 0" style="display: none;" class="border-t border-white/[0.07] bg-[#0a0d14] px-5 py-3">
                    <div class="mb-1.5 text-[10px] font-semibold uppercase tracking-widest text-zinc-500">Latest Agent Execution Trace</div>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="step in lastSteps" :key="step.step_number">
                            <span class="inline-flex items-center gap-1.5 rounded-lg border border-white/[0.08] bg-white/[0.03] px-2.5 py-1 text-[11px] text-zinc-300">
                                <span class="h-1.5 w-1.5 rounded-full" :class="step.status === 'completed' ? 'bg-emerald-400' : 'bg-rose-400'"></span>
                                <span x-text="step.title"></span>
                            </span>
                        </template>
                    </div>
                </div>

                <!-- Composer -->
                <form @submit.prevent="sendMessage()" class="border-t border-white/[0.08] p-4">
                    <div x-show="errorMsg" style="display: none;" class="mb-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs text-rose-200" x-text="errorMsg"></div>

                    @if ($providers->isEmpty())
                        <div class="mb-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2 text-xs text-amber-200">
                            Belum ada AI Provider. <a href="{{ route('models.index') }}" class="underline font-semibold">Tambahkan API Key &amp; Provider terlebih dahulu &rarr;</a>
                        </div>
                    @endif

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="flex-1 space-y-2">
                            <textarea
                                x-model="draft"
                                @keydown.ctrl.enter.prevent="sendMessage()"
                                rows="2"
                                placeholder="Berikan instruksi ke Hermes Agent... (Ctrl+Enter untuk kirim)"
                                class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"
                            ></textarea>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-zinc-500">
                                <label class="cursor-pointer hover:text-zinc-300">
                                    <input type="file" x-ref="attachmentInput" class="hidden" @change="attachmentName = $event.target.files[0]?.name || ''">
                                    <span x-text="attachmentName ? 'Attached: ' + attachmentName : '+ Attach context file (.txt, .md, .json, .php...)'"></span>
                                </label>
                                <span>Built-in tools &amp; active skills attached automatically</span>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="sending || !selectedProviderId"
                            class="rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-5 py-3 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span x-text="sending ? 'Running...' : 'Send to Agent'"></span>
                        </button>
                    </div>
                </form>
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
            'total_tokens' => $m->total_tokens,
        ])->values();

        $stepsJson = $latestRun
            ? $latestRun->steps->map(fn ($s) => [
                'step_number' => $s->step_number,
                'type' => $s->type,
                'status' => $s->status,
                'title' => $s->title,
            ])->values()
            : collect();
    @endphp

    <script>
        function hermesChatConsole() {
            const providers = @json($providersJson);
            const firstProvider = providers[0] || null;

            return {
                conversationTitle: @json($activeConversation?->title ?? 'New Agent Session'),
                providers,
                selectedProviderId: firstProvider ? String(firstProvider.id) : '',
                selectedModel: @json($activeConversation?->model ?? '') || (firstProvider ? firstProvider.default_model : ''),
                clientKey: '',
                showKeyDrawer: false,
                messages: @json($messagesJson),
                lastSteps: @json($stepsJson),
                usageTotals: @json($usageSummary['totals']),
                draft: '',
                attachmentName: '',
                sending: false,
                errorMsg: '',

                init() {
                    this.syncSelectedProvider();
                    this.scrollToBottom();
                },

                syncSelectedProvider() {
                    if (!this.selectedProviderId) return;
                    const p = this.providers.find((item) => String(item.id) === String(this.selectedProviderId));
                    if (p && !this.selectedModel) {
                        this.selectedModel = p.default_model || '';
                    } else if (p) {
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
                            this.errorMsg = data.message || 'Agent request failed.';
                        } else {
                            this.conversationTitle = data.conversation_title || this.conversationTitle;
                            this.messages.push(data.assistant_message);
                            this.lastSteps = data.agent_run?.steps || [];
                            if (data.usage_totals) {
                                this.usageTotals = data.usage_totals;
                            }
                            if (this.$refs.attachmentInput) {
                                this.$refs.attachmentInput.value = '';
                                this.attachmentName = '';
                            }
                        }
                    } catch (e) {
                        this.errorMsg = 'Network error while communicating with Hermes Agent.';
                    } finally {
                        this.sending = false;
                        this.scrollToBottom();
                    }
                },
            };
        }
    </script>
</x-app-layout>
