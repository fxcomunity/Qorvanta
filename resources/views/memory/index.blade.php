<x-app-layout title="Workspace Memory" header="Short-Term &amp; Long-Term Memory">
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="h-fit rounded-2xl border border-white/[0.08] bg-[#0d1017]/90 p-6 lg:col-span-1">
            <h2 class="text-sm font-semibold text-white">Add Workspace Memory</h2>
            <p class="mt-1 text-xs text-zinc-400">Simpan preferensi, konteks project, atau pengetahuan persisten (password &amp; API key diblokir otomatis).</p>

            <form method="POST" action="{{ route('memory.store') }}" class="mt-4 space-y-3.5">
                @csrf
                <select name="scope" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100">
                    <option value="long_term">Long-Term Memory</option>
                    <option value="short_term">Short-Term Context</option>
                </select>
                <select name="category" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100">
                    <option value="knowledge">Persistent Knowledge</option>
                    <option value="preference">User Preference</option>
                    <option value="project_context">Project Context</option>
                    <option value="summary">Summary</option>
                </select>
                <input type="number" name="importance" min="1" max="10" value="7" class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100" placeholder="Importance (1-10)">
                <textarea name="content" rows="4" required placeholder="Contoh: Selalu jawab ringkas dalam Bahasa Indonesia dengan contoh kode Laravel 13." class="w-full rounded-xl border border-white/[0.09] bg-[#07080d] px-3 py-2 text-xs text-zinc-100"></textarea>
                <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
                    Save Memory
                </button>
            </form>
        </section>

        <section class="space-y-3 lg:col-span-2">
            @forelse ($memories as $memory)
                <div class="rounded-2xl border border-white/[0.08] bg-[#0d1017]/80 p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2 text-[11px]">
                            <span class="rounded bg-indigo-500/15 px-2 py-0.5 text-indigo-300">{{ $memory->scope }}</span>
                            <span class="rounded border border-white/[0.08] px-2 py-0.5 text-zinc-300">{{ $memory->category }}</span>
                            <span class="text-zinc-500">Importance: {{ $memory->importance }}/10</span>
                        </div>
                        <form method="POST" action="{{ route('memory.destroy', $memory) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs text-rose-300 hover:text-rose-200">Delete</button>
                        </form>
                    </div>
                    <p class="mt-2.5 text-xs leading-relaxed text-zinc-200">{{ $memory->content }}</p>
                    <form method="POST" action="{{ route('memory.update', $memory) }}" class="mt-3 flex flex-wrap gap-2 border-t border-white/[0.06] pt-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="category" value="{{ $memory->category }}">
                        <input type="text" name="content" value="{{ $memory->content }}" class="flex-1 rounded-lg border border-white/[0.09] bg-[#07080d] px-2.5 py-1.5 text-xs text-zinc-100">
                        <button type="submit" class="rounded-lg bg-zinc-800 px-3 py-1.5 text-xs text-zinc-200 hover:bg-zinc-700">Update</button>
                    </form>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-white/[0.1] p-10 text-center text-xs text-zinc-500">
                    No memories saved yet for this workspace.
                </div>
            @endforelse
        </section>
    </div>
</x-app-layout>
