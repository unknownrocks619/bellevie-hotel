<?php

namespace App\Support;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\Warnings;
use App\Services\Sheet\DayCloser;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** The words and pill colours of the Engineering pages. Dates are on the hotel's clock. */
class EngineeringUi
{
    public static function date(?CarbonInterface $date): string
    {
        return $date ? $date->format('j M Y') : '—';
    }

    /** A moment that was recorded: "Today 09:10", "Yesterday", "2 days ago", then the date. */
    public static function since(CarbonInterface $at): string
    {
        $local = DayCloser::clock(Carbon::instance($at));
        $days = (int) Carbon::parse($local->toDateString())->diffInDays(EngineeringSettings::today());

        return match (true) {
            $days <= 0 => 'Today ' . $local->format('H:i'),
            $days === 1 => 'Yesterday',
            $days < 7 => "{$days} days ago",
            default => $local->format('j M Y'),
        };
    }

    public static function moment(?CarbonInterface $at): string
    {
        return $at ? DayCloser::clock(Carbon::instance($at))->format('j M Y') : '—';
    }

    /** When a regular check is due: [tone, words]. Tone: low (overdue) | warn (today) | mute. */
    public static function due(CarbonInterface $next): array
    {
        $days = (int) EngineeringSettings::today()->diffInDays(Carbon::parse($next->toDateString()), false);

        return match (true) {
            $days < 0 => ['low', 'Overdue ' . self::days(-$days)],
            $days === 0 => ['warn', 'Due today'],
            default => ['mute', 'Due in ' . self::days($days)],
        };
    }

    /** Days until a warranty ends ("12 days", "today"). */
    public static function left(CarbonInterface $ends): string
    {
        $days = (int) EngineeringSettings::today()->diffInDays(Carbon::parse($ends->toDateString()), false);

        return $days <= 0 ? 'today' : self::days($days);
    }

    public static function days(int $n): string
    {
        return $n . ' ' . ($n === 1 ? 'day' : 'days');
    }

    /** "Warranty until" of the machines list. */
    public static function warrantyUntil(Asset $a): string
    {
        return match (true) {
            $a->warranty_ends_on !== null => $a->inWarranty() ? self::date($a->warranty_ends_on) : 'Ended',
            $a->warranty_months === 0 => 'None',
            default => '—',
        };
    }

    /** The status of a machine in the list: [tone, words]. $openProblems: how many are open. */
    public static function status(Asset $a, int $openProblems): array
    {
        $today = EngineeringSettings::today()->toDateString();
        $next = $a->next_check_on?->toDateString();

        return match (true) {
            $a->state() === 'retired' => ['mute', 'Retired'],
            $openProblems > 0 => ['low', 'Problem open'],
            $a->state() === 'stock' && $a->item_id && !$a->details_done_at => ['warn', 'Needs details'],
            $a->state() === 'stock' => ['mute', 'In stock'],
            $next !== null && $next < $today => ['low', 'Check overdue'],
            $next !== null && $next <= EngineeringSettings::today()->addDays(EngineeringSettings::checkNoticeDays())->toDateString() => ['warn', 'Check due'],
            default => ['ok', 'Working'],
        };
    }

    /** Short pills for a row of the work list: [tone, short words, the whole sentence]. */
    public static function warningPills(Asset $asset, ?string $fault): array
    {
        return array_map(fn (array $w) => $w['type'] === 'repeat'
            ? ['low', strtok($w['text'], '.'), $w['text']]
            : ['warn', strtok($w['text'], ','), $w['text']], Warnings::for($asset, $fault ?? ''));
    }

    /** Who told Engineering. */
    public static function reportedBy(Job $job): string
    {
        $name = $job->reporter?->name ?? 'a removed user';

        return $job->noticed_by === 'guest' ? "{$name}, for a guest" : "Staff ({$name})";
    }

    /** Where a job is: "Room 204" or the place. */
    public static function jobWhere(Job $job): string
    {
        return $job->room ? 'Room ' . $job->room->number : ($job->place ?: '—');
    }

    /** "Air conditioner (Frostline S12)" */
    public static function machineName(Asset $a): string
    {
        $makeModel = trim($a->make . ' ' . $a->model);

        return $a->type . ($makeModel !== '' ? " ({$makeModel})" : '');
    }
}
