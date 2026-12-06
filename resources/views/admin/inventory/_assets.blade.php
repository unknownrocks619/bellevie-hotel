{{-- Inventory CSS + JS (public/css/inventory.css, public/js/inventory.js). Include once per page. --}}
@once
    @push('page_styles')
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
        <link rel="stylesheet" href="{{ asset('css/inventory.css') }}?v={{ @filemtime(public_path('css/inventory.css')) }}">
    @endpush
    @push('page_script')
        {{-- Select2: searchable item picker on line editors (needs the layout's jQuery). --}}
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script>window.ivTaxLabel = @json(\App\Models\Setting::vatLabel());</script>
        <script src="{{ asset('js/inventory.js') }}?v={{ @filemtime(public_path('js/inventory.js')) }}"></script>
    @endpush
@endonce
