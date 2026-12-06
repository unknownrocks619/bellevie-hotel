@extends('layouts.admin')
@section('page-title', $title)
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route("admin.inventory.{$what}.index") }}">{{ ucfirst($what) }}</a></div><h1 class="iv-title">{{ $title }}</h1>
            <div class="iv-sub">Bring in your existing {{ $what }} from a spreadsheet saved as CSV.</div></div>
        <div class="iv-actions"><a class="iv-btn" href="{{ route("admin.inventory.{$what}.import-template") }}"><i class="bi bi-file-earmark-spreadsheet"></i> Download template</a></div>
    </div>

    @if($errors_list)
        <div class="iv-notice iv-notice-red" role="alert"><strong>Nothing was imported.</strong> Fix these rows and upload the file again:
            <ul class="mb-0 mt-1">@foreach($errors_list as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="iv-main-side">
        <div class="iv-main">
            <form method="POST" action="{{ route("admin.inventory.{$what}.import-store") }}" enctype="multipart/form-data" class="iv-card">
                @csrf
                <div class="iv-card-h">Upload</div>
                <div class="iv-card-b">
                    <label class="l" for="file">CSV file</label>
                    <input class="iv-in @error('file') is-invalid @enderror" type="file" id="file" name="file" accept=".csv,text/csv" required style="width:100%">
                    @error('file')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="muted mt-1">The first row must be the column names. Columns can be in any order; unknown columns are ignored. In Excel: File → Save As → CSV UTF-8.</div>
                    @if($withDate)
                        <label class="l mt-3" for="date">Opening stock date</label>
                        <input class="iv-in" type="date" id="date" name="date" value="{{ old('date', now()->toDateString()) }}" max="{{ now()->toDateString() }}">
                        <div class="muted mt-1">Rows with <code>opening_qty</code> are posted as Opening stock entries on this date, one per location.</div>
                    @endif
                </div>
                <div class="iv-card-b" style="border-top:1px solid var(--iv-line-2)">
                    <button class="iv-btn iv-btn-gold" type="submit"><i class="bi bi-upload"></i> Import</button>
                    <a class="iv-btn" href="{{ route("admin.inventory.{$what}.index") }}">Cancel</a>
                </div>
            </form>

            <div class="iv-card iv-scroll"><div class="iv-card-h">Columns</div><table class="iv-t">
                <thead><tr><th>Column</th><th>What to put in it</th></tr></thead>
                <tbody>@foreach($columns as $col => $help)<tr><td><code>{{ $col }}</code></td><td>{{ $help }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
        <div class="iv-side">
            <div class="iv-card"><div class="iv-card-h">How it works</div><div class="iv-card-b">
                <ul class="mb-0 ps-3" style="font-size:13px;line-height:1.6">
                    <li>The whole file is checked first. If any row has a problem, nothing is imported and every problem is listed.</li>
                    @if($what === 'items')
                        <li>An item already in the system (same SKU, or same name) is left as it is, so nothing is duplicated.</li>
                        <li>Give an item stock at several places with one row per location, repeating its name or SKU. Its details come from its first row.</li>
                        <li><code>opening_qty</code> is counted in the item's count unit (kg, Bottle…), or its base unit when it has none. <code>unit_cost</code> is the cost of one of those units in {{ $home }}.</li>
                        <li>An item that already has stock at a location doesn't get opening stock there again, so importing the same file twice is safe.</li>
                        <li>Locations, categories and suppliers are matched by name (capitals and extra spaces don't matter). A new location is added once, with its type guessed from the name (Pool Bar → bar, Main Kitchen → kitchen…). Check it in Inventory Setup afterwards.</li>
                    @else
                        <li>A supplier already in the system, or earlier in the file, is skipped (matched by name; capitals and extra spaces don't matter).</li>
                        <li>Leave <code>currency</code> blank for suppliers you pay in {{ $home }}.</li>
                    @endif
                </ul>
            </div></div>
        </div>
    </div>
</div>
@endsection
