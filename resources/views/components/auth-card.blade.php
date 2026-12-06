@props(['title'])

<div class="mx-auto max-w-md pt-2 sm:pt-6">
    <div class="card p-6 sm:p-8">
        <h1 class="mb-6 text-3xl font-extrabold text-slate-900">{{ $title }}</h1>
        {{ $slot }}
    </div>
</div>
