@props(['variant' => 'primary'])

@php($colors = $variant === 'danger'
    ? 'bg-red-600 hover:bg-red-700 focus:ring-red-500'
    : 'bg-indigo-600 hover:bg-indigo-700 focus:ring-indigo-500')

<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex w-full justify-center rounded-md px-4 py-2 font-medium text-white shadow-sm focus:outline-none focus:ring-2 focus:ring-offset-2 '.$colors]) }}>
    {{ $slot }}
</button>
