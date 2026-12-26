<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Maintenance — Hermes AI Agent</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-[100dvh] items-center justify-center bg-[#07080d] px-4 text-zinc-100">
    <div class="w-full max-w-lg rounded-2xl border border-amber-500/30 bg-[#0d1017]/95 p-8 text-center shadow-2xl shadow-black">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-amber-400/30 bg-amber-500/15 text-amber-300">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
            </svg>
        </div>

        <h1 class="mt-4 text-xl font-semibold text-white">Hermes Sedang Maintenance</h1>
        <p class="mt-2.5 text-sm leading-relaxed text-zinc-300">{{ $message }}</p>

        @if (!empty($announcement['enabled']) && !empty($announcement['message']))
            <div class="mt-5 rounded-xl border border-white/[0.08] bg-white/[0.03] p-4 text-left text-xs text-zinc-300">
                <div class="font-semibold text-white">{{ $announcement['title'] ?: 'Pengumuman' }}</div>
                <p class="mt-1">{{ $announcement['message'] }}</p>
            </div>
        @endif

        <div class="mt-6 flex items-center justify-center gap-3">
            <a href="{{ route('login') }}" class="rounded-xl border border-white/[0.1] bg-white/[0.05] px-4 py-2 text-xs font-medium text-zinc-200 hover:bg-white/[0.1]">
                Admin / Owner Sign In
            </a>
        </div>
    </div>
</body>
</html>
