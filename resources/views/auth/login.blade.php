<x-guest-layout title="Sign In — Hermes">
    <div class="mb-6">
        <h2 class="text-xl font-semibold tracking-tight text-white">Sign in to your workspace</h2>
        <p class="mt-1.5 text-sm text-zinc-400">Access your personal Hermes AI Agent environment.</p>
    </div>

    @if ($errors->any())
        <div class="mb-5 flex items-start gap-2.5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs text-rose-200">
            <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4" data-submit-lock>
        @csrf

        <div>
            <label for="email" class="mb-1.5 block text-xs font-medium text-zinc-300">Email address</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-zinc-500">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                </span>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="email"
                    class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 py-2.5 pl-10 pr-3.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                    placeholder="you@example.com"
                >
            </div>
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-xs font-medium text-zinc-300">Password</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-zinc-500">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </span>
                <input
                    id="password"
                    name="password"
                    type="password"
                    required
                    autocomplete="current-password"
                    class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 py-2.5 pl-10 pr-10 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                    placeholder="Enter your password"
                >
                <button
                    type="button"
                    data-password-toggle="password"
                    aria-label="Toggle password visibility"
                    aria-pressed="false"
                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-zinc-500 transition hover:text-zinc-300"
                >
                    <svg data-eye-open class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                    </svg>
                    <svg data-eye-closed class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                    </svg>
                </button>
            </div>
        </div>

        <div class="flex items-center justify-between pt-1">
            <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-zinc-400 hover:text-zinc-300">
                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    class="h-4 w-4 rounded border-white/15 bg-[#07080d] text-indigo-500 focus:ring-indigo-500/30"
                >
                Keep me signed in
            </label>
        </div>

        <button
            type="submit"
            data-loading-text="Signing in..."
            class="mt-2 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-950/50 transition hover:from-indigo-500 hover:to-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
        >
            <span data-btn-label>Sign in</span>
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
            </svg>
        </button>
    </form>

    <div class="mt-6 border-t border-white/[0.07] pt-5 text-center text-xs text-zinc-400">
        New to Hermes?
        <a href="{{ route('register') }}" class="ml-1 font-medium text-indigo-400 transition hover:text-indigo-300">
            Create an account &rarr;
        </a>
    </div>
</x-guest-layout>
