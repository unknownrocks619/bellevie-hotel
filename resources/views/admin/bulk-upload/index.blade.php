@extends('layouts.admin')
@section('page-title', 'Bulk upload')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
@section('page-sub')
    Bring many records in at once from a spreadsheet. You check them on screen before anything is saved.
@endsection
    <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fill,minmax(260px,1fr))">
        <a class="iv-card text-decoration-none" href="{{ route('admin.bulk-upload.inventory') }}" style="color:inherit">
            <div class="iv-card-b">
                <i class="bi bi-box-seam" style="font-size:26px;color:#C9A227"></i>
                <div style="font-weight:700;font-size:15px;margin-top:10px">Upload Inventory Items</div>
                <div class="muted mt-1">Items with their units, category and supplier, and what was bought, from an Excel file.</div>
            </div>
        </a>
    </div>
</div>
@endsection
