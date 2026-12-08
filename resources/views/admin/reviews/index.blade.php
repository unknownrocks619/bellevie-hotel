@extends('layouts.admin')
@section('page-title', 'Guest Reviews')
@section('content')
@php
    use App\Models\Review;
    $avg = (float) ($stats->average ?? 0);
    $total = (int) ($stats->total ?? 0);
    $maxBucket = max(1, (int) $distribution->max());
@endphp
<style>
    .rv-stat { background:#fff; border-radius:10px; padding:1rem 1.25rem; box-shadow:0 1px 3px rgba(0,0,0,.06); height:100%; }
    .rv-stat .lbl { font-size:.75rem; text-transform:uppercase; letter-spacing:.06em; color:#6b7280; font-weight:600; }
    .rv-stat .val { font-size:1.6rem; font-weight:700; color:#0D1B2A; line-height:1.2; }
    .rv-dist { display:grid; grid-template-columns:auto 1fr auto; gap:.3rem .6rem; align-items:center; font-size:.8rem; }
    .rv-dist .bar { height:8px; background:#f1f1f1; border-radius:4px; overflow:hidden; }
    .rv-dist .bar > span { display:block; height:100%; background:#C9A227; border-radius:0 4px 4px 0; }
    .rv-stars { color:#C9A227; letter-spacing:.04em; white-space:nowrap; }
    .rv-comment { white-space:pre-line; font-size:.88rem; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <p class="text-muted mb-0 small">Reviews guests leave from the thank-you email or the QR code at checkout. Only <strong>published</strong> reviews appear on the room page.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="rv-stat">
        <div class="lbl">Average rating</div>
        <div class="val">{{ $total ? number_format($avg, 1) : '—' }} <span class="rv-stars fs-6" aria-hidden="true">{{ $total ? str_repeat('★', (int) round($avg)) . str_repeat('☆', 5 - (int) round($avg)) : '' }}</span></div>
    </div></div>
    <div class="col-6 col-lg-2"><div class="rv-stat"><div class="lbl">Total reviews</div><div class="val">{{ $total }}</div></div></div>
    <div class="col-6 col-lg-2"><div class="rv-stat"><div class="lbl">Awaiting approval</div><div class="val" style="{{ $stats->pending ? 'color:#b45309' : '' }}">{{ (int) $stats->pending }}</div></div></div>
    <div class="col-6 col-lg-2"><div class="rv-stat"><div class="lbl">Published</div><div class="val">{{ (int) $stats->approved }}</div></div></div>
    <div class="col-12 col-lg-3"><div class="rv-stat">
        <div class="lbl mb-2">Rating breakdown</div>
        <div class="rv-dist">
            @foreach([5,4,3,2,1] as $n)
                @php $c = (int) ($distribution[$n] ?? 0); @endphp
                <span>{{ $n }}★</span>
                <span class="bar" title="{{ $c }} review{{ $c === 1 ? '' : 's' }} with {{ $n }} star{{ $n > 1 ? 's' : '' }}"><span style="width:{{ $c ? max(4, round($c / $maxBucket * 100)) : 0 }}%"></span></span>
                <span class="text-muted">{{ $c }}</span>
            @endforeach
        </div>
    </div></div>
</div>

<div class="card mb-3"><div class="card-body py-3">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3"><input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Guest, email, booking ref or text…" aria-label="Search reviews"></div>
        <div class="col-md-2">
            <select name="status" class="form-select form-select-sm" aria-label="Status">
                <option value="">All statuses</option>
                @foreach(Review::STATUSES as $k => $s)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $s['label'] }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="room" class="form-select form-select-sm" aria-label="Room">
                <option value="">All rooms</option>
                @foreach($rooms as $r)<option value="{{ $r->id }}" @selected((string) request('room') === (string) $r->id)>{{ $r->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2">
            <select name="rating" class="form-select form-select-sm" aria-label="Rating">
                <option value="">Any rating</option>
                @foreach([5,4,3,2,1] as $n)<option value="{{ $n }}" @selected((string) request('rating') === (string) $n)>{{ $n }}★</option>@endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-funnel"></i> Filter</button>
            @if(request()->hasAny(['search', 'status', 'room', 'rating']))<a href="{{ route('admin.reviews.index') }}" class="btn btn-sm btn-link">Clear</a>@endif
        </div>
    </form>
</div></div>

<div class="card">
    <div class="list-group list-group-flush">
        @forelse($reviews as $rv)
            @php $st = Review::STATUSES[$rv->status] ?? Review::STATUSES['pending']; @endphp
            <div class="list-group-item py-3">
                <div class="d-flex justify-content-between gap-3 flex-wrap">
                    <div class="flex-grow-1" style="min-width:260px;">
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <span class="rv-stars fs-6" aria-label="{{ $rv->rating }} out of 5 stars">{{ $rv->stars }}</span>
                            <span class="badge" style="background:{{ $st['color'] }}1f;color:{{ $st['color'] }};border:1px solid {{ $st['color'] }}40;">{{ $st['label'] }}</span>
                            <span class="small text-muted">{{ $rv->room->name ?? 'Room removed' }}</span>
                        </div>
                        @if($rv->title)<div class="fw-semibold">{{ $rv->title }}</div>@endif
                        @if($rv->comment)<div class="rv-comment text-body mt-1">{{ $rv->comment }}</div>@else<div class="small text-muted fst-italic">No comment, rating only.</div>@endif
                        <div class="small text-muted mt-2">
                            {{ $rv->guest_name }}@if($rv->guest_email) · @contactEmail($rv->guest_email) @endif
                            · {{ $rv->created_at->format('d M Y, H:i') }}
                            · via {{ Review::VIA[$rv->via] ?? 'link' }}
                            @if($rv->booking)
                                · @canroute('admin.bookings.show')<a href="{{ route('admin.bookings.show', $rv->booking) }}">{{ $rv->booking->booking_reference }}</a>@else{{ $rv->booking->booking_reference }}@endcanroute
                            @endif
                        </div>
                    </div>
                    <div class="d-flex align-items-start gap-1">
                        @canroute('admin.reviews.status')
                            @if($rv->status !== 'approved')
                            <form action="{{ route('admin.reviews.status', $rv) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="status" value="approved">
                                <button class="btn btn-sm text-white" style="background:#16a34a;"><i class="bi bi-check-lg me-1"></i>Publish</button></form>
                            @endif
                            @if($rv->status !== 'hidden')
                            <form action="{{ route('admin.reviews.status', $rv) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="status" value="hidden">
                                <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye-slash me-1"></i>Hide</button></form>
                            @endif
                        @endcanroute
                        @canroute('admin.reviews.destroy')
                        <form action="{{ route('admin.reviews.destroy', $rv) }}" method="POST" data-confirm="Delete this review permanently?">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete review"><i class="bi bi-trash"></i></button></form>
                        @endcanroute
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5">
                <i class="bi bi-star fs-1 d-block mb-2" style="color:#C9A22780;"></i>
                No reviews yet. When a booking is checked out, use <strong>Show review QR</strong> or <strong>Send thank-you &amp; review email</strong> on the booking.
            </div>
        @endforelse
    </div>
</div>
<div class="mt-3">{{ $reviews->links() }}</div>
@endsection
