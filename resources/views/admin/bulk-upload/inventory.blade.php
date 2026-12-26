@extends('layouts.admin')
@section('page-title', 'Upload Inventory Items')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
@section('page-sub')
    Step 1 of 2: choose the file. Nothing is saved until you have checked the preview and run the import.
@endsection
@section('page-actions')
<div class="ph-scope iv">
    <a class="iv-btn" href="{{ route('admin.bulk-upload.index') }}"><i class="bi bi-arrow-left"></i> Bulk upload</a>
    <a class="iv-btn" href="{{ route('admin.bulk-upload.template') }}"><i class="bi bi-file-earmark-spreadsheet"></i> Download template</a>
</div>
@endsection

    @if($result)
        <div class="iv-notice iv-notice-info" role="status"><strong>Import finished.</strong>
            <div>{{ $result['created'] }} new items, {{ $result['existing'] }} already in the system.
                {{ $result['lines'] }} purchases in {{ $result['entries'] }} goods-received entries @if($result['skipped']), {{ $result['skipped'] }} skipped because they were already recorded @endif.</div>
            @foreach(['suppliers' => 'New suppliers', 'categories' => 'New categories', 'locations' => 'New locations'] as $k => $label)
                @if($result[$k])<div>{{ $label }}: {{ implode(', ', $result[$k]) }}</div>@endif
            @endforeach
            @canroute('admin.inventory.items.index')<a href="{{ route('admin.inventory.items.index') }}">See the items</a>@endcanroute
        </div>
    @endif

    <form method="POST" action="{{ route('admin.bulk-upload.read') }}" enctype="multipart/form-data" class="iv-card" style="max-width:680px">
        @csrf
        <div class="iv-card-h">Upload</div>
        <div class="iv-card-b">
            <label class="l" for="file">Excel (.xlsx) or CSV file</label>
            <input class="iv-in @error('file') is-invalid @enderror" type="file" id="file" name="file" accept=".xlsx,.csv" required style="width:100%">
            @error('file')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            <div class="muted mt-2">An Excel file may have several item sheets (for example Restaurant, Bar, Supplies) and a <strong>Purchases</strong> sheet with one line per item and day. A CSV holds items only.</div>
        </div>
        <div class="iv-card-b" style="border-top:1px solid var(--iv-line-2)">
            @canroute('admin.bulk-upload.read')<button class="iv-btn iv-btn-gold" type="submit"><i class="bi bi-eye"></i> Preview</button>
            @else<span class="muted">You can see this page but not upload (Bulk upload → Create).</span>@endcanroute
        </div>
    </form>
</div>
@endsection
