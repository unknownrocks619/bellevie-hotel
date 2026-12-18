<?php
namespace App\Models;

use App\Support\LeadStatusBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A stage of the lead pipeline (Settings → Statuses → Lead status). leads.status stores `key`, which is set when the status
 * is made and never changes, so renaming or recolouring a status never touches a lead.
 *
 * Confirmed ('won') and Lost ('lost') are the two outcomes: conversion to bookings, invoicing, spam checks and the Lead Report
 * depend on them, so they can be renamed and recoloured but not deleted, and they always stay last. Every other status is an
 * "open" stage that can be added, reordered and deleted.
 */
class LeadStatus extends Model
{
    protected $guarded = ['id'];

    /** Statuses that end a lead. Their keys are fixed. */
    public const OUTCOMES = ['won', 'lost'];

    protected function casts(): array
    {
        return ['optional' => 'boolean', 'probability' => 'integer', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::forget());
        static::deleted(fn () => self::forget());
    }

    // ── The ordered list, read once per request ─────────────────

    public static function book(): LeadStatusBook
    {
        return app(LeadStatusBook::class);
    }

    /** Drop the list read in this request (after anything changes). */
    public static function forget(): void
    {
        app()->forgetInstance(LeadStatusBook::class);
    }

    public function triggers(): HasMany
    {
        return $this->hasMany(LeadStatusTrigger::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'status', 'key')->withTrashed();
    }

    // ── What a status is ────────────────────────────────────────

    public function isOutcome(): bool
    {
        return in_array($this->key, self::OUTCOMES, true);
    }

    public function isOpen(): bool
    {
        return !$this->isOutcome();
    }

    /** Text / dot colour of the pill: the picked colour, darkened when it is too light to read on its tint. */
    public function getFgAttribute(): string
    {
        return self::readable($this->color);
    }

    /** ['bg' => soft background, 'fg' => text colour]: what the admin screens put in a pill. */
    public function getPillAttribute(): array
    {
        return ['bg' => $this->tint, 'fg' => $this->fg];
    }

    // ── Colours ─────────────────────────────────────────────────

    /** The soft background that goes with a colour: the colour at 8% on white. */
    public static function tintFor(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);

        return sprintf('#%02X%02X%02X', ...array_map(fn ($c) => (int) round(255 - (255 - $c) * 0.08), [$r, $g, $b]));
    }

    /** A colour that reads on a light tint: light colours are mixed with black until they do. */
    public static function readable(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);
        $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
        if ($lum <= 0.5) {
            return strtoupper($hex);
        }

        return sprintf('#%02X%02X%02X', ...array_map(fn ($c) => (int) round($c * 0.55), [$r, $g, $b]));
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    // ── Keys ────────────────────────────────────────────────────

    /** A unique key (max 20 letters, digits and underscores) for a new status, made from its name. */
    public static function keyFor(string $name): string
    {
        $base = Str::of(Str::ascii($name))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(16, '')->toString() ?: 'status';
        $key = $base;
        for ($i = 2; self::where('key', $key)->exists() || in_array($key, ['spam', 'open', 'mine', 'attention', 'conference', 'all'], true); $i++) {
            $key = Str::limit($base, 20 - strlen((string) $i) - 1, '') . '_' . $i;
        }

        return $key;
    }

    /** Number the statuses 1..n: the open ones in their order, then Confirmed, then Lost. */
    public static function renumber(?array $openKeysInOrder = null): void
    {
        $open = self::query()->whereNotIn('key', self::OUTCOMES)->orderBy('sort_order')->orderBy('id')->pluck('key')->all();
        if ($openKeysInOrder !== null) {
            $open = array_merge(array_values(array_intersect($openKeysInOrder, $open)), array_values(array_diff($open, $openKeysInOrder)));
        }
        $n = 0;
        foreach (array_merge($open, self::OUTCOMES) as $key) {
            self::where('key', $key)->update(['sort_order' => ++$n]);
        }
        self::forget();
    }
}
