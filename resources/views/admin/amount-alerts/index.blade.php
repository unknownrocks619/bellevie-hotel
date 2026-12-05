@extends('layouts.admin')
@section('page-title', 'Amount changes')
@section('content')
<style>
    .aa { font-size:.86rem; }
    .aa-card { background:#fff; border:1px solid #ECEEF1; border-radius:12px; overflow:hidden; }
    .aa-row { display:flex; gap:14px; align-items:flex-start; padding:14px 18px; border-bottom:1px solid #ECEEF1; }
    .aa-row:last-child { border-bottom:0; }
    .aa-row.done { opacity:.6; }
    .aa-tabs a { padding:7px 12px; color:#4B5563; text-decoration:none; font-weight:500; border-bottom:2px solid transparent; }
    .aa-tabs a.on { color:#111827; border-bottom-color:#C9A227; }
</style>
<div class="aa">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted mb-2">Money changes made on bookings. Only super admins see this.</div>
            <nav class="aa-tabs d-flex">
                <a href="{{ route('admin.amount-alerts.index', ['show' => 'new']) }}" class="{{ $show === 'new' ? 'on' : '' }}">To review ({{ $unread }})</a>
                <a href="{{ route('admin.amount-alerts.index', ['show' => 'all']) }}" class="{{ $show === 'all' ? 'on' : '' }}">All</a>
            </nav>
        </div>
        @if($unread)
        <form method="POST" action="{{ route('admin.amount-alerts.review') }}" class="m-0" data-confirm="Mark every change shown up to now as reviewed?">
            @csrf <input type="hidden" name="up_to" value="{{ \App\Models\BookingAlert::max('id') }}">
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2-all me-1"></i>Mark all reviewed</button>
        </form>
        @endif
    </div>

    <div class="aa-card">
        @forelse($alerts as $al)
            @php $ev = \App\Models\BookingAlert::EVENTS[$al->event] ?? ['label' => $al->event, 'icon' => 'bi-dot', 'color' => '#4B5563']; @endphp
            <div class="aa-row {{ $al->reviewed_at ? 'done' : '' }}">
                <i class="bi {{ $ev['icon'] }}" style="color:{{ $ev['color'] }};font-size:1.2rem;"></i>
                <div style="flex:1;min-width:0;">
                    <div class="fw-semibold">{{ $ev['label'] }} ·
                        @if($al->booking_id)<a href="{{ route('admin.bookings.show', $al->booking_id) }}" style="color:#8A6D12;">{{ $al->booking_reference }}</a>@else{{ $al->booking_reference }}@endif
                        <span class="text-muted fw-normal">· {{ $al->guest_name }}</span></div>
                    @foreach($al->changes ?? [] as $field => [$from, $to])
                        <div>{{ $field }}: <span class="text-muted">{{ $from ?? '—' }}</span> <i class="bi bi-arrow-right"></i> <b>{{ $to ?? '—' }}</b></div>
                    @endforeach
                    <div class="small text-muted">By {{ $al->user->name ?? 'Website / system' }} · {{ $al->created_at->format('d M Y, H:i') }}@if($al->reviewed_at) · reviewed by {{ $al->reviewer->name ?? '—' }} on {{ $al->reviewed_at->format('d M, H:i') }}@endif</div>
                </div>
                @unless($al->reviewed_at)
                    <form method="POST" action="{{ route('admin.amount-alerts.review') }}" class="m-0">@csrf<input type="hidden" name="id" value="{{ $al->id }}"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2 me-1"></i>Reviewed</button></form>
                @endunless
            </div>
        @empty
            <div class="p-5 text-center text-muted"><i class="bi bi-shield-check fs-2 d-block mb-2" style="color:#16A34A;"></i>{{ $show === 'new' ? 'Nothing to review.' : 'No amount changes recorded yet.' }}</div>
        @endforelse
    </div>
    <div class="mt-3">{{ $alerts->links() }}</div>
</div>
@endsection
