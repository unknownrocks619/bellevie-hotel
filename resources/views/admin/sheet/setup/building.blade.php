@extends('layouts.admin')
@section('page-title', $building->name . ' · Buildings & Rooms')
@section('content')
@include('admin.sheet._ui')
@php
    use Illuminate\Support\Str;
    $me = auth()->user();
    $canFloors = $me->canRoute('admin.sheet-setup.floors.generate');
    $canRooms  = $me->canRoute('admin.sheet-setup.rooms.generate');
    $canEdit   = $me->canRoute('admin.sheet-setup.rooms.update');
    $canDelete = $me->canRoute('admin.sheet-setup.rooms.destroy');
    $roomCount = $building->floors->sum(fn ($f) => $f->rooms->count());
    $blocked   = $building->floors->sum(fn ($f) => $f->rooms->where('status', 'blocked')->count());
    $tagIds    = $building->floors->flatMap(fn ($f) => $f->rooms->flatMap->tags)->unique('id');
    $tagColors = $allTags->mapWithKeys(fn ($t) => [mb_strtolower($t->name) => $t->color]);
    $nextFloor = $building->floors->isEmpty() ? 1 : $building->floors->max('number') + 1;
@endphp

<div class="cs">
    <div class="cs-crumb">
        <a href="{{ route('admin.sheet.index') }}">Client Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i>
        <a href="{{ route('admin.sheet-setup.buildings.index') }}">Buildings &amp; rooms</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i>
        <span>{{ $building->name }}</span>
    </div>

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h1 class="cs-title">{{ $building->name }}
                @if($building->code)<span class="cs-pill navy">{{ $building->code }}</span>@endif
                @unless($building->is_active)<span class="cs-pill">Switched off</span>@endunless
            </h1>
            <div class="cs-sub mt-1"><i class="bi bi-building me-1"></i>{{ $hotel }}@if($building->address) · {{ $building->address }}@endif</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.sheet-setup.buildings.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back</a>
            @if($canFloors)<button type="button" class="cs-btn gold" data-bs-toggle="modal" data-bs-target="#csFloorGen"><i class="bi bi-magic"></i>Generate floors</button>@endif
            @canroute('admin.sheet-setup.buildings.update')<button type="button" class="cs-btn" data-bs-toggle="modal" data-bs-target="#csBuildingEdit"><i class="bi bi-pencil"></i>Edit</button>@endcanroute
            @canroute('admin.sheet-setup.buildings.destroy')
            <form method="POST" action="{{ route('admin.sheet-setup.buildings.destroy', $building) }}" data-confirm="Delete {{ $building->name }} with all its floors and rooms? This cannot be undone.">
                @csrf @method('DELETE')<button class="cs-btn danger"><i class="bi bi-trash"></i>Delete</button>
            </form>
            @endcanroute
        </div>
    </div>

    <div class="cs-card"><div class="cs-kpis">
        <div class="cs-kpi"><div class="l"><i class="bi bi-layers"></i>Floors</div><div class="v">{{ $building->floors->count() }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-closed"></i>Rooms</div><div class="v">{{ $roomCount }}</div></div>
        <div class="cs-kpi {{ $blocked ? 'warn' : '' }}"><div class="l"><i class="bi bi-slash-circle"></i>Blocked</div><div class="v">{{ $blocked }}</div><div class="t">Not for sale (house use, repairs)</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-tags"></i>Tags in use</div><div class="v">{{ $tagIds->count() }}</div></div>
    </div></div>

    {{-- Floors --}}
    @if($building->floors->isEmpty())
        <div class="cs-card"><div class="cs-empty"><div class="ic"><i class="bi bi-layers"></i></div><h3>No floors yet</h3><div>Use <b>Generate floors</b> at the top, then add the rooms of each floor.</div></div></div>
    @else
        @if($tagIds->isNotEmpty())
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3" id="csFilter">
                <span class="cs-small cs-muted me-1"><i class="bi bi-funnel"></i> Show rooms tagged</span>
                @foreach($tagIds->sortBy('name') as $t)
                    @php $nums = $building->floors->flatMap->rooms->filter(fn ($r) => $r->tags->contains('id', $t->id))->pluck('number')->values(); @endphp
                    <button type="button" class="cs-tag" data-filter="{{ mb_strtolower($t->name) }}" title="{{ $t->name }}: {{ $nums->implode(', ') }}" style="background:{{ $t->color }}14;color:{{ $t->color }};border-color:{{ $t->color }}33;cursor:pointer;">{{ $t->name }} <b style="font-weight:600;opacity:.75">· {{ $nums->count() }}</b></button>
                @endforeach
                <button type="button" class="cs-btn sm" id="csFilterClear" hidden>Show all</button>
            </div>
        @endif

        {{-- Overview: every room of every floor at a glance; click a floor or a room to open it below --}}
        <div class="cs-card" id="csOverview">
            <div class="cs-h">
                <h2><i class="bi bi-grid-3x3-gap"></i>Overview</h2>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <span class="cs-legend"><i class="cs-cell"></i>Free</span>
                    <span class="cs-legend"><i class="cs-cell in"></i>Guest in</span>
                    <span class="cs-legend"><i class="cs-cell blocked"></i>Blocked</span>
                    <span class="d-flex gap-1"><button type="button" class="cs-btn sm" id="csExpandAll">Expand all</button><button type="button" class="cs-btn sm" id="csCollapseAll">Collapse all</button></span>
                </div>
            </div>
            <div class="cs-ov">
                @foreach($building->floors as $floor)
                    @php $fin = $floor->rooms->filter(fn ($r) => isset($inUse[$r->id]))->count(); @endphp
                    <div class="cs-ov-row" role="button" tabindex="0" data-open-floor="{{ $floor->id }}" title="Open {{ $floor->heading() }}">
                        <span class="n">{{ $floor->heading() }}</span>
                        <span class="cs-ov-cells">
                            @forelse($floor->rooms as $room)
                                @php $tg = $room->tags->pluck('name'); @endphp
                                <span class="cs-cell {{ $room->isBlocked() ? 'blocked' : (isset($inUse[$room->id]) ? 'in' : '') }}" data-cell-room="{{ $room->id }}" data-tags="{{ $tg->map(fn ($n) => mb_strtolower($n))->implode('|') }}" title="{{ $room->number }}{{ $tg->isNotEmpty() ? ' · ' . $tg->implode(', ') : '' }} · {{ $room->isBlocked() ? 'Blocked' . ($room->block_reason ? ' (' . $room->block_reason . ')' : '') : (isset($inUse[$room->id]) ? 'Guest in' : 'Free') }}">{{ $room->number }}</span>
                            @empty
                                <span class="cs-small cs-muted">No rooms yet</span>
                            @endforelse
                        </span>
                        <span class="c cs-small cs-muted">{{ $floor->rooms->count() }} {{ Str::plural('room', $floor->rooms->count()) }}@if($fin) · {{ $fin }} in @endif</span>
                    </div>
                @endforeach
            </div>
        </div>

        @foreach($building->floors as $floor)
            @php
                $fin = $floor->rooms->filter(fn ($r) => isset($inUse[$r->id]))->count();
                $fbl = $floor->rooms->where('status', 'blocked')->count();
            @endphp
            <div class="cs-card cs-floor" data-floor="{{ $floor->id }}" id="floor-{{ $floor->id }}">
                <div class="cs-h cs-fl-h">
                    <h2 class="flex-grow-1">
                        <button type="button" class="cs-fl-toggle" aria-expanded="false" aria-controls="floorBody{{ $floor->id }}">
                            <i class="bi bi-chevron-right chev"></i><i class="bi bi-layers"></i>{{ $floor->heading() }}
                            <span class="cs-pill" style="text-transform:none;letter-spacing:0;">{{ $floor->rooms->count() }} {{ Str::plural('room', $floor->rooms->count()) }}</span>
                            @if($fin)<span class="cs-pill green" style="text-transform:none;letter-spacing:0;">{{ $fin }} in</span>@endif
                            @if($fbl)<span class="cs-pill amber" style="text-transform:none;letter-spacing:0;">{{ $fbl }} blocked</span>@endif
                        </button>
                    </h2>
                    <div class="d-flex gap-2">
                        @if($canRooms)<button type="button" class="cs-btn sm gold" data-add-rooms data-floor="{{ $floor->id }}" data-title="{{ $floor->heading() }}" data-url="{{ route('admin.sheet-setup.rooms.generate', $floor) }}" data-next="{{ $floor->rooms->isEmpty() ? ($floor->number * 100 + 1) : '' }}"><i class="bi bi-plus-lg"></i>Add rooms</button>@endif
                        @canroute('admin.sheet-setup.floors.update')<button type="button" class="cs-btn sm icon" title="Rename floor" aria-label="Rename floor" data-rename-floor data-url="{{ route('admin.sheet-setup.floors.update', $floor) }}" data-label="{{ $floor->label }}" data-default="{{ $floor->number === 0 ? 'Ground floor' : 'Floor ' . $floor->number }}"><i class="bi bi-pencil"></i></button>@endcanroute
                        @canroute('admin.sheet-setup.floors.destroy')
                        <form method="POST" action="{{ route('admin.sheet-setup.floors.destroy', $floor) }}" data-confirm="Delete {{ $floor->heading() }}{{ $floor->rooms->isNotEmpty() ? ' and its ' . $floor->rooms->count() . ' rooms' : '' }}?">
                            @csrf @method('DELETE')<button class="cs-btn sm icon danger" title="Delete floor" aria-label="Delete floor"><i class="bi bi-trash"></i></button>
                        </form>
                        @endcanroute
                    </div>
                </div>
                <div class="cs-b" id="floorBody{{ $floor->id }}" data-floor-body hidden>
                    @if($floor->rooms->isEmpty())
                        <div class="cs-sub"><i class="bi bi-door-open me-1"></i>No rooms on this floor yet.</div>
                    @else
                        <div class="cs-rooms">
                            @foreach($floor->rooms as $room)
                                @php
                                    $payload = ['id' => $room->id, 'number' => $room->number, 'status' => $room->status, 'block_reason' => $room->block_reason, 'rate' => $room->default_rate, 'notes' => $room->notes, 'tags' => $room->tags->pluck('name')->all(), 'url' => route('admin.sheet-setup.rooms.update', $room), 'history' => auth()->user()->canRoute('admin.sheet.rooms.history') ? route('admin.sheet.rooms.history', $room) : '', 'del' => route('admin.sheet-setup.rooms.destroy', $room), 'busy' => isset($inUse[$room->id])];
                                @endphp
                                <div class="cs-room {{ $room->isBlocked() ? 'blocked' : '' }}" data-room-id="{{ $room->id }}" data-room="{{ json_encode($payload) }}" data-tags="{{ $room->tags->pluck('name')->map(fn ($n) => mb_strtolower($n))->implode('|') }}" @if($canEdit) role="button" tabindex="0" @endif>
                                    @if($canEdit)<label class="cs-sel" title="Select"><input type="checkbox" value="{{ $room->id }}" aria-label="Select room {{ $room->number }}"></label>@endif
                                    <div class="no">{{ $room->number }}@if(isset($inUse[$room->id]))<i class="bi bi-person-fill ms-1" style="font-size:.7rem;color:#15803D;" title="Guest in the room"></i>@endif</div>
                                    @if($room->isBlocked())<div class="cs-small" style="color:#B45309;"><i class="bi bi-slash-circle me-1"></i>{{ $room->block_reason }}</div>@endif
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        @forelse($room->tags as $t)
                                            <span class="cs-tag" style="background:{{ $t->color }}14;color:{{ $t->color }};border-color:{{ $t->color }}33;">{{ $t->name }}</span>
                                        @empty
                                            @unless($room->isBlocked())<span class="cs-small cs-muted">No tags</span>@endunless
                                        @endforelse
                                    </div>
                                    @if($room->default_rate !== null)<div class="rate">{{ number_format((float) $room->default_rate, 2) }}</div>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
</div>

<style>
    .cs-ov { padding:8px 12px 12px; }
    .cs-ov-row { display:grid; grid-template-columns:120px minmax(0,1fr) auto; gap:14px; align-items:center; padding:7px 8px; border-radius:10px; cursor:pointer; }
    .cs-ov-row:hover { background:#FAFBFC; }
    .cs-ov-row .n { font-weight:600; font-size:.84rem; white-space:nowrap; }
    .cs-ov-cells { display:flex; flex-wrap:wrap; gap:5px; }
    .cs-cell { min-width:40px; height:26px; padding:0 6px; border-radius:7px; display:inline-flex; align-items:center; justify-content:center; font-size:.68rem; font-weight:600; font-style:normal; background:#EEF0F4; color:#6B7280; font-variant-numeric:tabular-nums; border:1px solid transparent; transition:opacity .12s; }
    .cs-cell.in { background:#CDEFD9; color:#166534; }
    .cs-cell.blocked { background:repeating-linear-gradient(135deg, #F7F7F8 0 4px, #E4E7EB 4px 8px); color:#9CA3AF; }
    .cs-cell[data-cell-room]:hover { border-color:var(--gold); }
    .cs-cell.dim { opacity:.22; }
    .cs-legend { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; color:var(--ink2); }
    .cs-legend .cs-cell { min-width:18px; height:14px; padding:0; border-radius:4px; }
    @media (max-width:767px) { .cs-ov-row { grid-template-columns:1fr; gap:6px; } }
    .cs-fl-toggle { display:flex; align-items:center; gap:8px; background:none; border:0; padding:0; font:inherit; color:inherit; text-transform:inherit; letter-spacing:inherit; cursor:pointer; text-align:left; flex-wrap:wrap; }
    .cs-fl-toggle .chev { font-size:.7rem; transition:transform .15s; color:var(--ink3); }
    .cs-floor.open .chev { transform:rotate(90deg); }
    .cs-floor:not(.open) .cs-h { border-bottom-color:transparent; }
    .cs-floor.flash .cs-h { background:#FFFDF5; }
    .cs-room.flash { border-color:var(--gold); box-shadow:0 0 0 3px rgba(201,162,39,.35); }
    .cs-rooms { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:10px; }
    .cs-room { position:relative; border:1px solid var(--line2); border-radius:10px; padding:10px 12px 9px; background:#fff; min-height:78px; transition:border-color .12s, box-shadow .12s; }
    .cs-room[role=button] { cursor:pointer; }
    .cs-room:hover { border-color:#cfd4da; box-shadow:0 3px 10px rgba(13,27,42,.06); }
    .cs-room .no { font-weight:700; font-size:1.05rem; letter-spacing:.01em; }
    .cs-room .rate { position:absolute; right:10px; bottom:8px; font-size:.7rem; color:var(--ink3); font-variant-numeric:tabular-nums; }
    .cs-room.blocked { background:repeating-linear-gradient(135deg, #FAFAFA 0 8px, #F3F4F6 8px 16px); color:var(--ink2); }
    .cs-room.selected { border-color:var(--gold); background:#FFFDF5; box-shadow:0 0 0 2px rgba(201,162,39,.25); }
    .cs-room.hide { display:none; }
    .cs-sel { position:absolute; right:7px; top:6px; margin:0; opacity:0; transition:opacity .1s; line-height:1; }
    .cs-room:hover .cs-sel, .cs-room.selected .cs-sel, body.cs-selecting .cs-sel { opacity:1; }
    .cs-sel input { width:16px; height:16px; accent-color:var(--gold); cursor:pointer; }
    #csBulk { --line:#ECEEF1; --line2:#E3E6EA; --ink:#111827; --ink2:#4B5563; --ink3:#9CA3AF; --gold:#C9A227; --gold7:#8A6D12; --navy:#0D1B2A; font-size:.86rem; position:fixed; left:50%; bottom:22px; transform:translateX(-50%) translateY(30px); background:var(--navy); color:#fff; border-radius:14px; padding:10px 12px 10px 16px; display:flex; align-items:center; gap:10px; box-shadow:0 12px 34px rgba(13,27,42,.35); opacity:0; pointer-events:none; transition:all .18s; z-index:1040; flex-wrap:wrap; max-width:calc(100vw - 24px); }
    #csBulk.on { opacity:1; transform:translateX(-50%); pointer-events:auto; }
    #csBulk select.form-select { height:32px; width:230px; padding-top:0; padding-bottom:0; font-size:.82rem; border-radius:8px; }
    #csBulk .cs-btn { height:32px; }
</style>

@if($canEdit)
<div id="csBulk">
    <form method="POST" action="{{ route('admin.sheet-setup.rooms.bulk-tags', $building) }}" class="d-flex align-items-center gap-2 flex-wrap" id="csBulkForm">
        @csrf
        <span><b id="csBulkN">0</b> selected</span>
        <select name="tag" class="form-select" required>
            <option value="">Choose a room…</option>
            @foreach($tagChoices as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
            @foreach($allTags->pluck('name')->reject(fn ($n) => in_array($n, $tagChoices, true)) as $n)<option value="{{ $n }}" data-old="1">{{ $n }} (older tag, can only be removed)</option>@endforeach
        </select>
        <button class="cs-btn gold" name="mode" value="add"><i class="bi bi-plus-lg"></i>Add to these rooms</button>
        <button class="cs-btn" name="mode" value="remove">Remove</button>
        <button type="button" class="cs-btn" id="csBulkClear" title="Clear selection"><i class="bi bi-x-lg"></i></button>
    </form>
</div>
@endif

<script>window.csTagChoices = @json($tagChoices);</script>

@if($canFloors)
<div class="modal fade cs-modal" id="csFloorGen" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('admin.sheet-setup.floors.generate', $building) }}" class="modal-content" style="border-radius:14px;">
        @csrf
        <div class="modal-header"><div><h5 class="modal-title" style="font-size:1rem;">Generate floors</h5><div class="cs-small cs-muted">{{ $building->name }} · floors that already exist are left alone</div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-6"><label class="cs-l" for="csFStart">Starting floor number</label><input id="csFStart" type="number" name="start" class="form-control" value="{{ old('start', $nextFloor) }}" min="-3" max="200" required><div class="cs-hint">0 is the ground floor.</div></div>
            <div class="col-6"><label class="cs-l" for="csFCount">Number of floors</label><input id="csFCount" type="number" name="count" class="form-control" value="{{ old('count', $building->floors->isEmpty() ? 3 : 1) }}" min="1" max="60" required></div>
            <div class="col-12"><div class="cs-sub" id="csFPrev" style="background:#F8F9FA;border-radius:8px;padding:9px 12px;min-height:38px;"></div></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold"><i class="bi bi-magic"></i>Generate</button></div>
    </form></div>
</div>
@endif

@canroute('admin.sheet-setup.buildings.update')
<div class="modal fade cs-modal" id="csBuildingEdit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('admin.sheet-setup.buildings.update', $building) }}" class="modal-content" style="border-radius:14px;">
        @csrf @method('PUT')
        <div class="modal-header"><h5 class="modal-title" style="font-size:1rem;">Edit building</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-8"><label class="cs-l">Building name</label><input name="name" class="form-control" required maxlength="120" value="{{ $building->name }}"></div>
            <div class="col-4"><label class="cs-l">Short code</label><input name="code" class="form-control" maxlength="20" value="{{ $building->code }}"></div>
            <div class="col-12"><label class="cs-l">Address / location</label><input name="address" class="form-control" maxlength="255" value="{{ $building->address }}"></div>
            <div class="col-12"><label class="cs-l">Notes</label><textarea name="notes" rows="2" class="form-control" maxlength="2000">{{ $building->notes }}</textarea></div>
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="csBAct" @checked($building->is_active)><label class="form-check-label" for="csBAct">In use <span class="cs-muted">(switched off buildings are hidden from the Daily Sheet)</span></label></div></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Save</button></div>
    </form></div>
</div>
@endcanroute

@if($canRooms)
<div class="modal fade cs-modal" id="csAddRooms" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" id="csAddRoomsForm" class="modal-content" style="border-radius:14px;">
        @csrf
        <div class="modal-header"><div><h5 class="modal-title" style="font-size:1rem;">Add rooms</h5><div class="cs-small cs-muted" id="csAddRoomsTitle"></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-4"><label class="cs-l">Prefix <span class="cs-muted fw-normal">(optional)</span></label><input name="prefix" class="form-control" maxlength="10" placeholder="SD-"></div>
            <div class="col-4"><label class="cs-l">First number</label><input type="number" name="first" id="csRFirst" class="form-control" min="0" required placeholder="101"></div>
            <div class="col-4"><label class="cs-l">How many</label><input type="number" name="count" id="csRCount" class="form-control" min="1" max="100" value="1" required></div>
            <div class="col-12"><div class="cs-small cs-sub" id="csRPrev"></div></div>
            <div class="col-12"><label class="cs-l">Room type for these rooms <span class="cs-muted fw-normal">(optional)</span></label><div class="cs-taginput" data-taginput></div><div class="cs-hint">Pick from the hotel’s rooms list, as many as you like. You can change them room by room afterwards.</div></div>
            <div class="col-6"><label class="cs-l">Usual rate per night <span class="cs-muted fw-normal">(optional)</span></label><input type="number" step="0.01" min="0" name="default_rate" class="form-control"></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Add rooms</button></div>
    </form></div>
</div>
@endif

@if($canEdit)
<div class="modal fade cs-modal" id="csRoomEdit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content" style="border-radius:14px;">
        <form method="POST" id="csRoomForm">
            @csrf @method('PUT')
            <div class="modal-header"><h5 class="modal-title" style="font-size:1rem;">Room <span id="csRoomNo"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div class="row g-3">
                <div class="col-6"><label class="cs-l">Room number</label><input name="number" id="csRNumber" class="form-control" required maxlength="30"></div>
                <div class="col-6"><label class="cs-l">Usual rate per night</label><input type="number" step="0.01" min="0" name="default_rate" id="csRRate" class="form-control"></div>
                <div class="col-12"><label class="cs-l">Room type</label><div class="cs-taginput" data-taginput id="csRTags"></div><div class="cs-hint">Pick from the hotel’s rooms list (Executive Suite, Deluxe Room…).</div></div>
                <div class="col-12"><label class="cs-l">Room is</label>
                    <div class="d-flex gap-2">
                        <label class="cs-btn flex-fill" style="cursor:pointer;"><input type="radio" name="status" value="active" class="me-1">Available</label>
                        <label class="cs-btn flex-fill" style="cursor:pointer;"><input type="radio" name="status" value="blocked" class="me-1">Blocked</label>
                    </div>
                </div>
                <div class="col-12" id="csRBlock" hidden><label class="cs-l">Reason</label><input name="block_reason" id="csRReason" class="form-control" maxlength="120" placeholder="House used, under repair…"></div>
                <div class="col-12"><label class="cs-l">Notes <span class="cs-muted fw-normal">(optional)</span></label><input name="notes" id="csRNotes" class="form-control" maxlength="255"></div>
            </div></div>
            <div class="modal-footer justify-content-between">
                <span class="d-flex gap-2">@if($canDelete)<button type="submit" form="csRoomDelete" class="cs-btn danger"><i class="bi bi-trash"></i>Delete room</button>@endif<a href="#" id="csRHistory" class="cs-btn"><i class="bi bi-clock-history"></i>History</a></span>
                <span class="d-flex gap-2"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Save</button></span>
            </div>
        </form>
        @if($canDelete)<form method="POST" id="csRoomDelete" data-confirm="Delete this room?">@csrf @method('DELETE')</form>@endif
    </div></div>
</div>
@endif

@canroute('admin.sheet-setup.floors.update')
<div class="modal fade cs-modal" id="csFloorRename" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm"><form method="POST" id="csFloorForm" class="modal-content" style="border-radius:14px;">
        @csrf @method('PUT')
        <div class="modal-header"><h5 class="modal-title" style="font-size:1rem;">Rename floor</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><label class="cs-l">Name</label><input name="label" id="csFloorLabel" class="form-control" maxlength="80"><div class="cs-hint">Leave empty for the standard name.</div></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Save</button></div>
    </form></div>
</div>
@endcanroute

<script>
document.addEventListener('DOMContentLoaded', function () {
    var COLORS = @json($tagColors);
    var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    // ---- floors preview
    var fs = $('#csFStart'), fc = $('#csFCount'), fp = $('#csFPrev');
    function floorsPreview() {
        if (!fs) return;
        var s = parseInt(fs.value, 10), c = parseInt(fc.value, 10);
        if (isNaN(s) || isNaN(c) || c < 1) { fp.textContent = ''; return; }
        var nm = function (n) { return n === 0 ? 'Ground floor' : 'Floor ' + n; };
        fp.innerHTML = '<i class="bi bi-arrow-right-short"></i> ' + (c === 1 ? nm(s) : nm(s) + ' to ' + nm(s + c - 1));
    }
    if (fs) { fs.addEventListener('input', floorsPreview); fc.addEventListener('input', floorsPreview); floorsPreview(); }

    // ---- tag input (chips + hidden inputs named tags[])
    function tagInput(root) {
        var tags = [], text = document.createElement('select');
        text.innerHTML = '<option value="">Choose a room…</option>' + (window.csTagChoices || []).map(function (n) { return '<option>' + n.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</option>'; }).join('');
        root.appendChild(text);
        function color(n) { return COLORS[n.toLowerCase()] || '#6B7280'; }
        function render() {
            $$('.cs-tag, input[type=hidden]', root).forEach(function (e) { e.remove(); });
            tags.forEach(function (t, i) {
                var c = color(t), chip = document.createElement('span'), x = document.createElement('button'), h = document.createElement('input');
                chip.className = 'cs-tag'; chip.style.cssText = 'background:' + c + '14;color:' + c + ';border-color:' + c + '33;';
                chip.appendChild(document.createTextNode(t)); x.type = 'button'; x.innerHTML = '&times;'; x.setAttribute('aria-label', 'Remove ' + t);
                x.onclick = function () { tags.splice(i, 1); render(); }; chip.appendChild(x);
                h.type = 'hidden'; h.name = 'tags[]'; h.value = t; root.insertBefore(chip, text); root.appendChild(h);
            });
        }
        function add(v) {
            v = (v || '').trim().replace(/\s+/g, ' ');
            if (v && !tags.some(function (t) { return t.toLowerCase() === v.toLowerCase(); })) { tags.push(v); render(); }
            text.value = '';
        }
        text.addEventListener('change', function () { add(text.value); text.value = ''; });
        root.csSet = function (a) { tags = (a || []).slice(); render(); };
        return root;
    }
    $$('[data-taginput]').forEach(tagInput);

    // ---- floors: collapsed by default, remembered per building; the overview opens them
    var KEY = 'csOpen-{{ $building->id }}', openState = {}, floorCards = $$('.cs-card[data-floor]');
    try { openState = JSON.parse(sessionStorage.getItem(KEY) || 'null') || (floorCards.length === 1 ? (function () { var o = {}; o[floorCards[0].dataset.floor] = 1; return o; })() : {}); } catch (e) { openState = {}; }
    function saveOpen() { try { sessionStorage.setItem(KEY, JSON.stringify(openState)); } catch (e) {} }
    function setOpen(card, on) {
        $('[data-floor-body]', card).hidden = !on; $('.cs-fl-toggle', card).setAttribute('aria-expanded', on ? 'true' : 'false');
        card.classList.toggle('open', on); openState[card.dataset.floor] = on ? 1 : 0;
    }
    floorCards.forEach(function (card) {
        setOpen(card, !!openState[card.dataset.floor]);
        $('.cs-fl-toggle', card).addEventListener('click', function () { setOpen(card, !card.classList.contains('open')); saveOpen(); });
    });
    function allFloors(on) { floorCards.forEach(function (c) { setOpen(c, on); }); saveOpen(); }
    var ea = $('#csExpandAll'), ca = $('#csCollapseAll');
    if (ea) { ea.addEventListener('click', function () { allFloors(true); }); ca.addEventListener('click', function () { allFloors(false); }); }
    function flash(el) { el.classList.add('flash'); setTimeout(function () { el.classList.remove('flash'); }, 1600); }
    function goFloor(id, roomId) {
        var card = $('#floor-' + id); if (!card) return;
        setOpen(card, true); saveOpen();
        var tile = roomId ? $('.cs-room[data-room-id="' + roomId + '"]', card) : null;
        (tile || card).scrollIntoView({ behavior: 'smooth', block: tile ? 'center' : 'start' });
        flash(tile || card);
    }
    $$('[data-open-floor]').forEach(function (row) {
        function go(e) { var c = e.target.closest('[data-cell-room]'); goFloor(row.dataset.openFloor, c ? c.dataset.cellRoom : null); }
        row.addEventListener('click', go);
        row.addEventListener('keydown', function (e) { if (e.key === 'Enter') go(e); });
    });

    // ---- add rooms
    var addModalEl = $('#csAddRooms');
    if (addModalEl) {
        var addModal = new bootstrap.Modal(addModalEl), af = $('#csAddRoomsForm'), first = $('#csRFirst'), cnt = $('#csRCount'), prev = $('#csRPrev'), pre = $('input[name=prefix]', af);
        function roomsPreview() {
            var f = parseInt(first.value, 10), c = parseInt(cnt.value, 10), p = pre.value.trim();
            if (isNaN(f) || isNaN(c) || c < 1) { prev.textContent = ''; return; }
            prev.innerHTML = '<i class="bi bi-arrow-right-short"></i> ' + (c === 1 ? p + f : p + f + ' to ' + p + (f + c - 1)) + ' (' + c + (c === 1 ? ' room' : ' rooms') + ')';
        }
        [first, cnt, pre].forEach(function (e) { e.addEventListener('input', roomsPreview); });
        $$('[data-add-rooms]').forEach(function (b) {
            b.addEventListener('click', function () {
                af.action = b.dataset.url; openState[b.dataset.floor] = 1; saveOpen(); $('#csAddRoomsTitle').textContent = b.dataset.title + ' · {{ addslashes($building->name) }}';
                first.value = b.dataset.next || ''; cnt.value = 1; $('[data-taginput]', af).csSet([]); roomsPreview(); addModal.show();
                setTimeout(function () { first.focus(); }, 300);
            });
        });
    }

    // ---- edit room
    var editEl = $('#csRoomEdit');
    if (editEl) {
        var editModal = new bootstrap.Modal(editEl), rf = $('#csRoomForm'), blockBox = $('#csRBlock');
        function syncBlock() { blockBox.hidden = rf.status.value !== 'blocked'; }
        $$('input[name=status]', rf).forEach(function (r) { r.addEventListener('change', syncBlock); });
        function openRoom(card) {
            var d = JSON.parse(card.dataset.room);
            rf.action = d.url; $('#csRoomNo').textContent = d.number; $('#csRHistory').href = d.history || '#'; $('#csRHistory').hidden = !d.history; $('#csRNumber').value = d.number; $('#csRRate').value = d.rate || '';
            $('#csRNotes').value = d.notes || ''; $('#csRReason').value = d.block_reason || ''; rf.status.value = d.status; $('#csRTags').csSet(d.tags);
            var del = $('#csRoomDelete'); if (del) del.action = d.del; syncBlock(); editModal.show();
        }
        $$('.cs-room[data-room]').forEach(function (card) {
            card.addEventListener('click', function (e) { if (e.target.closest('.cs-sel')) return; openRoom(card); });
            card.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.target.closest('.cs-sel')) openRoom(card); });
        });
    }

    // ---- rename floor
    var fr = $('#csFloorRename');
    if (fr) {
        var frm = new bootstrap.Modal(fr), ff = $('#csFloorForm'), fl = $('#csFloorLabel');
        $$('[data-rename-floor]').forEach(function (b) {
            b.addEventListener('click', function () { ff.action = b.dataset.url; fl.value = b.dataset.label || ''; fl.placeholder = b.dataset.default; frm.show(); setTimeout(function () { fl.focus(); }, 300); });
        });
    }

    // ---- filter by tag
    var active = {};
    function applyFilter() {
        var keys = Object.keys(active).filter(function (k) { return active[k]; });
        $$('.cs-room, .cs-cell[data-tags]').forEach(function (r) {
            var t = (r.dataset.tags || '').split('|');
            r.classList.toggle(r.classList.contains('cs-cell') ? 'dim' : 'hide', keys.length > 0 && !keys.every(function (k) { return t.indexOf(k) > -1; }));
        });
        $$('[data-filter]').forEach(function (b) { b.style.boxShadow = active[b.dataset.filter] ? '0 0 0 2px ' + (COLORS[b.dataset.filter] || '#6B7280') + '55' : ''; });
        var clr = $('#csFilterClear'); if (clr) clr.hidden = keys.length === 0;
    }
    $$('[data-filter]').forEach(function (b) { b.addEventListener('click', function () { active[b.dataset.filter] = !active[b.dataset.filter]; applyFilter(); }); });
    var clr = $('#csFilterClear'); if (clr) clr.addEventListener('click', function () { active = {}; applyFilter(); });

    // ---- bulk tag
    var bar = $('#csBulk');
    if (bar) {
        function sel() { return $$('.cs-room input[type=checkbox]:checked'); }
        function refresh() {
            var n = sel().length; $('#csBulkN').textContent = n; bar.classList.toggle('on', n > 0); document.body.classList.toggle('cs-selecting', n > 0);
            $$('.cs-room').forEach(function (r) { r.classList.toggle('selected', r.querySelector('input').checked); });
        }
        $$('.cs-room input[type=checkbox]').forEach(function (c) { c.addEventListener('change', refresh); });
        $('#csBulkClear').addEventListener('click', function () { sel().forEach(function (c) { c.checked = false; }); refresh(); });
        $('#csBulkForm').addEventListener('submit', function () {
            $$('input[name="rooms[]"]', this).forEach(function (e) { e.remove(); });
            var f = this; sel().forEach(function (c) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'rooms[]'; h.value = c.value; f.appendChild(h); });
        });
    }
});
</script>
@endsection
