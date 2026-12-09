<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\MailAccount;
use App\Models\EmailTemplate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                        ->orWhereRaw("CONCAT(guest_first_name, ' ', guest_last_name) like ?", ["%$s%"]);
                    \App\Support\Contact::orWhereEmail($q, 'guest_email', $s);
                    \App\Support\Contact::orWherePhone($q, 'guest_phone', $s);
                });
            })
            ->when($request->status && isset(Booking::STATUSES[$request->status]), fn ($q) => $q->where('status', $request->status))
            ->when($request->room, fn ($q, $v) => $q->where('room_id', $v))
            ->when($request->source, fn ($q, $v) => $q->where('source', $v))
            ->when($request->payment, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($request->company, fn ($q, $v) => $q->where('company_id', (int) $v))
            ->when($request->date_from, fn ($q, $v) => $q->whereDate('check_out', '>=', $v))   // stays overlapping the range
            ->when($request->date_to, fn ($q, $v) => $q->whereDate('check_in', '<=', $v));
    }

    public function index(Request $request)
    {
        $bookings = $this->filtered($request)->with(['room:id,name,room_number', 'emails:id,booking_id', 'invoice:id,booking_id,number', 'company' => fn ($q) => $q->withTrashed()->select('id', 'name', 'invoice_type', 'deleted_at')])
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

        $bookings = Booking::query()
            ->whereIn('status', $statuses)
            ->whereDate('check_in', '<=', $to)
            ->whereDate('check_out', '>', $from)
            ->when($type, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('room_type_id', $type)))
            ->with('room:id,name,room_number,room_type_id')
            ->orderBy('check_in')
            ->get();

        $rooms = \App\Models\Room::query()
            ->with('roomType:id,name')
            ->when($type, fn ($q) => $q->where('room_type_id', $type))
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $bookings->pluck('room_id')->unique()))
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'room_number', 'room_type_id', 'is_active']);

        // Month figures: nights inside the month, from stays that really happen.
        $days = $month->daysInMonth;
        $live = $bookings->whereNotIn('status', ['cancelled', 'no_show']);
        $nightsIn = function (Booking $b) use ($month, $monthEnd) {
            $a = $b->check_in->max($month);
            $z = $b->check_out->min($monthEnd->copy()->addDay());
            return max(0, (int) $a->diffInDays($z, false));
        };
        $sold = $live->sum($nightsIn);
        $activeRooms = max(1, $rooms->where('is_active', true)->count());
        $revenue = $live->sum(fn (Booking $b) => $b->nights > 0 ? (float) $b->total_amount / $b->nights * $nightsIn($b) : 0);
        $inMonth = fn ($date) => $date->between($month, $monthEnd);

        $summary = [
            'occupancy'  => round($sold / ($activeRooms * $days) * 100),
            'sold'       => $sold,
            'capacity'   => $activeRooms * $days,
            'arrivals'   => $live->filter(fn ($b) => $inMonth($b->check_in))->count(),
            'departures' => $live->filter(fn ($b) => $inMonth($b->check_out))->count(),
            'revenue'    => $revenue,
            'adr'        => $sold ? $revenue / $sold : 0,
        ];

        // Rooms occupied each night (for the occupancy strip / month cells).
        $occupied = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $occupied[$d->toDateString()] = 0;
        }
        foreach ($live as $b) {
            for ($d = $b->check_in->max($from)->copy(); $d->lt($b->check_out) && $d->lte($to); $d->addDay()) {
                $occupied[$d->toDateString()]++;
            }
        }

        return view('admin.bookings.calendar', [
            'mode'        => $mode,
            'month'       => $month,
            'from'        => $from,
            'to'          => $to,
            'bookings'    => $bookings,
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
        $booking->load(['room.roomType', 'guest', 'review', 'emails.user:id,name', 'invoice.creator:id,name', 'invoice.normaliseeUser:id,name', 'noShowUser:id,name',
            'company', 'queuedBy:id,name', 'payments.creator:id,name']);

        // Every invoice ever issued for it, its own and collated ones (deleted ones show in the timeline), and the super admin's open alerts.
        $invoices = \App\Models\Invoice::withTrashed()->where(fn ($q) => $q->where('booking_id', $booking->id)
                ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('invoice_booking')->where('booking_id', $booking->id)->select('invoice_id')))
            ->with(['creator:id,name', 'deleter:id,name', 'normaliseeUser:id,name'])->get();
        $deletedPayments = $booking->payments()->onlyTrashed()->with('deleter:id,name')->get();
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

        return view('admin.bookings.show', compact('booking', 'composers', 'otherStays', 'currency', 'invoices', 'alerts', 'noShowReasons', 'deletedPayments'));
    }

    /**
     * The email composer modal for one booking, loaded on demand (e.g. from the row menu on the bookings list).
     * Same modal as on the booking page. Route permission = sending (edit).
     */
    public function composer(Request $request, Booking $booking)
    {
        $kind = $request->query('kind') === 'thank_you' && $booking->isComplete() ? 'thank_you' : 'confirmation';
        $booking->loadMissing('room');
        return view('admin.bookings._email-composer', $this->composerData($booking, $kind) + ['booking' => $booking, 'backAfterSend' => true]);
    }

    /** Everything the composer partial needs for a booking and email kind (template text with shortcodes filled in). */
    private function composerData(Booking $booking, string $kind): array
    {
        $user = auth()->user();
        $accounts = ['mailAccounts' => MailAccount::choicesFor($user), 'mailAccount' => MailAccount::resolveFor($user)];
        $canTemplates = auth()->user()->canRoute('admin.email-templates.index');
        $tplLink = fn (string $text) => $canTemplates ? ' <a href="' . e(route('admin.email-templates.index')) . '" target="_blank">' . $text . '</a>.' : '';

        if ($kind === 'thank_you') {
            $tpl = EmailTemplate::where('key', 'booking_complete')->first();
            $mail = $tpl ? $tpl->renderForBooking($booking)
                : ['subject' => 'Thank you for staying with us', 'body' => "Dear [first_name],\n\nThank you for staying with us.\n\n[review_button]\n\n[review_qr]"];
            return [
                'modalId' => 'completeEmailModal', 'kind' => 'thank_you',
                'action'  => route('admin.bookings.send-complete-email', $booking),
                'title'   => 'Send Thank-You & Review Email', 'icon' => 'bi-envelope-heart',
                'subject' => $mail['subject'], 'body' => $mail['body'],
                'note'    => '<code>[review_button]</code> becomes a “Rate your stay” button and <code>[review_qr]</code> a QR code.' . $tplLink('Edit the default template'),
                'footerNote' => $booking->thank_you_sent_at ? 'Already sent ' . $booking->thank_you_sent_at->diffForHumans() : null,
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
        $mail = $tpl ? $tpl->renderForBooking($booking)
            : ['subject' => 'Your Booking is Confirmed — ' . $booking->booking_reference, 'body' => ''];
        return [
            'modalId' => 'emailConfirmationModal', 'kind' => 'confirmation',
            'action'  => route('admin.bookings.send-confirmation-email', $booking),
            'title'   => 'Send Booking Confirmation Email', 'icon' => 'bi-envelope-check',
            'subject' => $mail['subject'], 'body' => $mail['body'],
            'note'    => 'Edit the text before sending; the preview shows exactly what the guest receives.' . $tplLink('Manage the default template'),
            'footerNote' => null,
        ] + $accounts;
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

        $booking->update(['status' => $request->status]);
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
            $booking->update(['completed_at' => now()]);
            $booking->guest?->recalculateStats();
            $booking->logToLeads('stay', 'Stay completed — ' . $booking->booking_reference . ' (' . ($booking->room->name ?? 'room') . ', '
                . $booking->check_in?->format('d M') . ' – ' . $booking->check_out?->format('d M Y') . ')');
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
        if (in_array($booking->status, ['checked_out', 'no_show'], true)) {
            return back()->with('error', $booking->status === 'no_show' ? 'This booking is already a no-show.' : 'A completed stay can\'t be marked as a no-show.');
        }

        $reason = $data['reason'] === '__other' ? trim($data['reason_other']) : $data['reason'];
        $sendEmail = $request->boolean('send_email') && $booking->guest_email;

        $booking->update(['status' => 'no_show', 'no_show_reason' => $reason, 'no_show_at' => now(), 'no_show_by' => auth()->id()]);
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
        $data = $request->validate(['subject' => 'required|string|max:255', 'body' => 'required|string', 'mail_account_id' => 'nullable|integer']);

        try {
            $this->sendBookingEmail($booking, 'confirmation', $data['subject'], $data['body'], $data['mail_account_id'] ?? null);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'The email could not be sent: ' . $e->getMessage())->with('open_email_modal', true)->withInput();
        }

        return ($request->boolean('_back') ? back() : redirect()->to(route('admin.bookings.show', $booking) . '#booking-emails'))
            ->with('success', 'Confirmation email sent to ' . $booking->guest_email);
    }

    /**
     * Send the "thank you — please rate your stay" email ([review_button] /
     * [review_qr] become a button and a QR code image when sent).
     */
    public function sendCompleteEmail(Request $request, Booking $booking)
    {
        $data = $request->validate(['subject' => 'required|string|max:255', 'body' => 'required|string', 'mail_account_id' => 'nullable|integer']);

        try {
            $this->sendBookingEmail($booking, 'thank_you', $data['subject'], $data['body'], $data['mail_account_id'] ?? null);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'The email could not be sent: ' . $e->getMessage());
        }

        $booking->update(['thank_you_sent_at' => now()]);
        $booking->logToLeads('email', 'Thank-you & review request email sent to ' . $booking->guest_email . ' (' . $booking->booking_reference . ')');

        return ($request->boolean('_back') ? back() : redirect()->to(route('admin.bookings.show', $booking) . '#booking-emails'))
            ->with('success', 'Thank-you & review email sent to ' . $booking->guest_email);
    }

    /** Live preview for the email composers on the booking page (not recorded in History). */
    public function previewEmail(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'kind'    => ['required', \Illuminate\Validation\Rule::in(array_keys(self::EMAIL_HEADINGS))],
            'subject' => 'nullable|string|max:255',
            'body'    => 'nullable|string',
        ]);
        $booking->loadMissing('room');

        return response($this->mailable($booking, $data['kind'], $data['subject'] ?: '(no subject)', $data['body'] ?? '')->render());
    }

    /** The exact HTML of an email that was sent (shown in the viewer). */
    public function showEmail(Booking $booking, \App\Models\BookingEmail $email)
    {
        abort_unless($email->booking_id === $booking->id, 404);
        return response($email->html)->header('Content-Security-Policy', "default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline'");
    }

    private function mailable(Booking $booking, string $kind, string $subject, string $body, ?MailAccount $account = null): BookingConfirmationMail
    {
        return new BookingConfirmationMail($booking, $subject, $body, self::EMAIL_HEADINGS[$kind], $account, $kind);
    }

    /** Send one booking email and keep a copy (to, system Cc, subject, text and the HTML as sent). */
    private function sendBookingEmail(Booking $booking, string $kind, string $subject, string $body, ?int $accountId = null): \App\Models\BookingEmail
    {
        $booking->loadMissing('room');
        // Staff send from their own account (else the default); a super admin may pick any active account.
        $account = MailAccount::resolveFor(auth()->user(), $accountId);
        $mailable = $this->mailable($booking, $kind, $subject, $body, $account);
        $html = $mailable->render();

        // The system Cc is added by App\Support\MailCc.
        ($account ? $account->mailer() : Mail::mailer())->to($booking->guest_email)->send($mailable);

        $envelope = $mailable->envelope();
        return $booking->emails()->create([
            'user_id'      => auth()->id(),
            'kind'         => $kind,
            'from_address' => $envelope->from?->address ?: config('mail.from.address'),
            'to_address'   => $booking->guest_email,
            'cc'           => implode(', ', \App\Support\MailCc::current($booking->guest_email)) ?: null,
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

    /** Change the nightly rate of this booking (needs "Change room price"). Reported to the super admin. */
    public function updatePrice(Request $request, Booking $booking)
    {
        $data = $request->validate(['price_per_night' => 'required|numeric|min:0|max:99999999']);
        $booking->assertNotInvoiced();
        $booking->update($booking->repriced((float) $data['price_per_night']));

        return back()->with('success', $booking->wasChanged() ? 'Room price updated.' : 'Room price unchanged.');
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

    /** Change check-in / check-out: the room must be free, nights and amounts are recalculated. */
    public function updateDates(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'check_in'  => 'required|date',
            'check_out' => 'required|date|after:check_in',
        ], ['check_out.after' => 'Check-out must be after check-in.']);
        $booking->assertNotInvoiced();

        if ($booking->check_in->toDateString() === $data['check_in'] && $booking->check_out->toDateString() === $data['check_out']) {
            return back()->with('success', 'Stay dates unchanged.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $data) {
            // Locked so the room can't be booked for these nights at the same moment.
            \App\Models\Room::whereKey($booking->room_id)->lockForUpdate()->first();
            if (!in_array($booking->status, ['cancelled', 'no_show'], true)) {
                $clash = Booking::overlapping($data['check_in'], $data['check_out'])
                    ->where('room_id', $booking->room_id)->whereKeyNot($booking->id)->first();
                if ($clash) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'check_in' => "The room is not available: booking {$clash->booking_reference} has it {$clash->check_in->format('d M Y')} – {$clash->check_out->format('d M Y')}.",
                    ]);
                }
            }
            $booking->update($booking->restayed($data['check_in'], $data['check_out']));
        });
        $booking->guest?->recalculateStats();

        return back()->with('success', 'Stay dates updated.');
    }

    public function destroy(Booking $booking)
    {
        $booking->assertNotInvoiced();
        $booking->delete();
        return redirect()->route('admin.bookings.index')->with('success', 'Booking deleted');
    }

    /** CSV of the bookings matching the current list filters (needs "Export CSV"). */
    public function export(Request $request)
    {
        $bookings = $this->filtered($request)->with(['room:id,name', 'company' => fn ($q) => $q->withTrashed()->select('id', 'name')])->orderByDesc('check_in')->get();
        $name = 'bookings-' . now()->format('Y-m-d') . '.csv';

        $user = $request->user(); // emails / phones masked unless they may see contacts

        return response()->streamDownload(function () use ($bookings, $user) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Booking Reference', 'Guest Name', 'Company', 'Email', 'Phone', 'Room', 'Check-in', 'Check-out', 'Nights', 'Adults', 'Children', 'Total Amount', 'Status', 'Payment Status', 'Source', 'Created']);
            foreach ($bookings as $b) {
                fputcsv($out, [
                    $b->booking_reference, trim($b->guest_first_name . ' ' . $b->guest_last_name), $b->company->name ?? '', \App\Support\Contact::email($b->guest_email, $user), \App\Support\Contact::phone($b->guest_phone, $user),
                    $b->room->name ?? '', $b->check_in?->format('Y-m-d'), $b->check_out?->format('Y-m-d'), $b->nights, $b->adults, $b->children,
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
        $request->validate([
            'room_id'          => 'required|exists:rooms,id',
            'guest_first_name' => 'required|string',
            'guest_last_name'  => 'required|string',
            'guest_email'      => 'required|email',
            'guest_phone'      => 'required|string',
            'check_in'         => 'required|date',
            'check_out'        => 'required|date|after:check_in',
            'adults'           => 'required|integer|min:1',
            'children'         => 'nullable|integer|min:0',
            'status'           => 'required|in:pending,confirmed,checked_in',
            'company_id'       => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('companies', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'tax_exempt'       => 'nullable|boolean',
            'special_requests' => 'nullable|string',
            'internal_notes'   => 'nullable|string',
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

        $room   = \App\Models\Room::findOrFail($request->room_id);
        $nights = (int) \Carbon\Carbon::parse($request->check_in)->diffInDays($request->check_out);
        $subtotal = $nights * $room->price_per_night;

        // Find or create guest
        $guest = \App\Models\Guest::firstOrCreate(
            ['email' => $request->guest_email],
            [
                'first_name' => $request->guest_first_name,
                'last_name'  => $request->guest_last_name,
                'phone'      => $request->guest_phone,
            ]
        );

        $booking = new \App\Models\Booking([
            'room_id'          => $room->id,
            'guest_id'         => $guest->id,
            'guest_first_name' => $request->guest_first_name,
            'guest_last_name'  => $request->guest_last_name,
            'guest_email'      => $request->guest_email,
            'guest_phone'      => $request->guest_phone,
            'check_in'         => $request->check_in,
            'check_out'        => $request->check_out,
            'nights'           => $nights,
            'adults'           => $request->adults,
            'children'         => $request->children ?? 0,
            'price_per_night'  => $room->price_per_night,
            'subtotal'         => $subtotal,
            'tax_amount'       => 0,
            'total_amount'     => $subtotal,
            'status'           => $request->status,
            'payment_status'   => 'pending', // payments are recorded on the booking page, with their details and proof
            'company_id'       => $request->company_id,
            'special_requests' => $request->special_requests,
            'internal_notes'   => $request->internal_notes,
            'source'           => 'admin',
        ]);
        if ($exempt) {
            $booking->fill($booking->exempted()); // no tax (an inclusive room price has it taken out)
        }
        $booking->save();

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Booking created successfully.');
    }
}
