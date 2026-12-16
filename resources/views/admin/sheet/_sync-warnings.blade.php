{{-- Guests whose row was removed from the Google Sheet without check-out information. Needs $syncWarnings (rows with ->stay.room.building). --}}
@if($syncWarnings->isNotEmpty())
@php
    $canResolve = auth()->user()->canRoute('admin.sheet.sync-warnings.resolve');
    $canMove = auth()->user()->canRoute('admin.sheet.sync-warnings.moved');
    $canMerge = auth()->user()->canRoute('admin.sheet.stays.move');
@endphp
<div class="cs-card" style="border-color:#F5D79E;background:#FFFBF1;">
    <div class="cs-h" style="border-color:#F5D79E;"><h2 style="color:#92400E;"><i class="bi bi-exclamation-triangle"></i>{{ $syncWarnings->count() }} {{ $syncWarnings->count() === 1 ? 'row was' : 'rows were' }} removed from the Google Sheet without check-out information</h2></div>
    <div class="cs-b">
        <div class="cs-small cs-muted mb-2">These guests are still in the room here. If one changed rooms, press Moved; if they have left, check them out; or put the row back in the sheet.</div>
        @foreach($syncWarnings->take(8) as $w)
            @php $twin = $w->twin ?? null; @endphp
            <div class="d-flex align-items-center gap-2 py-1 flex-wrap" style="border-top:1px dashed #F1E2BE;">
                <span class="cs-pill amber">{{ $w->stay->room->building->name }} · {{ $w->stay->room->number }}</span>
                <span class="fw-semibold">{{ $w->stay->guest_name }}</span>
                <span class="cs-small cs-muted">{{ $w->stay->company->name ?? 'Individual' }} · since {{ $w->raised_at->format('d/m H:i') }}@if($w->editor_name) · sheet last edited by <b>{{ $w->editor_name }}</b>@if($w->edited_at) at {{ $w->edited_at->format('d/m H:i') }}@endif @endif</span>
                @if($twin)
                    <span class="cs-small" style="color:#065F46;"><i class="bi bi-arrow-right-circle"></i> Looks like they moved to <b>{{ $twin['label'] }}</b> (the sheet has the same guest there).</span>
                @endif
                <span class="ms-auto d-flex gap-2">
                    @if($twin && $canMerge && !$twin['choose'])
                        <form method="POST" action="{{ route('admin.sheet.stays.move', $w->stay) }}" class="m-0" data-confirm="Merge {{ $w->stay->guest_name }} into the record in room {{ $twin['room']->number }}? Room {{ $w->stay->room->number }} becomes empty; charges, payments, factures, notes and people are carried over. Nothing is written to the Google Sheet.">@csrf
                            <input type="hidden" name="_back" value="{{ request()->fullUrl() }}"><input type="hidden" name="to_room_id" value="{{ $twin['room']->id }}"><input type="hidden" name="moved_on" value="{{ today()->max($w->stay->arrival_date)->toDateString() }}"><input type="hidden" name="reason" value="Moved in the Google Sheet">
                            <button class="cs-btn sm gold"><i class="bi bi-intersect"></i> Merge into {{ $twin['room']->number }}</button>
                        </form>
                    @elseif($twin && $twin['choose'])
                        <span class="cs-small cs-muted">The two rooms show different amounts: open the guest and use Move.</span>
                    @endif
                    @if($canMove)<button type="button" class="cs-btn sm" data-moved="{{ route('admin.sheet.sync-warnings.rooms', $w) }}" data-action="{{ route('admin.sheet.sync-warnings.moved', $w) }}"><i class="bi bi-arrow-left-right"></i> Moved</button>@endif
                    <button type="button" class="cs-btn sm" data-open-stay="{{ $w->stay_id }}">Open guest</button>
                    @if($canResolve)<form method="POST" action="{{ route('admin.sheet.sync-warnings.resolve', $w) }}" data-confirm="Mark this warning as dealt with? {{ $w->stay->guest_name }} stays in the room until you check them out.">@csrf<button class="cs-btn sm">Dealt with</button></form>@endif
                </span>
            </div>
        @endforeach
        @if($syncWarnings->count() > 8)<div class="cs-small cs-muted mt-1">… and {{ $syncWarnings->count() - 8 }} more (see Excel data → Google Sheet history).</div>@endif
    </div>
</div>
@endif
