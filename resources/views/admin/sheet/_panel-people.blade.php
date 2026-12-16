{{-- Everyone in the room: the main guest, the others by name, and how many are still only a number (the sheet gives no names). --}}
@php
    use App\Support\Contact;
    $titles = array_values(array_unique(\App\Support\PersonName::TITLES));
    $contacts = fn ($email, $phone) => collect([$email ? Contact::email($email) : null, $phone ? Contact::phone($phone) : null])->filter()->implode(' · ');
    $unnamed = $stay->unnamed();
    $named = 1 + $stay->people->count();
@endphp
<section class="cp-sec" data-focus="people" id="cpPeople">
    <h3><i class="bi bi-people"></i>Guests in this room<span class="cp-n">{{ $stay->pax }}</span></h3>

    <div class="cp-person"><div class="who"><b>{{ $stay->displayName() }}</b> <span class="cs-pill">Main guest</span>
        @if($c = $contacts($stay->guest_email, $stay->guest_phone))<div class="cs-small cs-muted">{{ $c }}</div>@endif</div></div>

    @foreach($stay->people as $p)
        <div class="cp-person">
            <div class="who"><b>{{ $p->displayName() }}</b>@if($c = $contacts($p->email, $p->phone))<div class="cs-small cs-muted">{{ $c }}</div>@endif</div>
            @if($canEdit)
                <button type="button" class="cs-btn sm" title="Edit {{ $p->displayName() }}" aria-label="Edit {{ $p->displayName() }}" onclick="var f=document.getElementById('cpP{{ $p->id }}');f.hidden=!f.hidden;"><i class="bi bi-pencil"></i></button>
                <form method="POST" action="{{ route('admin.sheet.stays.people.destroy', [$stay, $p]) }}" data-confirm="Remove {{ $p->displayName() }} from this room?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn sm danger" title="Remove" aria-label="Remove {{ $p->displayName() }}"><i class="bi bi-x-lg"></i></button></form>
            @endif
        </div>
        @if($canEdit)
            <form method="POST" action="{{ route('admin.sheet.stays.people.update', [$stay, $p]) }}" class="cp-form cp-person-form" id="cpP{{ $p->id }}" data-person-form data-edit="1" data-lookup="{{ route('admin.sheet.guests.lookup') }}" data-except="{{ $p->guest_id }}" hidden>
                @csrf @method('PUT')<input type="hidden" name="_back" value="{{ $back }}"><input type="hidden" name="guest_id" value="">
                <div class="cp-f c4"><label class="cs-l">Title</label><select name="initials" class="form-select"><option value="">—</option>@foreach($titles as $t)<option value="{{ $t }}" @selected($p->initials === $t)>{{ $t }}</option>@endforeach</select></div>
                <div class="cp-f c8"><label class="cs-l">Name</label><input name="name" class="form-control" value="{{ $p->name }}" required maxlength="160"></div>
                <div class="cp-f c6"><label class="cs-l">Email</label><input type="email" name="email" class="form-control" value="{{ Contact::inputValue(null, $p->email) }}" placeholder="{{ Contact::placeholder($p->email, 'name@example.com') }}" onchange="cpGuestCheck(this.form)" data-person></div>
                <div class="cp-f c6"><label class="cs-l">Phone</label><input name="phone" class="form-control" value="{{ Contact::inputValue(null, $p->phone) }}" placeholder="{{ Contact::placeholder($p->phone, '+243 …') }}" maxlength="40" onchange="cpGuestCheck(this.form)" data-person></div>
                <div class="cp-f c12 gp-prompt" hidden></div>
                <div class="cp-f c12"><button class="cs-btn gold sm"><i class="bi bi-check-lg"></i>Save</button></div>
            </form>
        @endif
    @endforeach

    @if($unnamed)
        <div class="cp-unnamed"><i class="bi bi-question-circle me-1"></i>{{ $unnamed }} {{ $unnamed === 1 ? 'person' : 'people' }} not named yet. Only the number was recorded.</div>
    @elseif($named > $stay->pax)
        <div class="cp-unnamed"><i class="bi bi-exclamation-triangle me-1"></i>{{ $named }} people are named but the stay says {{ $stay->pax }}. Remove whoever has left.</div>
    @endif

    @if($canEdit)
        <details class="cp-edit cp-add">
            <summary><i class="bi bi-person-plus"></i>Add a person<i class="bi bi-chevron-down cp-chev"></i></summary>
            <form method="POST" action="{{ route('admin.sheet.stays.people.store', $stay) }}" class="cp-form cp-edit-form" data-person-form data-lookup="{{ route('admin.sheet.guests.lookup') }}">
                @csrf<input type="hidden" name="_back" value="{{ $back }}"><input type="hidden" name="guest_id" value="">
                <div class="cp-f c4"><label class="cs-l">Title</label><select name="initials" class="form-select"><option value="">—</option>@foreach($titles as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
                <div class="cp-f c8"><label class="cs-l">Name</label><input name="name" class="form-control" required maxlength="160" autocomplete="off"></div>
                <div class="cp-f c6"><label class="cs-l">Email <span class="cs-muted fw-normal">(optional)</span></label><input type="email" name="email" class="form-control" autocomplete="off" onchange="cpGuestCheck(this.form)" data-person></div>
                <div class="cp-f c6"><label class="cs-l">Phone <span class="cs-muted fw-normal">(optional)</span></label><input name="phone" class="form-control" maxlength="40" autocomplete="off" onchange="cpGuestCheck(this.form)" data-person></div>
                <div class="cp-f c12 gp-prompt" hidden></div>
                <div class="cp-f c12"><button class="cs-btn gold"><i class="bi bi-person-plus"></i>Add to the room</button></div>
            </form>
        </details>
    @endif
</section>
<style>
    .cp-person { display:flex; gap:8px; align-items:center; padding:8px 0; border-bottom:1px solid var(--line); }
    .cp-person .who { flex:1; min-width:0; overflow-wrap:anywhere; }
    .cp-person form { margin:0; }
    .cp-person-form { padding:10px 0 4px; }
    .cp-person-form[hidden] { display:none; }
    .cp-unnamed { margin-top:10px; font-size:.82rem; color:#92400E; background:#FFFBF1; border:1px solid #F5D79E; border-radius:9px; padding:8px 11px; }
    .cp-add { margin-top:10px; }
</style>
