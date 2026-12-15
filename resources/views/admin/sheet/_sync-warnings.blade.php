{{-- Guests whose row was removed from the Google Sheet without check-out information. Needs $syncWarnings (rows with ->stay.room.building). --}}
@if($syncWarnings->isNotEmpty())
@php $canResolve = auth()->user()->canRoute('admin.sheet.sync-warnings.resolve'); @endphp
<div class="cs-card" style="border-color:#F5D79E;background:#FFFBF1;">
    <div class="cs-h" style="border-color:#F5D79E;"><h2 style="color:#92400E;"><i class="bi bi-exclamation-triangle"></i>{{ $syncWarnings->count() }} {{ $syncWarnings->count() === 1 ? 'row was' : 'rows were' }} removed from the Google Sheet without check-out information</h2></div>
    <div class="cs-b">
        <div class="cs-small cs-muted mb-2">These guests are still in the room here. Check them out if they have left, or put the row back in the sheet. The warning clears itself once the guest is checked out or the row returns.</div>
        @foreach($syncWarnings->take(8) as $w)
            <div class="d-flex align-items-center gap-2 py-1" style="border-top:1px dashed #F1E2BE;">
                <span class="cs-pill amber">{{ $w->stay->room->building->name }} · {{ $w->stay->room->number }}</span>
                <span class="fw-semibold">{{ $w->stay->guest_name }}</span>
                <span class="cs-small cs-muted">{{ $w->stay->company->name ?? 'Individual' }} · since {{ $w->raised_at->format('d/m H:i') }}@if($w->editor_name) · sheet last edited by <b>{{ $w->editor_name }}</b>@if($w->edited_at) at {{ $w->edited_at->format('d/m H:i') }}@endif @endif</span>
                <span class="ms-auto d-flex gap-2">
                    <button type="button" class="cs-btn sm" data-open-stay="{{ $w->stay_id }}">Open guest</button>
                    @if($canResolve)<form method="POST" action="{{ route('admin.sheet.sync-warnings.resolve', $w) }}" data-confirm="Mark this warning as dealt with? {{ $w->stay->guest_name }} stays in the room until you check them out.">@csrf<button class="cs-btn sm">Dealt with</button></form>@endif
                </span>
            </div>
        @endforeach
        @if($syncWarnings->count() > 8)<div class="cs-small cs-muted mt-1">… and {{ $syncWarnings->count() - 8 }} more (see Excel data → Google Sheet history).</div>@endif
    </div>
</div>
@endif
