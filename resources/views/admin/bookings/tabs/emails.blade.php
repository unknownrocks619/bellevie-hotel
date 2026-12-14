{{-- Emails tab (loaded on demand): write to the guest or to another person, the emails sent so far, and the guest review card. --}}
@php
    $me = auth()->user();
    $seeContacts = \App\Support\Contact::visible();
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
@endphp
<section class="bk-card">
    <div class="bk-h"><h2><i class="bi bi-envelope-plus"></i>Write an email</h2></div>
    <div class="bk-b d-flex flex-wrap gap-2 align-items-center">
        @canroute('admin.bookings.send-confirmation-email')
            @if($booking->guest_email)<button type="button" class="bk-btn" data-bs-toggle="modal" data-bs-target="#emailConfirmationModal"><i class="bi bi-envelope-check"></i>Booking confirmation</button>@endif
        @endcanroute
        @if($booking->isComplete())
            @canroute('admin.bookings.send-complete-email')
                <button type="button" class="bk-btn gold" data-bs-toggle="modal" data-bs-target="#completeEmailModal"><i class="bi bi-envelope-heart"></i>Thank-you &amp; review</button>
            @endcanroute
        @endif
        @if($people->count() > 1 && $me->canRoute('admin.bookings.email-composer') && $me->canRoute('admin.bookings.send-confirmation-email'))
            @foreach($people->where('is_primary', false) as $pp)
                @if($pp->email)<button type="button" class="bk-btn" data-person-email="{{ route('admin.bookings.email-composer', [$booking, 'person' => $pp->id]) }}" title="Email {{ $pp->full_name }}" aria-label="Email {{ $pp->full_name }}"><i class="bi bi-envelope"></i>{{ $pp->first_name }}</button>@endif
            @endforeach
        @endif
    </div>
</section>

<div class="bk-grid">
    <div style="min-width:0;">
        <section class="bk-card" id="booking-emails">
            <div class="bk-h"><h2><i class="bi bi-envelope-paper"></i>Emails sent</h2><span class="bk-small bk-muted">{{ $booking->emails->count() }}</span></div>
            @forelse($booking->emails as $em)
                <div class="bk-mail d-flex align-items-center gap-3">
                    <i class="bi {{ \App\Models\BookingEmail::KINDS[$em->kind]['icon'] ?? 'bi-envelope' }}" style="color:var(--gold);font-size:1.1rem;"></i>
                    <div style="min-width:0;flex:1;">
                        <div class="fw-semibold text-truncate">{{ $em->subject }}</div>
                        <div class="bk-small bk-muted text-truncate">{{ $em->kind_label }} · to @contactEmail($em->to_address)@if($em->cc) · cc @contactEmail($em->cc) @endif · by {{ $em->user->name ?? 'System' }} · <span title="{{ $em->created_at->format('d M Y, H:i') }}">{{ $em->created_at->diffForHumans() }}</span></div>
                    </div>
                    <button type="button" class="bk-btn sm" data-bm-view="{{ route('admin.bookings.emails.show', [$booking, $em]) }}" data-bm-title="{{ $em->subject }}" data-bm-meta="To {{ \App\Support\Contact::email($em->to_address) }}{{ $em->cc ? ' · Cc ' . \App\Support\Contact::email($em->cc) : '' }} · {{ $em->created_at->format('d M Y, H:i') }} · by {{ $em->user->name ?? 'System' }}"><i class="bi bi-eye"></i>View</button>
                </div>
            @empty
                <div class="bk-b bk-small bk-muted">No emails sent from this booking yet.</div>
            @endforelse
        </section>
    </div>
    <div style="min-width:0;">
        @include('admin.bookings.tabs._review-card')
    </div>
</div>
