                    {{-- Paid so far --}}
                    <div class="bk-paybar">
                        <div class="d-flex justify-content-between flex-wrap gap-2 align-items-end">
                            <div><div class="bk-cap mb-1">{{ $lockInv ? 'Invoiced amount' : 'Amount due' }}</div><div class="fw-semibold" style="font-size:1.05rem;">{{ $money($due) }}</div></div>
                            <div class="text-center"><div class="bk-cap mb-1">Paid</div><div class="fw-semibold" style="font-size:1.05rem;color:#15803D;">{{ $money($paidSum) }}</div></div>
                            <div class="text-end"><div class="bk-cap mb-1">Balance</div><div class="fw-semibold" style="font-size:1.05rem;{{ $balance > 0 ? 'color:#B45309;' : '' }}">{{ $balance > 0 ? $money($balance) : 'Nothing due' }}</div></div>
                        </div>
                        <div class="bk-progress mt-2" role="progressbar" aria-valuenow="{{ $paidPct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Paid {{ $paidPct }}%"><span style="width:{{ $paidPct }}%;"></span></div>
                        @if($lockInv && abs($due - (float) $booking->total_amount) >= 0.01)<div class="bk-small bk-muted mt-1">The invoice adds {{ \App\Models\Setting::vatLabel() }} / extras: booking total {{ $money($booking->total_amount) }}.</div>@endif
                    </div>

