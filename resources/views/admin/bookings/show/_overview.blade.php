{{-- Overview tab: alerts, KPI tiles, then the cards that matter day to day. No emails and no timeline here (they load on demand). --}}
@if($alerts->isNotEmpty())
    <div class="bk-attn danger" role="alert">
        <div class="ic"><i class="bi bi-broadcast-pin"></i></div>
        <div class="t"><div class="h">Amount changes to review</div>
            @foreach($alerts as $al)
                <div class="d">{{ \App\Models\BookingAlert::EVENTS[$al->event]['label'] ?? $al->event }} · @foreach($al->changes ?? [] as $field => [$from, $to]){{ $field }}: {{ $from ?? '—' }} → {{ $to ?? '—' }}{{ $loop->last ? '' : ', ' }}@endforeach · {{ $al->user->name ?? 'Website / system' }}, {{ $al->created_at->format('d M, H:i') }}</div>
            @endforeach
        </div>
        <div class="a"><form method="POST" action="{{ route('admin.amount-alerts.review') }}" class="m-0">@csrf<input type="hidden" name="booking_id" value="{{ $booking->id }}"><button class="bk-btn main"><i class="bi bi-check2"></i>Mark reviewed</button></form></div>
    </div>
@endif
@if($locked)
    <div class="bk-state bk-attn info" role="alert">
        <div class="ic"><i class="bi bi-lock-fill"></i></div>
        <div class="t"><div class="h">Locked by {{ $lockInv->type === 'collated' ? 'collated invoice' : ($lockInv->type === 'normalisee' ? 'Normalisée invoice' : 'invoice') }} {{ $lockInv->number ?? $lockInv->normalisee_number }}.</div><div class="d">Status, dates, price, company and notes can't be changed (payments can still be recorded). Delete the invoice first to make a change.</div></div>
    </div>
@endif
@if($notice)
    <div class="bk-state bk-attn {{ $notice[0] }}" role="alert">
        <div class="ic"><i class="bi {{ $notice[1] }}"></i></div>
        <div class="t"><div class="h">{{ $notice[2] }}</div>@if(!empty($notice[3]))<div class="d">{{ $notice[3] }}</div>@endif</div>
    </div>
@endif

<div class="bk-kpis">
    <div class="bk-kpi"><div class="k">Total</div><div class="v">{{ $money($booking->total_amount) }}</div></div>
    <div class="bk-kpi"><div class="k">Paid</div><div class="v" style="color:#15803D;">{{ $money($paidSum) }}</div></div>
    <div class="bk-kpi"><div class="k">Balance</div><div class="v" style="{{ $balance > 0 ? 'color:#B45309;' : '' }}">{{ $balance > 0 ? $money($balance) : 'Nothing due' }}</div></div>
    <div class="bk-kpi"><div class="k">Nights</div><div class="v">{{ $spanNights }}</div></div>
</div>

<div class="bk-grid">
    <div style="min-width:0;">
        {{-- Stay: date tiles save on change; each person has their own status and Check in / Check out --}}
        @include('admin.bookings._stay-card', ['compact' => true])

        {{-- Payment summary --}}
        <section class="bk-card">
            <div class="bk-h"><h2><i class="bi bi-receipt"></i>Payment</h2>
                <div class="d-flex align-items-center gap-2">
                    @if($pay)<span class="bk-pill" style="background:{{ $pay['fg'] }}17;color:{{ $pay['fg'] === '#9CA3AF' ? '#4B5563' : $pay['fg'] }};"><i class="d"></i>{{ $pay['label'] }}</span>@endif
                    @if($canRecordPay)<button type="button" class="bk-btn sm gold" data-bs-toggle="modal" data-bs-target="#paymentModal"><i class="bi bi-plus-lg"></i>Record payment</button>@endif
                </div>
            </div>
            <div class="bk-b">
                <table class="bk-rows">
                    @foreach($people as $person)
                        @include('admin.bookings._stay-line', ['editable' => false])
                    @endforeach
                    @if((float) $booking->discount_amount > 0)<tr><td class="bk-sub">Discount</td><td>− {{ $money($booking->discount_amount) }}</td></tr>@endif
                    <tr><td class="bk-sub">{{ $taxLabel }}</td><td>{{ $money($booking->tax_amount) }}</td></tr>
                    <tr class="total"><td>Total</td><td>{{ $money($booking->total_amount) }}</td></tr>
                </table>
                @include('admin.bookings.show._paybar')
                <div class="mt-3"><button type="button" class="bk-link" data-open-tab="payment">Payments, proofs and refunds <i class="bi bi-arrow-right"></i></button></div>
            </div>
        </section>

        {{-- Invoice and Normalisée: what each is waiting on, with the real actions --}}
        @php
            $liveInvoices = $invoices->sortBy(fn ($i) => $i->type === 'collated' ? 1 : 0);
            $hasNrm = $liveInvoices->contains(fn ($i) => (bool) $i->normalisee_number);
        @endphp
        <section class="bk-card">
            <div class="bk-h"><h2><i class="bi bi-file-earmark-text"></i>Invoice and Normalisée</h2>
                @if($locked)<span class="bk-pill" style="background:#EFF4FF;color:#1D4ED8;"><i class="bi bi-lock-fill"></i>Booking locked</span>
                @elseif($booking->collate_queued_at)<span class="bk-pill" style="background:#FBF6E6;color:var(--gold7);"><i class="bi bi-inboxes"></i>In collation queue</span>@endif
            </div>
            <div class="bk-b">
                <dl class="bk-dl mb-3">
                    <dt>Invoice</dt>
                    <dd>@if($liveInvoices->isNotEmpty())<span style="color:#15803D;"><i class="bi bi-check-circle-fill me-1"></i>Issued</span>
                        @elseif($booking->collate_queued_at)<span class="bk-sub">Queued for the company's collated invoice</span>
                        @elseif(!$booking->isComplete())<span class="bk-muted">Waiting for check-out{{ $multi && $progress['waiting'] + $progress['in'] > 0 ? ' of everyone (' . ($progress['waiting'] + $progress['in']) . ' left)' : '' }}</span>
                        @else<span style="color:#B45309;">Not invoiced yet</span>@endif</dd>
                    <dt>Normalisée</dt>
                    <dd>@if($hasNrm)<span style="color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>Number recorded</span>
                        @elseif(!$booking->isComplete() && !$locked)<span class="bk-muted">After check-out</span>
                        @elseif(!$nrmPaid)<span class="bk-muted">Waiting for a recorded payment</span>
                        @else<span style="color:#B45309;">Ready: no number recorded yet</span>@endif</dd>
                </dl>
                @if($booking->isComplete() || $locked || $booking->collate_queued_at)
                    @include('admin.bookings.show._inv-rows')
                    @include('admin.bookings.show._inv-actions')
                @endif
            </div>
        </section>

        {{-- Notes and requests --}}
        @php $canNotes = $me->canRoute('admin.bookings.notes') && !$locked; @endphp
        <section class="bk-card" id="notes">
            <div class="bk-h"><h2><i class="bi bi-journal-text"></i>Notes and requests</h2>
                @if($canNotes)<button type="button" class="bk-pencil" data-notes-toggle title="Edit notes" aria-label="Edit notes and requests"><i class="bi bi-pencil"></i></button>@endif
            </div>
            <div class="bk-b">
                <div data-notes-view>
                    @if($booking->special_requests)<div class="bk-note" style="margin-top:0;"><span class="k"><i class="bi bi-chat-left-text me-1"></i>Special requests</span>{{ $booking->special_requests }}</div>@endif
                    @if($booking->internal_notes)<div class="bk-note staff"><span class="k"><i class="bi bi-lock me-1"></i>Staff notes (guest can't see these)</span>{{ $booking->internal_notes }}</div>@endif
                    @if(!$booking->special_requests && !$booking->internal_notes)<div class="bk-small bk-muted">No notes or special requests.</div>@endif
                </div>
                @if($canNotes)
                <form method="POST" action="{{ route('admin.bookings.notes', $booking) }}" data-notes-form hidden>
                    @csrf @method('PATCH')
                    <label class="form-label bk-small bk-muted mb-1" for="bkSpecial">Special requests (from the guest)</label>
                    <textarea id="bkSpecial" name="special_requests" rows="3" maxlength="5000" class="form-control form-control-sm mb-3">{{ old('special_requests', $booking->special_requests) }}</textarea>
                    <label class="form-label bk-small bk-muted mb-1" for="bkInternal">Staff notes (the guest never sees these)</label>
                    <textarea id="bkInternal" name="internal_notes" rows="3" maxlength="5000" class="form-control form-control-sm">{{ old('internal_notes', $booking->internal_notes) }}</textarea>
                    <div class="d-flex justify-content-end gap-2 mt-3"><button type="button" class="bk-btn sm" data-notes-toggle>Cancel</button><button class="bk-btn sm gold"><i class="bi bi-check2"></i>Save</button></div>
                </form>
                @endif
            </div>
        </section>
    </div>

    <div style="min-width:0;">
        {{-- Primary contact --}}
        <section class="bk-card">
            <div class="bk-h"><h2><i class="bi bi-person"></i>Primary contact</h2>
                @if($guest && $me->canRoute('admin.guests.show'))<a href="{{ route('admin.guests.show', $guest) }}" class="bk-link">Profile</a>@endif
            </div>
            <div class="bk-b">
                <div class="fw-semibold mb-2">{{ $name }}
                    @if($guest && (($guest->vip_status ?? 'regular') !== 'regular'))<span class="bk-pill ms-1" style="background:#FBF6E6;color:var(--gold7);"><i class="bi bi-gem"></i>{{ ucfirst($guest->vip_status) }}</span>@endif
                    @if($guest && $guest->is_blacklisted)<span class="bk-pill ms-1" style="background:#FEF2F2;color:#B91C1C;"><i class="bi bi-slash-circle"></i>Blacklisted</span>@endif
                </div>
                <dl class="bk-dl mb-0">
                    <dt>Email</dt><dd>@if($booking->guest_email && $seeContacts)<a href="mailto:{{ $booking->guest_email }}">{{ $booking->guest_email }}</a>@elseif($booking->guest_email) @contactEmail($booking->guest_email) @else<span class="bk-muted">—</span>@endif</dd>
                    <dt>Phone</dt><dd>@if($booking->guest_phone && $seeContacts)<a href="tel:{{ $booking->guest_phone }}">{{ $booking->guest_phone }}</a>@elseif($booking->guest_phone) @contactPhone($booking->guest_phone) @else<span class="bk-muted">—</span>@endif</dd>
                    @if($guest)<dt>Past stays</dt><dd>{{ (int) $guest->total_stays }}@if((float) $guest->total_spent > 0) <span class="bk-muted">· {{ $money($guest->total_spent) }} spent</span>@endif</dd>@endif
                </dl>
                @if($multi)<div class="mt-3"><button type="button" class="bk-link" data-open-tab="stay">All {{ $people->count() }} guests <i class="bi bi-arrow-right"></i></button></div>@endif
            </div>
        </section>

        {{-- Billing --}}
        @include('admin.bookings.show._billing-card')

        {{-- Guest review status --}}
        <section class="bk-card">
            <div class="bk-h"><h2><i class="bi bi-star"></i>Guest review</h2>
                @if($booking->isComplete() && $booking->review)<span class="bk-pill" style="background:{{ \App\Models\Review::STATUSES[$booking->review->status]['color'] }}20;color:{{ \App\Models\Review::STATUSES[$booking->review->status]['color'] }};">{{ \App\Models\Review::STATUSES[$booking->review->status]['label'] }}</span>@endif
            </div>
            <div class="bk-b">
                @if(!$booking->isComplete())
                    <div class="bk-small bk-muted">Reviews open once every guest has checked out.</div>
                @elseif($booking->review)
                    <div style="color:var(--gold);font-size:1.15rem;letter-spacing:.05em;" aria-label="{{ $booking->review->rating }} out of 5 stars">{{ $booking->review->stars }}</div>
                    <div class="bk-small bk-muted mt-1">{{ $booking->review->guest_name }} · {{ $booking->review->created_at->format('d M Y') }}</div>
                @else
                    <div class="bk-small bk-sub">Awaiting a review.@if($booking->thank_you_sent_at) Thank-you email sent {{ $booking->thank_you_sent_at->format('d M Y') }}.@endif</div>
                @endif
                @if($booking->isComplete())<div class="mt-3"><button type="button" class="bk-link" data-open-tab="emails">QR code, email and link <i class="bi bi-arrow-right"></i></button></div>@endif
            </div>
        </section>
    </div>
</div>
