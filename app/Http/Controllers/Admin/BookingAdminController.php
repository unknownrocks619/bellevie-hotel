<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\BookingPerson;
use App\Services\BookingPeople;
use App\Models\MailAccount;
use App\Models\EmailTemplate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Mail;

class BookingAdminController extends Controller
{
    /** View tabs on the bookings list: key => [label, query]. */
    private function tabs(): array
    {
        $today = today();
        return [
            ''          => ['All',             fn ($q) => $q],
            'upcoming'  => ['Upcoming',        fn ($q) => $q->whereIn('status', ['pending', 'confirmed'])->whereDate('check_in', '>=', $today)],
            'arrivals'  => ['Arriving today',  fn ($q) => $q->whereIn('status', ['pending', 'confirmed', 'checked_in'])->whereDate('check_in', $today)],
            'in_house'  => ['In house',        fn ($q) => $q->where('status', 'checked_in')],
            'pending'   => ['Pending',         fn ($q) => $q->where('status', 'pending')],
            'completed' => ['Completed',       fn ($q) => $q->where('status', 'checked_out')],
            'cancelled' => ['Cancelled',       fn ($q) => $q->whereIn('status', ['cancelled', 'no_show'])],
        ];
    }

    /** Bookings matching the list filters (also used by the CSV export, so it downloads what you see). */
    private function filtered(Request $request)
    {
        $tabs = $this->tabs();
        $tab = $tabs[(string) $request->query('view_tab')] ?? $tabs[''];

        return $tab[1](Booking::query())
            ->when($request->search, function ($q, $s) {
                $q->where(function ($q) use ($s) {
                    $q->where('booking_reference', 'like', "%$s%")
                        ->orWhereRaw("CONCAT(guest_first_name, ' ', guest_last_name) like ?", ["%$s%"])
                        ->orWhereHas('people', fn ($p) => $p->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%$s%"]));
                    \App\Support\Contact::orWhereEmail($q, 'guest_email', $s);
                    \App\Support\Contact::orWherePhone($q, 'guest_phone', $s);
                });
            })
            ->when($request->status && isset(Booking::STATUSES[$request->status]), fn ($q) => $q->where('status', $request->status))
            ->when($request->room, fn ($q, $v) => $q->whereHas('people', fn ($p) => $p->where('room_id', $v)))
            ->when($request->source, fn ($q, $v) => $q->where('source', $v))
            ->when($request->payment, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($request->company, fn ($q, $v) => $q->where('company_id', (int) $v))
            ->when($request->date_from, fn ($q, $v) => $q->whereDate('check_out', '>=', $v))   // stays overlapping the range
            ->when($request->date_to, fn ($q, $v) => $q->whereDate('check_in', '<=', $v));
    }

    public function index(Request $request)
    {
        $bookings = $this->filtered($request)->with(['room:id,name,room_number', 'people.room:id,name,room_number', 'emails:id,booking_id', 'invoice:id,booking_id,number', 'company' => fn ($q) => $q->withTrashed()->select('id', 'name', 'invoice_type', 'deleted_at')])
            ->orderByRaw("FIELD(status, 'checked_in', 'confirmed', 'pending') DESC")
            ->orderByDesc('created_at')
            ->paginate(25)->withQueryString();

        $tabCounts = collect($this->tabs())->map(fn ($t) => $t[1](Booking::query())->count());

        // Figures at the top: only for staff with "See booking figures".
        $stats = null;
        if (auth()->user()->hasPermission('bookings', 'stats')) {
            $month = [now()->startOfMonth(), now()->endOfMonth()];
            // Revenue counts confirmed stays only (confirmed, in house, checked out) — never pending, cancelled or no-show.
            $earning = Booking::EARNING_STATUSES;
            $stats = [
                'arrivals'     => $tabCounts['arrivals'],
                'departures'   => Booking::where('status', 'checked_in')->whereDate('check_out', today())->count(),
                'in_house'     => $tabCounts['in_house'],
                'pending'      => $tabCounts['pending'],
                'revenue'      => (float) Booking::whereIn('status', $earning)->whereBetween('check_in', $month)->sum('total_amount'),
                'revenue_last' => (float) Booking::whereIn('status', $earning)
                    ->whereBetween('check_in', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->sum('total_amount'),
                'nights'       => (int) Booking::whereIn('status', $earning)->whereBetween('check_in', $month)->sum('nights'),
                // "Payment to collect": confirmed / in-house, marked Unpaid or Partial (Paid and Refunded left out).
                'unpaid'       => (float) Booking::whereIn('status', ['confirmed', 'checked_in'])->whereNotIn('payment_status', ['paid', 'refunded'])->sum('total_amount'),
            ];
        }

        return view('admin.bookings.index', [
            'bookings'  => $bookings,
            'tabs'      => collect($this->tabs())->map(fn ($t) => $t[0]),
            'tabCounts' => $tabCounts,
            'stats'     => $stats,
            'rooms'     => \App\Models\Room::orderBy('name')->get(['id', 'name', 'room_number']),
            'company'   => $request->company ? \App\Models\Company::withTrashed()->find((int) $request->company) : null,
            'currency'  => \App\Models\Setting::get('currency_symbol', '$'),
        ]);
    }

    /** Where the "Bookings" sidebar link lands: the list or the calendar, whichever the user picked last. */
    public function open(Request $request)
    {
        $user = $request->user();
        $view = $request->get('view');
        if (in_array($view, ['list', 'calendar'], true)) {
            \App\Models\UserPreference::write($user, 'admin.bookings', $view, 'view');
        } else {
            $view = \App\Models\UserPreference::read($user, 'admin.bookings', 'view', 'list');
        }
        if ($view === 'calendar' && !$user->canRoute('admin.bookings.calendar')) {
            $view = 'list';
        }

        return redirect()->route($view === 'calendar' ? 'admin.bookings.calendar' : 'admin.bookings.index', ['restore' => 1]);
    }

    /** Statuses shown on the calendar unless the user picks others. */
    public const CALENDAR_STATUSES = ['pending', 'confirmed', 'checked_in', 'checked_out'];

    public function calendar(Request $request)
    {
        $mode = $request->get('mode') === 'month' ? 'month' : 'timeline';
        try {
            $month = Carbon::createFromFormat('!Y-m', (string) $request->get('m'))->startOfMonth();
        } catch (\Throwable $e) {
            $month = today()->startOfMonth();
        }
        $monthEnd = $month->copy()->endOfMonth()->startOfDay();

        // Timeline = the days of the month; month grid = whole weeks (Mon–Sun) around it.
        $from = $mode === 'month' ? $month->copy()->startOfWeek(Carbon::MONDAY) : $month->copy();
        $to   = $mode === 'month' ? $monthEnd->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay() : $monthEnd->copy();

        $statuses = array_values(array_intersect(array_keys(Booking::STATUSES), (array) $request->get('status', [])));
        if (!$statuses) {
            $statuses = self::CALENDAR_STATUSES;
        }
        $type = $request->integer('room_type') ?: null;

        // Bookings with at least one person staying in view; every person is drawn in their own room.
        $inView = fn ($p) => $p->whereDate('check_in', '<=', $to)->whereDate('check_out', '>', $from)
            ->when($type, fn ($p) => $p->whereHas('room', fn ($r) => $r->where('room_type_id', $type)));
        $bookings = Booking::query()
            ->whereIn('status', $statuses)
            ->whereHas('people', $inView)
            ->with(['people.room:id,name,room_number,room_type_id', 'room:id,name,room_number,room_type_id'])
            ->orderBy('check_in')
            ->get();
        $stays = $bookings->flatMap(fn (Booking $b) => $b->people->each->setRelation('booking', $b))
            ->filter(fn ($p) => $p->check_in->lte($to) && $p->check_out->gt($from) && (!$type || ($p->room && (int) $p->room->room_type_id === $type)))->values();

        $rooms = \App\Models\Room::query()
            ->with('roomType:id,name')
            ->when($type, fn ($q) => $q->where('room_type_id', $type))
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $stays->pluck('room_id')->unique()))
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'room_number', 'room_type_id', 'is_active']);

        // Month figures: nights inside the month, from stays that really happen (one room-night per person).
        $days = $month->daysInMonth;
        $live = $stays->filter(fn ($p) => !in_array($p->booking->status, ['cancelled', 'no_show'], true));
        $nightsIn = function ($p) use ($month, $monthEnd) {
            $a = $p->check_in->max($month);
            $z = $p->check_out->min($monthEnd->copy()->addDay());
            return max(0, (int) $a->diffInDays($z, false));
        };
        $sold = $live->sum($nightsIn);
        $activeRooms = max(1, $rooms->where('is_active', true)->count());
        // A person's share of the booking total, in proportion to their room charge.
        $revenue = $live->sum(function ($p) use ($nightsIn) {
            $b = $p->booking;
            $share = (float) $b->subtotal > 0 ? (float) $b->total_amount * (float) $p->subtotal / (float) $b->subtotal : 0;
            return $p->nights > 0 ? $share / $p->nights * $nightsIn($p) : 0;
        });
        $inMonth = fn ($date) => $date->between($month, $monthEnd);

        $summary = [
            'occupancy'  => round($sold / ($activeRooms * $days) * 100),
            'sold'       => $sold,
            'capacity'   => $activeRooms * $days,
            'arrivals'   => $live->filter(fn ($p) => $inMonth($p->check_in))->count(),
            'departures' => $live->filter(fn ($p) => $inMonth($p->check_out))->count(),
            'revenue'    => $revenue,
            'adr'        => $sold ? $revenue / $sold : 0,
        ];

        // Rooms occupied each night (for the occupancy strip / month cells): people sharing a room count once.
        $occupied = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $occupied[$d->toDateString()] = [];
        }
        foreach ($live as $p) {
            for ($d = $p->check_in->max($from)->copy(); $d->lt($p->check_out) && $d->lte($to); $d->addDay()) {
                $occupied[$d->toDateString()][$p->room_id] = true;
            }
        }
        $occupied = array_map('count', $occupied);

        return view('admin.bookings.calendar', [
            'mode'        => $mode,
            'month'       => $month,
            'from'        => $from,
            'to'          => $to,
            'bookings'    => $bookings,
            'stays'       => $stays,
            'rooms'       => $rooms,
            'roomTypes'   => \App\Models\RoomType::orderBy('name')->get(['id', 'name']),
            'statuses'    => $statuses,
            'type'        => $type,
            'summary'     => $summary,
            'occupied'    => $occupied,
            'activeRooms' => $activeRooms,
            'stats'       => $request->user()->hasPermission('bookings', 'stats'),
            'currency'    => \App\Models\Setting::get('currency_symbol', '$'),
        ]);
    }

    public function show(Booking $booking)
    {
        // The Overview needs only this much: the Emails and History tabs load their own data when they are opened
        // (tabEmails / tabHistory), so sent emails, deleted invoices / payments and the timeline are not queried here.
        $booking->load(['room.roomType', 'people.room.roomType', 'people.guest', 'people.checkedInBy:id,name', 'people.checkedOutBy:id,name', 'guest', 'review', 'invoice.creator:id,name', 'invoice.normaliseeUser:id,name', 'noShowUser:id,name',
            'company', 'queuedBy:id,name', 'payments.creator:id,name']);

        // The invoices of this booking, its own and collated ones, and the super admin's open alerts.
        $invoices = \App\Models\Invoice::where(fn ($q) => $q->where('booking_id', $booking->id)
                ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('invoice_booking')->where('booking_id', $booking->id)->select('invoice_id')))
            ->with(['creator:id,name', 'normaliseeUser:id,name'])->get();
        $alerts = auth()->user()->isSuperAdmin()
            ? \App\Models\BookingAlert::unreviewed()->where('booking_id', $booking->id)->with('user:id,name')->latest('id')->get()
            : collect();

        // The same guest's other bookings, newest stay first.
        $otherStays = $booking->guest_id
            ? Booking::where('guest_id', $booking->guest_id)->whereKeyNot($booking->id)->with('room:id,name')->latest('check_in')->limit(4)->get()
            : collect();
        $currency = \App\Models\Setting::get('currency_symbol', '$');

        $composers = [
            'confirmation' => $this->composerData($booking, 'confirmation'),
            'thank_you'    => $this->composerData($booking, 'thank_you'),
            'no_show'      => $this->composerData($booking, 'no_show'),
        ];
        $noShowReasons = Booking::noShowReasons();

        $rooms = \App\Models\Room::active()->orderBy('name')->get(['id', 'name', 'room_number', 'price_per_night']);

        return view('admin.bookings.show', compact('booking', 'composers', 'otherStays', 'currency', 'invoices', 'alerts', 'noShowReasons', 'rooms'));
    }

    /** Emails tab, loaded the first time it is opened: write buttons, the emails sent so far, the guest review card. */
    public function tabEmails(Booking $booking)
    {
        $booking->load(['emails.user:id,name', 'people', 'review']);

        return response(view('admin.bookings.tabs.emails', [
            'booking' => $booking, 'people' => $booking->people, 'currency' => \App\Models\Setting::get('currency_symbol', '$'),
        ])->render());
    }

    /** History tab, loaded the first time it is opened: the booking's timeline (including deleted invoices and payments). */
    public function tabHistory(Booking $booking)
    {
        $booking->load(['people.checkedInBy:id,name', 'people.checkedOutBy:id,name', 'review', 'noShowUser:id,name', 'queuedBy:id,name', 'payments.creator:id,name']);
        $invoices = \App\Models\Invoice::withTrashed()->where(fn ($q) => $q->where('booking_id', $booking->id)
                ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('invoice_booking')->where('booking_id', $booking->id)->select('invoice_id')))
            ->with(['creator:id,name', 'deleter:id,name', 'normaliseeUser:id,name'])->get();

        return response(view('admin.bookings.tabs.history', [
            'booking' => $booking, 'invoices' => $invoices,
            'deletedPayments' => $booking->payments()->onlyTrashed()->with('deleter:id,name')->get(),
            'currency' => \App\Models\Setting::get('currency_symbol', '$'),
        ])->render());
    }

    /** Special requests and staff notes, edited in place on the Overview (blocked once invoiced, like any booking change). */
    public function updateNotes(Request $request, Booking $booking)
    {
        $data = $request->validate(['special_requests' => 'nullable|string|max:5000', 'internal_notes' => 'nullable|string|max:5000']);
        $booking->assertNotInvoiced();
        $booking->update(['special_requests' => $data['special_requests'] ?? null, 'internal_notes' => $data['internal_notes'] ?? null]);

        return redirect()->to(route('admin.bookings.show', $booking) . '#overview')->with('success', 'Notes saved.');
    }

    /**
     * The email composer modal for one booking, loaded on demand (e.g. from the row menu on the bookings list).
     * Same modal as on the booking page. Route permission = sending (edit).
     */
    public function composer(Request $request, Booking $booking)
    {
        $kind = $request->query('kind') === 'thank_you' && $booking->isComplete() ? 'thank_you' : 'confirmation';
        $booking->loadMissing('room');
        $person = $this->recipient($booking, $request->query('person'));
        return view('admin.bookings._email-composer', $this->composerData($booking, $kind, $person) + ['booking' => $booking, 'backAfterSend' => true]);
    }

    /** Everything the composer partial needs for a booking and email kind (template text with shortcodes filled in). */
    private function composerData(Booking $booking, string $kind, ?BookingPerson $person = null): array
    {
        $user = auth()->user();
        $accounts = ['mailAccounts' => MailAccount::choicesFor($user), 'mailAccount' => MailAccount::resolveFor($user)];
        $canTemplates = auth()->user()->canRoute('admin.email-templates.index');
        $tplLink = fn (string $text) => $canTemplates ? ' <a href="' . e(route('admin.email-templates.index')) . '" target="_blank">' . $text . '</a>.' : '';

        if ($kind === 'thank_you') {
            $tpl = EmailTemplate::where('key', 'booking_complete')->first();
            $mail = $tpl ? $tpl->renderForBooking($booking, $person)
                : ['subject' => 'Thank you for staying with us', 'body' => "Dear [first_name],\n\nThank you for staying with us.\n\n[review_button]\n\n[review_qr]"];
            return [
                'modalId' => 'completeEmailModal', 'kind' => 'thank_you',
                'action'  => route('admin.bookings.send-complete-email', $booking),
                'title'   => 'Send Thank-You & Review Email', 'icon' => 'bi-envelope-heart',
                'subject' => $mail['subject'], 'body' => $mail['body'],
                'note'    => '<code>[review_button]</code> becomes a “Rate your stay” button and <code>[review_qr]</code> a QR code.' . $tplLink('Edit the default template'),
                'footerNote' => $booking->thank_you_sent_at ? 'Already sent ' . $booking->thank_you_sent_at->diffForHumans() : null,
                'recipient' => $person,
            ] + $accounts;
        }

        if ($kind === 'no_show') {
            $tpl = EmailTemplate::where('key', 'booking_no_show')->first();
            $mail = $tpl ? $tpl->renderForBooking($booking)
                : ['subject' => 'We missed you — ' . $booking->booking_reference, 'body' => "Dear [first_name],\n\nWe're sorry we missed you."];
            return [
                'kind'    => 'no_show',
                'subject' => $mail['subject'], 'body' => $mail['body'],
                'note'    => 'The guest receives this apology. Edit the text before sending.' . $tplLink('Edit the default template'),
            ] + $accounts;
        }

        $tpl = EmailTemplate::where('key', 'booking_confirmation')->first();
        $mail = $tpl ? $tpl->renderForBooking($booking, $person)
            : ['subject' => 'Your Booking is Confirmed — ' . $booking->booking_reference, 'body' => ''];
        return [
            'modalId' => 'emailConfirmationModal', 'kind' => 'confirmation',
            'action'  => route('admin.bookings.send-confirmation-email', $booking),
            'title'   => 'Send Booking Confirmation Email', 'icon' => 'bi-envelope-check',
            'subject' => $mail['subject'], 'body' => $mail['body'],
            'note'    => 'Edit the text before sending; the preview shows exactly what the guest receives.' . $tplLink('Manage the default template'),
            'footerNote' => null,
            'recipient' => $person,
        ] + $accounts;
    }

    /**
     * The person an email is addressed to when it isn't the primary contact (the envelope on the Guest card).
     * Null = the booking's own contact. The person must belong to the booking and have an email address.
     */
    private function recipient(Booking $booking, $personId): ?BookingPerson
    {
        if (!$personId) {
            return null;
        }
        $person = BookingPerson::where('booking_id', $booking->id)->find((int) $personId);
        abort_unless($person, 404);
        if (!$person->email) {
            throw \Illuminate\Validation\ValidationException::withMessages(['person' => $person->full_name . ' has no email address.']);
        }

        return $person->is_primary ? null : $person;
    }

    public function updateStatus(Request $request, Booking $booking)
    {
        $request->validate([
            'status' => 'required|in:pending,confirmed,checked_in,checked_out,cancelled,no_show',
            'notes' => 'nullable|string',
        ]);

        $booking->assertNotInvoiced();

        $oldStatus = $booking->status;
        if ($request->status !== $oldStatus) {
            // A no-show needs a reason (and may send the apology email): it goes through the No-show dialog.
            if ($request->status === 'no_show') {
                return back()->with('error', 'Use the “No show” button to pick a reason.');
            }
            if ($request->status === 'cancelled' && !auth()->user()->hasPermission('bookings', 'cancel')) {
                return back()->with('error', 'You don\'t have permission to cancel bookings.');
            }
        }

        $released = ['cancelled', 'no_show'];
        DB::transaction(function () use ($booking, $request, $oldStatus, $released) {
            if (in_array($oldStatus, $released, true) && !in_array($request->status, $released, true)) {
                app(BookingPeople::class)->assertStillFree($booking, 'status');
            }
            $booking->update(['status' => $request->status]);
        });
        if ($request->status === 'cancelled' && $oldStatus !== 'cancelled') {
            $booking->update(['cancelled_at' => now()]);
        }
        if ($oldStatus === 'no_show' && $request->status !== 'no_show') {
            $booking->update(['no_show_reason' => null, 'no_show_at' => null, 'no_show_by' => null]);
        }

        if ($request->notes) {
            $booking->update(['internal_notes' => $request->notes]);
        }

        // Guest stays / spend are recounted by the Booking model, so re-checking-out never counts twice.
        if ($request->status === 'checked_out' && $oldStatus !== 'checked_out') {
            $booking->onCheckedOut();   // completed_at, guest stats, lead timeline (everyone was checked out with the status)
        } elseif ($request->status !== 'checked_out' && $oldStatus === 'checked_out') {
            $booking->update(['completed_at' => null]);
        }

        $redirect = back()->with('success', 'Booking status updated');

        // When a booking is newly marked as confirmed, prompt the admin to
        // send the customer their confirmation email.
        if ($request->status === 'confirmed' && $oldStatus !== 'confirmed') {
            $redirect->with('open_email_modal', true);
        }

        // When a stay is completed, offer the review QR / thank-you email straight away.
        if ($request->status === 'checked_out' && $oldStatus !== 'checked_out') {
            $redirect->with('open_complete_modal', true);
        }

        return $redirect;
    }

    /**
     * Mark a booking as a no-show from the No-show dialog: a reason from Settings → Bookings (or typed,
     * when "Other"), an optional internal note, and — ticked by default — the apology email to the guest,
     * sent and recorded like every other booking email.
     */
    public function markNoShow(Request $request, Booking $booking)
    {
        $reasons = Booking::noShowReasons();
        $data = $request->validate([
            'reason'          => ['required', 'string', \Illuminate\Validation\Rule::in(Booking::allowsOtherNoShowReason() ? array_merge($reasons, ['__other']) : $reasons)],
            'reason_other'    => 'required_if:reason,__other|nullable|string|max:255',
            'notes'           => 'nullable|string|max:2000',
            'send_email'      => 'nullable|boolean',
            'subject'         => 'exclude_unless:send_email,1|required|string|max:255',
            'body'            => 'exclude_unless:send_email,1|required|string',
            'mail_account_id' => 'nullable|integer',
        ], ['reason.required' => 'Pick the reason for the no-show.', 'reason_other.required_if' => 'Type the reason.']);

        $booking->assertNotInvoiced();
        if ($booking->status === 'no_show') {
            return back()->with('error', 'This booking is already a no-show.');
        }
        $wasCheckedOut = $booking->status === 'checked_out';

        $reason = $data['reason'] === '__other' ? trim($data['reason_other']) : $data['reason'];
        $sendEmail = $request->boolean('send_email') && $booking->guest_email;

        $booking->update(['status' => 'no_show', 'no_show_reason' => $reason, 'no_show_at' => now(), 'no_show_by' => auth()->id()]);
        if ($wasCheckedOut) {
            $booking->update(['completed_at' => null]);   // status is free: leaving "checked out" reopens the stay like any other change
        }
        if (!empty($data['notes'])) {
            $booking->update(['internal_notes' => trim(($booking->internal_notes ? $booking->internal_notes . "\n\n" : '') . 'No-show: ' . $data['notes'])]);
        }
        $booking->logToLeads('stay', 'No-show — ' . $booking->booking_reference . ' (' . $reason . ')');

        if ($sendEmail) {
            try {
                $this->sendBookingEmail($booking, 'no_show', $data['subject'], $data['body'], $data['mail_account_id'] ?? null);
            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', 'Marked as a no-show, but the apology email could not be sent: ' . $e->getMessage());
            }
            $booking->logToLeads('email', 'No-show apology email sent to ' . $booking->guest_email . ' (' . $booking->booking_reference . ')');

            return redirect()->to(route('admin.bookings.show', $booking) . '#booking-emails')
                ->with('success', 'Marked as a no-show. Apology email sent to ' . $booking->guest_email);
        }

        return back()->with('success', 'Marked as a no-show.');
    }

    /** Email kinds sent from the booking page: heading shown in the email. */
    private const EMAIL_HEADINGS = [
        'confirmation' => 'Booking Confirmed',
        'thank_you'    => 'Thank You for Staying With Us',
        'no_show'      => 'Sorry We Missed You',
    ];

    /**
     * Send the "booking confirmed" email to the customer, using the
     * admin-editable email template with its shortcodes replaced.
     */
    public function sendConfirmationEmail(Request $request, Booking $booking)
    {
        $data = $request->validate(['subject' => 'required|string|max:255', 'body' => 'required|string', 'mail_account_id' => 'nullable|integer', 'person_id' => 'nullable|integer', 'cc' => 'nullable|string|max:500']);
        $person = $this->recipient($booking, $data['person_id'] ?? null);
        $to = $person?->email ?: $booking->guest_email;

        try {
            $this->sendBookingEmail($booking, 'confirmation', $data['subject'], $data['body'], $data['mail_account_id'] ?? null, $person, $request->has('cc') ? (string) ($data['cc'] ?? '') : null);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'The email could not be sent: ' . $e->getMessage())->with('open_email_modal', true)->withInput();
        }

        return ($request->boolean('_back') ? back() : redirect()->to(route('admin.bookings.show', $booking) . '#booking-emails'))
            ->with('success', 'Confirmation email sent to ' . ($person ? $person->full_name . ' (' . $to . ')' : $to));
    }

    /**
     * Send the "thank you — please rate your stay" email ([review_button] /
     * [review_qr] become a button and a QR code image when sent).
     */
    public function sendCompleteEmail(Request $request, Booking $booking)
    {
        $data = $request->validate(['subject' => 'required|string|max:255', 'body' => 'required|string', 'mail_account_id' => 'nullable|integer', 'person_id' => 'nullable|integer', 'cc' => 'nullable|string|max:500']);
        $person = $this->recipient($booking, $data['person_id'] ?? null);
        $to = $person?->email ?: $booking->guest_email;

        try {
            $this->sendBookingEmail($booking, 'thank_you', $data['subject'], $data['body'], $data['mail_account_id'] ?? null, $person, $request->has('cc') ? (string) ($data['cc'] ?? '') : null);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'The email could not be sent: ' . $e->getMessage());
        }

        if (!$person) {
            $booking->update(['thank_you_sent_at' => now()]);   // the booking's own thank-you; a copy to another person doesn't count as it
        }
        $booking->logToLeads('email', 'Thank-you & review request email sent to ' . ($person ? $person->full_name . ' ' : '') . $to . ' (' . $booking->booking_reference . ')');

        return ($request->boolean('_back') ? back() : redirect()->to(route('admin.bookings.show', $booking) . '#booking-emails'))
            ->with('success', 'Thank-you & review email sent to ' . ($person ? $person->full_name . ' (' . $to . ')' : $to));
    }

    /** Live preview for the email composers on the booking page (not recorded in History). */
    public function previewEmail(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'kind'    => ['required', \Illuminate\Validation\Rule::in(array_keys(self::EMAIL_HEADINGS))],
            'subject' => 'nullable|string|max:255',
            'body'    => 'nullable|string',
            'person_id' => 'nullable|integer',
        ]);
        $booking->loadMissing('room');
        $person = $this->recipient($booking, $data['person_id'] ?? null);

        return response($this->mailable($booking, $data['kind'], $data['subject'] ?: '(no subject)', $data['body'] ?? '', null, $person)->render());
    }

    /** The exact HTML of an email that was sent (shown in the viewer). */
    public function showEmail(Booking $booking, \App\Models\BookingEmail $email)
    {
        abort_unless($email->booking_id === $booking->id, 404);
        return response($email->html)->header('Content-Security-Policy', "default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline'");
    }

    private function mailable(Booking $booking, string $kind, string $subject, string $body, ?MailAccount $account = null, ?BookingPerson $recipient = null): BookingConfirmationMail
    {
        return new BookingConfirmationMail($booking, $subject, $body, self::EMAIL_HEADINGS[$kind], $account, $kind, $recipient);
    }

    /** Send one booking email and keep a copy (to, system Cc, subject, text and the HTML as sent). */
    private function sendBookingEmail(Booking $booking, string $kind, string $subject, string $body, ?int $accountId = null, ?BookingPerson $person = null, ?string $postedCc = null): \App\Models\BookingEmail
    {
        $to = $person?->email ?: $booking->guest_email;   // the stored address, never one typed in the form
        $booking->loadMissing('room');
        // Staff send from their own account (else the default); a super admin may pick any active account.
        $account = MailAccount::resolveFor(auth()->user(), $accountId);
        $mailable = $this->mailable($booking, $kind, $subject, $body, $account, $person);
        $html = $mailable->render();

        // Staff always get the system Cc; a super admin may have changed it in the composer (App\Support\MailCc).
        $cc = \App\Support\MailCc::forSender(auth()->user(), $postedCc, $to);
        \App\Support\MailCc::sendingOwn(function () use ($account, $to, $cc, $mailable) {
            $pending = ($account ? $account->mailer() : Mail::mailer())->to($to);
            ($cc ? $pending->cc($cc) : $pending)->send($mailable);
        });

        $envelope = $mailable->envelope();
        return $booking->emails()->create([
            'user_id'      => auth()->id(),
            'kind'         => $kind,
            'from_address' => $envelope->from?->address ?: config('mail.from.address'),
            'to_address'   => $to,
            'cc'           => implode(', ', $cc) ?: null,
            'subject'      => $subject,
            'body'         => $body,
            'html'         => $html,
        ]);
    }

    /** Payment status and method, from the booking page. */
    /**
     * Mark the booking's payment refunded, or clear it (back to the status the payments give). Needs "Mark refunded".
     * Payments themselves are recorded with BookingPaymentController.
     */
    public function updatePayment(Request $request, Booking $booking)
    {
        $refunded = $request->validate(['refunded' => 'required|boolean'])['refunded'];
        if ($refunded) {
            $booking->update(['payment_status' => 'refunded']);
        } else {
            $booking->update(['payment_status' => 'pending']);
            $booking->refreshPaymentStatus();
        }

        return redirect()->to(route('admin.bookings.show', $booking) . '#payments')
            ->with('success', $refunded ? 'Marked refunded.' : 'Refund cleared.');
    }

    /**
     * Change the nightly rate (needs "Change room price"). On a single-person booking this is the person's rate;
     * with several people each person's rate is changed on their own line (bookings.people.price).
     */
    public function updatePrice(Request $request, Booking $booking)
    {
        $data = $request->validate(['price_per_night' => 'required|numeric|min:0|max:99999999']);
        $booking->assertNotInvoiced();
        if ($booking->hasSeveralPeople()) {
            return back()->with('error', 'This booking has several people: change the rate on each person\'s own line.');
        }
        $changed = app(BookingPeople::class)->changePrice($booking, $booking->primaryPerson(), (float) $data['price_per_night']);

        return back()->with('success', $changed ? 'Room price updated.' : 'Room price unchanged.');
    }

    /**
     * Mark the stay tax exempt (or switch it off). Needs the extra bookings.tax_exempt. Only for a company with complete
     * details and its exemption certificate uploaded; the tax is taken off the total (restored when switched off).
     */
    public function updateTaxExempt(Request $request, Booking $booking)
    {
        $data = $request->validate(['tax_exempt' => 'required|boolean']);
        $booking->assertNotInvoiced();
        $vat = \App\Models\Setting::vatLabel();

        if ($data['tax_exempt']) {
            if ($booking->tax_exempt) {
                return back()->with('success', "Already {$vat} exempt.");
            }
            if ($why = $booking->exemptionBlocker()) {
                return back()->with('error', $why);
            }
            $booking->update($booking->exempted());

            return back()->with('success', "Marked {$vat} exempt: the tax was taken off the total.");
        }
        if ($booking->tax_exempt) {
            $booking->update($booking->unexempted());
        }

        return back()->with('success', "{$vat} exemption removed.");
    }

    private const DATE_RULES = [
        'check_in'  => 'required|date',
        'check_out' => 'required|date|after:check_in',
    ];
    private const DATE_MESSAGES = ['check_out.after' => 'Check-out must be after check-in.'];

    /** Change check-in / check-out of a single-person booking (several people: use each person's own dates). */
    public function updateDates(Request $request, Booking $booking)
    {
        $data = $request->validate(self::DATE_RULES, self::DATE_MESSAGES);
        $booking->assertNotInvoiced();
        if ($booking->hasSeveralPeople()) {
            return back()->with('error', 'This booking has several people: change the dates of each person on their own line.');
        }

        $changed = app(BookingPeople::class)->changeDates($booking, $booking->primaryPerson(), $data['check_in'], $data['check_out']);

        return back()->with('success', $changed ? 'Stay dates updated.' : 'Stay dates unchanged.');
    }

    /** Route binding for {person} isn't scoped, so make sure it belongs to this booking. */
    private function ownPerson(Booking $booking, BookingPerson $person): BookingPerson
    {
        abort_unless($person->booking_id === $booking->id, 404);

        return $person;
    }

    /**
     * The pencil on a Payment-card line: room, check-in, check-out and rate of one person, saved together (JSON for the
     * inline editor, redirect otherwise). Each part needs its own permission: room → "Change a person's room",
     * dates → "Change stay dates", rate → "Change room price"; parts the user may not change must stay as they are.
     */
    public function personStay(Request $request, Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        $user = $request->user();
        $data = $request->validate([
            'room_id'         => ['required', \Illuminate\Validation\Rule::exists('rooms', 'id')->where('is_active', true)],
            'check_in'        => 'required|date',
            'check_out'       => 'required|date|after:check_in',
            'price_per_night' => 'required|numeric|min:0|max:99999999',
        ], self::DATE_MESSAGES);
        $data['check_in'] = \Illuminate\Support\Carbon::parse($data['check_in'])->toDateString();
        $data['check_out'] = \Illuminate\Support\Carbon::parse($data['check_out'])->toDateString();

        $denied = [];
        if ((int) $data['room_id'] !== (int) $person->room_id && !$user->canRoute('admin.bookings.people.room')) { $denied['room_id'] = 'You are not allowed to change a person\'s room.'; }
        if (($data['check_in'] !== $person->check_in->toDateString() || $data['check_out'] !== $person->check_out->toDateString()) && !$user->canRoute('admin.bookings.people.dates')) { $denied['check_in'] = 'You are not allowed to change stay dates.'; }
        if ((float) $data['price_per_night'] !== (float) $person->price_per_night && (int) $data['room_id'] === (int) $person->room_id && !$user->canRoute('admin.bookings.people.price')) { $denied['price_per_night'] = 'You are not allowed to change the room price.'; }
        // a new room brings its own rate: typing a different one still needs the price permission
        if ((int) $data['room_id'] !== (int) $person->room_id && !$user->canRoute('admin.bookings.people.price')
            && (float) $data['price_per_night'] !== (float) \App\Models\Room::whereKey($data['room_id'])->value('price_per_night')
            && (float) $data['price_per_night'] !== (float) $person->price_per_night) { $denied['price_per_night'] = 'You are not allowed to change the room price.'; }
        if ($denied) {
            throw \Illuminate\Validation\ValidationException::withMessages($denied);
        }

        $done = app(BookingPeople::class)->changeStay($booking, $person, $data);
        $msg = $done ? 'Stay updated (' . implode(', ', $done) . ').' : 'Nothing changed.';
        if ($request->expectsJson()) {
            session()->flash('success', $msg);

            return response()->json(['ok' => true, 'message' => $msg, 'changed' => $done]);
        }

        return back()->with('success', $msg);
    }

    /** One person's check-in / check-out, from the date tiles on the booking page (saved as soon as a date is picked). */
    public function personDates(Request $request, Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        // Check-in moved on or past check-out: check-out follows, keeping the length of the stay.
        $in = strtotime((string) $request->input('check_in')); $out = strtotime((string) $request->input('check_out'));
        if ($in && $out && $in >= $out && $request->input('check_in') !== $person->check_in->toDateString()) {
            $request->merge(['check_out' => \Illuminate\Support\Carbon::parse($request->input('check_in'))->addDays(max(1, (int) $person->nights))->toDateString()]);
        }
        $data = $request->validate(self::DATE_RULES, self::DATE_MESSAGES);
        $changed = app(BookingPeople::class)->changeDates($booking, $person, $data['check_in'], $data['check_out']);

        return back()->with('success', $changed ? 'Stay dates updated.' : 'Stay dates unchanged.');
    }

    /** Move one person to another room (needs "Change a person's room"): availability checked, rate reset to the new room's unless typed. */
    public function personRoom(Request $request, Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        $data = $request->validate([
            'room_id'         => ['required', \Illuminate\Validation\Rule::exists('rooms', 'id')->where('is_active', true)],
            'price_per_night' => 'nullable|numeric|min:0|max:99999999',
        ]);
        $changed = app(BookingPeople::class)->changeRoom($booking, $person, (int) $data['room_id'], $data['price_per_night'] ?? null);

        return back()->with('success', $changed ? 'Room changed.' : 'Room unchanged.');
    }

    public function personPrice(Request $request, Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        $data = $request->validate(['price_per_night' => 'required|numeric|min:0|max:99999999']);
        $changed = app(BookingPeople::class)->changePrice($booking, $person, (float) $data['price_per_night']);

        return back()->with('success', $changed ? 'Rate updated.' : 'Rate unchanged.');
    }

    /** Add another person (own contact details, room and dates) to the booking. */
    public function personStore(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:120', 'last_name' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:190', 'phone' => 'nullable|string|max:60',
            'room_id' => ['required', \Illuminate\Validation\Rule::exists('rooms', 'id')->where('is_active', true)],
            'check_in' => 'required|date', 'check_out' => 'required|date|after:check_in',
            'price_per_night' => 'nullable|numeric|min:0|max:99999999',
            'adults' => 'nullable|integer|min:1|max:20', 'children' => 'nullable|integer|min:0|max:20',
        ], self::DATE_MESSAGES);
        $person = app(BookingPeople::class)->add($booking, $data);

        return redirect()->to(route('admin.bookings.show', $booking) . '#guests')->with('success', $person->full_name . ' added to the booking.');
    }

    /** Name, email, phone and head-count of one person. */
    public function personUpdate(Request $request, Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        // A blank contact field keeps the stored value for staff who can't see contact details.
        \App\Support\Contact::keep($request, $person, ['email', 'phone']);
        $data = $request->validate([
            'first_name' => 'required|string|max:120', 'last_name' => 'nullable|string|max:120',
            'email' => ($person->is_primary ? 'required' : 'nullable') . '|email|max:190', 'phone' => 'nullable|string|max:60',
            'adults' => 'nullable|integer|min:1|max:20', 'children' => 'nullable|integer|min:0|max:20',
        ]);
        $data['last_name'] = $data['last_name'] ?? '';
        $data['adults'] = (int) ($data['adults'] ?? $person->adults);
        $data['children'] = (int) ($data['children'] ?? $person->children);
        app(BookingPeople::class)->updateDetails($booking, $person, $data);

        return redirect()->to(route('admin.bookings.show', $booking) . '#guests')->with('success', 'Details saved.');
    }

    public function personPrimary(Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        if (!$person->email) {
            return back()->with('error', $person->full_name . ' has no email address: add one before making them the primary contact.');
        }
        $booking->makePrimary($person);

        return redirect()->to(route('admin.bookings.show', $booking) . '#guests')->with('success', $person->full_name . ' is now the primary contact.');
    }

    /** Check one person in (needs the same permission as changing the status). */
    public function personCheckIn(Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        app(BookingPeople::class)->checkIn($booking, $person);

        return redirect()->to(route('admin.bookings.show', $booking) . '#guests')->with('success', $person->full_name . ' checked in.');
    }

    /** Check one person out; when they were the last one in, the stay is complete and the review prompt opens. */
    public function personCheckOut(Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        $completed = app(BookingPeople::class)->checkOut($booking, $person);
        $redirect = redirect()->to(route('admin.bookings.show', $booking) . '#guests')
            ->with('success', $person->full_name . ' checked out.' . ($completed ? ' Everyone is out: the stay is complete.' : ''));

        return $completed ? $redirect->with('open_complete_modal', true) : $redirect;
    }

    public function checkInAll(Booking $booking)
    {
        [$n] = app(BookingPeople::class)->checkInAll($booking);

        return back()->with('success', $n === 1 ? '1 person checked in.' : "{$n} people checked in.");
    }

    public function checkOutAll(Booking $booking)
    {
        [$n, $completed] = app(BookingPeople::class)->checkOutAll($booking);
        $redirect = back()->with('success', ($n === 1 ? '1 person checked out.' : "{$n} people checked out.") . ($completed ? ' The stay is complete.' : ''));

        return $completed ? $redirect->with('open_complete_modal', true) : $redirect;
    }

    public function personDestroy(Booking $booking, BookingPerson $person)
    {
        $this->ownPerson($booking, $person);
        app(BookingPeople::class)->remove($booking, $person);

        return redirect()->to(route('admin.bookings.show', $booking) . '#guests')->with('success', $person->full_name . ' removed from the booking.');
    }

    public function destroy(Booking $booking)
    {
        $booking->assertNotInvoiced();
        $booking->assertNoPayments();
        $booking->delete();
        return redirect()->route('admin.bookings.index')->with('success', 'Booking deleted');
    }

    /** CSV of the bookings matching the current list filters (needs "Export CSV"). */
    public function export(Request $request)
    {
        $bookings = $this->filtered($request)->with(['room:id,name', 'people.room:id,name', 'company' => fn ($q) => $q->withTrashed()->select('id', 'name')])->orderByDesc('check_in')->get();
        $name = 'bookings-' . now()->format('Y-m-d') . '.csv';

        $user = $request->user(); // emails / phones masked unless they may see contacts

        return response()->streamDownload(function () use ($bookings, $user) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Booking Reference', 'Guest Name (primary)', 'Company', 'Email', 'Phone', 'Room', 'Check-in', 'Check-out', 'Nights', 'Adults', 'Children', 'Total Amount', 'Status', 'Payment Status', 'Source', 'Created']);
            foreach ($bookings as $b) {
                fputcsv($out, [
                    $b->booking_reference, trim($b->guest_first_name . ' ' . $b->guest_last_name), $b->company->name ?? '', \App\Support\Contact::email($b->guest_email, $user), \App\Support\Contact::phone($b->guest_phone, $user),
                    $b->roomsLabel(false), $b->check_in?->format('Y-m-d'), $b->check_out?->format('Y-m-d'), $b->nights, $b->adults, $b->children,
                    $b->total_amount, Booking::STATUSES[$b->status] ?? $b->status, $b->payment_status, $b->source, $b->created_at?->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request)
    {
        $rooms = \App\Models\Room::active()->with('roomType')->orderBy('name')->get();
        $date  = $request->get('date', today()->format('Y-m-d'));
        return view('admin.bookings.create', compact('rooms', 'date'));
    }

    public function store(Request $request)
    {
        // The primary contact is the flat fields (room, dates, guest_*); other people come as people[n][...].
        $others = array_values(array_filter((array) $request->input('people', []), fn ($p) => is_array($p) && array_filter(Arr::only($p, ['first_name', 'last_name', 'email', 'phone']), 'filled')));
        $request->merge(['people' => $others]);

        $rules = [
            'room_id'          => ['required', Rule::exists('rooms', 'id')->where('is_active', true)],
            'guest_first_name' => 'required|string',
            'guest_last_name'  => 'required|string',
            'guest_email'      => 'required|email',
            'guest_phone'      => 'required|string',
            'check_in'         => 'required|date',
            'check_out'        => 'required|date|after:check_in',
            'adults'           => 'required|integer|min:1',
            'children'         => 'nullable|integer|min:0',
            'status'           => 'required|in:pending,confirmed,checked_in',
            'company_id'       => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'tax_exempt'       => 'nullable|boolean',
            'special_requests' => 'nullable|string',
            'internal_notes'   => 'nullable|string',
            'people'           => 'array|max:30',
        ];
        foreach (array_keys($others) as $i) {
            $rules += [
                "people.$i.first_name"      => 'required|string|max:120',
                "people.$i.last_name"       => 'nullable|string|max:120',
                "people.$i.email"           => 'nullable|email|max:190',
                "people.$i.phone"           => 'nullable|string|max:60',
                "people.$i.room_id"         => ['required', Rule::exists('rooms', 'id')->where('is_active', true)],
                "people.$i.check_in"        => 'required|date',
                "people.$i.check_out"       => "required|date|after:people.$i.check_in",
                "people.$i.price_per_night" => 'nullable|numeric|min:0|max:99999999',
                "people.$i.adults"          => 'nullable|integer|min:1|max:20',
                "people.$i.children"        => 'nullable|integer|min:0|max:20',
            ];
        }
        $request->validate($rules, [
            'people.*.first_name.required' => 'Enter the name of each person you add.',
            'people.*.room_id.required'    => 'Choose a room for each person you add.',
            'people.*.check_out.after'     => 'Check-out must be after check-in (person you added).',
        ]);

        // Tax exempt: needs the extra, and a company with complete details and its certificate uploaded.
        $exempt = $request->boolean('tax_exempt');
        if ($exempt) {
            abort_unless($request->user()->canRoute('admin.bookings.tax-exempt'), 403, 'You cannot mark stays tax exempt.');
            $company = $request->company_id ? \App\Models\Company::find($request->company_id) : null;
            $why = $company ? $company->taxExemptionBlocker() : 'Choose the company first: only companies can be tax exempt.';
            if ($why) {
                throw \Illuminate\Validation\ValidationException::withMessages(['tax_exempt' => $why]);
            }
        }

        $booking = DB::transaction(function () use ($request, $others, $exempt) {
            $service = app(BookingPeople::class);
            $room = \App\Models\Room::findOrFail($request->room_id);

            // Created empty (amounts come from the people), then each person is added and the summary rewritten.
            $booking = new Booking([
                'room_id'          => $room->id,
                'guest_first_name' => $request->guest_first_name,
                'guest_last_name'  => $request->guest_last_name,
                'guest_email'      => $request->guest_email,
                'guest_phone'      => $request->guest_phone,
                'check_in'         => $request->check_in,
                'check_out'        => $request->check_out,
                'nights'           => 0,
                'adults'           => $request->adults,
                'children'         => $request->children ?? 0,
                'price_per_night'  => $room->price_per_night,
                'subtotal'         => 0,
                'tax_amount'       => 0,
                'total_amount'     => 0,
                'status'           => $request->status,
                'payment_status'   => 'pending', // payments are recorded on the booking page, with their details and proof
                'company_id'       => $request->company_id,
                'special_requests' => $request->special_requests,
                'internal_notes'   => $request->internal_notes,
                'source'           => 'admin',
            ]);
            $booking->skipDefaultPerson = true;
            $booking->skipAlert = true;
            $booking->save();

            $service->add($booking, [
                'first_name' => $request->guest_first_name, 'last_name' => $request->guest_last_name,
                'email' => $request->guest_email, 'phone' => $request->guest_phone,
                'room_id' => $room->id, 'check_in' => $request->check_in, 'check_out' => $request->check_out,
                'adults' => $request->adults, 'children' => $request->children ?? 0,
            ], true);
            foreach ($others as $p) {
                $service->add($booking, $p + ['adults' => 1, 'children' => 0]);
            }

            if ($request->status === 'checked_in') {
                $booking->applyStatusToPeople('checked_in'); // created as "checked in": everyone is in
            }
            if ($exempt) {
                $booking->refresh()->fill($booking->exempted())->save(); // no tax (an inclusive room price has it taken out)
            }
            $booking->skipAlert = false;

            return $booking;
        });

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Booking created successfully.');
    }
}
