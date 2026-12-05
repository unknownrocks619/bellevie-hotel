<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever("setting.{$key}", function () use ($key, $default) {
            $setting = self::where('key', $key)->first();
            return $setting ? $setting->value : $default;
        });
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        self::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => $group]
        );
        Cache::forget("setting.{$key}");
    }

    public static function getGroup(string $group): array
    {
        return self::where('group', $group)->get()->mapWithKeys(fn($s) => [$s->key => $s->value])->toArray();
    }

    /** Tax name printed on proformas and quotes (Settings → Pricing). Empty means "VAT". */
    /** Hotel details printed on proformas and invoices. */
    public static function hotelProfile(): array
    {
        return [
            'name'    => static::get('hotel_name', 'Bellevie Hotel'),
            'address' => trim(static::get('hotel_address', '') . ', ' . static::get('hotel_city', ''), ', '),
            'phone'   => static::get('hotel_phone'),
            'email'   => static::get('hotel_email'),
            'pan'     => static::get('hotel_pan_number'),
            'logo'    => static::get('logo_url'),
            'bank'    => static::get('proforma_bank_details'),
        ];
    }

    public static function vatLabel(): string
    {
        return trim((string) static::get('vat_label', '')) ?: 'VAT';
    }
}
