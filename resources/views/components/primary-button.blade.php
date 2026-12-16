<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-4 py-2 bg-[#121316] border border-[#121316] rounded-lg font-semibold text-xs text-white hover:bg-[#7122FA] hover:border-[#7122FA] focus:outline-none focus:ring-2 focus:ring-[#7122FA] focus:ring-offset-2 transition']) }}>
    {{ $slot }}
</button>
