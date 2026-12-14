{{-- Guest review card: QR, thank-you email, copy link (completed stays). --}}
            @if($booking->isComplete())
            @php $rv = $booking->review; @endphp
            <section class="bk-card" style="border-top:3px solid var(--gold);">
                <div class="bk-h">
                    <h2><i class="bi bi-star"></i>Guest review</h2>
                    @if($rv)
                        <span class="bk-pill" style="background:{{ \App\Models\Review::STATUSES[$rv->status]['color'] }}20;color:{{ \App\Models\Review::STATUSES[$rv->status]['color'] }};">{{ \App\Models\Review::STATUSES[$rv->status]['label'] }}</span>
                    @else
                        <span class="bk-small bk-muted">Awaiting review</span>
                    @endif
                </div>
                <div class="bk-b">
                    @if($rv)
                        <div style="color:var(--gold);font-size:1.25rem;letter-spacing:.05em;" aria-label="{{ $rv->rating }} out of 5 stars">{{ $rv->stars }}</div>
                        @if($rv->title)<div class="fw-semibold">{{ $rv->title }}</div>@endif
                        @if($rv->comment)<p class="bk-small bk-sub mb-2" style="white-space:pre-line;">{{ \Illuminate\Support\Str::limit($rv->comment, 220) }}</p>@endif
                        <div class="bk-small bk-muted mb-3">{{ $rv->guest_name }} · {{ $rv->created_at->format('d M Y') }} · via {{ \App\Models\Review::VIA[$rv->via] ?? 'link' }}</div>
                        @canroute('admin.reviews.index')
                        <a href="{{ route('admin.reviews.index', ['search' => $booking->booking_reference]) }}" class="bk-btn w-100 mb-2"><i class="bi bi-box-arrow-up-right"></i>Manage review</a>
                        @endcanroute
                    @else
                        <p class="bk-small bk-sub">Ask {{ $booking->guest_first_name }} to rate the {{ $booking->roomsLabel() }}: show the QR code at the desk or email a link.</p>
                    @endif
                    <div class="d-grid gap-2">
                        <button type="button" class="bk-btn dark" data-bs-toggle="modal" data-bs-target="#reviewQrModal"><i class="bi bi-qr-code"></i>Show review QR to guest</button>
                        @canroute('admin.bookings.send-complete-email')
                        <button type="button" class="bk-btn gold" data-bs-toggle="modal" data-bs-target="#completeEmailModal"><i class="bi bi-envelope-heart"></i>Send thank-you &amp; review email</button>
                        @endcanroute
                        <button type="button" class="bk-btn js-copy-review"><i class="bi bi-link-45deg"></i><span>Copy review link</span></button>
                    </div>
                    @if($booking->thank_you_sent_at)<div class="bk-small bk-muted mt-2"><i class="bi bi-check2 me-1"></i>Thank-you email sent {{ $booking->thank_you_sent_at->format('d M Y, H:i') }}</div>@endif
                </div>
            </section>
            @endif

