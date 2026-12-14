{{-- What can be done next about invoicing: queue for the collated invoice, Send to Normalisée, Generate invoice. --}}
                    @if(!$locked || $upgradable)
                        @if($booking->collate_queued_at)
                            <div class="bk-nrow" style="background:#FBF6E6;color:var(--gold7);">
                                <i class="bi bi-inboxes"></i>
                                <div style="flex:1;" class="bk-small">Queued for {{ $company->name ?? 'the company' }}'s collated invoice since {{ $booking->collate_queued_at->format('d M Y') }}@if($booking->queuedBy) by {{ $booking->queuedBy->name }}@endif.</div>
                                @if($canQueue)<form method="POST" action="{{ route('admin.bookings.unqueue', $booking) }}" class="m-0">@csrf @method('DELETE')<button class="bk-btn sm">Remove from queue</button></form>@endif
                            </div>
                        @endif
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <div style="flex:1;min-width:220px;" class="bk-small bk-sub">
                                @if($upgradable) Recorded with Normalisée only. Generate our own invoice too if the guest needs one (the Normalisée number is kept).
                                @elseif($allowIndividual && $allowQueue) Invoice this stay on its own, or queue it for {{ $company->name }}'s collated invoice.
                                @elseif($allowQueue) {{ $company->name }} is billed once for the period: queue the stay for its collated invoice.
                                @else Check the payment first: once invoiced, the booking can't change (payments can still be added).
                                @endif
                            </div>
                            @if($allowQueue && !$booking->collate_queued_at && !$upgradable && $canQueue && $booking->isComplete())
                                <form method="POST" action="{{ route('admin.bookings.queue', $booking) }}" class="m-0">@csrf<button class="bk-btn"><i class="bi bi-inboxes"></i>Add to queue</button></form>
                            @endif
                            @if($allowIndividual && !$invoice && $canNormalisee && $booking->isComplete())
                                @if($nrmPaid)
                                    <button type="button" class="bk-btn" data-bs-toggle="modal" data-bs-target="#normaliseeModal" data-open-dgi="booking-{{ $booking->id }}"><i class="bi bi-send"></i><span>Send to Normalisée</span></button>
                                @else
                                    <span class="bk-small bk-muted" title="Record a payment first"><i class="bi bi-send"></i> Send to Normalisée: record a payment first</span>
                                @endif
                            @endif
                            @if($canInvoice)<button type="button" class="bk-btn gold" data-bs-toggle="modal" data-bs-target="#invoiceModal"><i class="bi bi-receipt"></i>Generate invoice</button>@endif
                        </div>
                    @endif
