{{-- Each live invoice of this booking: number, type, Normalisée status and its buttons (email, open, delete, send to Normalisée). Needs $liveInvoices. --}}
                    @foreach($liveInvoices as $inv)
                        @php $ts = $inv->typeStyle(); @endphp
                        <div class="bk-inv">
                            <span class="ic" style="background:{{ $ts['bg'] }};color:{{ $ts['fg'] }};"><i class="bi {{ $ts['icon'] }}"></i></span>
                            <div style="flex:1;min-width:200px;">
                                <div class="fw-semibold">{{ $inv->number ?? 'Normalisée only' }} <span class="bk-pill ms-1" style="background:{{ $ts['bg'] }};color:{{ $ts['fg'] }};">{{ $ts['label'] }}</span> <span class="fw-bold ms-2">{{ $money($inv->type === 'collated' ? (collect($inv->items)->firstWhere('booking_id', $booking->id)['money']['total'] ?? $inv->total) : $inv->total) }}</span>@if($inv->type === 'collated')<span class="bk-small bk-muted"> of {{ $money($inv->total) }}</span>@endif</div>
                                <div class="bk-small bk-muted">Issued {{ $inv->issue_date?->format('d M Y') }} by {{ $inv->creator->name ?? 'System' }}@if($inv->type === 'collated') · {{ $inv->period_from?->format('M Y') }}{{ $inv->period_to && !$inv->period_to->isSameMonth($inv->period_from) ? ' – ' . $inv->period_to->format('M Y') : '' }}@endif</div>
                                <div class="mt-1">
                                    @if($inv->normalisee_number)
                                        <span class="bk-small" style="color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>Normalisée <b>{{ $inv->normalisee_number }}</b> · {{ $inv->normalisee_date?->format('d M Y') }}@if($inv->normaliseeUser) · {{ $inv->normaliseeUser->name }}@endif</span>
                                        @if($canNormalisee && $canAmendNormalisee)<button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline bk-small" data-nrm-edit data-action="{{ route('admin.invoices.normalisee', $inv) }}" data-number="{{ $inv->normalisee_number }}" data-date="{{ $inv->normalisee_date?->toDateString() }}" data-title="Amend Normalisée number"><i class="bi bi-pencil"></i> Amend</button>@endif
                                    @elseif($canNormalisee && $nrmPaid)
                                        <button type="button" class="bk-btn sm" style="color:#B45309;border-color:#FCE3B6;background:#FEF5E7;" data-nrm-edit data-open-dgi="invoice-{{ $inv->id }}" data-action="{{ route('admin.invoices.normalisee', $inv) }}" data-number="" data-date="{{ today()->toDateString() }}" data-title="Normalisée number for {{ $inv->number }}"><i class="bi bi-send"></i><span>Send to Normalisée</span></button>
                                    @else
                                        <span class="bk-small" style="color:#B45309;"><i class="bi bi-exclamation-circle me-1"></i>No Normalisée number yet {!! $canNormalisee && !$nrmPaid ? '· record a payment to send it' : '' !!}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                @if($inv->type === 'collated')
                                    @if($me->canRoute('admin.invoices.show'))<a href="{{ route('admin.invoices.show', $inv) }}" target="_blank" class="bk-btn dark"><i class="bi bi-printer"></i>Open</a>@endif
                                @elseif($inv->lead_id && !$inv->booking_id)
                                    {{-- The lead's own invoice, attached to this booking when the stay was recorded: opened and deleted from the lead --}}
                                    @if($me->canRoute('admin.leads.invoices.show') && $inv->number)<a href="{{ route('admin.leads.invoices.show', [$inv->lead_id, $inv]) }}" target="_blank" class="bk-btn dark"><i class="bi bi-printer"></i>Open / print</a>@endif
                                    @if($me->canRoute('admin.leads.show'))<a href="{{ route('admin.leads.show', $inv->lead_id) }}#quote" class="bk-btn"><i class="bi bi-person-lines-fill"></i>Open lead</a>@endif
                                @else
                                    @if($inv->type === 'internal' && $inv->number && $booking->guest_email && $me->canRoute('admin.invoices.email-composer'))<button type="button" class="bk-btn" data-invoice-email="{{ route('admin.invoices.email-composer', $inv) }}"><i class="bi bi-envelope-paper"></i>Email invoice</button>@endif
                                    @if($inv->type === 'internal' && $me->canRoute('admin.bookings.invoice.show'))<a href="{{ route('admin.bookings.invoice.show', $booking) }}" target="_blank" class="bk-btn dark"><i class="bi bi-printer"></i>Open / print</a>@endif
                                    @canroute('admin.bookings.invoice.destroy')
                                    <form method="POST" action="{{ route('admin.bookings.invoice.destroy', $booking) }}" class="m-0" data-confirm="{{ 'Delete ' . ($inv->number ? 'invoice ' . $inv->number : 'Normalisée record ' . $inv->normalisee_number) . '? The booking is unlocked and the super admin is told.' }}">@csrf @method('DELETE')
                                        <button class="bk-btn" style="color:#B91C1C;"><i class="bi bi-trash"></i>Delete</button></form>
                                    @endcanroute
                                @endif
                            </div>
                        </div>
                    @endforeach

