<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#07080d">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-seo-meta :title="($title ?? 'Hermes') . ' — Qorvanta Hermes'" robots="noindex, nofollow" />
    <title>{{ $title ?? 'Hermes' }} — Qorvanta Hermes</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="{{ request()->routeIs('chat.*') ? 'h-[100dvh] overflow-hidden' : 'min-h-[100dvh] overflow-x-hidden' }} bg-[#07080d] text-zinc-100" x-data="{ mobileNavOpen: false }" @keydown.escape.window="mobileNavOpen = false">
    @php
        $navItems = collect(config('hermes.navigation', []));
        $hasAutomationIntegrations = $installedAutomationTools->contains('send_email')
            || $installedAutomationTools->contains('backup_to_drive')
            || $installedAutomationTools->contains(fn ($toolName) => str_starts_with($toolName, 'mcp_'))
            || $pendingAgentApprovalsAvailable
            || $whatsappAvailable;
        $navItems = $navItems->reject(function ($item) use ($automationAvailable, $hasAutomationIntegrations, $installedAutomationTools, $whatsappAvailable): bool {
            if (! $automationAvailable && in_array($item['key'], ['agents', 'tasks'], true)) {
                return true;
            }

            if ($item['key'] === 'emails' && ! $installedAutomationTools->contains('send_email')) {
                return true;
            }

            if ($item['key'] === 'backups' && ! $installedAutomationTools->contains('backup_to_drive')) {
                return true;
            }

            if ($item['key'] === 'whatsapp' && ! $whatsappAvailable) {
                return true;
            }

            return $item['group'] === 'Automation' && ! $hasAutomationIntegrations;
        });
        $navGroups = $navItems->groupBy('group');
        $icons = [
            'dashboard' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
            'chat' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z',
            'agents' => 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
            'tasks' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
            'memory' => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4',
            'skills' => 'M13 10V3L4 14h7v7l9-11h-7z',
            'tools' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z',
            'models' => 'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z',
            'usage' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
            'whatsapp' => 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z',
            'emails' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
            'backups' => 'M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10',
            'workspaces' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10',
            'settings' => 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4',
            'admin' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z',
        ];
        $currentUser = auth()->user();
        $userInitial = strtoupper(substr($currentUser->name ?? 'U', 0, 1));
    @endphp

    <div class="{{ request()->routeIs('chat.*') ? 'flex h-full min-h-0' : 'flex min-h-[100dvh]' }}">
        <!-- Mobile & Android Hamburger Backdrop -->
        <div
            x-show="mobileNavOpen"
            x-transition.opacity
            @click="mobileNavOpen = false"
            style="display: none;"
            class="fixed inset-0 z-40 bg-black/80 backdrop-blur-sm lg:hidden"
        ></div>

        <!-- Sidebar / Android Hamburger Drawer -->
        <aside
            :class="mobileNavOpen ? 'translate-x-0 shadow-2xl shadow-black' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] flex-col border-r border-white/[0.08] bg-[#0a0c12] transition-transform duration-200 ease-out lg:sticky lg:top-0 lg:h-[100dvh] lg:w-64 lg:self-start"
        >
            <div class="flex h-16 items-center justify-between border-b border-white/[0.08] px-4">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 min-w-0" @click="mobileNavOpen = false">
                    <img
                        src="{{ asset('images/qorvanta-hermes-logo.png') }}"
                        alt="Qorvanta Hermes"
                        class="h-10 w-auto max-w-[175px] rounded-xl object-contain shadow-md shadow-indigo-500/10"
                    />
                </a>
                <button
                    type="button"
                    @click="mobileNavOpen = false"
                    class="rounded-xl border border-white/[0.08] bg-white/[0.04] p-2 text-zinc-300 hover:bg-zinc-800 hover:text-white lg:hidden"
                    aria-label="Close navigation menu"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Mobile User Summary Inside Drawer -->
            <div class="border-b border-white/[0.08] px-4 py-3 lg:hidden">
                <div class="flex items-center justify-between gap-2 rounded-xl border border-white/[0.08] bg-white/[0.03] px-3 py-2">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-indigo-500/25 text-xs font-bold text-indigo-200">
                            {{ $userInitial }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-white">{{ $currentUser->name }}</p>
                            <p class="truncate text-[10px] text-zinc-400">{{ $currentUser->email }}</p>
                        </div>
                    </div>
                    <span class="shrink-0 rounded-md border border-indigo-400/25 bg-indigo-500/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-indigo-200">
                        {{ $currentUser->role }}
                    </span>
                </div>
            </div>

            <nav class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-y-contain px-3 py-4">
                @foreach ($navGroups as $groupName => $items)
                    <div>
                        <div class="mb-1.5 px-3 text-[10px] font-semibold uppercase tracking-widest text-zinc-500">
                            {{ $groupName }}
                        </div>
                        <div class="space-y-1">
                            @foreach ($items as $item)
                                @if (!empty($item['admin_only']) && ! $currentUser->isAdminOrOwner())
                                    @continue
                                @endif
                                @php
                                    $isActive = request()->routeIs($item['route']);
                                    $iconPath = $icons[$item['key']] ?? $icons['dashboard'];
                                @endphp
                                <a
                                    href="{{ route($item['route']) }}"
                                    @click="mobileNavOpen = false"
                                    class="group flex items-center justify-between rounded-xl px-3 py-2.5 text-sm font-medium transition {{ $isActive ? 'bg-indigo-500/15 text-indigo-200 ring-1 ring-inset ring-indigo-400/30' : 'text-zinc-400 hover:bg-white/[0.04] hover:text-zinc-100' }}"
                                >
                                    <span class="flex items-center gap-2.5">
                                        <svg class="h-4 w-4 shrink-0 {{ $isActive ? 'text-indigo-300' : 'text-zinc-500 group-hover:text-zinc-300' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPath }}" />
                                        </svg>
                                        <span>{{ $item['label'] }}</span>
                                    </span>
                                    @if ($isActive)
                                        <span class="h-1.5 w-1.5 rounded-full bg-indigo-400"></span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="border-t border-white/[0.08] p-4 space-y-2.5">
                <form method="POST" action="{{ route('logout') }}" onsubmit="localStorage.removeItem('hermes_house_key_jwt')" class="sm:hidden">
                    @csrf
                    <button
                        type="submit"
                        class="flex w-full items-center justify-center gap-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-200"
                    >
                        Sign out
                    </button>
                </form>

                <div class="rounded-xl border border-white/[0.08] bg-white/[0.02] p-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-zinc-200">Hermes Agent</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-medium text-emerald-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            Ready
                        </span>
                    </div>
                    <p class="mt-1.5 text-[11px] leading-relaxed text-zinc-500">
                        Desktop, Tablet &amp; Android APK ready.
                    </p>
                </div>
            </div>
        </aside>

        <!-- Main Column -->
        <div class="{{ request()->routeIs('chat.*') ? 'flex h-full min-h-0 min-w-0 flex-1 flex-col' : 'flex min-w-0 flex-1 flex-col' }}">
            <!-- Topbar -->
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-2 border-b border-white/[0.08] bg-[#07080d]/95 px-3 sm:px-6">
                <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
                    <!-- Android / Mobile Hamburger Button -->
                    <button
                        type="button"
                        @click="mobileNavOpen = !mobileNavOpen"
                        class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-indigo-400/25 bg-indigo-500/10 text-indigo-200 transition hover:bg-indigo-500/20 active:scale-95 lg:hidden"
                        aria-label="Open navigation menu"
                        :aria-expanded="mobileNavOpen ? 'true' : 'false'"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <h1 class="truncate text-sm font-semibold tracking-tight text-white sm:text-base">{{ $header ?? 'Dashboard' }}</h1>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <!-- Notification Bell & Browser/HP Push Controls -->
                    <div class="relative" x-data="hermesNotificationBell()" x-init="init()" @click.outside="open = false">
                        <button
                            type="button"
                            @click="toggleMenu()"
                            class="relative flex h-9 w-9 items-center justify-center rounded-xl border border-white/[0.09] bg-zinc-900/90 text-zinc-300 transition hover:border-white/[0.18] hover:text-white"
                            aria-label="Notifications"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span
                                x-show="unreadCount > 0"
                                style="display: none;"
                                x-text="unreadCount > 9 ? '9+' : unreadCount"
                                class="absolute -right-1 -top-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-500 px-1 text-[9px] font-bold text-white"
                            ></span>
                        </button>

                        <div
                            x-show="open"
                            style="display: none;"
                            class="fixed inset-x-3 top-16 z-50 rounded-2xl border border-white/[0.1] bg-[#0f131d] p-3.5 shadow-2xl shadow-black/80 backdrop-blur-xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-auto sm:mt-2 sm:w-80"
                        >
                            <div class="flex items-center justify-between border-b border-white/[0.08] pb-2">
                                <span class="text-xs font-semibold text-white">Notifikasi Agent &amp; Alert</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="sendTestNotif()" class="text-[11px] font-medium text-cyan-300 hover:text-cyan-200">Tes Notif</button>
                                    <button type="button" @click="markAllRead()" class="text-[11px] text-zinc-400 hover:text-zinc-200">Read all</button>
                                </div>
                            </div>

                            <div class="mt-2 space-y-2">
                                <template x-if="isAndroidApp && !androidPermissionGranted">
                                    <button
                                        type="button"
                                        @click="requestAndroidPermission()"
                                        class="w-full rounded-xl border border-amber-400/35 bg-amber-500/15 px-3 py-2 text-[11px] font-semibold text-amber-200"
                                    >
                                        Izinkan Notif HP Android
                                    </button>
                                </template>
                                <template x-if="!isAndroidApp && permission !== 'granted'">
                                    <button
                                        type="button"
                                        @click="requestBrowserPermission()"
                                        class="w-full rounded-xl border border-indigo-400/30 bg-indigo-500/15 px-3 py-2 text-[11px] font-semibold text-indigo-200 hover:bg-indigo-500/25"
                                    >
                                        Aktifkan Notif Pop-up Browser / HP
                                    </button>
                                </template>
                                <a href="{{ route('whatsapp.index') }}" class="flex items-center justify-between rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3 py-1.5 text-[11px] font-medium text-emerald-200 hover:bg-emerald-500/15">
                                    <span>Kirim Notif ke WhatsApp (QR / Kode)</span>
                                    <span>&rarr;</span>
                                </a>
                            </div>

                            <div class="mt-2 max-h-64 space-y-2 overflow-y-auto">
                                <template x-for="item in recent" :key="item.id">
                                    <a :href="item.action_url || '#'" class="block rounded-xl border border-white/[0.07] bg-white/[0.02] p-2.5 transition hover:bg-white/[0.05]">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="truncate text-xs font-semibold" :class="item.severity === 'urgent' ? 'text-rose-300' : 'text-white'" x-text="item.title"></span>
                                            <span class="shrink-0 text-[10px] text-zinc-500" x-text="item.created_at_human"></span>
                                        </div>
                                        <p class="mt-1 line-clamp-2 text-[11px] text-zinc-400" x-text="item.body"></p>
                                    </a>
                                </template>
                                <p x-show="recent.length === 0" class="py-6 text-center text-xs text-zinc-500">Belum ada notifikasi masuk.</p>
                            </div>
                        </div>
                    </div>

                    @livewire('workspace-switcher')

                    <div class="hidden items-center gap-2 rounded-xl border border-white/[0.08] bg-zinc-900/70 py-1 pl-1.5 pr-3 md:flex">
                        <span class="flex h-6 w-6 items-center justify-center rounded-lg bg-zinc-800 text-[11px] font-semibold text-zinc-200">
                            {{ $userInitial }}
                        </span>
                        <span class="max-w-[120px] truncate text-xs font-medium text-zinc-200">{{ $currentUser->name }}</span>
                        <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider {{ $currentUser->isAdmin() ? 'bg-rose-500/15 text-rose-300 border border-rose-400/25' : ($currentUser->isOwner() ? 'bg-amber-500/15 text-amber-300 border border-amber-400/25' : 'bg-zinc-800 text-zinc-400') }}">
                            {{ $currentUser->role }}
                        </span>
                    </div>

                    <form method="POST" action="{{ route('logout') }}" onsubmit="localStorage.removeItem('hermes_house_key_jwt')" class="hidden sm:block">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-white/[0.08] bg-zinc-900/80 px-3 py-1.5 text-xs font-medium text-zinc-300 transition hover:border-white/[0.16] hover:bg-zinc-800 hover:text-white"
                        >
                            <span>Sign out</span>
                        </button>
                    </form>
                </div>
            </header>

            <!-- Page Content (extra bottom padding on mobile for Android bottom bar) -->
            <main class="{{ request()->routeIs('chat.*') ? 'h-[calc(100dvh-8rem)] min-h-0 flex-none overflow-hidden p-0 lg:h-[calc(100dvh-4rem)]' : 'flex-1 p-3.5 pb-24 sm:p-6 lg:p-8 lg:pb-8' }}">
                <div class="{{ request()->routeIs('chat.*') ? 'h-full min-h-0' : 'mx-auto max-w-7xl' }}">
                    @if (!empty($globalAnnouncement['enabled']) && !empty($globalAnnouncement['message']))
                        @php
                            $annLevel = $globalAnnouncement['level'] ?? 'info';
                            $annClasses = $annLevel === 'urgent'
                                ? 'border-rose-500/40 bg-rose-500/15 text-rose-100'
                                : ($annLevel === 'warning'
                                    ? 'border-amber-500/40 bg-amber-500/15 text-amber-100'
                                    : 'border-indigo-400/35 bg-indigo-500/15 text-indigo-100');
                        @endphp
                        <div class="mb-5 flex items-start gap-3 rounded-2xl border px-4 py-3.5 text-xs sm:text-sm {{ $annClasses }}">
                            <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full {{ $annLevel === 'urgent' ? 'animate-ping bg-rose-400' : ($annLevel === 'warning' ? 'bg-amber-400' : 'bg-indigo-400') }}"></span>
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $globalAnnouncement['title'] ?: 'Pengumuman Global' }}</div>
                                <p class="mt-0.5 text-xs leading-relaxed opacity-90">{{ $globalAnnouncement['message'] }}</p>
                            </div>
                        </div>
                    @endif

                    @if (session('status'))
                        <div
                            x-data="{ show: true }"
                            x-show="show"
                            class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs sm:text-sm text-emerald-200"
                        >
                            <div class="flex items-center gap-2.5">
                                <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-400"></span>
                                <span>{{ session('status') }}</span>
                            </div>
                            <button type="button" @click="show = false" class="text-xs text-emerald-300/80 hover:text-emerald-200">&times;</button>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="mb-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs sm:text-sm text-rose-200">
                            <ul class="list-disc space-y-1 pl-4">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{ $slot }}
                </div>
            </main>

            <!-- Android / Mobile Bottom Quick Navigation Bar -->
            <nav
                aria-label="Mobile quick navigation"
                class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-white/[0.1] bg-[#0a0c12]/95 px-1 py-1.5 backdrop-blur-xl lg:hidden"
                style="padding-bottom: max(0.375rem, env(safe-area-inset-bottom));"
            >
                <a href="{{ route('dashboard') }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-medium {{ request()->routeIs('dashboard') ? 'text-indigo-300' : 'text-zinc-400' }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['dashboard'] }}" /></svg>
                    <span>Home</span>
                </a>
                <a href="{{ route('chat.index') }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-medium {{ request()->routeIs('chat.*') ? 'text-indigo-300' : 'text-zinc-400' }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['chat'] }}" /></svg>
                    <span>Chat</span>
                </a>
                <a href="{{ route('models.index') }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-medium {{ request()->routeIs('models.*') ? 'text-indigo-300' : 'text-zinc-400' }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['models'] }}" /></svg>
                    <span>Models</span>
                </a>
                <a href="{{ route('skills.index') }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-medium {{ request()->routeIs('skills.*') ? 'text-indigo-300' : 'text-zinc-400' }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['skills'] }}" /></svg>
                    <span>Skills</span>
                </a>
                <button
                    type="button"
                    @click="mobileNavOpen = true"
                    class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-medium text-zinc-300"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                    <span>Menu</span>
                </button>
            </nav>
        </div>
    </div>

    @livewireScripts
    <script>
        window.HermesVault = {
            JWT_KEY: 'hermes_house_key_jwt',
            API_KEYS_KEY: 'hermes_client_api_keys',

            getApiKeys() {
                try {
                    return JSON.parse(localStorage.getItem(this.API_KEYS_KEY) || '{}') || {};
                } catch {
                    return {};
                }
            },

            getApiKey(providerId) {
                const map = this.getApiKeys();
                return map[String(providerId)] || '';
            },

            setApiKey(providerId, apiKey) {
                const map = this.getApiKeys();
                const trimmed = (apiKey || '').trim();
                if (trimmed === '') {
                    delete map[String(providerId)];
                } else {
                    map[String(providerId)] = trimmed;
                }
                localStorage.setItem(this.API_KEYS_KEY, JSON.stringify(map));
            },

            removeApiKey(providerId) {
                const map = this.getApiKeys();
                delete map[String(providerId)];
                localStorage.setItem(this.API_KEYS_KEY, JSON.stringify(map));
            },

            maskKey(key) {
                const k = (key || '').trim();
                if (!k) return '';
                if (k.length <= 8) return '****';
                return k.slice(0, 4) + '...' + k.slice(-4);
            },

            async sha256Hex(text) {
                if (!window.crypto?.subtle) return '';
                const data = new TextEncoder().encode(text.trim());
                const hash = await window.crypto.subtle.digest('SHA-256', data);
                return Array.from(new Uint8Array(hash)).map((b) => b.toString(16).padStart(2, '0')).join('');
            }
        };

        @if (session('hermes_issued_jwt'))
            localStorage.setItem(window.HermesVault.JWT_KEY, @json(session('hermes_issued_jwt')));
        @endif

        window.HermesNotifier = {
            swRegistration: null,

            async initServiceWorker() {
                if ('serviceWorker' in navigator) {
                    try {
                        this.swRegistration = await navigator.serviceWorker.register('/sw.js');
                    } catch {}
                }
            },

            async showHeadsUp(notif) {
                const title = notif.title || 'Hermes Alert';
                const body = notif.body || '';
                const severity = notif.severity || 'info';
                const url = notif.action_url || '/tasks';

                // 1. Android Native APK Heads-up Notification (Google-style system alert)
                if (window.HermesAndroidBridge && typeof window.HermesAndroidBridge.notify === 'function') {
                    try {
                        window.HermesAndroidBridge.notify(title, body, severity, url);
                    } catch {}
                }

                // 2. Browser / ServiceWorker OS Notification
                if ('Notification' in window && Notification.permission === 'granted') {
                    const options = {
                        body,
                        icon: '/images/qh-favicon.png',
                        badge: '/images/qh-favicon.png',
                        tag: 'hermes-' + (notif.id || Date.now()),
                        renotify: true,
                        requireInteraction: severity === 'urgent',
                        data: { url },
                    };

                    try {
                        if (this.swRegistration && typeof this.swRegistration.showNotification === 'function') {
                            await this.swRegistration.showNotification(title, options);
                        } else {
                            new Notification(title, options);
                        }
                    } catch {}
                }

                // 3. In-app Floating Heads-Up Banner Toast
                this.renderToast(title, body, severity, url);
            },

            renderToast(title, body, severity, url) {
                const containerId = 'hermes-toast-container';
                let container = document.getElementById(containerId);
                if (!container) {
                    container = document.createElement('div');
                    container.id = containerId;
                    container.className = 'fixed inset-x-3 top-20 z-[60] flex flex-col gap-2.5 sm:inset-x-auto sm:right-4 sm:w-80';
                    document.body.appendChild(container);
                }

                const card = document.createElement('a');
                card.href = url || '#';
                const border = severity === 'urgent'
                    ? 'border-rose-500/60 bg-[#1a0d13]/95 text-rose-100'
                    : 'border-indigo-400/50 bg-[#0e1424]/95 text-zinc-100';
                card.className = `block rounded-2xl border p-4 shadow-2xl shadow-black/80 backdrop-blur-xl transition ${border}`;
                card.innerHTML = `
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold"></span>
                        <span class="text-[10px] uppercase tracking-wider opacity-75">${severity === 'urgent' ? 'ALERT' : 'HERMES'}</span>
                    </div>
                    <p class="mt-1 text-xs leading-relaxed opacity-90 whitespace-pre-wrap"></p>
                `;
                card.querySelector('span.font-bold').textContent = title;
                card.querySelector('p').textContent = body;
                container.prepend(card);
                setTimeout(() => card.remove(), 9000);
            }
        };

        function hermesNotificationBell() {
            return {
                open: false,
                unreadCount: 0,
                recent: [],
                permission: ('Notification' in window) ? Notification.permission : 'unsupported',
                isAndroidApp: Boolean(window.HermesAndroidBridge),
                androidPermissionGranted: window.HermesAndroidBridge?.hasPermission ? window.HermesAndroidBridge.hasPermission() : true,

                async init() {
                    await window.HermesNotifier.initServiceWorker();
                    await this.poll();
                    setInterval(() => this.poll(), 6000);
                },

                toggleMenu() {
                    this.open = !this.open;
                    if (window.HermesAndroidBridge?.hasPermission) {
                        this.androidPermissionGranted = window.HermesAndroidBridge.hasPermission();
                    }
                    if (this.open) this.poll();
                },

                requestAndroidPermission() {
                    if (window.HermesAndroidBridge?.requestPermission) {
                        window.HermesAndroidBridge.requestPermission();
                    }
                },

                async requestBrowserPermission() {
                    if (!('Notification' in window)) return;
                    this.permission = await Notification.requestPermission();
                    if (this.permission === 'granted') {
                        await this.sendTestNotif();
                    }
                },

                async poll() {
                    try {
                        const sinceId = Number(localStorage.getItem('hermes_last_notif_id') || '0');
                        const pollUrl = @json(route('notifications.poll')) + '?since_id=' + encodeURIComponent(sinceId);
                        const res = await fetch(pollUrl, {
                            headers: { 'Accept': 'application/json' },
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        this.unreadCount = data.unread_count || 0;
                        this.recent = data.recent || [];

                        let maxNotifId = Number(data.latest_id || sinceId);

                        if (Array.isArray(data.pending)) {
                            for (const n of data.pending) {
                                const nid = Number(n.id || 0);
                                if (nid > 0 && nid <= sinceId) continue;
                                await window.HermesNotifier.showHeadsUp(n);
                                if (nid > maxNotifId) maxNotifId = nid;
                            }
                        }

                        if (maxNotifId > sinceId) {
                            localStorage.setItem('hermes_last_notif_id', String(maxNotifId));
                        }

                        // Multi-device Global Announcement push delivery (HP & Laptop receive independently)
                        if (data.announcement && data.announcement.enabled && data.announcement.updated_at) {
                            const annKey = 'hermes_last_ann_ts';
                            if (localStorage.getItem(annKey) !== data.announcement.updated_at) {
                                localStorage.setItem(annKey, data.announcement.updated_at);
                                await window.HermesNotifier.showHeadsUp({
                                    id: 'ann-' + data.announcement.updated_at,
                                    title: data.announcement.title || 'Pengumuman Global Hermes',
                                    body: data.announcement.message || '',
                                    severity: 'urgent',
                                    action_url: '/dashboard',
                                });
                            }
                        }
                    } catch {}
                },

                async sendTestNotif() {
                    try {
                        const res = await fetch(@json(route('notifications.test')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({ severity: 'urgent' }),
                        });
                        if (res.ok) {
                            await this.poll();
                        }
                    } catch {}
                },

                async markAllRead() {
                    try {
                        await fetch(@json(route('notifications.read-all')), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                        });
                        this.unreadCount = 0;
                    } catch {}
                },
            };
        }
    </script>
</body>
</html>
