{{-- Room history → Edit on a guest who has left: check-in, check-out, days and total, kept consistent (the server applies the same rules).
     Opened by any [data-edit-stay] button (its data-* carry the stay's current figures); one script for the page. --}}
<div class="modal fade cs-modal" id="rhEdit" tabindex="-1" aria-labelledby="rhEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="rhEditTitle">Edit checked-out guest</h5>
                    <div class="cs-small cs-muted" id="rhWho"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-6"><label class="cs-l" for="rhIn">Check-in</label><input type="date" id="rhIn" name="arrival_date" class="form-control" required></div>
                    <div class="col-6"><label class="cs-l" for="rhOut">Check-out</label><input type="date" id="rhOut" name="checked_out_on" class="form-control" required></div>
                    <div class="col-6"><label class="cs-l" for="rhDays">Days</label><input type="number" id="rhDays" name="days" class="form-control" min="{{ \App\Models\Sheet\Stay::inclusiveDays() ? 1 : 0 }}" max="3650" step="1" required></div>
                    <div class="col-6"><label class="cs-l" for="rhTotal">Total</label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" id="rhTotal" name="total" class="form-control" min="0" step="0.01" required></div></div>
                </div>
                <div class="rh-sum">
                    <div><span>Daily rate that will be recorded</span><b id="rhRate"></b></div>
                    <div><span>Extras already charged (not changed)</span><b id="rhExtras"></b></div>
                </div>
                <div class="cs-small mt-2" id="rhWarn" style="color:#B91C1C;" hidden>The check-out date cannot be after today: this guest has already left.</div>
                <div class="cs-small cs-muted mt-2">Days follow the dates, counted the hotel way: the check-out day is not a day, so 15/12 to 16/12 is 1 day. Change the days and the check-out date moves. A new total changes the daily rate, so dates, days, rate and total always agree. The change is kept in History.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="cs-btn dark" id="rhSave"><i class="bi bi-check2"></i> Save changes</button>
            </div>
        </form>
    </div>
</div>
<style>
    #rhEdit .rh-sum { background:#F8FAFC; border:1px solid #E5E7EB; border-radius:9px; padding:10px 13px; margin-top:16px; font-size:13px; }
    #rhEdit .rh-sum > div { display:flex; justify-content:space-between; gap:12px; padding:2px 0; }
    #rhEdit .rh-sum span { color:#6B7280; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('rhEdit'); if (!el) return;
    var form = el.querySelector('form'), $id = function (i) { return document.getElementById(i); };
    var A = $id('rhIn'), O = $id('rhOut'), D = $id('rhDays'), T = $id('rhTotal');
    var inc = @json(\App\Models\Sheet\Stay::inclusiveDays()), cur = @json($currency);
    var rate = 0, extras = 0, touched = false;     // touched: a total was typed, so the rate follows it
    var DAY = 864e5;
    var ms = function (s) { var p = s.split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); };
    var iso = function (t) { return new Date(t).toISOString().slice(0, 10); };
    var round = function (v) { return Math.round(v * 100) / 100; };
    var money = function (v) { return round(v).toFixed(2); };
    var MAX = @json(today()->toDateString());      // a guest who has left cannot have left after today
    var showRate = function () { $id('rhRate').textContent = cur + money(rate); };
    var check = function () { var bad = O.value > MAX; $id('rhWarn').hidden = !bad; $id('rhSave').disabled = bad; };

    function afterDays() {
        var days = +D.value;
        if (touched) { if (days >= 1) rate = round((+T.value - extras) / days); }
        else T.value = money(days * rate + extras);
        showRate(); check();
    }
    function fromDates() {
        if (!A.value || !O.value) return;
        O.min = A.value;
        // a guest who has left is billed by nights: the check-out day is not a day (15/12 to 16/12 = 1), and a same-day stay is 1
        var n = Math.round((ms(O.value) - ms(A.value)) / DAY);
        D.value = inc ? Math.max(1, n) : n;
        afterDays();
    }
    function fromDays() {
        if (!A.value || D.value === '') return;
        O.value = iso(ms(A.value) + (+D.value) * DAY);
        afterDays();
    }
    A.addEventListener('change', fromDates); O.addEventListener('change', fromDates);
    D.addEventListener('input', fromDays);
    T.addEventListener('input', function () { touched = true; if (+D.value >= 1) rate = round((+T.value - extras) / D.value); showRate(); });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-edit-stay]'); if (!btn) return;
        var s = btn.dataset;
        form.action = s.editStay;
        $id('rhWho').textContent = s.guest + ' · room ' + s.room;
        A.value = s.arrival; O.value = s.out; O.min = s.arrival; O.max = MAX; D.value = s.days; T.value = money(+s.total);
        rate = +s.rate; extras = +s.extras; touched = false;
        $id('rhExtras').textContent = cur + money(extras);
        showRate(); check();
        bootstrap.Modal.getOrCreateInstance(el).show();
    });
});
</script>
