@extends('layouts.admin')
@section('page-title', 'Buildings & Rooms')
@section('content')
@include('admin.sheet._ui')

<div class="cs">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Client Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Buildings &amp; rooms</span></div>
            <h1 class="cs-title"><i class="bi bi-building" style="color:var(--gold)"></i>{{ $hotel }}</h1>
            <div class="cs-sub mt-1">The buildings of the hotel. Each building has floors, and each floor has rooms you can tag (double bed, balcony…).</div>
        </div>
        @canroute('admin.sheet-setup.buildings.store')
        <button type="button" class="cs-btn gold" data-bs-toggle="modal" data-bs-target="#csBuildingNew"><i class="bi bi-plus-lg"></i>Add building</button>
        @endcanroute
    </div>

    @if($buildings->isEmpty())
        <div class="cs-card"><div class="cs-empty">
            <div class="ic"><i class="bi bi-buildings"></i></div>
            <h3>No buildings yet</h3>
            <div>Add the first building of {{ $hotel }}, then generate its floors in one go.</div>
            @canroute('admin.sheet-setup.buildings.store')
            <button type="button" class="cs-btn gold mt-3" data-bs-toggle="modal" data-bs-target="#csBuildingNew"><i class="bi bi-plus-lg"></i>Add building</button>
            @endcanroute
        </div></div>
    @else
        <div class="row g-3">
            @foreach($buildings as $b)
                <div class="col-12 col-md-6 col-xxl-4">
                    <a href="{{ route('admin.sheet-setup.buildings.show', $b) }}" class="cs-card d-block text-decoration-none h-100" style="margin:0;transition:box-shadow .15s,border-color .15s;" onmouseover="this.style.boxShadow='0 6px 20px rgba(13,27,42,.07)';this.style.borderColor='#dfe3e8'" onmouseout="this.style.boxShadow='';this.style.borderColor=''">
                        <div class="cs-b">
                            <div class="d-flex align-items-center gap-3">
                                <div style="width:44px;height:44px;border-radius:12px;background:#0D1B2A;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.82rem;flex:none;">{{ \Illuminate\Support\Str::limit($b->tabLabel(), 4, '') }}</div>
                                <div style="min-width:0;flex:1;">
                                    <div class="fw-semibold" style="font-size:1.02rem;">{{ $b->name }}</div>
                                    <div class="cs-small cs-muted">{{ $b->floors_count }} {{ \Illuminate\Support\Str::plural('floor', $b->floors_count) }} · {{ $b->rooms_count }} {{ \Illuminate\Support\Str::plural('room', $b->rooms_count) }}@if($b->blocked_count) · {{ $b->blocked_count }} blocked @endif</div>
                                </div>
                                @unless($b->is_active)<span class="cs-pill">Off</span>@endunless
                                <i class="bi bi-chevron-right cs-muted"></i>
                            </div>
                            @if($b->floors->isNotEmpty())
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    @foreach($b->floors as $f)
                                        <span class="cs-pill" title="{{ $f->heading() }}">{{ $f->number === 0 ? 'G' : $f->number }}<span class="cs-muted fw-normal">· {{ $f->rooms_count }}</span></span>
                                    @endforeach
                                </div>
                            @else
                                <div class="cs-small mt-3" style="color:#B45309;"><i class="bi bi-exclamation-circle me-1"></i>No floors yet</div>
                            @endif
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</div>

@canroute('admin.sheet-setup.buildings.store')
<div class="modal fade cs-modal" id="csBuildingNew" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('admin.sheet-setup.buildings.store') }}" class="modal-content" style="border-radius:14px;">
        @csrf
        <div class="modal-header"><h5 class="modal-title" style="font-size:1rem;">Add building</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="cs-sub mb-3">It will sit under <b>{{ $hotel }}</b>.</div>
            <div class="row g-3">
                <div class="col-8"><label class="cs-l" for="csBN">Building name</label><input id="csBN" name="name" class="form-control" required maxlength="120" placeholder="e.g. Building 3" autofocus></div>
                <div class="col-4"><label class="cs-l" for="csBC">Short code</label><input id="csBC" name="code" class="form-control" maxlength="20" placeholder="BV3"></div>
                <div class="col-12"><label class="cs-l" for="csBA">Address / location <span class="cs-muted fw-normal">(optional)</span></label><input id="csBA" name="address" class="form-control" maxlength="255"></div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Add building</button></div>
    </form></div>
</div>
@endcanroute
@endsection
