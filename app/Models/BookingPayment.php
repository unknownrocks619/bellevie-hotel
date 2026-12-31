<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One payment towards a booking, or towards a lead that has no booking (lead_id; paid against its proforma). Several
 * payments add up (partial payments). Each method has its own
 * fields (METHODS), all kept in `details`; the main number, bank and holder are copied to their own columns for search
 * and lists. The proof (PDF / image) is a private Cloudinary asset (App\Services\PaymentProofs).
 */
class BookingPayment extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public array $historyHidden = ['proof_public_id', 'proof_resource_type', 'proof_format', 'proof_bytes'];

    /**
     * method => label, icon, fields (name => label, type text|date|bank|last4|textarea, required, column = which column also gets
     * the value). Whether the proof must be attached is not a property of the method: it is the person's permission
     * (User::mustAttachProof(), the "Require proof of payment" extra of the module).
     */
    public const METHODS = [
        'cash' => [
            'label' => 'Cash', 'icon' => 'bi-cash-stack',
            'hint' => 'The voucher or receipt given to the guest. A voucher number can be used only once.',
            'fields' => [
                'voucher_number' => ['label' => 'Voucher / receipt number', 'type' => 'text', 'required' => true, 'column' => 'reference', 'unique' => true],
            ],
        ],
        'cheque' => [
            'label' => 'Cheque', 'icon' => 'bi-journal-check',
            'hint' => 'Copy these from the cheque and attach a photo or scan of it.',
            'fields' => [
                'cheque_number' => ['label' => 'Cheque number', 'type' => 'text', 'required' => true, 'column' => 'reference'],
                'bank_name'     => ['label' => 'Bank name', 'type' => 'text', 'required' => true, 'column' => 'bank_name'],
                'account_owner' => ['label' => 'Account owner', 'type' => 'text', 'required' => true, 'column' => 'account_holder'],
                'cheque_date'   => ['label' => 'Cheque date', 'type' => 'date', 'required' => true],
            ],
        ],
        'card' => [
            'label' => 'Card', 'icon' => 'bi-credit-card',
            'hint' => 'From the card terminal slip.',
            'fields' => [
                'bank'      => ['label' => 'Bank', 'type' => 'bank', 'required' => true, 'column' => 'bank_name'],
                'auth_code' => ['label' => 'Authorisation code', 'type' => 'text', 'required' => true, 'column' => 'reference'],
                'last4'     => ['label' => 'Card last 4 digits', 'type' => 'last4', 'required' => false],
            ],
        ],
        'virtual_card' => [
            'label' => 'Virtual card', 'icon' => 'bi-phone',
            'hint' => 'From the payment confirmation.',
            'fields' => [
                'transaction_id'   => ['label' => 'Transaction ID', 'type' => 'text', 'required' => true, 'column' => 'reference'],
                'transaction_date' => ['label' => 'Transaction date', 'type' => 'date', 'required' => true],
                'card_holder'      => ['label' => 'Card holder name', 'type' => 'text', 'required' => true, 'column' => 'account_holder'],
            ],
        ],
        'bank_transfer' => [
            'label' => 'Bank transfer', 'icon' => 'bi-bank',
            'hint' => 'From the bank statement or the transfer slip the guest sent.',
            'fields' => [
                'received_into'      => ['label' => 'Received into (our account)', 'type' => 'bank', 'required' => true, 'column' => 'bank_name'],
                'sender_name'        => ['label' => 'Sender / account holder', 'type' => 'text', 'required' => true, 'column' => 'account_holder'],
                'sender_bank'        => ['label' => 'Sender bank', 'type' => 'text', 'required' => true],
                'transfer_reference' => ['label' => 'Transfer reference', 'type' => 'text', 'required' => true, 'column' => 'reference'],
                'transfer_date'      => ['label' => 'Transfer date', 'type' => 'date', 'required' => true],
            ],
        ],
        'other' => [
            'label' => 'Other', 'icon' => 'bi-three-dots',
            'hint' => 'Anything else, e.g. a gift voucher or a mobile money payment. Attach the document that shows it.',
            'fields' => [
                'reference' => ['label' => 'Reference', 'type' => 'text', 'required' => true, 'column' => 'reference'],
                'note'      => ['label' => 'What was it?', 'type' => 'textarea', 'required' => true],
            ],
        ],
    ];

    public const PROOF_MIMES = 'jpg,jpeg,png,webp,heic,pdf';
    public const PROOF_MAX_KB = 10240;

    protected function casts(): array
    {
        return [
            'amount'  => 'decimal:2',
            'paid_at' => 'date',
            'details' => 'array',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function historyLink(): ?string
    {
        return match (true) {
            (bool) $this->booking_id => route('admin.bookings.show', $this->booking_id) . '#payments',
            (bool) $this->lead_id    => route('admin.leads.show', $this->lead_id) . '#lead-payments',
            default                  => null,
        };
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method]['label'] ?? (Booking::PAYMENT_METHODS[$this->method] ?? \Illuminate\Support\Str::headline($this->method));
    }

    public function methodIcon(): string
    {
        return self::METHODS[$this->method]['icon'] ?? 'bi-wallet2';
    }

    /** [label => value] of the method's fields that were filled in, in form order. */
    public function detailRows(): array
    {
        $out = [];
        foreach (self::METHODS[$this->method]['fields'] ?? [] as $key => $f) {
            $v = $this->details[$key] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            $out[$f['label']] = $f['type'] === 'date' ? \Illuminate\Support\Carbon::parse($v)->format('d M Y') : ($f['type'] === 'last4' ? '•••• ' . $v : $v);
        }
        return $out;
    }

    /** Banks set up in Settings → Payments: [['name', 'account_name', 'account_number', 'swift'], …]. */
    public static function banks(): array
    {
        $list = json_decode((string) Setting::get('payment_banks', '[]'), true);

        return array_values(array_filter(is_array($list) ? $list : [], fn ($b) => is_array($b) && trim((string) ($b['name'] ?? '')) !== ''));
    }

    /** "Rawbank · 0012 3456" for the bank pickers. */
    public static function bankLabel(array $bank): string
    {
        return trim($bank['name'] . (!empty($bank['account_number']) ? ' · ' . $bank['account_number'] : ''));
    }

    /** Validation rules of one method (details.* fields, the proof and the common fields). `$proofRequired`: the person must attach the proof. */
    public static function rules(string $method, bool $proofRequired, ?Model $editing = null): array
    {
        $def = self::METHODS[$method] ?? null;
        if (!$def) {
            return [];
        }
        $banks = array_map(self::bankLabel(...), self::banks());
        $same = $editing && $editing->method === $method;
        // A payment brought in without any details (the old Google Sheet) can be corrected without making them up.
        $bare = $same && !array_filter((array) $editing->details);
        $rules = [];
        foreach ($def['fields'] as $key => $f) {
            $r = [$f['required'] && !$bare ? 'required' : 'nullable'];
            // a bank renamed or removed since can stay on the payment it is already on
            $allowed = $same && !empty($editing->details[$key]) ? [...$banks, $editing->details[$key]] : $banks;
            $r = match ($f['type']) {
                'date'     => [...$r, 'date', 'before_or_equal:' . today()->addDays(60)->toDateString()],
                'bank'     => [...$r, 'string', \Illuminate\Validation\Rule::in($allowed)],
                'last4'    => [...$r, 'digits:4'],
                'textarea' => [...$r, 'string', 'max:1000'],
                default    => [...$r, 'string', 'max:120'],
            };
            if (!empty($f['unique'])) {
                $r[] = self::uniqueReference($method, $editing);
            }
            $rules["details.$key"] = $r;
        }
        $rules['proof'] = [$proofRequired ? 'required' : 'nullable', 'file', 'mimes:' . self::PROOF_MIMES, 'max:' . self::PROOF_MAX_KB];

        return $rules;
    }

    /**
     * A field marked 'unique' (the cash voucher number) can't repeat on another payment of that method that isn't deleted,
     * case and outer spaces ignored. The message names the booking that already has it.
     */
    public static function uniqueReference(string $method, ?Model $editing = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($method, $editing) {
            $value = trim((string) $value);
            if ($value === '') {
                return;
            }
            // left as it was: nothing new to clash with (and the payment never clashes with itself below)
            if ($editing && $editing->method === $method && mb_strtolower(trim((string) $editing->reference)) === mb_strtolower($value)) {
                return;
            }
            $skip = fn (string $class) => $editing instanceof $class ? $editing->getKey() : 0;
            $taken = self::query()->with(['booking:id,booking_reference', 'lead:id,reference'])->where('method', $method)->whereKeyNot($skip(self::class))
                ->whereRaw('LOWER(TRIM(reference)) = ?', [mb_strtolower($value)])->first();
            if (!$taken && \App\Models\Sheet\Payment::where('method', $method)->whereKeyNot($skip(\App\Models\Sheet\Payment::class))->whereRaw('LOWER(TRIM(reference)) = ?', [mb_strtolower($value)])->exists()) {
                $fail('Voucher number ' . $value . ' is already used on the Client Sheet.');

                return;
            }
            if ($taken) {
                $on = $taken->booking ? ' on booking ' . $taken->booking->booking_reference : ($taken->lead ? ' on lead ' . $taken->lead->reference : '');
                $fail('Voucher number ' . $value . ' is already used' . $on . '.');
            }
        };
    }

    /** Readable names for validation messages ("details.cheque_number" → "cheque number"). */
    public static function attributeNames(string $method): array
    {
        $out = ['proof' => 'proof of payment'];
        foreach (self::METHODS[$method]['fields'] ?? [] as $key => $f) {
            $out["details.$key"] = mb_strtolower($f['label']);
        }
        return $out;
    }
}
