@extends('layouts.app', ['title' => 'Inbox'])

@section('content')
    <div class="mx-auto max-w-2xl space-y-4">
        <h1 class="text-3xl font-extrabold text-slate-900">Inbox</h1>

        @forelse ($receipts as $receipt)
            <a href="{{ route('inbox.show', $receipt) }}" class="card block p-4 hover:bg-slate-50">
                <div class="flex items-start justify-between gap-3">
                    <p @class(['font-semibold text-slate-900', 'font-extrabold' => ! $receipt->read_at])>{{ $receipt->message->title }}</p>
                    @if (! $receipt->read_at)
                        <span class="rounded-full bg-rose-600 px-2 py-0.5 text-xs font-bold text-white">New</span>
                    @elseif ($receipt->message->requires_acknowledgement && ! $receipt->acknowledged_at)
                        <span class="rounded-full bg-amber-200 px-2 py-0.5 text-xs font-bold text-amber-900">Needs confirmation</span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ $receipt->message->sent_at?->timezone(config('vgames.site_timezone'))->format('d M Y H:i') }}</p>
            </a>
        @empty
            <p class="notice">No messages yet.</p>
        @endforelse

        {{ $receipts->links() }}
    </div>
@endsection
