{{-- Everyone on the booking: contact details, past stays, room and dates, with the primary contact first. --}}
@php $multi = $people->count() > 1; @endphp
@foreach($people as $person)
    @php
        $pg = $person->guest;
        $wa2 = $seeContacts ? preg_replace('/\D+/', '', (string) $person->phone) : '';
    @endphp
    <div class="bk-pp {{ $loop->last ? '' : 'sep' }}" id="guest-{{ $person->id }}">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div style="min-width:0;"><span class="fw-semibold">{{ $person->full_name }}</span> @if($person->is_primary)<span class="bk-pill ms-1" style="background:#FBF6E6;color:var(--gold7);"><i class="bi bi-star-fill"></i>Primary</span>@endif
                @if($pg && (($pg->vip_status ?? 'regular') !== 'regular'))<span class="bk-pill ms-1" style="background:#FBF6E6;color:var(--gold7);"><i class="bi bi-gem"></i>{{ ucfirst($pg->vip_status) }}</span>@endif
                @if($pg && $pg->is_blacklisted)<span class="bk-pill ms-1" style="background:#FEF2F2;color:#B91C1C;"><i class="bi bi-slash-circle"></i>Blacklisted</span>@endif
            </div>
            <div class="d-flex gap-2 flex-none">
                @if($pg && $me->canRoute('admin.guests.show'))<a href="{{ route('admin.guests.show', $pg) }}" class="bk-small">Profile</a>@endif
                @if($multi && $person->email && $me->canRoute('admin.bookings.email-composer') && $me->canRoute('admin.bookings.send-confirmation-email'))<button type="button" class="bk-pencil" data-person-email="{{ route('admin.bookings.email-composer', [$booking, 'person' => $person->id]) }}" title="Email {{ $person->full_name }}" aria-label="Email {{ $person->full_name }}"><i class="bi bi-envelope"></i></button>@endif
                @if($canPeople)
                    <button type="button" class="btn btn-link btn-sm p-0 bk-small" data-edit-person
                        data-action="{{ route('admin.bookings.people.update', [$booking, $person]) }}"
                        data-first="{{ $person->first_name }}" data-last="{{ $person->last_name }}"
                        data-email="{{ \App\Support\Contact::inputValue(null, $person->email) }}" data-email-ph="{{ \App\Support\Contact::placeholder($person->email) }}"
                        data-phone="{{ \App\Support\Contact::inputValue(null, $person->phone) }}" data-phone-ph="{{ \App\Support\Contact::placeholder($person->phone) }}"
                        data-adults="{{ $person->adults }}" data-children="{{ $person->children }}" data-primary="{{ $person->is_primary ? 1 : 0 }}"><i class="bi bi-pencil"></i> Edit</button>
                @endif
            </div>
        </div>
        @if($multi)<div class="mt-1">@include('admin.bookings._person-checkin')</div>@endif
        <dl class="bk-dl mb-0 mt-1">
            <dt>Email</dt><dd>@if($person->email && $seeContacts)<a href="mailto:{{ $person->email }}">{{ $person->email }}</a>@elseif($person->email) @contactEmail($person->email) @else<span class="bk-muted">—</span>@endif</dd>
            <dt>Phone</dt><dd>@if($person->phone && $seeContacts)<a href="tel:{{ $person->phone }}">{{ $person->phone }}</a>@elseif($person->phone) @contactPhone($person->phone) @else<span class="bk-muted">—</span>@endif</dd>
            @if($pg)<dt>Past stays</dt><dd>{{ (int) $pg->total_stays }}@if($person->is_primary && (float) $pg->total_spent > 0) <span class="bk-muted">· {{ $money($pg->total_spent) }} spent</span>@endif</dd>@endif
            @if($multi)
                <dt>Room</dt><dd>{{ $person->roomLabel() }} <span class="bk-muted">· {{ $person->check_in->format('d M') }} – {{ $person->check_out->format('d M Y') }} ({{ $person->nights }}n)</span></dd>
            @endif
        </dl>
        @if($canPeople && $multi)
            <div class="d-flex gap-3 mt-1">
                @if(!$person->is_primary)
                    <form method="POST" action="{{ route('admin.bookings.people.primary', [$booking, $person]) }}" data-confirm="Make {{ $person->full_name }} the primary contact? Emails go to them and the invoice is made out to them (or to the company).">@csrf @method('PATCH')
                        <button class="btn btn-link btn-sm p-0 bk-small"><i class="bi bi-star"></i> Make primary</button></form>
                    <form method="POST" action="{{ route('admin.bookings.people.destroy', [$booking, $person]) }}" data-confirm="Remove {{ $person->full_name }} from this booking? Their room and nights are taken off the total.">@csrf @method('DELETE')
                        <button class="btn btn-link btn-sm p-0 bk-small text-danger"><i class="bi bi-person-dash"></i> Remove</button></form>
                @endif
            </div>
        @endif
    </div>
@endforeach
@error('person')<div class="text-danger bk-small mt-1">{{ $message }}</div>@enderror
