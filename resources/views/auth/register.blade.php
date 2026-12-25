<x-guest-layout title="Create Account — Hermes">
    <div class="mb-6">
        <h2 class="text-xl font-semibold tracking-tight text-white">Create your Hermes account</h2>
        <p class="mt-1.5 text-sm text-zinc-400">Your personal AI workspace will be provisioned automatically.</p>
    </div>

    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs text-rose-200">
            <ul class="list-disc space-y-1 pl-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('register.store') }}" class="space-y-4" data-submit-lock>
        @csrf

        <div>
            <label for="name" class="mb-1.5 block text-xs font-medium text-zinc-300">Full name</label>
            <input
                id="name"
                name="name"
                type="text"
                value="{{ old('name') }}"
                required
                autofocus
                autocomplete="name"
                class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                placeholder="Alex Mercer"
            >
        </div>

        <div>
            <label for="email" class="mb-1.5 block text-xs font-medium text-zinc-300">Email address</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                required
                autocomplete="email"
                class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                placeholder="you@example.com"
            >
        </div>

        <div>
            <label for="workspace_name" class="mb-1.5 block text-xs font-medium text-zinc-300">
                Initial workspace name <span class="text-zinc-500">(optional)</span>
            </label>
            <input
                id="workspace_name"
                name="workspace_name"
                type="text"
                value="{{ old('workspace_name') }}"
                class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 px-3.5 py-2.5 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                placeholder="Research &amp; Engineering"
            >
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="password" class="mb-1.5 block text-xs font-medium text-zinc-300">Password</label>
                <div class="relative">
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 py-2.5 pl-3.5 pr-9 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                        placeholder="Min. 8 chars"
                    >
                    <button
                        type="button"
                        data-password-toggle="password"
                        aria-label="Toggle password visibility"
                        aria-pressed="false"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-zinc-500 hover:text-zinc-300"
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
            <div>
                <label for="password_confirmation" class="mb-1.5 block text-xs font-medium text-zinc-300">Confirm password</label>
                <div class="relative">
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="w-full rounded-xl border border-white/[0.09] bg-[#07080d]/90 py-2.5 pl-3.5 pr-9 text-sm text-zinc-100 placeholder-zinc-500 outline-none transition focus:border-indigo-400/70 focus:ring-2 focus:ring-indigo-500/25"
                        placeholder="Repeat password"
                    >
                    <button
                        type="button"
                        data-password-toggle="password_confirmation"
                        aria-label="Toggle password confirmation visibility"
                        aria-pressed="false"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-zinc-500 hover:text-zinc-300"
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
        </div>

        <button
            type="submit"
            data-loading-text="Creating workspace..."
            class="mt-2 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-950/50 transition hover:from-indigo-500 hover:to-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
        >
            <span data-btn-label>Create account &amp; workspace</span>
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
            </svg>
        </button>
    </form>

    <div class="mt-6 border-t border-white/[0.07] pt-5 text-center text-xs text-zinc-400">
        Already have an account?
        <a href="{{ route('login') }}" class="ml-1 font-medium text-indigo-400 transition hover:text-indigo-300">
            Sign in &rarr;
        </a>
    </div>
</x-guest-layout>
