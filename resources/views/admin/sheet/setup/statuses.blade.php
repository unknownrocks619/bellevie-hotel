@extends('layouts.admin')
@section('page-title', 'Statuses')
@section('content')
@include('admin.sheet._ui')
@php
    $canEdit = auth()->user()->canRoute('admin.sheet-setup.statuses.update');
    $canAdd = auth()->user()->canRoute('admin.sheet-setup.statuses.store');
    $canDelete = auth()->user()->canRoute('admin.sheet-setup.statuses.destroy');
    $words = [
        'checkin' => ['The guest arrives today', 'bi-box-arrow-in-right'], 'continue' => ['Staying on (the default)', 'bi-arrow-repeat'], 'checkout' => ['Leaves or left today', 'bi-box-arrow-right'], 'latecheckout' => ['Left after the check-out time (still a check-out)', 'bi-alarm'],
        'overdue' => ['Should have left already', 'bi-exclamation-triangle'], 'notarrived' => ['Booked, but has not arrived', 'bi-person-x'],
        'empty' => ['Room with no guest', 'bi-door-open'], 'block' => ['Room out of use', 'bi-slash-circle'],
        'due' => ['Money is still owed', 'bi-hourglass-split'], 'paid' => ['Nothing owed', 'bi-check2-circle'],
    ];
@endphp
<div class="cs st">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Client Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Statuses</span></div>
            <h1 class="cs-title"><i class="bi bi-palette" style="color:var(--gold)"></i>Statuses</h1>
            <div class="cs-sub mt-1">The words and colours on the Daily Sheet. A row is tinted with the colour of its room status, so problems stand out.</div>
        </div>
        @if($canEdit)<button form="stForm" class="cs-btn gold"><i class="bi bi-check2"></i>Save changes</button>@endif
    </div>

    @if($errors->any())<div class="cs-card"><div class="cs-b" style="color:#B91C1C;">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif

    <form method="POST" action="{{ route('admin.sheet-setup.statuses.update') }}" id="stForm">
        @csrf @method('PUT')

        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-door-open"></i>Rooms status</h2><span class="cs-small cs-muted">The “Rooms status” column. Staff pick one from the menu on the row.</span></div>
            <div class="st-head"><span>Colour</span><span>Name</span><span>What it means</span><span class="c">Default</span><span class="c">On</span><span>Preview</span><span></span></div>
            @foreach($room as $s)
                @php $isDefaultable = !in_array($s->key, ['empty', 'block', 'latecheckout'], true); @endphp
                <div class="st-row">
                    <label class="st-col"><input type="color" name="statuses[{{ $s->id }}][color]" value="{{ $s->color }}" data-st-color @disabled(!$canEdit) aria-label="Colour of {{ $s->name }}"></label>
                    <input class="form-control" name="statuses[{{ $s->id }}][name]" value="{{ old("statuses.{$s->id}.name", $s->name) }}" maxlength="30" required data-st-name @disabled(!$canEdit) aria-label="Name">
                    <span class="cs-small cs-muted">@if($s->isSystem())<i class="bi {{ $words[$s->key][1] ?? 'bi-dot' }} me-1"></i>{{ $words[$s->key][0] ?? '' }}@else<i class="bi bi-tag me-1"></i>Custom: a label staff put on a stay @if(($inUse[$s->id] ?? 0) > 0)· {{ $inUse[$s->id] }} {{ \Illuminate\Support\Str::plural('stay', $inUse[$s->id]) }}@endif @endif</span>
                    <span class="c">@if($isDefaultable)<input type="radio" name="default" value="{{ $s->id }}" @checked($s->is_default) @disabled(!$canEdit) aria-label="Make {{ $s->name }} the default">@endif</span>
                    <span class="c">@if($s->isSystem())<i class="bi bi-lock cs-muted" title="Always on"></i>@else<input class="form-check-input" type="checkbox" name="statuses[{{ $s->id }}][is_active]" value="1" @checked($s->is_active) @disabled(!$canEdit) aria-label="Use {{ $s->name }}">@endif</span>
                    <span><span class="rs" style="--rs:{{ $s->color }};" data-st-preview>{{ $s->name }}</span></span>
                    <span class="r">@if(!$s->isSystem() && $canDelete)<button type="submit" form="stDel{{ $s->id }}" class="cs-btn sm icon" title="Delete" aria-label="Delete {{ $s->name }}"><i class="bi bi-trash"></i></button>@endif</span>
                </div>
            @endforeach
            <div class="cs-b cs-small cs-muted" style="border-top:1px solid var(--line);"><i class="bi bi-info-circle me-1"></i><b>Default</b> is what a guest who is staying on shows when nothing else applies. Checking in, undoing a check-out and checking out are done by <b>CHECKIN</b>, <b>CONTINUE</b> and <b>CHECKOUT</b>; custom statuses only label the stay.</div>
        </div>

        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-cash-coin"></i>Payment status</h2><span class="cs-small cs-muted">The “Status” column: worked out from what is owed.</span></div>
            <div class="st-head"><span>Colour</span><span>Name</span><span>What it means</span><span></span><span></span><span>Preview</span><span></span></div>
            @foreach($payment as $s)
                <div class="st-row">
                    <label class="st-col"><input type="color" name="statuses[{{ $s->id }}][color]" value="{{ $s->color }}" data-st-color @disabled(!$canEdit) aria-label="Colour of {{ $s->name }}"></label>
                    <input class="form-control" name="statuses[{{ $s->id }}][name]" value="{{ old("statuses.{$s->id}.name", $s->name) }}" maxlength="30" required data-st-name @disabled(!$canEdit) aria-label="Name">
                    <span class="cs-small cs-muted"><i class="bi {{ $words[$s->key][1] ?? 'bi-dot' }} me-1"></i>{{ $words[$s->key][0] ?? '' }}</span><span></span><span></span>
                    <span><span class="rs" style="--rs:{{ $s->color }};" data-st-preview>{{ $s->name }}</span></span><span></span>
                </div>
            @endforeach
        </div>
    </form>

    @foreach($room as $s)@if(!$s->isSystem() && $canDelete)
        <form id="stDel{{ $s->id }}" method="POST" action="{{ route('admin.sheet-setup.statuses.destroy', $s) }}" data-confirm="Delete the status “{{ $s->name }}”? Stays that carry it go back to their normal status.">@csrf @method('DELETE')</form>
    @endif @endforeach

    @if($canAdd)
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-plus-circle"></i>Add a room status</h2><span class="cs-small cs-muted">For anything you track by hand, e.g. LATE CHECKOUT or DEPOSIT PENDING.</span></div>
        <form method="POST" action="{{ route('admin.sheet-setup.statuses.store') }}" class="cs-b d-flex gap-2 flex-wrap align-items-center">
            @csrf
            <label class="st-col"><input type="color" name="color" value="#7C3AED" data-st-color aria-label="Colour"></label>
            <input class="form-control" name="name" maxlength="30" required placeholder="Name, e.g. LATE CHECKOUT" style="max-width:300px;" data-st-name aria-label="Name">
            <span class="rs" style="--rs:#7C3AED;" data-st-preview>Preview</span>
            <button class="cs-btn gold"><i class="bi bi-plus-lg"></i>Add status</button>
        </form>
    </div>
    @endif
</div>

<style>
    .st-head, .st-row { display:grid; grid-template-columns:70px minmax(160px,230px) minmax(180px,1fr) 70px 60px 150px 46px; gap:12px; align-items:center; padding:10px 16px; }
    .st-head { font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink3); font-weight:700; background:#FAFBFC; border-bottom:1px solid var(--line); padding-top:8px; padding-bottom:8px; }
    .st-row { border-bottom:1px solid #F1F3F5; }
    .st .c { text-align:center; } .st .r { text-align:right; }
    .st-col { display:inline-block; margin:0; } .st-col input[type=color], .cs-b input[type=color] { width:44px; height:34px; padding:2px; border:1px solid var(--line2); border-radius:8px; background:#fff; cursor:pointer; }
    .rs { display:inline-block; min-width:78px; text-align:center; padding:2px 10px; border-radius:5px; font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; background:color-mix(in srgb, var(--rs) 15%, #fff); color:color-mix(in srgb, var(--rs) 72%, #000); }
    @media (max-width:900px) { .st-head { display:none; } .st-row { grid-template-columns:60px 1fr auto; } .st-row > :nth-child(3) { grid-column:1 / -1; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('input', function (e) {
        var row = e.target.closest('.st-row, form'); if (!row) return;
        var pv = row.querySelector('[data-st-preview]'), c = row.querySelector('[data-st-color]'), n = row.querySelector('[data-st-name]');
        if (!pv || !c || !n) return;
        pv.style.setProperty('--rs', c.value); pv.textContent = n.value || 'Preview';
    });
});
</script>
@endsection
