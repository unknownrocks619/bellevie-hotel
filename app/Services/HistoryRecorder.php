<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the admin "History" trail.
 *
 * While an admin write request runs (RecordHistory middleware), every Eloquent
 * create / update / delete is collected with its before → after values. When the
 * request succeeds, one ActivityLog row is written describing the action, its main
 * record, and all the field changes it caused.
 */
class HistoryRecorder
{
    /** Models never recorded (tracking data or the log itself). */
    private const IGNORED_MODELS = [
        \App\Models\ActivityLog::class,
        \App\Models\VisitorSession::class,
        \App\Models\PageView::class,
        \App\Models\UserPreference::class,
        \App\Models\BookingAlert::class,
        \App\Models\InvMovement::class, // the stock entry is recorded instead
        \App\Models\Sheet\DayCloseLine::class,     // the close is recorded instead
        \App\Models\Sheet\DayCloseRevision::class,  // the close page keeps its own revision list
        \App\Models\InvBalance::class,
        \App\Models\UserDevice::class, // device requests / decisions are logged explicitly (UsernameLogin::log)
    ];

    /** Fields never shown in history. */
    private const IGNORED_FIELDS = ['created_at', 'updated_at', 'remember_token', 'last_login_at'];

    /** Field names whose values are hidden (shown as "••••" when they change). */
    private const SECRET_PATTERN = '/password|secret|token|api_key|apikey|private_key/i';

    /** Engineering's history is read by people without its "See costs" tick, so it keeps no money (a fitting writes a stock entry too). */
    private const ENGINEERING_MONEY = ['price', 'currency', 'cost', 'unit_cost', 'amount', 'total_value'];

    /** Wording for route actions; anything else becomes a headline of the route segment. */
    private const VERBS = [
        'store' => 'Created', 'update' => 'Updated', 'destroy' => 'Deleted', 'bulkDestroy' => 'Bulk deleted',
        'status' => 'Changed status of', 'toggle' => 'Toggled', 'toggle-status' => 'Toggled', 'reorder' => 'Reordered',
        'note' => 'Added a note to', 'activity' => 'Logged activity on', 'assign' => 'Reassigned',
        'export' => 'Exported', 'reset-password' => 'Reset password for', 'password' => 'Changed password for',
        'send-confirmation-email' => 'Sent confirmation email for', 'send-complete-email' => 'Sent thank-you email for',
        'apply' => 'Applied suggested price to', 'reset' => 'Reset price of', 'clear-cooldown' => 'Cleared price cooldown of',
        'save' => 'Saved', 'import' => 'Imported into', 'quick-update' => 'Updated',
    ];

    /** Wording for specific routes (wins over VERBS). */
    private const ROUTE_VERBS = [
        'admin.sheet-shifts.store'          => 'Closed',
        'admin.sheet-shifts.destroy'        => 'Undid',
        'admin.leads.emails.store'          => 'Emailed',
        'admin.leads.proformas.store'       => 'Generated a proforma for',
        'admin.leads.proformas.destroy'     => 'Deleted a proforma of',
        'admin.leads.requirements.amend'    => 'Started a new requirement version for',
        'admin.bookings.payment'            => 'Updated the payment of',
        'admin.bookings.dates'              => 'Changed the stay dates of',
        'admin.bookings.price'              => 'Changed the room price of',
        'admin.bookings.people.store'       => 'Added a person to',
        'admin.bookings.people.update'      => 'Updated a person on',
        'admin.bookings.people.dates'       => 'Changed a person\'s stay dates on',
        'admin.bookings.people.room'        => 'Changed a person\'s room on',
        'admin.bookings.notes'              => 'Edited the notes of',
        'admin.bookings.people.stay'        => 'Changed a person\'s stay on',
        'admin.bookings.people.price'       => 'Changed a person\'s rate on',
        'admin.bookings.people.primary'     => 'Changed the primary contact of',
        'admin.bookings.people.check-in'    => 'Checked in a person on',
        'admin.bookings.people.check-out'   => 'Checked out a person on',
        'admin.bookings.check-in-all'       => 'Checked in everyone on',
        'admin.bookings.check-out-all'      => 'Checked out everyone on',
        'admin.bookings.people.destroy'     => 'Removed a person from',
        'admin.bookings.invoice.store'      => 'Generated an invoice for',
        'admin.bookings.invoice.destroy'    => 'Deleted the invoice of',
        'admin.sheet.stays.checkout-details' => 'Corrected the dates, days and total of',
        'admin.sheet.charges.store'         => 'Added a charge to',
        'admin.sheet.charges.destroy'       => 'Removed a charge from',
        'admin.sheet.payments.store'        => 'Recorded a payment on',
        'admin.sheet.payments.destroy'      => 'Removed a payment from',
        'admin.sheet.factures.store'        => 'Added a facture to',
        'admin.sheet.factures.destroy'      => 'Removed a facture from',
        'admin.sheet.stays.people.store'    => 'Added a person to',
        'admin.sheet.stays.people.update'   => 'Updated a person on',
        'admin.sheet.stays.people.destroy'  => 'Removed a person from',
        'admin.sheet.stays.check-in'        => 'Checked in',
        'admin.sheet.stays.check-out'       => 'Checked out',
        'admin.sheet.stays.reopen'          => 'Reopened',
        'admin.sheet.stays.move'            => 'Moved',
        'admin.sheet.stays.send-to-sheet'   => 'Sent to the Google Sheet the row of',
        'admin.sheet.handover.store'        => 'Printed',   // "Printed handover “Building One, 12 rooms, 20 pax”"
        'admin.sheet.handover.reprint'      => 'Reprinted', // the saved page printed again
        'admin.sheet.door-cards.readers.revoke' => 'Revoked',  // "Revoked door device “Front desk PC”"
        'admin.sheet.door-cards.doors.update'   => 'Matched',  // "Matched door ... to a room"
        'admin.sheet.door-cards.readers.start'  => 'Started the integration of',   // "Started the integration of door device “Front desk PC”"
        'admin.sheet.door-cards.doors.confirm'  => 'Confirmed the match of',       // "Confirmed the match of door 4002"
        'admin.sheet.door-cards.doors.confirm-all' => 'Confirmed the suggested door matches',
        'admin.sheet.door-cards.live'           => 'Changed whether Door cards are live',
        'admin.sheet.door-cards.settings'       => 'Saved the Door cards settings',
        'admin.disparities.resolve'         => 'Resolved the invoice difference of',
        'admin.disparities.reject'          => 'Rejected the invoice of',
        'admin.settings.mail-accounts.test' => 'Sent a test email from',
        'admin.documents.send'              => 'Sent for signature',
        'admin.documents.restore'           => 'Restored',
        'admin.documents.versions.store'    => 'Uploaded a new PDF version of',
        'admin.documents.fields'            => 'Changed the signature boxes of',
        'admin.documents.record'            => 'Recorded the signed copy of',
        'admin.documents.requests.cancel'   => 'Cancelled a signing request of',
    ];

    /** Write routes that change nothing (previews) and are never recorded. */
    private const NOT_RECORDED_ROUTES = ['admin.leads.emails.preview', 'admin.bookings.email-preview', 'admin.invoices.email-preview', 'admin.documents.preview', 'admin.sheet-setup.data.sync.test', 'admin.sheet.views.store', 'admin.sheet.views.destroy', 'admin.sheet.preferences.update', 'admin.sheet.door-cards.readers.token-done',
        // two-factor actions write their own entry (App\Services\TwoFactor::log)
        'admin.profile.two-factor.forget', 'admin.profile.two-factor.codes', 'admin.profile.two-factor.reset', 'admin.staff.two-factor-reset',
        // username sign-in actions write their own entry (App\Services\UsernameLogin::log)
        'admin.staff.login-code.show', 'admin.staff.login-code.regenerate', 'admin.staff.unblock', 'admin.staff.devices.revoke', 'admin.staff.devices.revoke-all',
        'admin.device-approvals.approve', 'admin.device-approvals.reject',
        // reading a file for the bulk upload preview changes nothing
        'admin.bulk-upload.read'];

    /** GET routes that still count as an action worth recording. */
    public const RECORDED_GET_ROUTES = ['admin.bookings.export'];

    /** Set while the Google Sheet sync runs: its changes have their own history (cs_sync_changes), not the admin's. */
    public static bool $paused = false;

    private bool $active = false;
    private array $changes = [];
    private ?Model $firstCreated = null;
    private ?string $described = null;
    private ?Model $subjectOverride = null;

    public function start(): void
    {
        $this->active = true;
        $this->changes = [];
        $this->firstCreated = null;
        $this->described = null;
        $this->subjectOverride = null;
    }

    /**
     * The record this request's History entry is about, when it is not the first model in the URL: removing a charge is about the
     * guest's stay (so it shows in that stay's history), a merge is about the record that remains (the other one is gone).
     */
    public function subjectAs(Model $subject): void
    {
        $this->subjectOverride = $subject;
    }

    /** Words for this request's History entry when "Move stay “Name”" does not say what happened (a merge of two records). */
    public function describeAs(string $text): void
    {
        $this->described = $text;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /** Called for every eloquent.created / updated / deleted event. */
    public function capture(string $event, Model $model): void
    {
        if (!$this->active || self::$paused || in_array($model::class, self::IGNORED_MODELS, true)) {
            return;
        }

        $fields = [];
        $hidden = property_exists($model, 'historyHidden') ? $model->historyHidden : [];
        if ($event === 'updated') {
            $raw = $model->getAttributes();
            foreach (array_keys($model->getChanges()) as $field) {
                if (in_array($field, self::IGNORED_FIELDS, true) || in_array($field, $hidden, true)) {
                    continue;
                }
                $fields[$field] = [$this->clean($field, $model->getRawOriginal($field), $model), $this->clean($field, $raw[$field] ?? null, $model)];
            }
            if (!$fields) {
                return;
            }
        } elseif ($event === 'created') {
            foreach ($model->getAttributes() as $field => $value) {
                if (!in_array($field, self::IGNORED_FIELDS, true) && !in_array($field, $hidden, true) && $field !== $model->getKeyName() && $value !== null && $value !== '') {
                    $fields[$field] = [null, $this->clean($field, $value, $model)];
                }
            }
            $this->firstCreated ??= $model;
        }

        $this->changes[] = [
            'model' => Str::headline(class_basename($model)),
            'id'    => $model->getKey(),
            'label' => $this->label($model),
            'event' => $event,
            'fields' => $fields,
            'link'  => $event !== 'deleted' && method_exists($model, 'historyLink') ? $model->historyLink() : null,
        ];

        // Keep one request from writing a huge row (e.g. bulk imports).
        if (count($this->changes) > 200) {
            array_pop($this->changes);
        }
    }

    /** Write the history row for a finished admin request. */
    public function finish(Request $request, Response $response): void
    {
        if (!$this->active) {
            return;
        }
        $this->active = false;

        $session = $request->hasSession() ? $request->session() : null;
        $failed = $response->getStatusCode() >= 400
            || in_array((string) optional($request->route())->getName(), self::NOT_RECORDED_ROUTES, true)
            || ($session && !$this->changes && ($session->has('errors') || $session->has('error') || $session->has('email_error')));
        if ($failed) {
            return;
        }

        $route   = (string) optional($request->route())->getName();
        $segment = substr($route, strrpos($route, '.') + 1);
        [$module, $action] = $this->resolveModule($route);
        $subject = $this->subject($request);
        if ($module === 'engineering') {
            $money = array_flip(self::ENGINEERING_MONEY);
            $this->changes = array_map(fn (array $c) => array_replace($c, ['fields' => array_diff_key($c['fields'], $money)]), $this->changes);
        }

        $verb  = self::ROUTE_VERBS[$route] ?? self::VERBS[$segment] ?? Str::headline($segment);
        $what  = $subject ? $this->label($subject) : null;
        $type  = $subject ? Str::lower(Str::headline(class_basename($subject))) : null;
        $description = $this->described ?? trim($verb . ' ' . ($what ? "{$type} “{$what}”" : Str::lower(ActivityLog::moduleLabel($module))));
        $this->described = null;
        $this->subjectOverride = null;

        $this->write([
            'module'        => $module,
            'action'        => $action,
            'event'         => $segment,
            'description'   => Str::limit($description, 250),
            'subject_type'  => $subject ? $subject::class : null,
            'subject_id'    => $subject?->getKey(),
            'subject_label' => $what ? Str::limit($what, 250) : null,
            'changes'       => $this->changes ?: null,
            'route'         => $route,
            'method'        => $request->method(),
            'url'           => Str::limit($request->fullUrl(), 495),
        ], $request);
    }

    /** Record something that does not go through the middleware (login, logout). */
    /** $actorName: who did it when it isn't a signed-in user (e.g. "Signer · name@company.com" on the public signing page). */
    public function log(string $module, string $action, string $event, string $description, ?Request $request = null, ?Model $subject = null, ?string $actorName = null): void
    {
        $this->write([
            'module'        => $module,
            'action'        => $action,
            'event'         => $event,
            'description'   => Str::limit($description, 250),
            'subject_type'  => $subject ? $subject::class : null,
            'subject_id'    => $subject?->getKey(),
            'subject_label' => $subject ? $this->label($subject) : null,
        ], $request ?? request(), $actorName);
    }

    private function write(array $row, Request $request, ?string $actorName = null): void
    {
        try {
            $user = $actorName === null ? $request->user() : null;
            ActivityLog::create($row + [
                'user_id'    => $user?->id,
                'user_name'  => $actorName ?? $user?->name,
                'ip'         => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250),
            ]);
        } catch (\Throwable $e) {
            report($e); // History must never break the action itself.
        }
    }

    /** [module key, action] for a route; routes outside the permission matrix get a history-only module. */
    private function resolveModule(string $route): array
    {
        if ($resolved = Permissions::forRoute($route)) {
            // Extra permissions (invoice_create, proforma_delete, assign…) are filed as create / delete / edit.
            [$module, $action] = $resolved;
            $module = Permissions::historyModule($module);   // the Lead status / Daily Sheet status rows of Settings keep their old History module
            if (!isset(ActivityLog::ACTIONS[$action])) {
                $action = str_ends_with($action, '_create') ? 'create' : (str_ends_with($action, '_delete') ? 'delete' : 'edit');
            }
            return [$module, $action];
        }
        $segment = substr($route, strrpos($route, '.') + 1);
        $action = match (true) {
            in_array($segment, ['store', 'create'], true) => 'create',
            in_array($segment, ['destroy', 'bulkDestroy'], true) => 'delete',
            default => 'edit',
        };
        $module = match (true) {
            str_starts_with($route, 'admin.staff.')   => 'staff',
            str_starts_with($route, 'admin.profile.') => 'profile',
            str_starts_with($route, 'admin.images.'), str_starts_with($route, 'admin.seo.') => 'media',
            default => 'other',
        };
        return [$module, $action];
    }

    /** The main record of the request: the first bound route model, else the first record created. */
    private function subject(Request $request): ?Model
    {
        if ($this->subjectOverride) {
            return $this->subjectOverride;
        }
        foreach ((array) optional($request->route())->parameters() as $param) {
            if ($param instanceof Model) {
                return $param;
            }
        }
        return $this->firstCreated;
    }

    /** A readable name for a record. */
    public function label(Model $model): string
    {
        foreach (['name', 'title', 'booking_reference', 'reference', 'number', 'guest_name', 'key', 'email', 'description'] as $attr) {
            $value = $model->getAttribute($attr);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return Str::limit(strip_tags((string) $value), 80);
            }
        }
        if ($model->getAttribute('first_name')) {
            return trim($model->getAttribute('first_name') . ' ' . $model->getAttribute('last_name'));
        }
        return Str::headline(class_basename($model)) . ' #' . $model->getKey();
    }

    private function clean(string $field, mixed $value, Model $model): mixed
    {
        // Setting rows store secrets in "value" — mask by their key instead.
        $name = $model instanceof \App\Models\Setting && $field === 'value' ? (string) $model->getAttribute('key') : $field;
        if (preg_match(self::SECRET_PATTERN, $name)) {
            return $value === null || $value === '' ? null : '••••';
        }
        if ($value !== null && $value !== '' && $model->hasCast($field, ['bool', 'boolean'])) {
            return (bool) $value ? 'Yes' : 'No';
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
        }
        if (is_string($value)) {
            $value = Str::limit(trim(strip_tags($value)), 300);
        }
        return $value;
    }
}
