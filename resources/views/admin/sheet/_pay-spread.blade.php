{{--
    "Apply to stays" block inside the shared payment dialog (admin/bookings/_payment-modal) on a company statement:
    spreads what the company paid over the stays it settles (inputs apply[stay_id]). Vars: $rows (statement rows), $currency, $errors.
--}}
@php $owe = $rows->filter(fn ($r) => $r['fig']['due'] > 0.004)->values(); @endphp
<div class="pm-head"><span class="pm-head-i"><i class="bi bi-diagram-3"></i></span>
    <div class="flex-grow-1"><div class="pm-head-t">Which stays does it settle?</div><div class="pm-head-s">Oldest stays are filled first. Change any amount if the company paid differently.</div></div>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="spOldest"><i class="bi bi-sort-down me-1"></i>Oldest first</button>
</div>
<div class="border rounded-3 overflow-hidden" style="max-height:260px;overflow-y:auto!important;">
    <table class="table table-sm align-middle mb-0" style="font-size:.84rem;">
        <thead class="table-light" style="position:sticky;top:0;z-index:1;"><tr><th>Guest</th><th>Room</th><th>From</th><th class="text-end">Due</th><th class="text-end" style="width:130px;">Apply</th></tr></thead>
        <tbody>
        @foreach($owe as $r)
            @php $s = $r['stay']; @endphp
            <tr>
                <td class="fw-semibold">{{ $s->guest_name }}</td>
                <td>{{ $s->room->number }}</td>
                <td>{{ $s->arrival_date->format('d/m/Y') }}</td>
                <td class="text-end">{{ number_format($r['fig']['due'], 2) }}</td>
                <td><input type="number" step="0.01" min="0" max="{{ round($r['fig']['due'], 2) }}" name="apply[{{ $s->id }}]" data-due="{{ round($r['fig']['due'], 2) }}" value="{{ old('apply.' . $s->id) }}" class="form-control form-control-sm text-end" aria-label="Amount applied to {{ $s->guest_name }}"></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="d-flex justify-content-between align-items-center mt-2 small" id="spSum" style="background:#F7F8FA;border-radius:8px;padding:8px 12px;">
    <span>Applied <b id="spApplied">0.00</b> of <b id="spAmount">0.00</b> received</span><span id="spState" class="text-muted"></span>
</div>
@if($errors->payment->has('apply'))<div class="text-danger small mt-1">{{ $errors->payment->first('apply') }}</div>@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('payForm'), amt = document.getElementById('pmAmount');
    var ins = Array.prototype.slice.call(form.querySelectorAll('input[data-due]')), manual = {{ old('apply') ? 'true' : 'false' }};
    var round = function (v) { return Math.round(v * 100) / 100; };
    function applied() { return round(ins.reduce(function (a, i) { return a + (parseFloat(i.value) || 0); }, 0)); }
    function refresh() {
        var a = applied(), v = round(parseFloat(amt.value) || 0), ok = a > 0 && Math.abs(a - v) < 0.01;
        document.getElementById('spApplied').textContent = a.toFixed(2); document.getElementById('spAmount').textContent = v.toFixed(2);
        var st = document.getElementById('spState'), box = document.getElementById('spSum');
        st.textContent = ok ? 'Adds up' : (v > 0 ? (a < v ? (v - a).toFixed(2) + ' not yet applied' : (a - v).toFixed(2) + ' too much') : '');
        box.style.background = ok ? '#ECFDF3' : (a > 0 && v > 0 ? '#FEF2F2' : '#F7F8FA'); st.style.color = ok ? '#15803D' : (a > 0 && v > 0 ? '#B91C1C' : '');
    }
    function oldest() {
        var left = round(parseFloat(amt.value) || 0);
        ins.forEach(function (i) { var take = Math.min(left, parseFloat(i.dataset.due)); i.value = take > 0 ? take.toFixed(2) : ''; left = round(left - take); });
        manual = false; refresh();
    }
    amt.addEventListener('input', function () { if (!manual) oldest(); else refresh(); });
    ins.forEach(function (i) { i.addEventListener('input', function () { manual = true; refresh(); }); });
    document.getElementById('spOldest').addEventListener('click', oldest);
    // Mismatch: stop before the dialog's own "Saving…" handler runs, so the proof file the user picked isn't lost to a server round-trip
    form.addEventListener('submit', function (e) {
        var a = applied(), v = round(parseFloat(amt.value) || 0);
        if (Math.abs(a - v) >= 0.01) { e.preventDefault(); e.stopImmediatePropagation(); refresh(); document.getElementById('spSum').scrollIntoView({block: 'center', behavior: 'smooth'}); }
    }, true);
    if (!manual) oldest(); else refresh();
});
</script>
