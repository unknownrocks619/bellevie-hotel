{{--
    Winning a lead: asks whether to create the room booking(s). The server checks availability and
    leaves the lead as it is if a room can't be booked.
      leadWonAsk(info)         → null (cancelled) or { create_booking, check_in?, check_out? }
      leadWonSend(url, data)   → true when saved; shows the problems otherwise
    info = { name, room, booked, checkIn, checkOut, already, rooms: [{ name, qty, dates|null }] }
    Each room becomes its own booking for the same guest; the pop-up lists them before anything is created.
--}}
@once
<script>
(function () {
    var canBook = @json(auth()->user()->canRoute('admin.bookings.store'));
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };

    window.leadWonAsk = async function (info) {
        var title = info.already ? 'Create the booking?' : 'Mark “' + info.name + '” as confirmed?';

        if (!info.room || info.booked || !canBook) {
            var note = info.booked ? 'This lead already has booking ' + info.booked + '.'
                : (info.room ? 'You don\'t have permission to create bookings, so none will be created.' : '');
            var yes = await appConfirm((note ? note + ' ' : '') + 'Staff will be alerted.', { title: title, confirmButtonText: 'Mark as confirmed' });
            return yes ? { create_booking: 0 } : null;
        }

        var rooms = info.rooms || [];
        var count = rooms.reduce(function (n, x) { return n + x.qty; }, 0);
        var needs = !rooms.length || rooms.some(function (x) { return !x.dates; });
        var different = new Set(rooms.map(function (x) { return x.dates || ''; })).size > 1;
        var list = count > 1 || (rooms.length && rooms[0].dates)
            ? '<ul class="list-unstyled border rounded mb-3 small">' + rooms.map(function (x, i) {
                return '<li class="d-flex justify-content-between gap-3 px-3 py-2' + (i ? ' border-top' : '') + '"><span>' + esc(x.name) + (x.qty > 1 ? ' × ' + x.qty : '') + '</span>'
                    + '<span class="text-nowrap ' + (x.dates ? 'fw-semibold' : 'text-muted') + '">' + esc(x.dates || 'dates below') + '</span></li>';
            }).join('') + '</ul>'
            : '';
        var many = count > 1 ? count + ' bookings' : 'booking';
        var inv = info.invoice
            ? '<div class="alert alert-info small py-2 px-3 mb-3 text-start"><b>Already invoiced (' + esc(info.invoice) + ').</b> The booking is added as a record: the invoice is attached to it, any payments move to it, and the stay is marked checked out.</div>'
            : '';
        var r = await appPopup({
            icon: 'question', title: title,
            html: '<div class="swal-form text-start">'
                + (count > 1
                    ? '<p class="mb-2">This creates <b>' + count + ' separate bookings</b> for ' + esc(info.name) + (different ? ', with different stay dates' : '') + '. Room availability is checked first.</p>'
                    : '<p class="mb-3">Create the room booking too? Room availability is checked first.</p>')
                + inv
                + list
                + (needs ? '<div class="row g-2">'
                    + '<div class="col-6"><label class="form-label small" for="wonIn">Check-in</label><input type="date" id="wonIn" class="form-control" value="' + esc(info.checkIn || '') + '"></div>'
                    + '<div class="col-6"><label class="form-label small" for="wonOut">Check-out</label><input type="date" id="wonOut" class="form-control" value="' + esc(info.checkOut || '') + '"></div>'
                    + '</div>' : '')
                + '</div>',
            confirmButtonText: info.already ? 'Check and create ' + many : 'Create ' + many + ' & mark confirmed',
            showDenyButton: !info.already, denyButtonText: 'Confirmed without booking', denyButtonColor: '#0D1B2A',
            showCancelButton: true,
            preConfirm: function () {
                if (!needs) return { create_booking: 1 };
                var i = document.getElementById('wonIn').value, o = document.getElementById('wonOut').value;
                if (!i || !o) { Swal.showValidationMessage('Enter the check-in and check-out dates.'); return false; }
                if (o <= i) { Swal.showValidationMessage('Check-out must be after check-in.'); return false; }
                return { create_booking: 1, check_in: i, check_out: o };
            }
        });
        if (r.isConfirmed) return r.value;
        return r.isDenied ? { create_booking: 0 } : null;
    };

    window.leadWonSend = async function (url, data) {
        appPopup({ title: data.create_booking ? 'Checking availability…' : 'Saving…', allowOutsideClick: false, showConfirmButton: false, didOpen: function () { Swal.showLoading(); } });
        var res, body = {};
        try {
            res = await fetch(url, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify(Object.assign({ status: 'won' }, data))
            });
            body = await res.json();
        } catch (e) {}
        if (res && res.ok) { location.reload(); return true; }

        var problems = Object.values(body.errors || {}).flat();
        if (!problems.length) problems = [body.message || 'Could not save. Please try again.'];
        await appPopup({
            icon: 'error',
            title: data.create_booking ? 'Booking not created' : 'Not saved',
            html: '<ul class="text-start mb-2">' + problems.map(function (p) { return '<li>' + esc(p) + '</li>'; }).join('') + '</ul>'
                + (data.create_booking ? '<div class="small text-muted">The lead has not been changed.</div>' : '')
        });
        return false;
    };
})();
</script>
@endonce
