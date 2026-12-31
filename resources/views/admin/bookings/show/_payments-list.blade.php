{{-- Recorded payments (with proof and remove buttons) and the refund toggle. --}}
                    @forelse($booking->payments as $pm)
                        <div class="bk-pay">
                            <span class="ic"><i class="bi {{ $pm->methodIcon() }}"></i></span>
                            <div style="min-width:0;flex:1;">
                                <div class="d-flex justify-content-between gap-2 flex-wrap">
                                    <span class="fw-semibold">{{ $pm->methodLabel() }}@if($pm->reference) <span class="bk-muted fw-normal">· {{ $pm->reference }}</span>@endif</span>
                                    <span class="fw-semibold" style="font-variant-numeric:tabular-nums;">{{ $money($pm->amount) }}</span>
                                </div>
                                <div class="bk-small bk-muted">{{ $pm->paid_at->format('d M Y') }}@foreach($pm->detailRows() as $k => $v)@if($v !== $pm->reference) · {{ $k }}: {{ $v }}@endif @endforeach</div>
                                <div class="bk-small bk-muted">Recorded by {{ $pm->creator->name ?? 'System' }}, {{ $pm->created_at->format('d M, H:i') }}</div>
                            </div>
                            <div class="d-flex gap-1 align-items-start">
                                @if($pm->proof_public_id)
                                    @if($canProof)<a href="{{ route('admin.bookings.payments.proof', [$booking, $pm]) }}" target="_blank" rel="noopener" class="bk-btn sm" title="{{ $pm->proof_name }}"><i class="bi {{ $pm->proof_format === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-image' }}"></i>Proof</a>
                                    @else<span class="bk-small bk-muted" title="Proof attached"><i class="bi bi-paperclip"></i></span>@endif
                                @endif
                                @if($canEditPay)<a href="{{ route('admin.bookings.payments.edit', [$booking, $pm]) }}" class="bk-btn sm icon" style="width:30px;" aria-label="Edit payment" title="Edit"><i class="bi bi-pencil"></i></a>@endif
                                @if($canDelPay)
                                    <form method="POST" action="{{ route('admin.bookings.payments.destroy', [$booking, $pm]) }}" class="m-0" data-confirm="Remove this {{ $pm->methodLabel() }} payment of {{ $money($pm->amount) }}? It stays in History.">@csrf @method('DELETE')
                                        <button class="bk-btn sm icon" style="width:30px;color:#B91C1C;" aria-label="Remove payment"><i class="bi bi-trash"></i></button></form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="bk-small bk-muted mt-3">
                            @if($legacyPay)Marked {{ $pay['label'] ?? '' }}@if($booking->payment_method) by {{ \App\Models\Booking::PAYMENT_METHODS[$booking->payment_method] ?? $booking->payment_method }}@endif before payment details were recorded.
                            @else No payment recorded yet.@endif
                        </div>
                    @endforelse

                    @if($canRefund && ($booking->payments->isNotEmpty() || $booking->payment_status === 'refunded' || $legacyPay))
                        <form method="POST" action="{{ route('admin.bookings.payment', $booking) }}" class="mt-3 pt-3 d-flex align-items-center justify-content-between gap-2" style="border-top:1px dashed var(--line2);"
                              data-confirm="{{ $booking->payment_status === 'refunded' ? 'Clear the refund? The status goes back to what the payments say.' : 'Mark this booking\'s payment as refunded?' }}">
                            @csrf @method('PATCH')<input type="hidden" name="refunded" value="{{ $booking->payment_status === 'refunded' ? 0 : 1 }}">
                            <span class="bk-small bk-muted">{{ $booking->payment_status === 'refunded' ? 'Marked refunded: no new payments can be recorded.' : 'Money returned to the guest?' }}</span>
                            <button class="bk-btn sm"><i class="bi bi-arrow-counterclockwise"></i>{{ $booking->payment_status === 'refunded' ? 'Clear refund' : 'Mark refunded' }}</button>
                        </form>
                    @endif
