@extends('layouts.admin')
@section('page-title', 'Documents')
@section('content')
@include('admin.documents._ui')
@php
    $filtered = request()->hasAny(['search', 'category', 'status', 'lead']);
    $statusOptions = ['draft' => 'Draft', 'sent' => 'Awaiting signature', 'expired' => 'Link expired', 'signed' => 'Signed', 'cancelled' => 'Cancelled'];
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

    <div class="dx-card">
        <form method="GET" class="dx-filters">
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search title…" value="{{ request('search') }}">
            <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All categories</option>
                @foreach($categories as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach
            </select>
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Any status</option>
                @foreach($statusOptions as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
            </select>
            @if(request('lead'))<input type="hidden" name="lead" value="{{ request('lead') }}">@endif
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
            @if($filtered)<a href="{{ route('admin.documents.index') }}" class="btn btn-sm btn-link text-decoration-none">Clear</a>@endif
        </form>
    </div>

    <div class="dx-card">
        @if($documents->isEmpty())
            <div class="dx-empty"><i class="bi bi-file-earmark-text"></i>{{ $filtered ? 'No documents match these filters.' : 'No documents yet.' }}</div>
        @else
        <div class="table-responsive">
            <table class="dx-table">
                <thead><tr><th>Title</th><th>Created</th><th>Category</th><th>Status</th><th>Lead</th></tr></thead>
                <tbody>
                @foreach($documents as $d)
                    @php [$label, $fg, $bg] = $d->statusStyle(); @endphp
                    <tr>
                        <td>
                            <a class="dx-title" href="{{ route('admin.documents.show', $d) }}">{{ $d->title }}</a>
                            @if($d->description)<div class="dx-desc">{{ $d->description }}</div>@endif
                        </td>
                        <td class="text-nowrap">{{ $d->created_at->format('d M Y') }}</td>
                        <td><span class="dx-chip">{{ $d->category }}</span></td>
                        <td><span class="dx-pill" style="color:{{ $fg }};background:{{ $bg }};">{{ $label }}</span></td>
                        <td class="dx-small">
                            @if($d->lead)
                                <a href="{{ route('admin.leads.show', $d->lead) }}" class="text-decoration-none">{{ $d->lead->reference }}</a>
                                <div class="dx-muted">{{ $d->lead->contact_name }}</div>
                            @else <span class="dx-muted">—</span> @endif
                        </td>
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
