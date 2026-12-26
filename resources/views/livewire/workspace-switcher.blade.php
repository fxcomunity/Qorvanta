<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button
        type="button"
        @click="open = !open"
        class="flex items-center gap-2.5 rounded-xl border border-white/[0.09] bg-zinc-900/90 px-3 py-1.5 text-sm text-zinc-200 transition hover:border-white/[0.18] hover:bg-zinc-900"
    >
        <span class="flex h-5 w-5 items-center justify-center rounded-md bg-indigo-500/20 text-[11px] font-semibold text-indigo-300">
            {{ strtoupper(substr($current?->name ?? 'W', 0, 1)) }}
        </span>
        <span class="max-w-[120px] truncate text-xs font-medium sm:max-w-[160px]">{{ $current?->name ?? 'Workspace' }}</span>
        <svg wire:loading.remove wire:target="switchTo" class="h-3.5 w-3.5 text-zinc-500 transition" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
        </svg>
        <svg wire:loading wire:target="switchTo" class="h-3.5 w-3.5 animate-spin text-indigo-400" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </button>

    <div
        x-show="open"
        x-transition.opacity.duration.150ms
        style="display: none;"
        class="fixed inset-x-3 top-16 z-50 rounded-2xl border border-white/[0.1] bg-[#0f131d] p-2 shadow-2xl shadow-black/80 backdrop-blur-xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-auto sm:mt-2 sm:w-72"
    >
        <div class="flex items-center justify-between px-2.5 py-1.5">
            <span class="text-[10px] font-semibold uppercase tracking-widest text-zinc-500">Workspaces</span>
            <span class="text-[10px] text-zinc-500">{{ $workspaces->count() }} total</span>
        </div>
        <div class="max-h-64 space-y-1 overflow-y-auto py-1">
            @foreach ($workspaces as $workspace)
                @php $selected = $workspace->id === $activeWorkspaceId; @endphp
                <button
                    type="button"
                    wire:click="switchTo({{ $workspace->id }})"
                    class="flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-left text-xs transition {{ $selected ? 'bg-indigo-500/15 text-indigo-200 ring-1 ring-inset ring-indigo-400/25' : 'text-zinc-300 hover:bg-white/[0.05]' }}"
                >
                    <span class="flex min-w-0 items-center gap-2">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg {{ $selected ? 'bg-indigo-500/25 text-indigo-200' : 'bg-zinc-800 text-zinc-400' }} text-[11px] font-semibold">
                            {{ strtoupper(substr($workspace->name, 0, 1)) }}
                        </span>
                        <span class="truncate font-medium">{{ $workspace->name }}</span>
                    </span>
                    <span class="ml-2 flex shrink-0 items-center gap-1.5">
                        @if ($workspace->is_personal)
                            <span class="rounded border border-white/[0.08] px-1.5 py-0.5 text-[10px] text-zinc-400">Personal</span>
                        @endif
                        @if ($selected)
                            <svg class="h-3.5 w-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                        @endif
                    </span>
                </button>
            @endforeach
        </div>
        <div class="mt-1.5 border-t border-white/[0.08] pt-1.5">
            <a
                href="{{ route('workspaces.index') }}"
                class="flex items-center justify-between rounded-xl px-2.5 py-2 text-xs font-medium text-indigo-300 transition hover:bg-white/[0.05]"
            >
                <span>Manage &amp; Create Workspaces</span>
                <span>&rarr;</span>
            </a>
        </div>
    </div>
</div>
