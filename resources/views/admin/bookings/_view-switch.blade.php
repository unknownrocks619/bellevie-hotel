{{--
    List | Calendar switch on the bookings pages. Goes through admin.bookings.open, which
    remembers the choice so the sidebar "All Bookings" link reopens the same view next time.
    $current = 'list' | 'calendar'
--}}
@canroute('admin.bookings.calendar')
<div class="bv-switch" role="group" aria-label="Bookings view">
    <a href="{{ route('admin.bookings.open', ['view' => 'list']) }}" class="{{ $current === 'list' ? 'on' : '' }}" @if($current === 'list') aria-current="page" @endif><i class="bi bi-list-ul"></i>List</a>
    <a href="{{ route('admin.bookings.open', ['view' => 'calendar']) }}" class="{{ $current === 'calendar' ? 'on' : '' }}" @if($current === 'calendar') aria-current="page" @endif><i class="bi bi-calendar3"></i>Calendar</a>
</div>
@once
<style>
    .bv-switch { display:inline-flex; padding:3px; background:#F3F4F6; border-radius:9px; gap:2px; height:34px; }
    .bv-switch a { display:inline-flex; align-items:center; gap:6px; padding:0 12px; border-radius:7px; color:#4B5563; text-decoration:none; font-weight:500; font-size:.84rem; }
    .bv-switch a:hover { color:#111827; }
    .bv-switch a.on { background:#fff; color:#111827; box-shadow:0 1px 2px rgba(17,24,39,.08), 0 0 0 1px rgba(17,24,39,.04); }
</style>
@endonce
@endcanroute
