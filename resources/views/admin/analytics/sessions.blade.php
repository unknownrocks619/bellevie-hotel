@extends('layouts.admin')
@section('page-title', 'Analytics — Sessions')
@section('content')
@php use App\Models\VisitorSession; use Illuminate\Support\Str; @endphp
<div class="ax">
@include('admin.analytics._tabs')

@section('page-heading')
    Visitor sessions
@endsection
@section('page-sub')
    {{ number_format($sessions->total()) }} visits · click a row to see the page journey
@endsection
@section('page-actions')
<div class="ph-scope ax">
    @include('admin.analytics._range')
</div>
@endsection
<form data-ajax-list method="GET" class="ax-card mb-3"><div class="d-flex flex-wrap gap-2 align-items-center p-3">
    @foreach(request()->only('range','from','to','path') as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <div class="position-relative flex-fill" style="min-width:220px;max-width:340px;">
        <i class="bi bi-search position-absolute" style="left:.7rem;top:50%;transform:translateY(-50%);color:var(--faint);font-size:.85rem;"></i>
        <input type="text" name="search" class="form-control form-control-sm" style="padding-left:2rem;border-radius:9px;border-color:var(--line);" placeholder="Page, referrer, campaign, IP…" value="{{ request('search') }}">
    </div>
    <select name="source" class="form-select form-select-sm" style="width:auto;border-radius:9px;border-color:var(--line);"><option value="">All sources</option>@foreach(VisitorSession::SOURCES as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach</select>
    <select name="device" class="form-select form-select-sm" style="width:auto;border-radius:9px;border-color:var(--line);"><option value="">All devices</option>@foreach(['desktop','mobile','tablet'] as $d)<option value="{{ $d }}" @selected(request('device') === $d)>{{ ucfirst($d) }}</option>@endforeach</select>
    <div class="form-check form-switch m-0 ms-1"><input class="form-check-input" type="checkbox" name="converted" value="1" id="conv" @checked(request('converted'))><label class="form-check-label" for="conv" style="font-size:.82rem;">Converted only</label></div>
    @if(request('path'))<span class="ax-chip">Visited <code>{{ request('path') }}</code> <a href="{{ request()->fullUrlWithQuery(['path' => null]) }}" class="text-decoration-none" style="color:var(--muted);">×</a></span>@endif
    <button class="ax-btn ms-auto"><i class="bi bi-funnel me-1"></i>Filter</button>
</div></form>

<div class="ax-card">
    <div class="table-responsive">
    <table class="ax-table">
        <thead><tr><th>Started</th><th>Visitor</th><th>Source</th><th>Journey</th><th class="text-end">Pages</th><th class="text-end">Time</th><th>Device</th><th>Outcome</th></tr></thead>
        <tbody>
        @forelse($sessions as $s)
            <tr style="cursor:pointer;" onclick="if(!event.target.closest('a'))location.href='{{ route('admin.analytics.sessions.show', $s) }}'">
                <td class="text-nowrap"><div class="fw-semibold">{{ $s->started_at->format('d M, H:i') }}</div><div style="font-size:.72rem;color:var(--faint);">{{ $s->started_at->diffForHumans() }}</div></td>
                <td><span class="ax-chip" style="{{ $s->is_new_visitor ? 'background:#2a78d614;color:#1d5fae;' : '' }}">{{ $s->is_new_visitor ? 'New' : 'Returning' }}</span></td>
                <td><span class="ax-chip" style="background:none;padding:0;"><i class="dot" style="background:var(--s-{{ $s->source }})"></i><strong>{{ $s->source_label }}</strong></span><div style="font-size:.74rem;color:var(--faint);">{{ Str::limit($s->channel_detail, 30) }}</div></td>
                <td style="font-size:.8rem;"><span title="{{ $s->landing_page }}">{{ Str::limit($s->landing_page, 30) }}</span>@if($s->page_views > 1)<div style="color:var(--faint);" title="{{ $s->exit_page }}"><i class="bi bi-arrow-return-right"></i> {{ Str::limit($s->exit_page, 30) }}</div>@endif</td>
                <td class="text-end fw-semibold">{{ $s->page_views }}</td>
                <td class="text-end">{{ $s->duration_label }}</td>
                <td style="font-size:.8rem;color:var(--muted);" class="text-nowrap"><i class="bi {{ $s->device_type === 'mobile' ? 'bi-phone' : ($s->device_type === 'tablet' ? 'bi-tablet' : 'bi-laptop') }} me-1"></i>{{ $s->browser }} · {{ $s->os }}</td>
                <td>
                    @if($s->lead)<a href="{{ route('admin.leads.show', $s->lead) }}" class="ax-chip text-decoration-none" style="background:var(--gold-soft);color:#8a6d12;"><i class="bi bi-funnel"></i>{{ $s->lead->reference }}</a>@endif
                    @if($s->booking_id)<a href="{{ route('admin.bookings.show', $s->booking_id) }}" class="ax-chip text-decoration-none" style="background:#16a34a14;color:#15803d;"><i class="bi bi-calendar-check"></i>Booking</a>@endif
                    @if(!$s->lead && !$s->booking_id)<span style="color:#d1d5db;">—</span>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="ax-empty"><i class="bi bi-people"></i>No sessions in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
@if($sessions->hasPages())<div class="mt-3">{{ $sessions->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
