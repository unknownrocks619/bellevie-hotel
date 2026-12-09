@extends('layouts.admin')
@section('page-title', 'Documents')
@section('content')
@include('admin.documents._ui')
@include('admin.documents._picker')
@php
    $filtered = collect(['search', 'category', 'status', 'kind', 'lead', 'created_by'])->contains(fn ($k) => filled(request($k)));
    $isAdmin = auth()->user()->isSuperAdmin();
    $statusOptions = ['draft' => 'Draft', 'sent' => 'Awaiting signature', 'expired' => 'Link expired', 'signed' => 'Signed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
@endphp
<div class="dx">
    <div class="dx-head">
        <div>
            <h1>Documents</h1>
            <div class="dx-sub">Contracts and agreements sent for signature: online, by email attachment, or signed at the office.</div>
        </div>
        @canroute('admin.documents.create')
        <a href="{{ route('admin.documents.create') }}" class="btn dx-btn-gold"><i class="bi bi-plus-lg me-1"></i>New document</a>
        @endcanroute
    </div>

    @if($isAdmin && ($deletedCount || $showDeleted))
    <nav class="dx-tabs" aria-label="Documents or deleted">
        <a href="{{ route('admin.documents.index') }}" class="{{ $showDeleted ? '' : 'active' }}">Documents</a>
        <a href="{{ route('admin.documents.index', ['deleted' => 1]) }}" class="{{ $showDeleted ? 'active' : '' }}"><i class="bi bi-trash3 me-1"></i>Deleted<span class="n">{{ $deletedCount }}</span></a>
    </nav>
    @endif

    <div class="dx-card">
        <form method="GET" class="dx-filters">
            @if($showDeleted)<input type="hidden" name="deleted" value="1">@endif
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search title…" value="{{ request('search') }}">
            <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All categories</option>
                @foreach($categories as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach
            </select>
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Any status</option>
                @foreach($statusOptions as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
            </select>
            <select name="kind" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Originals or lead copies">
                <option value="">Originals and copies</option>
                <option value="original" @selected(request('kind') === 'original')>Originals only</option>
                <option value="copy" @selected(request('kind') === 'copy')>Lead copies only</option>
            </select>
            <div class="dx-filter-lead">
                <select name="lead" class="form-select form-select-sm" data-dx-picker data-dx-lead-picker data-submit
                    data-url="{{ route('admin.documents.lead-search') }}" data-placeholder="Lead: any">
                    <option value=""></option>
                    @if($filterLead)<option value="{{ $filterLead->id }}" selected>{{ \App\Http\Controllers\Admin\Documents\DocumentLookupController::leadLabel($filterLead) }}</option>@endif
                </select>
            </div>
            @if($isAdmin)
            <select name="created_by" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Created by">
                <option value="">Created by: anyone</option>
                @foreach($creators as $c)<option value="{{ $c->id }}" @selected((int) request('created_by') === $c->id)>Created by {{ $c->name }}</option>@endforeach
            </select>
            @endif
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
            @if($filtered)<a href="{{ route('admin.documents.index', $showDeleted ? ['deleted' => 1] : []) }}" class="btn btn-sm btn-link text-decoration-none">Clear</a>@endif
        </form>
    </div>

    <div class="dx-card">
        @if($documents->isEmpty())
            <div class="dx-empty"><i class="bi {{ $showDeleted ? 'bi-trash3' : 'bi-file-earmark-text' }}"></i>{{ $filtered ? 'No documents match these filters.' : ($showDeleted ? 'No deleted documents.' : 'No documents yet.') }}</div>
        @else
        <div class="table-responsive">
            <table class="dx-table">
                <thead><tr><th>Title</th><th>{{ $showDeleted ? 'Deleted' : 'Created by' }}</th><th>Last updated</th><th>Category</th><th>Status</th><th>Lead</th>@if($showDeleted)<th></th>@endif</tr></thead>
                <tbody>
                @foreach($documents as $d)
                    @php [$label, $fg, $bg] = $d->statusStyle(); @endphp
                    <tr>
                        <td>
                            <a class="dx-title" href="{{ route('admin.documents.show', $d) }}">{{ $d->title }}</a>@if($d->master_id) <span class="dx-chip" title="A copy of an original document, with its own status and signature">Copy</span>@endif
                            @if($d->description)<div class="dx-desc">{{ $d->description }}</div>@endif
                        </td>
                        @if($showDeleted)
                            <td class="text-nowrap">{{ $d->deleted_at->format('d M Y') }}<div class="dx-muted dx-small">{{ $d->deleter?->name ?? '—' }}</div></td>
                        @else
                            <td class="text-nowrap">{{ $d->creator?->name ?? 'Unknown' }}<div class="dx-muted dx-small">{{ $d->created_at->format('d M Y') }}</div></td>
                        @endif
                        <td class="text-nowrap" title="{{ $d->updated_at->format('d M Y, H:i') }}">{{ $d->updated_at->format('d M Y') }}<div class="dx-muted dx-small">{{ $d->updated_at->diffForHumans() }}</div></td>
                        <td><span class="dx-chip">{{ $d->category }}</span></td>
                        <td><span class="dx-pill" style="color:{{ $fg }};background:{{ $bg }};">{{ $label }}</span></td>
                        <td class="dx-small">
                            @if($d->lead)
                                <a href="{{ route('admin.leads.show', $d->lead) }}" class="text-decoration-none">{{ $d->lead->reference }}</a>
                                <div class="dx-muted">{{ $d->lead->contact_name }}</div>
                            @else <span class="dx-muted">—</span> @endif
                        </td>
                        @if($showDeleted)
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.documents.restore', $d) }}" data-confirm="Restore “{{ $d->title }}”?">@csrf @method('PATCH')
                                <button class="btn btn-sm btn-outline-secondary text-nowrap"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button></form>
                        </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())<div class="p-3">{{ $documents->links() }}</div>@endif
        @endif
    </div>
</div>
@endsection
