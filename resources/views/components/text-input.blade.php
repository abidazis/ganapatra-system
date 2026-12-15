@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-xl border-navy-200 bg-white text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500']) }}>
