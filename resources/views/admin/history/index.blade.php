@extends('layouts.admin')
@section('page-title', $module ? \App\Models\ActivityLog::moduleLabel($module) . ' — History' : 'History')
@section('content')
@php use App\Models\ActivityLog; @endphp
<style>
    .hx-item { display:grid; grid-template-columns:auto 1fr auto; gap:.85rem; padding:.9rem 1.1rem; border-bottom:1px solid #f1f1f1; }
    .hx-item:last-child { border-bottom:0; }
    .hx-avatar { width:34px; height:34px; border-radius:50%; background:#0D1B2A; color:#C9A227; font-size:.75rem; font-weight:700; display:flex; align-items:center; justify-content:center; }
    .hx-badge { font-size:.7rem; font-weight:600; padding:.15rem .5rem; border-radius:999px; }
    .hx-mod { font-size:.72rem; color:#6b7280; background:#f3f4f6; border-radius:4px; padding:.1rem .45rem; }
    .hx-when { font-size:.75rem; color:#6b7280; white-space:nowrap; text-align:right; }
    .hx-details summary { cursor:pointer; font-size:.78rem; color:#8a6d12; margin-top:.35rem; list-style:none; }
    .hx-details summary::-webkit-details-marker { display:none; }
    .hx-details[open] summary .bi-chevron-right { transform:rotate(90deg); }
    .hx-details .bi-chevron-right { display:inline-block; transition:transform .15s; }
    .hx-changes { font-size:.78rem; margin:.5rem 0 0; }
    .hx-changes th { font-weight:600; color:#6b7280; background:#fafafa; }
    .hx-changes td, .hx-changes th { padding:.3rem .5rem; vertical-align:top; word-break:break-word; }
    .hx-old { color:#b91c1c; text-decoration:line-through; text-decoration-color:#b91c1c60; }
    .hx-new { color:#15803d; }
    .hx-rec { font-size:.75rem; font-weight:600; color:#0D1B2A; margin-top:.4rem; }
</style>

@section('page-sub')
    <i class="bi bi-shield-lock me-1"></i>@if(request('subject_type'))Every change made to this record only: who did it, when, and what changed.@else Read-only record of every change made in the admin panel: who did it, when, and what changed.@endif
@endsection
<div class="card mb-3"><div class="card-body py-3">
    <form data-ajax-list method="GET" class="row g-2 align-items-end">
        @if(request('subject_type'))
            <input type="hidden" name="subject_type" value="{{ request('subject_type') }}">
            <input type="hidden" name="subject_id" value="{{ request('subject_id') }}">
        @endif
        <div class="col-md-3"><label class="form-label small mb-1" for="hxSearch">Search</label>
            <input type="text" name="search" id="hxSearch" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Record, description or user…"></div>
        @if(request('subject_type'))
            <input type="hidden" name="module" value="{{ $module }}">
        @else
        <div class="col-md-2"><label class="form-label small mb-1" for="hxModule">Section</label>
            <select name="module" id="hxModule" class="form-select form-select-sm">
                <option value="">All sections</option>
                @foreach($modules as $k => $label)<option value="{{ $k }}" @selected($module === $k)>{{ $label }}</option>@endforeach
            </select></div>
        @endif
        <div class="col-md-2"><label class="form-label small mb-1" for="hxUser">User</label>
            <select name="user" id="hxUser" class="form-select form-select-sm">
                <option value="">Everyone</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected((string) request('user') === (string) $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
        <div class="col-md-1"><label class="form-label small mb-1" for="hxAction">Action</label>
            <select name="action" id="hxAction" class="form-select form-select-sm">
                <option value="">Any</option>
                @foreach(ActivityLog::ACTIONS as $k => $a)<option value="{{ $k }}" @selected(request('action') === $k)>{{ $a['label'] }}</option>@endforeach
            </select></div>
        <div class="col-md-1"><label class="form-label small mb-1" for="hxFrom">From</label><input type="date" name="from" id="hxFrom" value="{{ request('from') }}" class="form-control form-control-sm"></div>
        <div class="col-md-1"><label class="form-label small mb-1" for="hxTo">To</label><input type="date" name="to" id="hxTo" value="{{ request('to') }}" class="form-control form-control-sm"></div>
        <div class="col-md-2 d-flex gap-1">
            <button class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-funnel"></i> Filter</button>
            @if(request()->hasAny(['search', 'user', 'action', 'from', 'to']))
                <a href="{{ route('admin.history.index', array_filter(['module' => $module, 'subject_type' => request('subject_type'), 'subject_id' => request('subject_id')])) }}" class="btn btn-sm btn-link">Clear</a>
            @endif
        </div>
    </form>
</div></div>

<div class="card">
    @forelse($logs as $log)
        @php
            $act = ActivityLog::ACTIONS[$log->action] ?? ['label' => ucfirst($log->action), 'color' => '#6b7280', 'icon' => 'bi-dot'];
            $name = $log->user_name ?? 'System';
            $initials = collect(explode(' ', $name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
            $changes = collect($log->changes ?? []);
            $fieldCount = $changes->sum(fn ($c) => count($c['fields'] ?? []));
        @endphp
        <div class="hx-item">
            <div class="hx-avatar" title="{{ $name }}" aria-hidden="true">{{ $initials ?: '?' }}</div>
            <div style="min-width:0;">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="hx-badge" style="background:{{ $act['color'] }}18;color:{{ $act['color'] }};"><i class="bi {{ $act['icon'] }} me-1"></i>{{ $act['label'] }}</span>
                    <span class="hx-mod">{{ $log->module_label }}</span>
                </div>
                <div class="mt-1"><strong>{{ $name }}</strong> {{ \App\Support\Contact::text(lcfirst($log->description)) }}</div>
                @if($changes->isNotEmpty())
                    <details class="hx-details">
                        @php
                            $recText = $changes->count() . ' ' . \Illuminate\Support\Str::plural('record', $changes->count());
                            $summaryText = $fieldCount
                                ? $fieldCount . ' ' . \Illuminate\Support\Str::plural('field', $fieldCount) . ' changed across ' . $recText
                                : $recText . ' affected';
                        @endphp
                        <summary><i class="bi bi-chevron-right me-1"></i>{{ $summaryText }}</summary>
                        @foreach($changes as $c)
                            {{-- Day and shift closes were once stored as [label, url]. --}}
                            @php($link = is_array($c['link'] ?? null) ? ($c['link']['url'] ?? null) : ($c['link'] ?? null))
                            <div class="hx-rec">
                                {{ ucfirst($c['event'] ?? '') }} {{ $c['model'] ?? '' }} “{{ $c['label'] ?? '' }}”
                                @if($link)<a href="{{ $link }}" target="_blank" rel="noopener" class="ms-1 small" style="color:#8A6D12;"><i class="bi bi-box-arrow-up-right"></i> View</a>@endif
                            </div>
                            @if(!empty($c['fields']))
                                <table class="table table-sm hx-changes mb-1">
                                    <thead><tr><th style="width:24%;">Field</th><th style="width:38%;">Before</th><th>After</th></tr></thead>
                                    <tbody>
                                    @foreach($c['fields'] as $field => $pair)
                                        <tr>
                                            <td>{{ \Illuminate\Support\Str::headline($field) }}</td>
                                            <td>@if(($pair[0] ?? null) === null || $pair[0] === '')<span class="text-muted">—</span>@else<span class="hx-old">{{ is_bool($pair[0]) ? ($pair[0] ? 'Yes' : 'No') : \App\Support\Contact::field($field, $pair[0]) }}</span>@endif</td>
                                            <td>@if(($pair[1] ?? null) === null || $pair[1] === '')<span class="text-muted">—</span>@else<span class="hx-new">{{ is_bool($pair[1]) ? ($pair[1] ? 'Yes' : 'No') : \App\Support\Contact::field($field, $pair[1]) }}</span>@endif</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            @endif
                        @endforeach
                    </details>
                @endif
            </div>
            <div class="hx-when">
                <div title="{{ $log->created_at->format('d M Y, H:i:s') }}">{{ $log->created_at->diffForHumans() }}</div>
                <div>{{ $log->created_at->format('d M Y, H:i') }}</div>
                @if($log->ip)<div class="text-muted" style="font-size:.7rem;">{{ $log->ip }}</div>@endif
            </div>
        </div>
    @empty
        <div class="text-center text-muted py-5">
            <i class="bi bi-clock-history fs-1 d-block mb-2" style="color:#C9A22780;"></i>
            No history yet{{ $module ? ' for ' . ActivityLog::moduleLabel($module) : '' }}. Changes made from now on will appear here.
        </div>
    @endforelse
</div>
<div class="mt-3">{{ $logs->links() }}</div>
@endsection
