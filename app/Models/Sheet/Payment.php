<?php

namespace App\Models\Sheet;

use App\Models\BookingPayment;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Money received. Spread over stays through allocations: one stay, or a company settling many at once. */
class Payment extends Model
{
    protected $table = 'cs_payments';
    protected $guarded = ['id'];

    public array $historyHidden = ['proof_public_id', 'proof_resource_type', 'proof_format', 'proof_bytes'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2', 'details' => 'array'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Who recorded it in the app (nobody for what the Google Sheet brought in: see from_sheet). */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /** The collated invoice this payment was recorded against, if any. */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Invoice::class)->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_id');
    }

    /** Method key => label, the same methods as booking payments. */
    public static function methods(): array
    {
        return collect(BookingPayment::METHODS)->map(fn ($m) => $m['label'] ?? $m)->all();
    }

    /** The refund this negative payment carries (money paid back), if it is one. */
    public function refund(): HasOne
    {
        return $this->hasOne(Refund::class, 'payment_id');
    }

    public function isRefund(): bool
    {
        return (float) $this->amount < 0;
    }

    public function hasProof(): bool
    {
        return !empty($this->proof_public_id);
    }

    public function methodLabel(): string
    {
        return self::methods()[$this->method] ?? ucfirst(str_replace('_', ' ', (string) $this->method));
    }
}
