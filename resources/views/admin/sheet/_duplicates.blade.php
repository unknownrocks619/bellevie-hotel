{{-- Super admin only: guests who are in more than one room at once (same name, company and arrival date). Needs $duplicates (StayMerge::duplicates()).
     Clicking a room makes that record the final one; the others are merged into it and their rooms become empty. Nothing is written to the Google Sheet. --}}
@if(auth()->user()->isSuperAdmin() && isset($duplicates) && $duplicates->isNotEmpty())
@php $cur = $currency ?? ''; @endphp
<div class="cs-card" style="border-color:#C7D2FE;background:#F5F7FF;" id="sxDuplicates">
    <div class="cs-h" style="border-color:#C7D2FE;"><h2 style="color:#3730A3;"><i class="bi bi-people"></i>{{ $duplicates->count() }} {{ $duplicates->count() === 1 ? 'guest is' : 'guests are' }} in more than one room</h2></div>
    <div class="cs-b">
        <div class="cs-small cs-muted mb-2">Same name, company and arrival date. Click the room that is the <b>final</b> one: the other rooms become empty and their charges, payments, factures, notes and people are carried over to it (nothing is counted twice, nothing is written to the Google Sheet).</div>
        @foreach($duplicates as $g)
            <form method="POST" action="{{ route('admin.sheet.duplicates.merge') }}" class="d-flex align-items-center flex-wrap gap-2 py-1" style="border-top:1px dashed #D5DAF5;">
                @csrf
                <input type="hidden" name="_back" value="{{ request()->fullUrl() }}">
                <span class="fw-semibold">{{ $g['name'] }}</span>
                <span class="cs-small cs-muted">{{ $g['company'] }} · arrived {{ $g['arrival'] }}</span>
                @if($g['choose'])
                    <select name="amounts" class="form-select form-select-sm" style="width:auto;" required aria-label="The rooms show different amounts">
                        <option value="">Amounts differ…</option>
                        <option value="carried">Same money (use the final room's amounts)</option>
                        <option value="added">Extra (add them together)</option>
                    </select>
                @endif
                <span class="ms-auto d-flex flex-wrap gap-2 align-items-center"><span class="cs-small cs-muted">Keep:</span>
                    @foreach($g['stays'] as $s)
                        @php $others = collect($g['stays'])->where('id', '!=', $s['id'])->pluck('room')->implode(', '); @endphp
                        <button type="submit" name="keep" value="{{ $s['id'] }}" class="cs-btn sm" data-dup-room
                                data-confirm="Keep room {{ $s['room'] }} as the final record of {{ $g['name'] }}? Room {{ $others }} will be emptied: the {{ str_contains($others, ',') ? 'records' : 'record' }} there {{ str_contains($others, ',') ? 'are' : 'is' }} merged into room {{ $s['room'] }} (charges, payments, factures, notes and people carried over). Nothing is written to the Google Sheet.">
                            <i class="bi bi-check2-circle"></i> {{ $s['label'] }}@if($s['figures']['paid'] || $s['figures']['resto'] || $s['figures']['laundry'] || $s['figures']['other']) <span class="cs-muted">· {{ $cur }}{{ number_format($s['figures']['resto'] + $s['figures']['laundry'] + $s['figures']['other'], 2) }}</span>@endif
                        </button>
                    @endforeach
                </span>
            </form>
        @endforeach
    </div>
</div>
@endif
