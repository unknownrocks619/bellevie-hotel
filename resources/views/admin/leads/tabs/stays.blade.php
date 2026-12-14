{{-- Stays and reviews tab, fetched by admin.leads.tab-stays. --}}
<div class="ld-card">
    <div class="ld-card-h"><h3><i class="bi bi-calendar-check"></i>Stays and reviews</h3></div>
    <div class="ld-card-b">
        @forelse($stays as $stay)
            <div class="d-flex justify-content-between align-items-start gap-3 {{ !$loop->last ? 'pb-3 mb-3' : '' }}" style="{{ !$loop->last ? 'border-bottom:1px solid var(--lx-line);' : '' }}">
                <div>
                    @canroute('admin.bookings.show')
                        <a href="{{ route('admin.bookings.show', $stay) }}" class="fw-semibold text-reset">{{ $stay->booking_reference }}</a>
                    @else
                        <span class="fw-semibold">{{ $stay->booking_reference }}</span>
                    @endcanroute
                    <span class="lx-sub">· {{ $stay->room->name ?? 'Room' }}</span>
                    <div class="lx-muted lx-small">{{ $stay->check_in?->format('d M') }} – {{ $stay->check_out?->format('d M Y') }} · {{ \App\Models\Booking::STATUSES[$stay->status] ?? $stay->status }}</div>
                    @if($stay->review && $stay->review->comment)<div class="lx-sub mt-1" style="font-size:.84rem;">“{{ \Illuminate\Support\Str::limit($stay->review->comment, 160) }}”</div>@endif
                </div>
                <div class="text-end text-nowrap">
                    @if($stay->review)
                        <span style="color:#C9A227;" aria-label="{{ $stay->review->rating }} out of 5 stars">{{ $stay->review->stars }}</span>
                    @elseif($stay->isComplete())
                        <span class="lx-muted lx-small">{{ $stay->thank_you_sent_at ? 'Review requested ' . $stay->thank_you_sent_at->format('d M') : 'No review yet' }}</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="lx-muted lx-small">No stays yet.</div>
        @endforelse
    </div>
</div>
