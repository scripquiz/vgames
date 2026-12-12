{{-- Yellow beta ribbon. The ⓘ button opens the dialog below; app.js wires both. --}}
<div class="border-b border-amber-300 bg-amber-300 text-amber-950" data-beta-ribbon>
    <div class="mx-auto flex max-w-5xl items-center justify-center gap-2 px-4 py-1.5 text-xs font-medium sm:text-sm">
        <span class="rounded-full bg-amber-950 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-amber-100">Beta</span>
        <span class="hidden sm:inline">We're still testing. You may notice a few rough edges.</span>
        <button type="button" data-beta-open aria-label="About the beta and send feedback" aria-haspopup="dialog" aria-expanded="false" class="-m-1 cursor-pointer rounded-full p-1 hover:bg-amber-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-950">
            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg>
        </button>
    </div>

    <dialog data-beta-dialog aria-labelledby="beta-title" class="m-auto w-[min(92vw,28rem)] rounded-2xl bg-white p-6 text-slate-900 shadow-xl backdrop:bg-slate-900/50">
        <h2 id="beta-title" class="font-display text-lg font-bold">Viviliam Games is in beta</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">We're still testing, so some things may look or work a little differently as we improve them. Tell us what you think below.</p>

        <form data-beta-form method="POST" action="{{ route('feedback.store') }}" class="mt-4 space-y-3">
            <label class="block text-sm font-medium">Feedback
                <textarea name="message" rows="4" required minlength="3" maxlength="2000" class="input" placeholder="What worked? What didn't?"></textarea>
            </label>
            <label class="block text-sm font-medium">Type
                <select name="category" class="input">
                    @foreach (\App\Models\Feedback::CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected($value === 'other')>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @guest
                <label class="block text-sm font-medium">Email <span class="font-normal text-slate-500">(optional)</span>
                    <input type="email" name="email" maxlength="255" autocomplete="email" class="input">
                </label>
            @endguest
            <p data-beta-status class="text-sm" role="status" aria-live="polite"></p>
            <div class="flex justify-end gap-2">
                <button type="button" data-beta-close class="btn btn-secondary">Got it</button>
                <button type="submit" class="btn btn-primary">Send</button>
            </div>
        </form>
    </dialog>
</div>
