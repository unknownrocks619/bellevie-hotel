@extends('layouts.admin')
@section('page-title', 'Google Sheet sync history')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@php
    $statusTone = ['ok' => 'green', 'stopped' => 'amber', 'failed' => 'red', 'running' => 'blue', 'unchanged' => ''];
    $keep = request()->except(['page']);
    $filtered = $f['direction'] !== '' || $f['kind'] !== '' || $f['building'] !== '' || $f['q'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['run'];
    $fmt = fn ($v) => $v === null || $v === '' ? '–' : $v;
@endphp
<div class="cs">
    <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Client Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><a href="{{ route('admin.sheet-setup.data.index') }}">Excel data</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Google Sheet history</span></div>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h1 class="cs-title"><i class="bi bi-clock-history" style="color:var(--gold)"></i>Google Sheet sync history</h1>
            <div class="cs-sub mt-1">Everything the sync has done in both directions, kept for good. <b>Pulled</b> = what the Google Sheet changed here; <b>Sent</b> = what staff changed here and was written to the sheet (with who changed it, and the cell). {{ number_format($total) }} {{ $total === 1 ? 'entry' : 'entries' }} so far.</div>
        </div>
        <div class="d-flex gap-2"><a href="{{ route('admin.sheet-setup.data.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back</a><a href="{{ route('admin.sheet-setup.data.sync.csv', $keep) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>CSV</a></div>
    </div>

    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-arrow-repeat"></i>Recent runs</h2><span class="cs-small cs-muted">The last 20 runs. Checks where the sheet had not changed are grouped into one row</span></div>
        <div style="overflow-x:auto;"><table class="cs-t2" style="min-width:720px;">
            <thead><tr><th>When</th><th>Direction</th><th>How</th><th>Result</th><th>What happened</th><th class="r">Changes</th></tr></thead>
            <tbody>
            @forelse($runs as $r)
                <tr @if($f['run'] === $r->id) style="background:#FFFBEB;" @endif>
                    <td>{{ $r->started_at->format('d/m/Y H:i') }}</td>
                    <td style="white-space:nowrap;">@if($r->direction === 'push')<span class="cs-pill blue"><i class="bi bi-arrow-right"></i> To the sheet</span>@else<span class="cs-pill"><i class="bi bi-arrow-left"></i> From the sheet</span>@endif</td>
                    <td>{{ ['schedule' => 'Automatic', 'manual' => ($r->direction === 'push' ? 'Send now' : 'Sync now') . ($r->user ? ' · ' . $r->user->name : ''), 'command' => 'Command line'][$r->trigger] ?? $r->trigger }}</td>
                    <td><span class="cs-pill {{ $statusTone[$r->status] ?? '' }}">{{ ucfirst($r->status) }}</span>@if(!empty($r->counts['repeats']))<span class="cs-small cs-muted"> ×{{ $r->counts['repeats'] + 1 }}</span>@endif</td>
                    <td style="max-width:460px;">{{ $r->message }}@if($r->status === 'unchanged' && !empty($r->counts['repeats']) && $r->finished_at)<span class="cs-small cs-muted"> · last check {{ $r->finished_at->format('d/m/Y H:i') }}</span>@endif @if($r->editor_name)<div class="cs-small cs-muted">Sheet last edited by {{ $r->editor_name }}@if($r->edited_at) at {{ $r->edited_at->format('d/m/Y H:i') }}@endif</div>@endif</td>
                    <td class="r"><a href="{{ route('admin.sheet-setup.data.sync.index', ['run' => $r->id]) }}">{{ $r->changes()->count() }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center py-4 cs-muted">No sync has run yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    <div class="cs-card">
        <form method="GET" action="{{ route('admin.sheet-setup.data.sync.index') }}" class="cp-fil">
            @if($f['run'])<input type="hidden" name="run" value="{{ $f['run'] }}">@endif
            <div style="flex:1 1 200px;"><label>Search</label><input name="q" value="{{ $f['q'] }}" class="form-control" placeholder="Guest, room or note"></div>
            <div><label>Direction</label><select name="direction" class="form-select"><option value="">Both</option><option value="pull" @selected($f['direction'] === 'pull')>Pulled from the sheet</option><option value="push" @selected($f['direction'] === 'push')>Sent to the sheet</option></select></div>
            <div><label>What</label><select name="kind" class="form-select"><option value="">Everything</option>@foreach($kinds as $k => [$label])<option value="{{ $k }}" @selected($f['kind'] === $k)>{{ $label }}</option>@endforeach</select></div>
            <div><label>Building</label><select name="building" class="form-select"><option value="">All</option>@foreach($buildings as $b)<option value="{{ $b }}" @selected($f['building'] === $b)>{{ $b }}</option>@endforeach</select></div>
            <div><label>From</label><input type="date" name="from" value="{{ $f['from'] }}" class="form-control"></div>
            <div><label>To</label><input type="date" name="to" value="{{ $f['to'] }}" class="form-control"></div>
            <div class="d-flex gap-2"><button class="cs-btn dark">Filter</button>@if($filtered)<a href="{{ route('admin.sheet-setup.data.sync.index') }}" class="cs-btn">Clear</a>@endif</div>
        </form>
        @if($run)<div class="px-3 pb-2 cs-small cs-muted">Showing run {{ $run->id }} of {{ $run->started_at->format('d/m/Y H:i') }}: {{ $run->message }}</div>@endif
        <div style="overflow-x:auto;"><table class="cs-t2">
            <thead><tr><th>When</th><th>What</th><th>Room</th><th>Guest</th><th>Field</th><th>Before</th><th>After</th><th>Changed by</th></tr></thead>
            <tbody>
            @forelse($changes as $c)
                <tr>
                    <td style="white-space:nowrap;">{{ $c->occurred_at->format('d/m/Y H:i') }}</td>
                    <td><span class="cs-pill {{ $c->tone() }}">{{ $c->label() }}</span><div class="cs-small cs-muted">{{ $c->isPush() ? 'to the sheet' : 'from the sheet' }}</div></td>
                    <td style="white-space:nowrap;">@if($c->room_id && auth()->user()->canRoute('admin.sheet.rooms.history'))<a href="{{ route('admin.sheet.rooms.history', $c->room_id) }}" style="color:inherit;">{{ $c->room }}</a>@else{{ $fmt($c->room) }}@endif<div class="cs-small cs-muted">{{ $c->building }}</div></td>
                    <td>@if($c->stay_id)<a href="{{ route('admin.sheet.index', ['open' => $c->stay_id]) }}" style="color:inherit;">{{ $fmt($c->guest) }}</a>@else{{ $fmt($c->guest) }}@endif</td>
                    <td>{{ $fmt($c->field) }}@if($c->cell)<div class="cs-small cs-muted">{{ $c->cell }}</div>@endif</td>
                    <td>{{ $fmt($c->old_value) }}</td>
                    <td>{{ $fmt($c->new_value) }}@if((!$c->field || in_array($c->kind, ['push_skipped', 'push_failed'], true)) && $c->message)<div class="cs-small cs-muted">{{ $c->message }}</div>@endif</td>
                    <td>@if($c->isPush()){{ $c->user_name ?: 'System' }}<div class="cs-small cs-muted">in the system</div>@else{{ $c->editor_name ?: '–' }}@if($c->editor_name)<div class="cs-small cs-muted">in the Google Sheet</div>@endif @endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center py-5 cs-muted">@if($filtered)Nothing matches these filters.@else Nothing has been synced yet.@endif</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($changes->hasPages())<div class="p-3">{{ $changes->links() }}</div>@endif
    </div>
</div>
@endsection
