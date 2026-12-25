<x-app-layout :title="$module['title']" :header="$module['title']">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="relative overflow-hidden rounded-2xl border border-white/[0.09] bg-gradient-to-br from-[#0f131f] via-[#0d1017] to-[#090b10] p-8">
            <div class="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-indigo-500/15 blur-3xl"></div>

            <div class="relative">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="rounded-full border border-indigo-400/30 bg-indigo-500/15 px-3 py-0.5 text-xs font-medium text-indigo-300">
                        {{ $module['phase'] }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/25 bg-emerald-500/10 px-3 py-0.5 text-xs text-emerald-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                        Schema &amp; Contracts Ready
                    </span>
                </div>

                <h2 class="mt-4 text-2xl font-semibold tracking-tight text-white">{{ $module['title'] }}</h2>
                <p class="mt-2.5 text-sm leading-relaxed text-zinc-400">
                    {{ $module['summary'] }}
                </p>

                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-white/[0.07] bg-white/[0.02] p-4">
                        <p class="text-xs font-medium text-zinc-200">Active Workspace Scope</p>
                        <p class="mt-1 text-xs text-zinc-400">{{ $activeWorkspace->name }} (<code class="text-zinc-300">{{ $activeWorkspace->slug }}</code>)</p>
                    </div>
                    <div class="rounded-xl border border-white/[0.07] bg-white/[0.02] p-4">
                        <p class="text-xs font-medium text-zinc-200">Module Identifier</p>
                        <p class="mt-1 font-mono text-xs text-indigo-300">{{ $moduleKey }}</p>
                    </div>
                </div>

                <div class="mt-7 flex flex-wrap items-center gap-3">
                    <a
                        href="{{ route('dashboard') }}"
                        class="rounded-xl bg-white/[0.07] px-4 py-2 text-xs font-medium text-zinc-100 transition hover:bg-white/[0.12]"
                    >
                        &larr; Back to Overview
                    </a>
                    <a
                        href="{{ route('workspaces.index') }}"
                        class="rounded-xl border border-white/[0.09] px-4 py-2 text-xs font-medium text-zinc-300 transition hover:bg-white/[0.04]"
                    >
                        Manage Workspaces
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
