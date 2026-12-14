{{-- Billing: who is billed (company or the guest), tax exemption and its certificate, and the invoice type. --}}
<section class="bk-card" id="billing">
    <div class="bk-h"><h2><i class="bi bi-building"></i>Billing</h2>
        @if($canCompany)<button type="button" class="bk-link" data-bs-toggle="collapse" data-bs-target="#bkCompany" aria-expanded="false" aria-controls="bkCompany"><i class="bi bi-pencil"></i> {{ $company ? 'Change company' : 'Add company' }}</button>@endif
    </div>
    <div class="bk-b">
        <dl class="bk-dl mb-0">
            <dt>Billed to</dt>
            <dd>@if($company)@if($me->canRoute('admin.companies.edit'))<a href="{{ route('admin.companies.edit', $company) }}">{{ $company->name }}</a>@else{{ $company->name }}@endif<span class="d-block bk-small bk-muted">{{ $company->typeLabel() }}</span>@else{{ $name }}<span class="d-block bk-small bk-muted">No company: billed to the guest</span>@endif</dd>
            @if($company)<dt>Invoice type</dt><dd>{{ $company->typeLabel() }}<span class="d-block bk-small bk-muted">{{ \App\Models\Company::INVOICE_TYPES[$company->invoice_type]['hint'] ?? '' }}</span></dd>@endif
            @if($booking->tax_exempt || ($canTaxExempt && $company) || ($company && $company->tax_exempt))
            <dt>{{ $taxLabel }}</dt>
            <dd>
                @if($booking->tax_exempt)
                    <div class="d-flex justify-content-between gap-2 align-items-start">
                        <span class="bk-pill" style="background:#DCFCE7;color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>Exempt</span>
                        @if($canTaxExempt)
                        <form method="POST" action="{{ route('admin.bookings.tax-exempt', $booking) }}" data-confirm="Remove the {{ $taxLabel }} exemption? The tax is added back to the total.">@csrf @method('PATCH')
                            <input type="hidden" name="tax_exempt" value="0"><button class="bk-link"><i class="bi bi-x-circle"></i> Remove</button></form>
                        @endif
                    </div>
                    @if($booking->exemptionProblem())<span class="d-block bk-small mt-1" style="color:#B45309;"><i class="bi bi-exclamation-triangle"></i> {{ $booking->exemptionProblem() }} Invoices and payments are blocked until then.</span>@endif
                @else
                    @php $__why = $company?->taxExemptionBlocker(); @endphp
                    <div class="d-flex justify-content-between gap-2 align-items-start">
                        @if($__why)<span class="bk-small bk-muted">Not exempt · {{ $__why }}</span>
                        @elseif($company && $canTaxExempt)<span class="bk-small bk-muted">Not exempt</span>
                            <form method="POST" action="{{ route('admin.bookings.tax-exempt', $booking) }}" data-confirm="Mark this stay {{ $taxLabel }} exempt? The tax is taken off the total and the super admin is told about the change.">@csrf @method('PATCH')
                                <input type="hidden" name="tax_exempt" value="1"><button class="bk-link"><i class="bi bi-patch-check"></i> Mark exempt</button></form>
                        @else<span class="bk-small bk-muted">Not exempt</span>@endif
                    </div>
                @endif
                @if($company && $company->tax_exempt)
                    <span class="d-block bk-small mt-1 {{ $company->taxExemptionReady() ? '' : 'text-danger' }}"><i class="bi {{ $company->taxExemptionReady() ? 'bi-file-earmark-check' : 'bi-file-earmark-x' }}"></i> Certificate {{ $company->taxExemptionReady() ? 'on file' : 'missing' }}</span>
                @endif
            </dd>
            @endif
        </dl>
        @if($booking->tax_exempt)
            <div class="bk-attn warn sm mt-3 mb-0" role="alert"><div class="ic"><i class="bi bi-exclamation-triangle"></i></div><div class="t"><div class="h">{{ $taxLabel }} exempt stay</div><div class="d">The payment must be made through the company{{ $company ? ' (' . $company->name . ')' : '' }}, not by the guest.</div></div></div>
        @endif
        @if($canCompany)
            <div class="collapse {{ $errors->has('company_id') ? 'show' : '' }}" id="bkCompany">
                <form method="POST" action="{{ route('admin.bookings.company', $booking) }}" class="mt-3 pt-3" style="border-top:1px dashed var(--line2);">
                    @csrf @method('PATCH')
                    <select name="company_id" class="form-select form-select-sm" data-dx-picker data-url="{{ route('admin.companies.search') }}" data-placeholder="Search companies…">
                        @if($company)<option value="{{ $company->id }}" selected>{{ $company->name }}</option>@endif
                    </select>
                    @error('company_id')<div class="text-danger bk-small">{{ $message }}</div>@enderror
                    <div class="d-flex justify-content-between align-items-center mt-2"><span class="bk-small bk-muted">Clear it to bill the guest.</span><button class="bk-btn sm"><i class="bi bi-check2"></i>Save</button></div>
                </form>
            </div>
            @include('admin.documents._picker')
        @endif
    </div>
</section>
