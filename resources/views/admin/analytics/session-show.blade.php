@extends('layouts.admin')
@section('page-title', 'Analytics — Session')
@section('content')
@php $dur = fn($s) => $s === null ? null : ($s < 60 ? $s . 's' : floor($s / 60) . 'm ' . ($s % 60) . 's'); $maxT = max(1, $session->pageViews->max('seconds_on_page') ?? 1); @endphp
<div class="ax">
@include('admin.analytics._tabs')

<div class="ax-head">
    <div>
        <h1 class="ax-h1">Session on {{ $session->started_at->format('d M Y, H:i') }}</h1>
        <div class="ax-h1-sub">{{ $session->is_new_visitor ? 'New' : 'Returning' }} visitor · {{ $session->source_label }} · {{ $session->page_views }} pages · {{ $session->duration_label }}</div>
    </div>
    <a href="{{ route('admin.analytics.sessions') }}" class="ax-btn text-decoration-none"><i class="bi bi-arrow-left me-1"></i>All sessions</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Page journey</div><div class="ax-card-sub">In order visited · bar = time spent on page</div></div></div>
            <div class="ax-card-body">
                <ol class="list-unstyled m-0">
                @foreach($session->pageViews as $i => $pv)
                    <li class="d-flex gap-3 pb-3 position-relative">
                        <div style="flex:0 0 26px;height:26px;border-radius:50%;background:{{ $loop->first ? 'var(--gold)' : ($loop->last ? 'var(--ink)' : '#f3f4f6') }};color:{{ $loop->first || $loop->last ? '#fff' : 'var(--muted)' }};font-size:.72rem;font-weight:600;display:flex;align-items:center;justify-content:center;z-index:1;">{{ $i + 1 }}</div>
                        @unless($loop->last)<div style="position:absolute;left:12px;top:26px;bottom:0;width:2px;background:#f3f4f6;"></div>@endunless
                        <div class="flex-fill" style="min-width:0;">
                            <div class="d-flex justify-content-between gap-2" style="font-size:.86rem;">
                                <a href="{{ $pv->full_url ?: url($pv->path) }}" target="_blank" class="text-decoration-none fw-semibold text-truncate" style="color:var(--ink);">{{ $pv->path }}</a>
                                <span style="color:var(--faint);font-size:.76rem;white-space:nowrap;">{{ $pv->viewed_at->format('H:i:s') }}</span>
                            </div>
                            @if($pv->full_url && str_contains($pv->full_url, '?'))<div class="text-truncate" style="font-size:.74rem;color:var(--faint);">?{{ parse_url($pv->full_url, PHP_URL_QUERY) }}</div>@endif
                            @if($pv->seconds_on_page !== null)
                                <div class="d-flex align-items-center gap-2 mt-1"><div style="height:4px;width:{{ max(2, round($pv->seconds_on_page / $maxT * 100)) }}%;max-width:70%;background:var(--gold);border-radius:3px;"></div><span style="font-size:.74rem;color:var(--muted);">{{ $dur($pv->seconds_on_page) }}</span></div>
                            @elseif($loop->last)<div style="font-size:.74rem;color:var(--faint);" class="mt-1">exit page</div>@endif
                        </div>
                    </li>
                @endforeach
                </ol>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        @if($session->lead || $session->booking)
        <div class="ax-card" style="border-color:#C9A22766;">
            <div class="ax-card-body pt-3">
                <div class="ax-card-title mb-2"><i class="bi bi-bullseye me-1" style="color:var(--gold)"></i>Converted</div>
                @if($session->lead)<div style="font-size:.86rem;">Lead <a href="{{ route('admin.leads.show', $session->lead) }}">{{ $session->lead->reference }}</a> — {{ $session->lead->contact_name }}</div>@endif
                @if($session->booking)<div style="font-size:.86rem;">Booking <a href="{{ route('admin.bookings.show', $session->booking) }}">{{ $session->booking->booking_reference }}</a></div>@endif
            </div>
        </div>
        @endif

        <div class="ax-card">
            <div class="ax-card-head"><div class="ax-card-title">Details</div></div>
            <div class="ax-card-body p-0">
                <table class="ax-table">
                    <tr><td style="color:var(--muted);">Source</td><td><span class="ax-chip" style="background:none;padding:0;"><i class="dot" style="background:var(--s-{{ $session->source }})"></i>{{ $session->source_label }}</span></td></tr>
                    @if($session->referrer)<tr><td style="color:var(--muted);">Referrer</td><td style="word-break:break-all;font-size:.78rem;">{{ \Illuminate\Support\Str::limit($session->referrer, 100) }}</td></tr>@endif
                    @foreach(['utm_source' => 'UTM source', 'utm_medium' => 'UTM medium', 'utm_campaign' => 'Campaign', 'utm_term' => 'Term', 'utm_content' => 'Content'] as $f => $l)
                        @if($session->$f)<tr><td style="color:var(--muted);">{{ $l }}</td><td>{{ $session->$f }}</td></tr>@endif
                    @endforeach
                    <tr><td style="color:var(--muted);">Device</td><td>{{ ucfirst($session->device_type) }} · {{ $session->browser }} · {{ $session->os }}</td></tr>
                    <tr><td style="color:var(--muted);">Language</td><td>{{ $session->language ?: '—' }}</td></tr>
                    <tr><td style="color:var(--muted);">IP address</td><td>{{ $session->ip_address }}</td></tr>
                </table>
            </div>
        </div>

        @if($history->isNotEmpty())
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Previous visits</div><div class="ax-card-sub">Same browser</div></div></div>
            <div class="ax-card-body">
                <ul class="ax-bars">
                    @foreach($history as $h)
                        <li><div class="row1" style="margin:0;"><span class="lbl"><a href="{{ route('admin.analytics.sessions.show', $h) }}">{{ $h->started_at->format('d M Y, H:i') }}</a></span><span class="val" style="font-weight:500;">{{ $h->source_label }} · {{ $h->page_views }}p @if($h->lead_id)<span class="ax-chip" style="background:var(--gold-soft);color:#8a6d12;">lead</span>@endif</span></div></li>
                    @endforeach
                </ul>
            </div>
        </div>
        @endif
    </div>
</div>
</div>
@endsection
