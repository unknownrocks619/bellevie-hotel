{{--
    The guest panel's Invoices section: this stay's invoices and a form for what isn't billed yet.
    Vars (from the panel): $stay, $billing (StayController::billing), $back, $currency, $m, $cur, $me.
    The panel is fetched into the page, so its script lives in _panel-invoices-js; its styles are in _panel-style.
--}}
@php
    $u = $billing['unbilled'];
    $canNew = $me->canRoute('admin.invoices.stay-store');
    $canOpen = $me->canRoute('admin.invoices.show');
    $canPdf = $me->canRoute('admin.invoices.pdf');
    $canMail = $me->canRoute('admin.invoices.email-composer');
    $canDel = $me->canRoute('admin.invoices.destroy');
    $canNrm = $me->isSuperAdmin() || $me->hasPermission('invoices', 'normalisee');
    $canStatement = $billing['collates'] && $me->canRoute('admin.invoices.collate') && $me->canRoute('admin.sheet.companies.show');
    $mailer = app(\App\Services\InvoiceMailer::class);
    $open = in_array($stay->status, ['in_house', 'checked_out'], true);
    $hasCharges = count($u['charges']) > 0;
@endphp
<section data-focus="invoice">
    <div class="dx-h"><div class="t"><i class="bi bi-receipt-cutoff"></i>Invoices <span class="c">{{ $billing['invoices']->count() }}</span></div></div>

    @if($billing['invoices']->isNotEmpty())
    <div class="dx-list">
    @foreach($billing['invoices'] as $inv)
        @php
            $amount = (float) $inv->pivot->amount;
            $got = $billing['paid'][$inv->id] ?? 0.0;
            [$tone, $label] = $got >= $amount - 0.004 ? ['green', 'Paid'] : ($got > 0.004 ? ['amber', 'Part paid'] : ['red', 'Unpaid']);
        @endphp
        <div class="dx-row" data-key="invoice-{{ $inv->id }}">
            <span class="dx-kind navy">{{ $inv->number }}</span>
            <span class="d">{{ $inv->issue_date->format('d/m') }}</span>
            <span class="t"><span class="dx-kind {{ $tone }}">{{ $label }}</span>@if($got > 0.004 && $got < $amount - 0.004) <span class="cs-small cs-muted">{{ $cur($got) }} paid</span>@endif @if($inv->type === 'collated') <span class="cs-small cs-muted">on {{ $inv->company->name ?? 'the company' }}'s invoice</span>@endif</span>
            <span class="a num">{{ $cur($amount) }}</span>
            <span class="d-inline-flex gap-1 align-items-center">
                @if($canOpen)<a href="{{ route('admin.invoices.show', $inv) }}" target="_blank" class="dx-ic" title="Open / print" aria-label="Open {{ $inv->number }}"><i class="bi bi-printer"></i></a>@endif
                @if($canPdf)<a href="{{ route('admin.invoices.pdf', $inv) }}" class="dx-ic" title="Download PDF" aria-label="Download PDF of {{ $inv->number }}"><i class="bi bi-file-earmark-pdf"></i></a>@endif
                @if($canMail && !$mailer->blocker($inv))<button type="button" class="dx-ic" data-invoice-email="{{ route('admin.invoices.email-composer', $inv) }}" title="Email invoice" aria-label="Email {{ $inv->number }}"><i class="bi bi-envelope"></i></button>@endif
                @if($canDel && $inv->type === 'stay')
                    @if($got > 0.004)
                        <button type="button" class="dx-ic" disabled style="opacity:.35;cursor:not-allowed;" title="Payments are recorded against it: delete those first" aria-label="Delete {{ $inv->number }}"><i class="bi bi-trash"></i></button>
                    @else
                        <form method="POST" action="{{ route('admin.invoices.destroy', $inv) }}" data-confirm="Delete {{ $inv->number }}? What it billed can be invoiced again. The number is never reused.">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="dx-ic del" title="Delete invoice" aria-label="Delete {{ $inv->number }}"><i class="bi bi-trash"></i></button></form>
                    @endif
                @endif
            </span>
        </div>
    @endforeach
    </div>
    @else
        <div class="dx-empty">Not invoiced yet.</div>
    @endif

    @foreach($billing['warnings'] as $w)
        <div class="cs-small cp-warn"><i class="bi bi-exclamation-triangle me-1"></i>{{ $w }}</div>
    @endforeach

    @if(!$open)
        <div class="cs-small cs-muted mt-2">Invoices can be made once the guest has checked in.</div>
    @elseif($u['total'] <= 0.004)
        @if($billing['invoices']->isNotEmpty())<div class="cs-small cs-muted mt-2"><i class="bi bi-check2-circle me-1"></i>Everything is invoiced.</div>@endif
    @else
        <div class="cp-left"><span>Not invoiced yet</span><b>{{ $cur($u['total']) }}</b><small>at sheet prices</small></div>
        <div class="d-flex gap-2 flex-wrap mb-2">
            @if($canStatement)
                <a class="cs-btn {{ $billing['own'] ? '' : 'gold' }}" href="{{ route('admin.sheet.companies.show', [$stay->company, 'status' => 'all', 'collate_stay' => $stay->id]) }}"><i class="bi bi-collection"></i>Add to company invoice</a>
            @elseif(!$billing['own'])
                <span class="cs-small cs-muted">{{ $stay->company->name }} is invoiced by collated invoice, from its statement.</span>
            @endif
        </div>

        @if($canNew && $billing['own'])
        <details class="cp-new">
            <summary class="cs-btn gold"><i class="bi bi-plus-lg"></i>New invoice</summary>
            <form method="POST" action="{{ route('admin.invoices.stay-store', $stay) }}" class="cp-form cp-inv"
                  data-rate="{{ (float) $stay->rate }}" data-tax="{{ $billing['rate'] }}" data-inclusive="{{ $billing['inclusive'] ? 1 : 0 }}" data-from="{{ $u['from']?->toDateString() }}" data-currency="{{ $currency }}">
                @csrf<input type="hidden" name="_back" value="{{ $back }}">
                <div class="cp-add-t">Bill to {{ $stay->company->name ?? $stay->displayName() }} · tick what goes on it</div>

                @if($u['days'])
                <div class="cp-f c12 cp-item">
                    <label class="cp-tick"><input type="checkbox" class="form-check-input" name="room" value="1" checked data-inv-room>
                        <span>Room <span class="cs-muted" data-days>{{ $u['days'] }} × {{ $cur($stay->rate) }} from {{ $u['from']->format('d/m') }}</span></span>
                        <b data-room-amount>{{ $cur($u['room']) }}</b></label>
                    <div class="cp-upto"><label class="cs-l">Days up to</label><input type="date" name="upto" class="form-control form-control-sm" value="{{ $billing['upto']->toDateString() }}" min="{{ $u['from']->copy()->addDays($billing['inclusive'] ? 0 : 1)->toDateString() }}" max="{{ $billing['upto']->toDateString() }}"></div>
                </div>
                @endif
                @if($hasCharges)
                <div class="cp-f c12 cp-item">
                    @foreach($u['charges'] as $c)
                        <label class="cp-tick" data-key="inv-charge-{{ $c['id'] }}"><input type="checkbox" class="form-check-input" name="charge_ids[]" value="{{ $c['id'] }}" checked data-amount="{{ $c['amount'] }}">
                            <span>{{ \App\Models\Sheet\Stay::KINDS[$c['kind']]['label'] }} <span class="cs-muted">{{ $c['date']->format('d/m') }}{{ $c['description'] ? ' · ' . $c['description'] : '' }}{{ $c['partial'] ? ' · added since the last invoice' : '' }}</span></span>
                            <b>{{ $cur($c['amount']) }}</b></label>
                    @endforeach
                </div>
                @endif

                @if($billing['exempt'])
                    <div class="cp-f c12"><label class="cp-tick cp-consent"><input type="checkbox" class="form-check-input" name="exempt_consent" value="1" required><span>TVA exempt: {{ $stay->company->name }}. I have checked that the payment is made through the company's billing.</span></label></div>
                @elseif($billing['rate'] > 0)
                    <div class="cp-f c12"><label class="cp-tick"><input type="checkbox" class="form-check-input" name="prices_include_tax" value="1" data-gross><span>These sheet prices already include TVA <span class="cs-muted">(otherwise {{ rtrim(rtrim(number_format($billing['rate'], 2), '0'), '.') }}% is added on top)</span></span></label></div>
                @endif

                <div class="cp-f c12 cp-sum">
                    <div><span>Subtotal</span><b data-subtotal></b></div>
                    <div @if($billing['rate'] <= 0) hidden @endif><span>TVA</span><b data-vat></b></div>
                    <div class="grand"><span>Invoice total</span><b data-total></b></div>
                </div>

                <div class="cp-f c4"><label class="cs-l">Invoice date</label><input type="date" name="issue_date" class="form-control" value="{{ today()->toDateString() }}" required></div>
                <div class="cp-f c8"><label class="cs-l">Notes <span class="cs-muted fw-normal">(optional)</span></label><input type="text" name="notes" class="form-control" maxlength="3000"></div>
                <div class="cp-f c12"><label class="cs-l">Terms <span class="cs-muted fw-normal">(optional)</span></label><textarea name="terms" class="form-control" rows="2" style="height:auto;" maxlength="5000">{{ $billing['terms'] }}</textarea></div>
                @if($canNrm && $billing['hasPayments'])
                    <div class="cp-f c8"><label class="cs-l">Normalisée number <span class="cs-muted fw-normal">(optional)</span></label><input type="text" name="normalisee_number" class="form-control" maxlength="60"></div>
                    <div class="cp-f c4"><label class="cs-l">Normalisée date</label><input type="date" name="normalisee_date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                @endif
                @if($canMail)<div class="cp-f c12"><label class="cp-tick"><input type="checkbox" class="form-check-input" name="email_after" value="1"><span>Email it after generating <span class="cs-muted">(you see the email before it is sent)</span></span></label></div>@endif
                <div class="cp-f c12"><button class="cs-btn gold" data-generate><i class="bi bi-receipt-cutoff"></i>Generate invoice</button></div>
            </form>
        </details>
        @endif
    @endif
</section>
