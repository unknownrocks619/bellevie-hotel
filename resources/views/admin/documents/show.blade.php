@extends('layouts.admin')
@section('page-title', $document->title)
@section('content')
@include('admin.documents._ui')
@php
    $me = auth()->user();
    [$stLabel, $stFg, $stBg] = $document->statusStyle();
    $locked = $document->isLocked();
    $canEdit = $me->canRoute('admin.documents.update') && !$locked;
@endphp
<div class="dx">
    <div class="dx-head">
        <div>
            <div class="dx-sub mb-1"><a href="{{ route('admin.documents.index', $document->trashed() ? ['deleted' => 1] : []) }}" class="text-decoration-none">{{ $document->trashed() ? 'Deleted documents' : 'Documents' }}</a> › {{ $document->category }}</div>
            <h1>{{ $document->title }}</h1>
            <div class="d-flex flex-wrap gap-2 align-items-center dx-small">
                <span class="dx-pill" style="color:{{ $stFg }};background:{{ $stBg }};">{{ $stLabel }}</span>
                <span class="dx-chip">{{ $document->category }}</span>
                @if($document->company)
                    <span class="dx-chip" title="Filed against this company">@if($me->canRoute('admin.companies.edit'))<a href="{{ route('admin.companies.edit', $document->company) }}" class="text-decoration-none"><i class="bi bi-buildings"></i> {{ $document->company->name }}</a>@else<i class="bi bi-buildings"></i> {{ $document->company->name }}@endif</span>
                @endif
                @if($document->isCopy())
                    <span class="dx-chip" title="A copy of an original document, for this lead only">Copy @if($document->master && !$document->master->trashed())of <a href="{{ route('admin.documents.show', $document->master) }}" class="text-decoration-none">the original</a>@endif</span>
                @endif
                @if($document->lead)
                    <a href="{{ route('admin.leads.show', $document->lead) }}" class="text-decoration-none"><i class="bi bi-funnel"></i> {{ $document->lead->reference }} · {{ $document->lead->contact_name }}</a>
                @endif
                <span class="dx-muted">Created {{ $document->created_at->format('d M Y') }}{{ $document->creator ? ' by ' . $document->creator->name : '' }}</span>
            </div>
            @if($document->description)<div class="dx-muted mt-2" style="max-width:760px;">{{ $document->description }}</div>@endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if(!$locked)
                @canroute('admin.documents.status')
                @if($document->canBeCompleted())
                    <form method="POST" action="{{ route('admin.documents.status', $document) }}" data-confirm="Mark “{{ $document->title }}” as completed? It is filed as done without a signature{{ $document->status === 'sent' ? ', and the signing link already sent stops working' : '' }}.">@csrf @method('PATCH')
                        <input type="hidden" name="action" value="complete"><button class="btn btn-sm text-white" style="background:#0f766e;border:none;" title="For documents that only need to be on file: no sending, no signature"><i class="bi bi-check2-circle me-1"></i>Mark as completed</button></form>
                @endif
                @if(in_array($document->status, ['cancelled', 'completed'], true))
                    <form method="POST" action="{{ route('admin.documents.status', $document) }}">@csrf @method('PATCH')
                        <input type="hidden" name="action" value="reopen"><button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise me-1"></i>Reopen</button></form>
                @endif
                @if($document->status !== 'cancelled')
                    <form method="POST" action="{{ route('admin.documents.status', $document) }}" data-confirm="Cancel this document? Any signing link sent for it stops working.">@csrf @method('PATCH')
                        <input type="hidden" name="action" value="cancel"><button class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-circle me-1"></i>Cancel document</button></form>
                @endif
                @endcanroute
            @endif
            @canroute('admin.documents.destroy')
            @if((!$locked || $me->isSuperAdmin()) && !$document->trashed())
                <form method="POST" action="{{ route('admin.documents.destroy', $document) }}" data-confirm="Delete “{{ $document->title }}”?">@csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete</button></form>
            @endif
            @endcanroute
        </div>
    </div>

    @if($document->trashed())
    <div class="dx-deleted-note">
        <div><i class="bi bi-trash3 me-1"></i><strong>This document was deleted</strong> on {{ $document->deleted_at->format('d M Y, H:i') }}{{ $document->deleter ? ' by ' . $document->deleter->name : '' }}. Only super admins can see it. Nothing can be changed until it is restored.</div>
        <form method="POST" action="{{ route('admin.documents.restore', $document) }}" data-confirm="Restore “{{ $document->title }}”?">@csrf @method('PATCH')
            <button class="btn btn-sm text-white" style="background:#C9A227;border:none;"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button></form>
    </div>
    @endif

    @if($document->isCopy() && !$locked)
        @if($document->masterHasNewerVersion())
        <div class="dx-deleted-note" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;">
            <div><i class="bi bi-arrow-repeat me-1"></i><strong>The original has a newer file.</strong> This copy was already sent or filed, so it still has the older one.</div>
            @canroute('admin.documents.use-master')
            <form method="POST" action="{{ route('admin.documents.use-master', $document) }}" data-confirm="Use the original's newer file on this copy?{{ $document->status === 'sent' ? ' The signing link already sent stops working.' : '' }}">@csrf @method('PATCH')
                <button class="btn btn-sm btn-outline-primary">Use the newer file</button></form>
            @endcanroute
        </div>
        @elseif(!$document->follows_master && $document->master && $document->master->currentVersion)
        <div class="dx-deleted-note" style="background:#f8fafc;border-color:#e2e8f0;color:#334155;">
            <div><i class="bi bi-files me-1"></i><strong>This copy has its own file or boxes.</strong> Changes to the original no longer reach it.</div>
            @canroute('admin.documents.use-master')
            <form method="POST" action="{{ route('admin.documents.use-master', $document) }}" data-confirm="Go back to the original's file and signature boxes? What this copy has now is replaced.{{ $document->status === 'sent' ? ' The signing link already sent stops working.' : '' }}">@csrf @method('PATCH')
                <button class="btn btn-sm btn-outline-secondary">Use the original again</button></form>
            @endcanroute
        </div>
        @endif
    @endif

    @if($document->isCompleted())
    <div class="dx-deleted-note" style="background:#f0fdfa;border-color:#99f6e4;color:#115e59;">
        <div><i class="bi bi-check2-circle me-1"></i><strong>Completed without a signature</strong>
            @if($document->completed_at) on {{ $document->completed_at->format('d M Y, H:i') }}@endif{{ $document->completer ? ' by ' . $document->completer->name : '' }}. It is filed with its PDF; nothing is sent for signing. Use <b>Reopen</b> to change it.</div>
    </div>
    @endif

    <div class="dx-grid">
        <div>
            @includeIf('admin.documents._signed-card')
            @includeIf('admin.documents._file-card')
            @includeIf('admin.documents._boxes-card')
            @includeIf('admin.documents._requests-card')
            @includeIf('admin.documents._copies-card')
        </div>
        <div>
            @includeIf('admin.documents._send-card')

            <div class="dx-card">
                <div class="dx-card-h">
                    <h2>Details</h2>
                    @if($canEdit)<button type="button" class="btn btn-sm btn-link text-decoration-none p-0" data-bs-toggle="modal" data-bs-target="#dxDetailsModal"><i class="bi bi-pencil"></i> Edit</button>@endif
                </div>
                <div class="dx-card-b">
                    <dl class="dx-dl">
                        <dt>Signer</dt><dd>{{ $document->signer_name ?: '—' }}</dd>
                        <dt>Email</dt><dd>@contactEmail($document->signer_email)</dd>
                        <dt>Company</dt><dd>{{ $document->signer_company ?: '—' }}</dd>
                        <dt>Title</dt><dd>{{ $document->signer_title ?: '—' }}</dd>
                    </dl>
                </div>
            </div>

            @includeIf('admin.documents._timeline')
        </div>
    </div>
</div>

@if($canEdit)
@push('modals')
<div class="modal fade" id="dxDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST" action="{{ route('admin.documents.update', $document) }}">
            @csrf @method('PUT')
            <div class="modal-header"><h5 class="modal-title">Edit details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">@include('admin.documents._details-fields', ['doc' => $document, 'withSigner' => true])</div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn dx-btn-gold" style="background:#C9A227;color:#fff;">Save</button></div>
        </form>
    </div>
</div>
@if($errors->any())<script>document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('dxDetailsModal')).show());</script>@endif
@endpush
@endif
@endsection
