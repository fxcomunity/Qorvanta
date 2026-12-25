<x-app-layout title="Model Providers" header="AI Model Providers &amp; Client Key Vault">
    <div class="grid gap-6 lg:grid-cols-3" x-data="modelProviderManager()">
        <!-- Add Provider Form -->
        <section class="h-fit rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6 lg:col-span-1">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-white">Add AI Provider</h2>
                    <p class="mt-0.5 text-xs text-zinc-400">Search any AI provider or custom endpoint.</p>
                </div>
                <span class="rounded-full border border-emerald-500/25 bg-emerald-500/10 px-2.5 py-0.5 text-[10px] font-medium text-emerald-300">
                    Client Vault Ready
                </span>
            </div>

            @unless ($clientColumnsReady)
                <div class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                    Migrasi database terbaru belum dijalankan. Jalankan <code class="font-mono">php artisan migrate --force</code> di server agar metadata client-key tersimpan penuh.
                </div>
            @endunless

            <form
                method="POST"
                action="{{ route('models.store') }}"
                class="mt-5 space-y-4"
                @submit.prevent="submitProviderForm($el)"
            >
                @csrf
                <input type="hidden" name="driver" x-model="driver">
                <input type="hidden" name="key_fingerprint" x-model="keyFingerprint">
                <input type="hidden" name="key_hint" x-model="keyHint">

                <!-- Searchable Provider / Driver Picker -->
                <div class="relative" @click.outside="pickerOpen = false">
                    <label class="mb-1.5 block text-xs font-medium text-zinc-300">
                        Driver / Provider Search
                    </label>
                    <div class="relative">
                        <input
                            type="text"
                            x-model="providerQuery"
                            @focus="pickerOpen = true"
                            @input.debounce.150ms="filterProviders()"
                            placeholder="Cari: 100milion, openrouter, gemini, deepseek, groq..."
                            class="w-full rounded-xl border border-white/[0.1] bg-[#07080d] py-2 pl-3.5 pr-9 text-xs text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"
                        >
                        <button
                            type="button"
                            @click="pickerOpen = !pickerOpen"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-zinc-500 hover:text-zinc-300"
                            aria-label="Toggle provider list"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 1010.5 18a7.5 7.5 0 006.15-3.35z" />
                            </svg>
                        </button>
                    </div>

                    <div class="mt-1.5 flex items-center justify-between text-[11px] text-zinc-500">
                        <span>Protocol: <code class="text-indigo-300" x-text="driver"></code></span>
                        <span class="truncate max-w-[180px]" x-text="selectedPresetName"></span>
                    </div>

                    <!-- Searchable Dropdown -->
                    <div
                        x-show="pickerOpen"
                        style="display: none;"
                        class="absolute left-0 right-0 z-40 mt-1.5 max-h-72 overflow-y-auto rounded-2xl border border-white/[0.12] bg-[#0f131f] p-1.5 shadow-2xl shadow-black/80"
                    >
                        <template x-for="item in filteredProviders" :key="item.id">
                            <button
                                type="button"
                                @click="selectPreset(item)"
                                class="flex w-full flex-col rounded-xl px-3 py-2 text-left transition hover:bg-indigo-500/15"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-white" x-text="item.name"></span>
                                    <span class="rounded bg-white/[0.06] px-1.5 py-0.5 font-mono text-[10px] uppercase text-indigo-300" x-text="item.driver"></span>
                                </div>
                                <span class="mt-0.5 truncate font-mono text-[10px] text-zinc-400" x-text="item.base_url"></span>
                                <span class="mt-0.5 text-[10px] text-zinc-500" x-text="item.description"></span>
                            </button>
                        </template>

                        <div x-show="providerQuery.trim().length >= 2" class="mt-1 border-t border-white/[0.08] pt-1">
                            <button
                                type="button"
                                @click="searchOnlineProviders()"
                                class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-[11px] font-medium text-cyan-300 hover:bg-cyan-500/10"
                            >
                                <span x-text="searchingWeb ? 'Mencari provider...' : 'Search / Gunakan custom provider: ' + providerQuery.trim()"></span>
                                <span>&rarr;</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-zinc-300">Provider Label</label>
                    <input
                        name="name"
                        type="text"
                        x-model="name"
                        required
                        placeholder="e.g. 100MilionSeek / OpenRouter"
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-sm text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"
                    >
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-zinc-300">Base URL</label>
                    <input
                        name="base_url"
                        type="url"
                        x-model="baseUrl"
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                    >
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-zinc-300">Default Model</label>
                    <input
                        name="default_model"
                        type="text"
                        x-model="defaultModel"
                        required
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                    >
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-zinc-300">API Key Storage Mode</label>
                    <select
                        name="key_storage_mode"
                        x-model="storageMode"
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                    >
                        <option value="client">Client-Side Only (Recommended — Stored in Browser)</option>
                        <option value="server">Encrypted Server Vault (Laravel Crypt)</option>
                    </select>
                    <p class="mt-1.5 text-[11px] leading-relaxed text-zinc-500" x-show="storageMode === 'client'">
                        API key disimpan lokal di <code class="text-zinc-300">localStorage</code> browser Anda dan tidak pernah disimpan di database server. Hanya fingerprint SHA-256 yang dicatat untuk pelacakan token usage realtime.
                    </p>
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-zinc-300">API Key</label>
                    <input
                        type="password"
                        x-model="rawApiKey"
                        :name="storageMode === 'server' ? 'api_key' : ''"
                        placeholder="sk-..."
                        autocomplete="off"
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3.5 py-2 font-mono text-xs text-zinc-100 placeholder-zinc-500 outline-none focus:border-indigo-400/70"
                    >
                </div>

                <label class="flex items-center gap-2 text-xs text-zinc-400">
                    <input type="checkbox" name="is_default" value="1" class="rounded border-white/15 bg-[#07080d] text-indigo-500">
                    Set as default provider for Chat &amp; Agent
                </label>

                <button
                    type="submit"
                    class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2.5 text-xs font-semibold text-white shadow-lg shadow-indigo-950/40 transition hover:from-indigo-500 hover:to-indigo-400"
                >
                    Save Provider
                </button>
            </form>
        </section>

        <!-- Configured Providers List -->
        <section class="space-y-4 lg:col-span-2">
            @forelse ($providers as $provider)
                <div
                    class="rounded-2xl border {{ $provider->is_default ? 'border-indigo-400/35 bg-[#101524]/90' : 'border-white/[0.08] bg-[#0d1017]/80' }} p-5"
                    x-data="{
                        localKey: '',
                        statusMsg: '',
                        statusOk: null,
                        testing: false,
                        init() {
                            this.localKey = window.HermesVault.getApiKey({{ $provider->id }});
                            const pending = localStorage.getItem('hermes_pending_client_key');
                            if (pending && '{{ $provider->key_storage_mode ?? 'client' }}' === 'client' && !this.localKey) {
                                try {
                                    const parsed = JSON.parse(pending);
                                    if (parsed.hint === '{{ $provider->key_hint }}' || parsed.driver === '{{ $provider->driver }}') {
                                        window.HermesVault.setApiKey({{ $provider->id }}, parsed.key);
                                        this.localKey = parsed.key;
                                        localStorage.removeItem('hermes_pending_client_key');
                                    }
                                } catch {}
                            }
                        },
                        saveClientKey() {
                            window.HermesVault.setApiKey({{ $provider->id }}, this.localKey);
                            this.statusOk = true;
                            this.statusMsg = this.localKey ? 'API key saved locally in this browser.' : 'Client API key cleared from browser.';
                        },
                        async testConn() {
                            this.testing = true;
                            this.statusMsg = '';
                            try {
                                const res = await fetch('{{ route('models.test', $provider) }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    },
                                    body: JSON.stringify({ client_api_key: this.localKey || null }),
                                });
                                const data = await res.json();
                                this.statusOk = !!data.ok;
                                this.statusMsg = data.message + (data.models?.length ? ' (' + data.models.length + ' models)' : '');
                            } catch (e) {
                                this.statusOk = false;
                                this.statusMsg = 'Connection test failed.';
                            } finally {
                                this.testing = false;
                            }
                        }
                    }"
                >
                    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base font-semibold text-white">{{ $provider->name }}</h3>
                                <span class="rounded-md border border-white/[0.08] bg-white/[0.04] px-2 py-0.5 font-mono text-[11px] uppercase text-zinc-300">
                                    {{ $provider->driver }}
                                </span>
                                @if ($provider->is_default)
                                    <span class="rounded-full bg-indigo-500/15 px-2.5 py-0.5 text-[11px] font-medium text-indigo-300">Default</span>
                                @endif
                                <span class="rounded-full {{ ($provider->key_storage_mode ?? 'client') === 'client' ? 'bg-cyan-500/15 text-cyan-300' : 'bg-amber-500/15 text-amber-300' }} px-2.5 py-0.5 text-[11px]">
                                    {{ ($provider->key_storage_mode ?? 'client') === 'client' ? 'Client-Side Key' : 'Encrypted Server Key' }}
                                </span>
                            </div>

                            <div class="mt-2 space-y-1 text-xs text-zinc-400">
                                <div>Model: <code class="text-zinc-200">{{ $provider->default_model }}</code> · Base: <code class="text-zinc-400">{{ $provider->base_url }}</code></div>
                                @if ($provider->key_hint)
                                    <div>Key Hint: <code class="text-emerald-300">{{ $provider->key_hint }}</code></div>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="testConn()"
                                :disabled="testing"
                                class="rounded-xl border border-white/[0.1] bg-white/[0.05] px-3 py-1.5 text-xs font-medium text-zinc-200 transition hover:bg-white/[0.1]"
                            >
                                <span x-text="testing ? 'Testing...' : 'Test & Sync Models'"></span>
                            </button>

                            @unless ($provider->is_default)
                                <form method="POST" action="{{ route('models.default', $provider) }}">
                                    @csrf
                                    <button type="submit" class="rounded-xl border border-indigo-400/30 bg-indigo-500/10 px-3 py-1.5 text-xs font-medium text-indigo-300 hover:bg-indigo-500/20">
                                        Set Default
                                    </button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('models.destroy', $provider) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20">
                                    Remove
                                </button>
                            </form>
                        </div>
                    </div>

                    @if (($provider->key_storage_mode ?? 'client') === 'client')
                        <div class="mt-4 flex flex-col gap-2 border-t border-white/[0.07] pt-3 sm:flex-row sm:items-center">
                            <input
                                type="password"
                                x-model="localKey"
                                placeholder="Paste client-side API key for this browser..."
                                class="flex-1 rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-1.5 font-mono text-xs text-zinc-100 outline-none focus:border-indigo-400/70"
                            >
                            <button
                                type="button"
                                @click="saveClientKey()"
                                class="rounded-xl bg-zinc-800 px-3.5 py-1.5 text-xs font-medium text-zinc-100 hover:bg-zinc-700"
                            >
                                Save to Browser
                            </button>
                        </div>
                    @endif

                    <p
                        x-show="statusMsg"
                        style="display: none;"
                        class="mt-2.5 text-xs"
                        :class="statusOk ? 'text-emerald-300' : 'text-rose-300'"
                        x-text="statusMsg"
                    ></p>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-white/[0.12] bg-[#0d1017]/50 p-10 text-center">
                    <h3 class="text-sm font-semibold text-white">No AI Providers Configured</h3>
                    <p class="mt-1 text-xs text-zinc-400">Ketik nama provider (mis. <code class="text-zinc-200">100milion</code>, <code class="text-zinc-200">openrouter</code>, <code class="text-zinc-200">gemini</code>, <code class="text-zinc-200">deepseek</code>) di sebelah kiri. API key Anda disimpan aman di browser.</p>
                </div>
            @endforelse
        </section>
    </div>

    <script>
        function modelProviderManager() {
            const catalog = @json($providerCatalog);
            const first = catalog[0];

            return {
                catalog,
                filteredProviders: catalog,
                pickerOpen: false,
                searchingWeb: false,
                providerQuery: first.name,
                selectedPresetName: first.name,
                name: first.name,
                driver: first.driver,
                baseUrl: first.base_url,
                defaultModel: first.default_model,
                storageMode: 'client',
                rawApiKey: '',
                keyFingerprint: '',
                keyHint: '',

                filterProviders() {
                    this.pickerOpen = true;
                    const q = this.providerQuery.trim().toLowerCase();
                    if (!q) {
                        this.filteredProviders = this.catalog;
                        return;
                    }
                    this.filteredProviders = this.catalog.filter((item) => {
                        const hay = [
                            item.id,
                            item.name,
                            item.base_url,
                            item.driver,
                            item.description,
                            ...(item.keywords || []),
                        ].join(' ').toLowerCase();
                        return hay.includes(q);
                    });
                },

                selectPreset(item) {
                    this.providerQuery = item.name;
                    this.selectedPresetName = item.name;
                    this.name = item.name;
                    this.driver = item.driver;
                    this.baseUrl = item.base_url;
                    this.defaultModel = item.default_model;
                    this.pickerOpen = false;
                },

                async searchOnlineProviders() {
                    const q = this.providerQuery.trim();
                    if (!q) return;
                    this.searchingWeb = true;
                    try {
                        const url = @json(route('models.search-providers')) + '?web=1&q=' + encodeURIComponent(q);
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        if (Array.isArray(data.results) && data.results.length > 0) {
                            this.filteredProviders = data.results;
                            if (data.results.length === 1) {
                                this.selectPreset(data.results[0]);
                            }
                        }
                    } catch {} finally {
                        this.searchingWeb = false;
                    }
                },

                async submitProviderForm(form) {
                    if (this.rawApiKey.trim() !== '') {
                        this.keyHint = window.HermesVault.maskKey(this.rawApiKey);
                        this.keyFingerprint = await window.HermesVault.sha256Hex(this.rawApiKey);
                        if (this.storageMode === 'client') {
                            localStorage.setItem('hermes_pending_client_key', JSON.stringify({
                                driver: this.driver,
                                hint: this.keyHint,
                                key: this.rawApiKey.trim(),
                            }));
                        }
                    }
                    this.$nextTick(() => form.submit());
                },
            };
        }
    </script>
</x-app-layout>
