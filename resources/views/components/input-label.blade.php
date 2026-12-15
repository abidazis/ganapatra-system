@props(['value'])

<label {{ $attributes->merge(['class' => 'block text-sm font-medium text-navy-800']) }}>
    {{ $value ?? $slot }}
</label>
