<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#07080d">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/hermes-icon.svg') }}">
    <title>{{ $title ?? 'Hermes — Personal AI Agent Platform' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#07080d] text-zinc-100">
    <div class="relative min-h-screen overflow-hidden hermes-grid-bg">
        <!-- Ambient Radial Glows -->
        <div class="pointer-events-none absolute -left-32 top-0 h-[480px] w-[480px] rounded-full bg-indigo-600/15 blur-[120px]"></div>
        <div class="pointer-events-none absolute -right-24 bottom-0 h-[420px] w-[420px] rounded-full bg-cyan-500/10 blur-[120px]"></div>

        <div class="relative mx-auto flex min-h-screen max-w-6xl items-center px-4 py-10 sm:px-6 lg:px-8">
            <div class="grid w-full items-center gap-10 lg:grid-cols-12 lg:gap-12">
                <!-- Left Brand & Platform Overview (Desktop) -->
                <div class="hidden space-y-8 lg:col-span-5 lg:block">
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-3.5 group">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl border border-indigo-400/30 bg-gradient-to-br from-indigo-500/25 to-cyan-500/15 text-lg font-bold text-indigo-200 shadow-lg shadow-indigo-950/50 transition group-hover:border-indigo-400/50">
                            H
                        </span>
                        <div>
                            <span class="block text-lg font-semibold tracking-tight text-white">Hermes</span>
                            <span class="block text-xs text-zinc-400">Personal AI Agent Platform</span>
                        </div>
                    </a>

                    <div class="space-y-4">
                        <div class="inline-flex items-center gap-2 rounded-full border border-indigo-400/20 bg-indigo-500/10 px-3 py-1 text-xs font-medium text-indigo-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            Autonomous Workspace Architecture
                        </div>
                        <h1 class="text-3xl font-semibold leading-tight tracking-tight text-white">
                            One isolated command center for your AI agents, memory, and tools.
                        </h1>
                        <p class="text-sm leading-relaxed text-zinc-400">
                            Built for multi-provider orchestration, strict workspace boundaries, encrypted provider credentials, and auditable execution.
                        </p>
                    </div>

                    <div class="space-y-3 border-t border-white/[0.08] pt-6">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-white/[0.08] bg-zinc-900/80 text-indigo-300">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                            </span>
                            <div>
                                <p class="text-xs font-medium text-zinc-200">Workspace &amp; Schema Isolation</p>
                                <p class="text-xs text-zinc-500">Strict per-user ownership backed by dedicated PostgreSQL schema boundaries.</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-white/[0.08] bg-zinc-900/80 text-cyan-300">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                            </span>
                            <div>
                                <p class="text-xs font-medium text-zinc-200">Modular Agent Engine</p>
                                <p class="text-xs text-zinc-500">Multi-step planning, governed tools, short &amp; long-term memory ready.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Auth Card -->
                <div class="mx-auto w-full max-w-md lg:col-span-7 lg:max-w-lg">
                    <div class="mb-7 text-center lg:hidden">
                        <a href="{{ route('home') }}" class="inline-flex flex-col items-center">
                            <span class="mb-3 flex h-11 w-11 items-center justify-center rounded-xl border border-indigo-400/30 bg-gradient-to-br from-indigo-500/25 to-cyan-500/15 text-lg font-bold text-indigo-200">
                                H
                            </span>
                            <span class="text-xl font-semibold tracking-tight text-white">Hermes</span>
                            <span class="mt-0.5 text-xs text-zinc-400">Your Personal AI Agent Platform</span>
                        </a>
                    </div>

                    <div class="rounded-2xl border border-white/[0.09] bg-[#0d1017]/90 p-6 shadow-2xl shadow-black/70 backdrop-blur-xl sm:p-8">
                        @if (!empty($globalAnnouncement['enabled']) && !empty($globalAnnouncement['message']))
                            @php
                                $annLevel = $globalAnnouncement['level'] ?? 'info';
                                $annStyle = $annLevel === 'urgent'
                                    ? 'border-rose-500/40 bg-rose-500/15 text-rose-100'
                                    : ($annLevel === 'warning'
                                        ? 'border-amber-500/40 bg-amber-500/15 text-amber-100'
                                        : 'border-indigo-400/35 bg-indigo-500/15 text-indigo-100');
                            @endphp
                            <div class="mb-5 rounded-xl border px-4 py-3 text-xs {{ $annStyle }}">
                                <div class="font-semibold">{{ $globalAnnouncement['title'] ?: 'Pengumuman Global' }}</div>
                                <p class="mt-0.5 leading-relaxed opacity-90">{{ $globalAnnouncement['message'] }}</p>
                            </div>
                        @endif
                        <div id="house-key-banner" class="hidden mb-5 items-center justify-between gap-3 rounded-xl border border-indigo-400/30 bg-indigo-500/10 px-4 py-3 text-xs text-indigo-200">
                            <span class="flex items-center gap-2">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-indigo-400"></span>
                                <span id="house-key-status">House Key JWT terdeteksi — membuka workspace otomatis...</span>
                            </span>
                            <button type="button" id="house-key-clear" class="text-[11px] font-medium text-indigo-300 underline hover:text-white">Hapus Kunci</button>
                        </div>
                        {{ $slot }}
                    </div>

                    <p class="mt-5 text-center text-[11px] text-zinc-500">
                        Protected by encrypted sessions, CSRF verification &amp; security audit logging.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const JWT_KEY = 'hermes_house_key_jwt';
            const manualLogout = @json((bool) session('hermes_manual_logout', false));
            if (manualLogout) {
                localStorage.removeItem(JWT_KEY);
            }

            const storedJwt = localStorage.getItem(JWT_KEY);
            const banner = document.getElementById('house-key-banner');
            const statusText = document.getElementById('house-key-status');
            const clearBtn = document.getElementById('house-key-clear');

            clearBtn?.addEventListener('click', () => {
                localStorage.removeItem(JWT_KEY);
                banner?.classList.add('hidden');
            });

            if (storedJwt && !manualLogout && window.location.pathname.endsWith('/login')) {
                banner?.classList.remove('hidden');
                banner?.classList.add('flex');
                fetch(@json(route('auth.jwt-login')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ jwt: storedJwt }),
                })
                .then((res) => res.json().then((data) => ({ ok: res.ok, data })))
                .then(({ ok, data }) => {
                    if (ok && data.authenticated && data.redirect) {
                        window.location.href = data.redirect;
                    } else {
                        localStorage.removeItem(JWT_KEY);
                        if (statusText) statusText.textContent = 'House Key kedaluwarsa atau dicabut. Silakan login ulang.';
                        setTimeout(() => banner?.classList.add('hidden'), 3500);
                    }
                })
                .catch(() => {
                    banner?.classList.add('hidden');
                });
            }
        })();

        document.addEventListener('click', (event) => {
            const toggle = event.target.closest('[data-password-toggle]');
            if (!toggle) return;
            const input = document.getElementById(toggle.getAttribute('data-password-toggle'));
            if (!input) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            toggle.querySelector('[data-eye-open]')?.classList.toggle('hidden', isHidden);
            toggle.querySelector('[data-eye-closed]')?.classList.toggle('hidden', !isHidden);
        });

        document.querySelectorAll('form[data-submit-lock]').forEach((form) => {
            form.addEventListener('submit', () => {
                const btn = form.querySelector('button[type="submit"]');
                if (!btn) return;
                btn.disabled = true;
                btn.classList.add('opacity-75', 'cursor-wait');
                const label = btn.querySelector('[data-btn-label]');
                if (label && btn.dataset.loadingText) {
                    label.textContent = btn.dataset.loadingText;
                }
            });
        });
    </script>
</body>
</html>
