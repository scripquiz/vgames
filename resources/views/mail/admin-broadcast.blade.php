<x-mail::message>
# {{ $greeting }}

{!! nl2br(e($bodyText)) !!}

@if ($buttonLabel && $buttonUrl)
<x-mail::button :url="$buttonUrl">
{{ $buttonLabel }}
</x-mail::button>
@endif

<x-mail::subcopy>
You are receiving this service message because you have an account at {{ config('app.name') }}.
</x-mail::subcopy>
</x-mail::message>
