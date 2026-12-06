@props(['title'])

<div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
    <h1 class="mb-6 text-2xl font-bold tracking-tight">{{ $title }}</h1>
    {{ $slot }}
</div>
