@extends('layouts.admin')
@section('page-title', 'Leads & Enquiries')
@section('content')
@php use App\Models\Lead; $__canMove = auth()->user()->canRoute('admin.leads.status'); $fmt = fn($v) => $currency . number_format((float) $v, 0); @endphp

<style>
    .kpi { background:#fff; border-radius:8px; padding:1rem 1.25rem; box-shadow:0 1px 3px rgba(0,0,0,.08); height:100%; }
    .kpi .v { font-size:1.5rem; font-weight:700; color:#0D1B2A; line-height:1.2; }
    .kpi .l { font-size:.75rem; text-transform:uppercase; letter-spacing:.05em; color:#888; }
    .kpi.alert-kpi .v { color:#dc3545; }
    .stage-pill { display:inline-block; padding:.2rem .6rem; border-radius:20px; font-size:.72rem; font-weight:600; color:#fff; white-space:nowrap; }
    .prio-dot { width:9px; height:9px; border-radius:50%; display:inline-block; }
    .board { display:flex; gap:1rem; overflow-x:auto; padding-bottom:1rem; }
    .board-col { flex:0 0 270px; background:#eef0f3; border-radius:8px; display:flex; flex-direction:column; max-height:calc(100vh - 330px); }
    .board-col-head { padding:.75rem 1rem; font-weight:600; font-size:.85rem; border-top:4px solid; border-radius:8px 8px 0 0; background:#fff; }
    .board-col-body { padding:.6rem; overflow-y:auto; flex:1; min-height:120px; }
    .board-col-body.drag-over { background:#e2e6ea; }
    .lead-card { background:#fff; border-radius:6px; padding:.65rem .75rem; margin-bottom:.5rem; box-shadow:0 1px 2px rgba(0,0,0,.08); cursor:grab; font-size:.82rem; border-left:3px solid transparent; }
    .lead-card:hover { box-shadow:0 2px 6px rgba(0,0,0,.15); }
    .lead-card a { color:inherit; text-decoration:none; }
    .overdue { color:#dc3545; font-weight:600; }
</style>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3 col-xl"><div class="kpi"><div class="l">Open Leads</div><div class="v">{{ $stats['open'] }}</div><small class="text-muted">{{ $stats['new_week'] }} new this week</small></div></div>
    <div class="col-6 col-md-3 col-xl"><a href="{{ route('admin.leads.index', ['status' => 'attention']) }}" class="text-decoration-none"><div class="kpi {{ $stats['attention'] ? 'alert-kpi' : '' }}"><div class="l">Needs Follow-up</div><div class="v">{{ $stats['attention'] }}</div><small class="text-muted">overdue or past decision date</small></div></a></div>
    <div class="col-6 col-md-3 col-xl"><div class="kpi"><div class="l">Pipeline Value</div><div class="v">{{ $fmt($stats['pipeline']) }}</div><small class="text-muted">weighted {{ $fmt($stats['weighted']) }}</small></div></div>
    <div class="col-6 col-md-3 col-xl"><div class="kpi"><div class="l">Won This Month</div><div class="v" style="color:#198754;">{{ $stats['won_count'] }}</div><small class="text-muted">{{ $fmt($stats['won_value']) }}</small></div></div>
    <div class="col-6 col-md-3 col-xl"><div class="kpi"><div class="l">Win Rate (Month)</div><div class="v">{{ $stats['win_rate'] !== null ? $stats['win_rate'].'%' : '—' }}</div><small class="text-muted">won ÷ closed</small></div></div>
</div>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="d-flex flex-wrap gap-1">
        @php $tabs = ['' => 'All', 'open' => 'Open', 'attention' => 'Needs Follow-up'] + collect(Lead::STATUSES)->map->label->all(); @endphp
        @foreach($tabs as $k => $label)
            @php $active = (string) request('status') === (string) $k; @endphp
            <a href="{{ route('admin.leads.index', array_merge(request()->except('status', 'page'), $k !== '' ? ['status' => $k] : [])) }}"
               class="btn btn-sm {{ $active ? 'text-white' : 'btn-outline-secondary' }}" style="{{ $active ? 'background:#C9A227;border:none;' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
    <div class="d-flex gap-2">
        <div class="btn-group btn-group-sm">
            <a href="{{ route('admin.leads.index', array_merge(request()->except('view','page'), ['view' => 'list'])) }}" class="btn {{ $view === 'list' ? 'btn-dark' : 'btn-outline-secondary' }}"><i class="bi bi-list-ul"></i> List</a>
            <a href="{{ route('admin.leads.index', array_merge(request()->except('view','page'), ['view' => 'board'])) }}" class="btn {{ $view === 'board' ? 'btn-dark' : 'btn-outline-secondary' }}"><i class="bi bi-kanban"></i> Board</a>
        </div>
        @canroute('admin.leads.create')
        <a href="{{ route('admin.leads.create') }}" class="btn btn-sm text-white" style="background:#C9A227;border:none;"><i class="bi bi-plus-lg me-1"></i>New Lead</a>
        @endcanroute
    </div>
</div>

<form method="GET" class="card mb-3"><div class="card-body py-2">
    <input type="hidden" name="view" value="{{ $view }}">
    @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    <div class="row g-2 align-items-center">
        <div class="col-md-4"><input type="text" name="search" class="form-control form-control-sm" placeholder="Search name, organization, phone, email, ref…" value="{{ request('search') }}"></div>
        <div class="col-md-2"><select name="source" class="form-select form-select-sm"><option value="">All sources</option>@foreach(Lead::SOURCES as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-md-2"><select name="priority" class="form-select form-select-sm"><option value="">All priorities</option>@foreach(Lead::PRIORITIES as $k => $p)<option value="{{ $k }}" @selected(request('priority') === $k)>{{ $p['label'] }}</option>@endforeach</select></div>
        <div class="col-md-2"><select name="assigned" class="form-select form-select-sm"><option value="">Anyone</option><option value="none" @selected(request('assigned') === 'none')>Unassigned</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected((string) request('assigned') === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-funnel"></i> Filter</button>@if(request()->hasAny(['search','source','priority','assigned']))<a href="{{ route('admin.leads.index', ['view' => $view]) }}" class="btn btn-sm btn-link">Clear</a>@endif</div>
    </div>
</div></form>

@if($view === 'list')
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>Lead</th>
                    <th>Enquiry</th>
                    <th>Dates</th>
                    <th class="text-end">Value</th>
                    <th>Stage</th>
                    <th>Follow-up</th>
                    <th>Owner</th>
                </tr>
            </thead>
            <tbody>
            @forelse($leads as $lead)
                <tr style="cursor:pointer;" onclick="if(!event.target.closest('a,button,form'))location.href='{{ route('admin.leads.show', $lead) }}'">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="prio-dot" style="background:{{ Lead::PRIORITIES[$lead->priority]['color'] ?? '#ccc' }}" title="{{ ucfirst($lead->priority) }}"></span>
                            <div>
                                <a href="{{ route('admin.leads.show', $lead) }}" class="fw-semibold text-dark text-decoration-none">{{ $lead->contact_name }}</a>
                                <div class="small text-muted">{{ $lead->organization ?: ($lead->email ?: $lead->phone) }}</div>
                                <div class="small text-muted" style="font-size:.7rem;">{{ $lead->reference }} · {{ Lead::SOURCES[$lead->source] ?? $lead->source }}</div>
                            </div>
                        </div>
                    </td>
                    <td class="small">
                        {{ Lead::ENQUIRY_TYPES[$lead->enquiry_type] ?? $lead->enquiry_type }}
                        @if($lead->needs_conference)<div class="text-muted"><i class="bi bi-easel"></i> {{ $lead->conference_pax ?? '?' }} pax</div>@endif
                    </td>
                    <td class="small text-muted">
                        @if($lead->check_in){{ $lead->check_in->format('d M') }}@if($lead->check_out) – {{ $lead->check_out->format('d M Y') }}@endif @elseif($lead->conference_start_date){{ $lead->conference_start_date->format('d M Y') }} @else — @endif
                    </td>
                    <td class="text-end small fw-semibold">{{ $lead->estimated_value > 0 ? $fmt($lead->estimated_value) : '—' }}</td>
                    <td><span class="stage-pill" style="background:{{ $lead->status_color }}">{{ $lead->status_label }}</span></td>
                    <td class="small">
                        @if($lead->isOpen() && $lead->next_follow_up_at)
                            <span class="{{ $lead->is_follow_up_overdue ? 'overdue' : 'text-muted' }}"><i class="bi bi-alarm"></i> {{ $lead->next_follow_up_at->diffForHumans() }}</span>
                        @elseif($lead->isOpen())<span class="text-muted">not set</span>
                        @else <span class="text-muted">{{ $lead->closed_at?->format('d M Y') }}</span>@endif
                        @if($lead->is_decision_overdue)<div class="overdue" style="font-size:.72rem;">decision overdue</div>@endif
                    </td>
                    <td class="small text-muted">{{ $lead->assignee->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center py-5 text-muted">
                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>No leads found.
                    <div class="mt-2">@canroute('admin.leads.create')<a href="{{ route('admin.leads.create') }}" class="btn btn-sm text-white" style="background:#C9A227;border:none;">Record the first enquiry</a>@endcanroute</div>
                </td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
</div>
@if($leads->hasPages())<div class="mt-3">{{ $leads->links('pagination::bootstrap-5') }}</div>@endif

@else
<div class="board" id="leadBoard">
    @foreach(Lead::STATUSES as $key => $s)
        @php $col = $leads->get($key, collect()); @endphp
        <div class="board-col">
            <div class="board-col-head d-flex justify-content-between" style="border-top-color:{{ $s['color'] }};">
                <span>{{ $s['label'] }} <span class="text-muted fw-normal">({{ $col->count() }})</span></span>
                <span class="text-muted fw-normal small">{{ $fmt($col->sum('estimated_value')) }}</span>
            </div>
            <div class="board-col-body" data-status="{{ $key }}">
                @foreach($col as $lead)
                    <div class="lead-card" draggable="{{ $__canMove ? 'true' : 'false' }}" data-id="{{ $lead->id }}" data-url="{{ route('admin.leads.status', $lead) }}" style="border-left-color:{{ Lead::PRIORITIES[$lead->priority]['color'] ?? '#ccc' }}">
                        <a href="{{ route('admin.leads.show', $lead) }}">
                            <div class="fw-semibold">{{ $lead->contact_name }}</div>
                            @if($lead->organization)<div class="text-muted">{{ $lead->organization }}</div>@endif
                            <div class="d-flex justify-content-between mt-1">
                                <span class="text-muted">{{ $lead->check_in?->format('d M') ?? ($lead->conference_start_date?->format('d M') ?? '') }}</span>
                                <span class="fw-semibold">{{ $lead->estimated_value > 0 ? $fmt($lead->estimated_value) : '' }}</span>
                            </div>
                            @if($lead->is_follow_up_overdue || $lead->is_decision_overdue)<div class="overdue mt-1" style="font-size:.72rem;"><i class="bi bi-exclamation-circle"></i> {{ $lead->is_decision_overdue ? 'decision overdue' : 'follow-up due' }}</div>@endif
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<div class="modal fade" id="lostModal" tabindex="-1"><div class="modal-dialog modal-sm modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title">Why was this lead lost?</h6></div>
    <div class="modal-body">
        <select id="lostReasonSelect" class="form-select">@foreach(Lead::LOST_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
    </div>
    <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger" id="lostConfirm">Mark Lost</button></div>
</div></div></div>
@endif
@endsection

@if($view === 'board')
@push('page_script')
<script>
(function () {
    const token = document.querySelector('meta[name=csrf-token]').content;
    let dragged = null, origin = null;
    const modal = new bootstrap.Modal(document.getElementById('lostModal'));
    let pending = null;

    document.querySelectorAll('.lead-card').forEach(c => {
        c.addEventListener('dragstart', () => { dragged = c; origin = c.parentElement; c.style.opacity = .5; });
        c.addEventListener('dragend', () => { c.style.opacity = 1; });
    });

    async function move(card, status, lostReason) {
        const res = await fetch(card.dataset.url, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ status, lost_reason: lostReason })
        });
        if (!res.ok) { origin.appendChild(card); alert('Could not move lead.'); return; }
        location.reload();
    }

    document.querySelectorAll('.board-col-body').forEach(col => {
        col.addEventListener('dragover', e => { e.preventDefault(); col.classList.add('drag-over'); });
        col.addEventListener('dragleave', () => col.classList.remove('drag-over'));
        col.addEventListener('drop', e => {
            e.preventDefault(); col.classList.remove('drag-over');
            if (!dragged || col === origin) return;
            col.prepend(dragged);
            if (col.dataset.status === 'lost') { pending = dragged; modal.show(); return; }
            move(dragged, col.dataset.status);
        });
    });

    document.getElementById('lostConfirm').addEventListener('click', () => {
        modal.hide();
        if (pending) move(pending, 'lost', document.getElementById('lostReasonSelect').value);
        pending = null;
    });
    document.getElementById('lostModal').addEventListener('hidden.bs.modal', () => { if (pending) { origin.appendChild(pending); pending = null; } });
})();
</script>
@endpush
@endif
