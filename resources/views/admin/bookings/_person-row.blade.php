{{-- One extra person on the new-booking form. $i = row index, $op = old / prefilled values. --}}
<div class="person-row border rounded p-3 mb-3" style="background:#FAFAFB;">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="fw-semibold small">Person</span>
        <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-person"><i class="bi bi-x-circle"></i> Remove</button>
    </div>
    <div class="row g-2">
        <div class="col-md-3"><label class="form-label small">First name *</label><input name="people[{{ $i }}][first_name]" class="form-control form-control-sm @error('people.' . $i . '.first_name') is-invalid @enderror" value="{{ $op['first_name'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label small">Last name</label><input name="people[{{ $i }}][last_name]" class="form-control form-control-sm" value="{{ $op['last_name'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label small">Email</label><input type="email" name="people[{{ $i }}][email]" class="form-control form-control-sm @error('people.' . $i . '.email') is-invalid @enderror" value="{{ $op['email'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label small">Phone</label><input name="people[{{ $i }}][phone]" class="form-control form-control-sm" value="{{ $op['phone'] ?? '' }}"></div>
        <div class="col-md-6"><label class="form-label small">Room *</label>
            <select name="people[{{ $i }}][room_id]" class="form-select form-select-sm @error('people.' . $i . '.room_id') is-invalid @enderror">
                <option value="">— Select a room —</option>
                @foreach($rooms as $room)<option value="{{ $room->id }}" data-price="{{ $room->price_per_night }}" @selected((string) ($op['room_id'] ?? '') === (string) $room->id)>{{ $room->name }} — {{ $room->roomType->name ?? '' }} — ${{ number_format($room->price_per_night) }}/night</option>@endforeach
            </select></div>
        <div class="col-md-3"><label class="form-label small">Check-in *</label><input name="people[{{ $i }}][check_in]" class="form-control form-control-sm js-fp" value="{{ $op['check_in'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label small">Check-out *</label><input name="people[{{ $i }}][check_out]" class="form-control form-control-sm js-fp @error('people.' . $i . '.check_out') is-invalid @enderror" value="{{ $op['check_out'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label small">Adults</label><input type="number" min="1" name="people[{{ $i }}][adults]" class="form-control form-control-sm" value="{{ $op['adults'] ?? 1 }}"></div>
        <div class="col-md-3"><label class="form-label small">Children</label><input type="number" min="0" name="people[{{ $i }}][children]" class="form-control form-control-sm" value="{{ $op['children'] ?? 0 }}"></div>
        <div class="col-md-3"><label class="form-label small">Rate / night</label><input type="number" step="0.01" min="0" name="people[{{ $i }}][price_per_night]" class="form-control form-control-sm" placeholder="Room price" value="{{ $op['price_per_night'] ?? '' }}"></div>
    </div>
    @foreach(['first_name', 'email', 'room_id', 'check_in', 'check_out'] as $f)@error('people.' . $i . '.' . $f)<div class="text-danger small mt-1">{{ $message }}</div>@enderror @endforeach
</div>
