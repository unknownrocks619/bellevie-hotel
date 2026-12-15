{{--
    Guest fields of the check-in and edit-stay forms: title (initials), name, email, phone, requests, and the "this guest already
    exists" prompt (filled by cpGuestCheck() in the sheet page). Params: $gf = [initials, name, email, emailPh, phone, phonePh, requests],
    $grid = 'cp' (side panel grid) | 'bs' (Bootstrap columns).
--}}
@php
    $titles = array_values(array_unique(\App\Support\PersonName::TITLES));
    if (($gf['initials'] ?? '') !== '' && !in_array($gf['initials'], $titles, true)) { array_unshift($titles, $gf['initials']); }
    $cell = fn (string $cp, string $bs) => $grid === 'cp' ? 'cp-f ' . $cp : $bs;
@endphp
<input type="hidden" name="guest_id" value="">
<div class="{{ $cell('c12', 'col-12') }} cs-small cs-muted" style="margin-bottom:-6px;"><i class="bi bi-info-circle me-1"></i>These details belong to this stay. Changing them here does not change the guest list, and the guest list does not change them.</div>
<div class="{{ $cell('c4', 'col-4') }}"><label class="cs-l">Title</label>
    <select name="guest_initials" class="form-select"><option value="">—</option>@foreach($titles as $t)<option value="{{ $t }}" @selected(($gf['initials'] ?? '') === $t)>{{ $t }}</option>@endforeach</select></div>
<div class="{{ $cell('c8', 'col-8') }}"><label class="cs-l">Guest name</label>
    <input name="guest_name" class="form-control" value="{{ $gf['name'] ?? '' }}" required maxlength="160" autocomplete="off">
    <div class="cs-hint">Saved as Title Case; a title typed in front (Mr, Mrs…) moves to the Title box.</div></div>
<div class="{{ $cell('c6', 'col-6') }}"><label class="cs-l">Email <span class="cs-muted fw-normal">(optional)</span></label>
    <input type="email" name="email" class="form-control" value="{{ $gf['email'] ?? '' }}" placeholder="{{ $gf['emailPh'] ?? 'name@example.com' }}" maxlength="255" autocomplete="off" onchange="cpGuestCheck(this.form)"></div>
<div class="{{ $cell('c6', 'col-6') }}"><label class="cs-l">Phone <span class="cs-muted fw-normal">(optional)</span></label>
    <input type="text" name="phone" class="form-control" value="{{ $gf['phone'] ?? '' }}" placeholder="{{ $gf['phonePh'] ?? '+243 …' }}" maxlength="40" autocomplete="off" onchange="cpGuestCheck(this.form)"></div>
<div class="{{ $cell('c12', 'col-12') }} gf-prompt" hidden></div>
<div class="{{ $cell('c12', 'col-12') }}"><label class="cs-l">Special requests <span class="cs-muted fw-normal">(optional)</span></label>
    <input name="special_requests" class="form-control" value="{{ $gf['requests'] ?? '' }}" maxlength="500" placeholder="e.g. late arrival, extra pillows"></div>
