{{-- "Printed statements" of one company, newest first (HTML for the dialog on the company statement page). Vars: $prints, $total, $currency. --}}
@php $m = fn ($v) => number_format((float) $v, 2); @endphp
<div data-total="{{ $total }}">
@if($prints->isEmpty())
    <div class="cs-empty" style="padding:28px 12px;"><div class="ic"><i class="bi bi-printer"></i></div><h3>Nothing printed yet</h3><div>Every time someone presses Print on this statement it is listed here: who, when and which filters.</div></div>
@else
<div class="table-responsive"><table class="cs-t2" id="cpPrintsTable">
    <thead><tr><th>When</th><th>Printed by</th><th>Filters</th><th class="c">Stays</th><th class="r">Billed</th><th class="r">Paid</th><th class="r">Due</th><th></th></tr></thead>
    <tbody>
    @foreach($prints as $p)
        <tr data-print="{{ $p->id }}">
            <td class="cs-small" style="white-space:nowrap">{{ $p->printedAt()->format('d/m/Y H:i') }}@if($p->isReprint())<div><span class="cs-pill" title="The saved page was printed again">printed again</span></div>@endif</td>
            <td class="fw-semibold">{{ $p->user_name }}</td>
            <td class="cs-small">{{ $p->filters_label }}</td>
            <td class="c">{{ $p->stays }}</td>
            <td class="r">{{ $currency }}{{ $m($p->billed) }}</td>
            <td class="r">{{ $currency }}{{ $m($p->paid) }}</td>
            <td class="r fw-bold">{{ $currency }}{{ $m($p->due) }}</td>
            <td class="r"><a href="{{ route('admin.sheet.companies.prints.show', $p) }}" target="_blank" rel="noopener" class="cs-btn sm"><i class="bi bi-box-arrow-up-right"></i>Open</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@if($total > $prints->count())<div class="cs-small cs-muted px-3 py-2">Showing the last {{ $prints->count() }} of {{ $total }}.</div>@endif
@endif
</div>
