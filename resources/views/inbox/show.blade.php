@extends('layouts.app', ['title' => $message->title])

@section('content')
    <div class="mx-auto max-w-2xl space-y-4">
        <a href="{{ route('inbox.index') }}" class="text-sm font-medium text-slate-600 underline">&larr; Inbox</a>

        <section class="card p-6 sm:p-8">
            @if (session('status'))
                <p class="notice mb-4 border-emerald-200 bg-emerald-50/80 text-emerald-900">{{ session('status') }}</p>
            @endif

            <h1 class="text-2xl font-extrabold text-slate-900">{{ $message->title }}</h1>
            <p class="mt-1 text-xs text-slate-500">{{ $message->sent_at?->timezone(config('vgames.site_timezone'))->format('d M Y H:i') }}</p>

            <div class="mt-4 whitespace-pre-line leading-relaxed text-slate-800">{{ $message->body }}</div>

            @if ($message->link_url && $message->link_label)
                <p class="mt-4"><a href="{{ $message->link_url }}" target="_blank" rel="noopener noreferrer" class="font-semibold underline">{{ $message->link_label }}</a></p>
            @endif

            @if ($message->requires_acknowledgement)
                <div class="mt-6 border-t border-slate-100 pt-4">
                    @if ($receipt->acknowledged_at)
                        <p class="notice border-emerald-200 bg-emerald-50/80 text-emerald-900">
                            You confirmed this on {{ $receipt->acknowledged_at->timezone(config('vgames.site_timezone'))->format('d M Y H:i') }}.
                        </p>
                    @else
                        <form method="POST" action="{{ route('inbox.acknowledge', $receipt) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">I have read this</button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    </div>
@endsection
