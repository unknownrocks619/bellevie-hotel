{{-- The company form (name, billing contact, invoicing, tax exemption), Save and Delete. The Details tab of the account page, and the whole page of a new company. Needs $company, $editing, $canSave, $hasCollated, $lastEditable, $taxLabel, $me. --}}
@php
    use App\Models\Company;
    use App\Support\Contact;
@endphp
            <form method="POST" action="{{ $editing ? route('admin.companies.update', $company) : route('admin.companies.store') }}" id="coForm">
                @csrf @if($editing) @method('PUT') @endif
                <fieldset @disabled(!$canSave)>
                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-buildings"></i>Company</h2>
                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="coActive" name="is_active" value="1" @checked(old('is_active', $company->is_active))><label class="form-check-label fx-small" for="coActive">Active</label></div>
                    </div>
                    <div class="fx-b row g-3">
                        <div class="col-md-5"><label class="form-label fw-semibold" for="coName">Name <span class="text-danger">*</span></label>
                            <input id="coName" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $company->name) }}" required maxlength="160">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coLegal">Legal name</label>
                            <input id="coLegal" name="legal_name" class="form-control" value="{{ old('legal_name', $company->legal_name) }}" maxlength="200" placeholder="As printed on invoices"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold" for="coOrgType">Organization type</label>
                            <select id="coOrgType" name="organization_type" class="form-select @error('organization_type') is-invalid @enderror">
                                <option value="">—</option>
                                @foreach(\App\Models\Lead::ORGANIZATION_TYPES as $k => $label)
                                    <option value="{{ $k }}" @selected(old('organization_type', $company->organization_type) === $k)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('organization_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">New leads for this company start with it.</div></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coTax">{{ $taxLabel }} / tax number</label>
                            <input id="coTax" name="tax_number" class="form-control" value="{{ old('tax_number', $company->tax_number) }}" maxlength="60"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coRccm">RCCM</label>
                            <input id="coRccm" name="rccm" class="form-control" value="{{ old('rccm', $company->rccm) }}" maxlength="60"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coIdNat">ID Nat.</label>
                            <input id="coIdNat" name="id_nat" class="form-control" value="{{ old('id_nat', $company->id_nat) }}" maxlength="60"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="coAddr">Address</label>
                            <input id="coAddr" name="address" class="form-control" value="{{ old('address', $company->address) }}" maxlength="255"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold" for="coCity">City</label>
                            <input id="coCity" name="city" class="form-control" value="{{ old('city', $company->city) }}" maxlength="100"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold" for="coCountry">Country</label>
                            <input id="coCountry" name="country" class="form-control" value="{{ old('country', $company->country) }}" maxlength="100"></div>
                    </div>
                </section>

                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-person-lines-fill"></i>Billing contact</h2></div>
                    <div class="fx-b row g-3">
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coContact">Contact person</label>
                            <input id="coContact" name="contact_name" class="form-control" value="{{ old('contact_name', $company->contact_name) }}" maxlength="120"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coEmail">Email</label>
                            <input id="coEmail" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ Contact::inputValue(old('email'), $company->email) }}" placeholder="{{ Contact::placeholder($company->email) }}" maxlength="160">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coPhone">Phone</label>
                            <input id="coPhone" name="phone" class="form-control" value="{{ Contact::inputValue(old('phone'), $company->phone) }}" placeholder="{{ Contact::placeholder($company->phone) }}" maxlength="60"></div>
                        <div class="col-12"><label class="form-label fw-semibold" for="coNotes">Notes</label>
                            <textarea id="coNotes" name="notes" rows="2" class="form-control" maxlength="3000" placeholder="Billing instructions, PO numbers to quote…">{{ old('notes', $company->notes) }}</textarea></div>
                    </div>
                </section>

                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-receipt"></i>Invoicing</h2></div>
                    <div class="fx-b">
                        <div class="fx-choices mb-3" role="radiogroup" aria-label="Invoice type">
                            @foreach(Company::INVOICE_TYPES as $k => $t)
                                <label class="fx-choice"><input type="radio" name="invoice_type" value="{{ $k }}" @checked(old('invoice_type', $company->invoice_type) === $k)>
                                    <span class="c"><i class="bi {{ ['individual' => 'bi-file-earmark-text', 'collate' => 'bi-collection', 'collate_individual' => 'bi-layers'][$k] }}"></i><span><b>{{ $t['label'] }}</b><span>{{ $t['hint'] }}</span></span></span></label>
                            @endforeach
                        </div>
                        @error('invoice_type')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <div class="row g-3 mb-3">
                            <div class="col-md-5"><label class="form-label fw-semibold" for="coContract">Contractual amount</label>
                                <div class="input-group"><span class="input-group-text">{{ \App\Models\Setting::get('currency_symbol', '$') }}</span>
                                    <input id="coContract" type="number" step="0.01" min="0" name="contract_amount" class="form-control @error('contract_amount') is-invalid @enderror" value="{{ old('contract_amount', $company->contract_amount) }}" placeholder="0.00"></div>
                                @error('contract_amount')<div class="text-danger small">{{ $message }}</div>@enderror
                                <div class="form-text">The amount agreed in this company's contract. Leave empty if there is none.</div></div>
                        </div>
                        <div class="row g-3" id="coCollate">
                            <div class="col-md-5"><label class="form-label fw-semibold" for="coDay">Collated invoice due by</label>
                                <div class="input-group"><span class="input-group-text">day</span>
                                    <input id="coDay" type="number" name="collate_day" min="1" max="28" class="form-control @error('collate_day') is-invalid @enderror" value="{{ old('collate_day', $company->collate_day) }}">
                                    <span class="input-group-text">of the month</span></div>
                                @error('collate_day')<div class="text-danger small">{{ $message }}</div>@enderror
                                <div class="form-text">E.g. 5: November's collated invoice is due by 5 December. Shown as "due" from the 1st and "overdue" after this day.</div></div>
                            <div class="col-md-5"><label class="form-label fw-semibold" for="coLast">Last collated up to</label>
                                <input id="coLast" type="month" name="last_collated_until" class="form-control @error('last_collated_until') is-invalid @enderror" value="{{ old('last_collated_until', $company->last_collated_until?->format('Y-m')) }}" @disabled(!$lastEditable)>
                                @error('last_collated_until')<div class="text-danger small">{{ $message }}</div>@enderror
                                <div class="form-text">{{ $hasCollated ? 'Kept by the system from the collated invoices.' . ($me->isSuperAdmin() ? ' You can correct it as super admin.' : '') : 'Only if the company was already billed outside the system; otherwise leave empty.' }}</div></div>
                        </div>
                    </div>
                </section>

                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-patch-check"></i>{{ $taxLabel }} exemption</h2>
                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="coExempt" name="tax_exempt" value="1" @checked(old('tax_exempt', $company->tax_exempt))><label class="form-check-label fx-small" for="coExempt">Exempt</label></div>
                    </div>
                    <div class="fx-b">
                        <div class="fx-small fx-muted">Only companies can be exempt, not individuals. Switching it on needs the exemption certificate uploaded (save the company first, then add it here); legal name, tax number and address are optional but print on the invoice when filled in. Stays billed to this company can then be marked {{ $taxLabel }} exempt: they are invoiced without tax.</div>
                        @foreach(['legal_name', 'tax_number', 'address'] as $f)@error($f)<div class="text-danger small mt-1">{{ $message }}</div>@enderror @endforeach
                    </div>
                </section>
                </fieldset>

                <div class="d-flex gap-2 align-items-center mb-4">
                    @if($canSave)<button class="fx-btn gold"><i class="bi bi-check2"></i>{{ $editing ? 'Save company' : 'Add company' }}</button>@endif
                    <a href="{{ route('admin.companies.index', ['restore' => 1]) }}" class="fx-btn">Back</a>
                </div>
            </form>
            @if($editing)
                @canroute('admin.companies.destroy')
                <form method="POST" action="{{ route('admin.companies.destroy', $company) }}" data-confirm="Delete {{ $company->name }}? Its bookings and invoices keep the name; its queued stays go back to individual billing.">@csrf @method('DELETE')
                    <button class="fx-btn sm danger"><i class="bi bi-trash"></i>Delete company</button></form>
                @endcanroute
            @endif
<script>
(function () {
    const box = document.getElementById('coCollate');
    const sync = () => { const v = (document.querySelector('input[name=invoice_type]:checked') || {}).value; box.style.display = v === 'individual' ? 'none' : ''; };
    document.querySelectorAll('input[name=invoice_type]').forEach(r => r.addEventListener('change', sync));
    sync();
})();
</script>
