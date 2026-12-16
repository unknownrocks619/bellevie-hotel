{{-- The others sharing the room, on the check-in dialog. Rows are added from the template by the sheet page's script. --}}
<div class="col-12">
    <div class="d-flex justify-content-between align-items-center gap-2">
        <label class="cs-l mb-0">Other people in this room <span class="cs-muted fw-normal">(optional)</span></label>
        <button type="button" class="cs-btn sm" id="csNSAddPerson"><i class="bi bi-person-plus"></i>Add person</button>
    </div>
    <div id="csNSPeople"></div>
    <template id="csNSPersonTpl">
        <div class="ns-person border rounded p-2 mt-2" style="background:#FAFAFB;">
            <input type="hidden" data-f="guest_id">
            <div class="row g-2">
                <div class="col-3"><select data-f="initials" class="form-select form-select-sm" aria-label="Title"><option value="">Title</option>@foreach(array_values(array_unique(\App\Support\PersonName::TITLES)) as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
                <div class="col-8"><input data-f="name" class="form-control form-control-sm" placeholder="Name" maxlength="160" autocomplete="off" aria-label="Name"></div>
                <div class="col-1 d-flex align-items-center justify-content-end"><button type="button" class="btn btn-sm btn-link text-danger p-0" data-remove-person title="Remove" aria-label="Remove this person"><i class="bi bi-x-circle"></i></button></div>
                <div class="col-6"><input type="email" data-f="email" class="form-control form-control-sm" placeholder="Email (optional)" autocomplete="off" aria-label="Email" onchange="cpGuestCheck(this.closest('.ns-person'))"></div>
                <div class="col-6"><input data-f="phone" class="form-control form-control-sm" placeholder="Phone (optional)" maxlength="40" autocomplete="off" aria-label="Phone" onchange="cpGuestCheck(this.closest('.ns-person'))"></div>
                <div class="col-12 gp-prompt" hidden></div>
            </div>
        </div>
    </template>
</div>
