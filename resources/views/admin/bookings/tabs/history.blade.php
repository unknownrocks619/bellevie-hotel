{{-- History tab (loaded on demand): everything that happened on this booking, newest first. Needs $booking, $invoices (with deleted), $deletedPayments, $currency. --}}
@php
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $people = $booking->people;
    $multi = $people->count() > 1;
    $events = collect([
        [$booking->created_at, 'Booking made'],
        [$booking->completed_at, 'Checked out'],
        [$booking->cancelled_at, 'Cancelled'],
        [$booking->no_show_at, 'Marked as no-show' . ($booking->noShowUser ? ' by ' . $booking->noShowUser->name : '')],
        [$booking->thank_you_sent_at, 'Thank-you email sent'],
        [$booking->review?->created_at, 'Review received'],
        [$booking->updated_at->gt($booking->created_at->copy()->addMinute()) ? $booking->updated_at : null, 'Last updated'],
        [$booking->collate_queued_at, 'Added to the collation queue' . ($booking->queuedBy ? ' by ' . $booking->queuedBy->name : '')],
    ])->merge($multi ? $people->flatMap(fn ($pp) => [
        [$pp->checked_in_at, $pp->full_name . ' checked in' . ($pp->checkedInBy ? ' by ' . $pp->checkedInBy->name : '')],
        [$pp->checked_out_at, $pp->full_name . ' checked out' . ($pp->checkedOutBy ? ' by ' . $pp->checkedOutBy->name : '')],
    ]) : collect())->merge($invoices->flatMap(fn ($i) => [
        [$i->created_at, ($i->type === 'collated' ? 'Collated invoice ' : ($i->type === 'normalisee' ? 'Normalisée invoice ' : 'Invoice ')) . ($i->number ?? $i->normalisee_number) . ' ' . ($i->type === 'normalisee' ? 'recorded' : 'generated') . ($i->creator ? ' by ' . $i->creator->name : '')],
        [$i->number && $i->normalisee_at ? $i->normalisee_at : null, 'Normalisée number ' . $i->normalisee_number . ' recorded' . ($i->normaliseeUser ? ' by ' . $i->normaliseeUser->name : '')],
        [$i->deleted_at, 'Invoice ' . $i->displayNumber() . ' deleted' . ($i->deleter ? ' by ' . $i->deleter->name : '')],
    ]))->merge($booking->payments->map(fn ($pm) => [$pm->created_at, $pm->methodLabel() . ' payment of ' . $money($pm->amount) . ' recorded' . ($pm->creator ? ' by ' . $pm->creator->name : '')]))
    ->merge($deletedPayments->map(fn ($pm) => [$pm->deleted_at, $pm->methodLabel() . ' payment of ' . $money($pm->amount) . ' removed' . ($pm->deleter ? ' by ' . $pm->deleter->name : '')]))
    ->filter(fn ($e) => $e[0])->sortByDesc(fn ($e) => $e[0]->timestamp);
@endphp
<section class="bk-card" id="history">
    <div class="bk-h"><h2><i class="bi bi-clock-history"></i>History</h2>
        @if(auth()->user()->canViewHistory('bookings') && auth()->user()->canRoute('admin.history.index'))<a class="bk-link" href="{{ route('admin.history.index', ['module' => 'bookings', 'subject_type' => \App\Models\Booking::class, 'subject_id' => $booking->id]) }}">Full change log <i class="bi bi-arrow-right"></i></a>@endif
    </div>
    <div class="bk-b">
        <ul class="bk-tl">
            @foreach($events as [$when, $what])
                <li><div class="fw-semibold">{{ $what }}</div><div class="bk-small bk-muted">{{ $when->format('d M Y, H:i') }}</div></li>
            @endforeach
        </ul>
    </div>
</section>
