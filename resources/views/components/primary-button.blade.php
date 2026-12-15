<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-800 focus:outline-none focus:ring-2 focus:ring-gold-400 focus:ring-offset-2 active:bg-navy-950 disabled:cursor-not-allowed disabled:opacity-60']) }}>
    {{ $slot }}
</button>
