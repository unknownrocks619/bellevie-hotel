@extends('layouts.admin')
@section('page-title', 'New Booking')

@section('content')
<div class="row mb-3">
    <div class="col">
        <a href="{{ route('admin.bookings.open') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back to Bookings
        </a>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Create New Booking</div>
            <div class="card-body">
                <form action="{{ route('admin.bookings.store') }}" method="POST">
                    @csrf

                    <h6 class="mb-1 pb-2 border-bottom" style="color:#C9A227;">Room & Dates <span class="text-muted fw-normal small">· primary contact</span></h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-12">
                            <label class="form-label fw-semibold">Room <span class="text-danger">*</span></label>
                            <select name="room_id" class="form-select @error('room_id') is-invalid @enderror" required >
                                <option value="">— Select a Room —</option>
                                @foreach($rooms as $room)
                                <option value="{{ $room->id }}"
                                        data-price="{{ $room->price_per_night }}"
                                        {{ (string) old('room_id', request('room')) === (string) $room->id ? 'selected' : '' }}>
                                    {{ $room->name }} — {{ $room->roomType->name ?? '' }} — ${{ number_format($room->price_per_night) }}/night
                                </option>
                                @endforeach
                            </select>
                            @error('room_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Check-in Date <span class="text-danger">*</span></label>
                            <input type="text" name="check_in" id="check_in" class="form-control datepicker @error('check_in') is-invalid @enderror"
                                   value="{{ old('check_in', $date) }}" required>
                            @error('check_in')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Check-out Date <span class="text-danger">*</span></label>
                            <input type="text" name="check_out" id="check_out" class="form-control datepicker @error('check_out') is-invalid @enderror"
                                   value="{{ old('check_out') }}" required>
                            @error('check_out')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Adults <span class="text-danger">*</span></label>
                            <select name="adults" class="form-select @error('adults') is-invalid @enderror" required>
                                @for($i=1;$i<=6;$i++)
                                <option value="{{ $i }}" {{ old('adults',1)==$i?'selected':'' }}>{{ $i }} {{ $i==1?'Adult':'Adults' }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Children</label>
                            <select name="children" class="form-select">
                                @for($i=0;$i<=4;$i++)
                                <option value="{{ $i }}" {{ old('children',0)==$i?'selected':'' }}>{{ $i }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Rate/Night</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="text" id="displayRate" class="form-control" value="—" readonly>
                            </div>
                        </div>
                    </div>

                    <h6 class="mb-3 pb-2 border-bottom" style="color:#C9A227;">Guest Information</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">First Name <span class="text-danger">*</span></label>
                            <input type="text" name="guest_first_name" class="form-control @error('guest_first_name') is-invalid @enderror"
                                   value="{{ old('guest_first_name') }}" required>
                            @error('guest_first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Last Name <span class="text-danger">*</span></label>
                            <input type="text" name="guest_last_name" class="form-control @error('guest_last_name') is-invalid @enderror"
                                   value="{{ old('guest_last_name') }}" required>
                            @error('guest_last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                            <input type="email" name="guest_email" class="form-control @error('guest_email') is-invalid @enderror"
                                   value="{{ old('guest_email') }}" required>
                            @error('guest_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Phone <span class="text-danger">*</span></label>
                            <input type="tel" name="guest_phone" class="form-control @error('guest_phone') is-invalid @enderror"
                                   value="{{ old('guest_phone') }}" required>
                            @error('guest_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>


                    <h6 class="mb-1 pb-2 border-bottom d-flex justify-content-between align-items-center" style="color:#C9A227;">
                        <span>Other people on this booking <span class="text-muted fw-normal small">· optional</span></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="addPersonRow"><i class="bi bi-person-plus me-1"></i>Add a person</button>
                    </h6>
                    <div class="form-text mb-2">Each person has their own contact details, room and dates. The person above is the primary contact: emails go to them and the invoice is made out to them (or to the company). It stays one invoice for the whole booking.</div>
                    <div id="peopleRows" class="mb-4">
                        @foreach((array) old('people', []) as $i => $op)
                            @include('admin.bookings._person-row', ['i' => $i, 'op' => $op, 'rooms' => $rooms])
                        @endforeach
                    </div>

                    <h6 class="mb-1 pb-2 border-bottom" style="color:#C9A227;">Company <span class="text-muted fw-normal small">· optional</span></h6>
                    <div class="row g-3 mb-4 mt-0">
                        <div class="col-md-8">
                            @php $__co = old('company_id') ? \App\Models\Company::find(old('company_id')) : null; @endphp
                            <select name="company_id" class="form-select @error('company_id') is-invalid @enderror" data-dx-picker data-url="{{ route('admin.companies.search') }}" data-placeholder="Search companies…">
                                @if($__co)<option value="{{ $__co->id }}" selected>{{ $__co->name }}</option>@endif
                            </select>
                            @error('company_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            <div class="form-text">Bill this stay to a company. Its invoice type decides what happens after check-out (individual invoice, collated invoice, or both).</div>
                        </div>
                        @canroute('admin.bookings.tax-exempt')
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input @error('tax_exempt') is-invalid @enderror" type="checkbox" role="switch" name="tax_exempt" value="1" id="bkExempt" @checked(old('tax_exempt'))>
                                <label class="form-check-label" for="bkExempt">{{ \App\Models\Setting::vatLabel() }} exempt</label>
                                @error('tax_exempt')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="form-text">Only for a company that is marked exempt, with its legal details and exemption certificate on file (Companies). The stay then carries no tax.</div>
                        </div>
                        @endcanroute
                    </div>
                    @include('admin.documents._picker')

                    <h6 class="mb-3 pb-2 border-bottom" style="color:#C9A227;">Booking Status</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                            <select name="status" class="form-select @error('status') is-invalid @enderror" required>
                                <option value="confirmed" {{ old('status','confirmed')=='confirmed'?'selected':'' }}>Confirmed</option>
                                <option value="pending" {{ old('status')=='pending'?'selected':'' }}>Pending</option>
                                <option value="checked_in" {{ old('status')=='checked_in'?'selected':'' }}>Checked In</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="small text-muted"><i class="bi bi-wallet2 me-1"></i>Payments are recorded on the booking page after it is created, with their details and proof.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Special Requests</label>
                            <textarea name="special_requests" class="form-control" rows="2" placeholder="Guest's special requests…">{{ old('special_requests') }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Internal Notes</label>
                            <textarea name="internal_notes" class="form-control" rows="2" placeholder="Staff notes (not visible to guest)…">{{ old('internal_notes') }}</textarea>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn" style="background:#C9A227;color:white;border:none;">
                            <i class="bi bi-calendar-plus me-1"></i>Create Booking
                        </button>
                        <a href="{{ route('admin.bookings.open') }}" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Summary sidebar -->
    <div class="col-lg-4">
        <div class="card" style="position:sticky; top:80px;">
            <div class="card-header" style="background:#C9A227; color:white;">
                <i class="bi bi-receipt me-2"></i>Booking Summary
            </div>
            <div class="card-body">
                <div id="sumLines"></div>
                <hr>
                <div class="d-flex justify-content-between">
                    <span class="fw-bold">Total</span>
                    <span id="sumTotal" class="fw-bold fs-5" style="color:#C9A227;">—</span>
                </div>
                <small class="text-muted d-block mt-1">Estimated total before taxes</small>
            </div>
        </div>
    </div>
</div>

<template id="personRowTpl">@include('admin.bookings._person-row', ['i' => '__i__', 'op' => [], 'rooms' => $rooms])</template>
<script>
function nightsBetween(a, b) {
    if (!a || !b) return 0;
    const n = Math.round((new Date(b) - new Date(a)) / 86400000);
    return n > 0 ? n : 0;
}

// Summary: one line per person (room, nights, amount) and the booking total.
function calcTotal() {
    const lines = [];
    const prim = document.querySelector('select[name=room_id]');
    const po = prim.options[prim.selectedIndex];
    const pRate = parseFloat(po && po.dataset.price || 0);
    document.getElementById('displayRate').value = pRate ? '$' + pRate.toFixed(0) : '—';
    lines.push({ who: 'Primary', room: po && po.value ? po.text.split(' — ')[0] : '—', nights: nightsBetween(document.getElementById('check_in').value, document.getElementById('check_out').value), rate: pRate });
    document.querySelectorAll('#peopleRows .person-row').forEach(function (row) {
        const sel = row.querySelector('select[name$="[room_id]"]'), o = sel.options[sel.selectedIndex];
        const typed = parseFloat(row.querySelector('input[name$="[price_per_night]"]').value);
        lines.push({ who: row.querySelector('input[name$="[first_name]"]').value || 'Person', room: o && o.value ? o.text.split(' — ')[0] : '—',
            nights: nightsBetween(row.querySelector('input[name$="[check_in]"]').value, row.querySelector('input[name$="[check_out]"]').value),
            rate: isNaN(typed) ? parseFloat(o && o.dataset.price || 0) : typed });
    });
    let total = 0, html = '';
    lines.forEach(function (l) {
        const amt = l.nights * l.rate; total += amt;
        html += '<div class="d-flex justify-content-between mb-2"><span class="text-muted">' + l.who + ' · ' + l.room + '<br><small>' + (l.nights ? l.nights + ' night' + (l.nights > 1 ? 's' : '') + ' × $' + l.rate.toFixed(0) : '—') + '</small></span><span>' + (amt ? '$' + amt.toLocaleString() : '—') + '</span></div>';
    });
    document.getElementById('sumLines').innerHTML = html;
    document.getElementById('sumTotal').textContent = total ? '$' + total.toLocaleString() : '—';
}

function initRow(row) {
    row.querySelectorAll('.js-fp').forEach(function (el) { flatpickr(el, { dateFormat: 'Y-m-d', onChange: calcTotal }); });
    row.querySelectorAll('select, input').forEach(function (el) { el.addEventListener('input', calcTotal); el.addEventListener('change', calcTotal); });
    row.querySelector('select[name$="[room_id]"]').addEventListener('change', function () {
        const o = this.options[this.selectedIndex], r = row.querySelector('input[name$="[price_per_night]"]');
        r.placeholder = o && o.dataset.price ? 'Room price ' + o.dataset.price : 'Room price';
    });
    row.querySelector('.remove-person').addEventListener('click', function () { row.remove(); calcTotal(); });
}

document.addEventListener('DOMContentLoaded', function() {
    flatpickr('#check_in', { dateFormat: 'Y-m-d', onChange: calcTotal });
    flatpickr('#check_out', { dateFormat: 'Y-m-d', onChange: calcTotal });
    document.querySelector('select[name=room_id]').addEventListener('change', calcTotal);
    document.querySelectorAll('#peopleRows .person-row').forEach(initRow);

    let next = document.querySelectorAll('#peopleRows .person-row').length + 100;
    document.getElementById('addPersonRow').addEventListener('click', function () {
        const html = document.getElementById('personRowTpl').innerHTML.replaceAll('__i__', next++);
        const box = document.createElement('div'); box.innerHTML = html.trim();
        const row = box.firstElementChild;
        // a new person starts on the primary contact's dates
        row.querySelector('input[name$="[check_in]"]').value = document.getElementById('check_in').value;
        row.querySelector('input[name$="[check_out]"]').value = document.getElementById('check_out').value;
        document.getElementById('peopleRows').appendChild(row);
        initRow(row); calcTotal();
    });
    calcTotal();
});
</script>
@endsection
