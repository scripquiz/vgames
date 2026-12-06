@props(['variant' => 'primary'])

@php($colors = $variant === 'danger'
    ? 'bg-red-600 text-white shadow-sm hover:bg-red-700 focus-visible:ring-red-500'
    : 'bg-slate-900 text-white shadow-sm hover:-translate-y-px hover:bg-indigo-600 hover:shadow-md')

<button {{ $attributes->merge(['type' => 'submit', 'class' => 'btn w-full cursor-pointer '.$colors]) }}>
    {{ $slot }}
</button>
