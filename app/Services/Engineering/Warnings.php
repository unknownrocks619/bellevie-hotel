<?php

namespace App\Services\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Services\Sheet\DayCloser;
use Carbon\CarbonInterface;

/** What to tell staff about a machine: the same fault as before, and a warranty about to end. */
class Warnings
{
    /**
     * $fault: the fault being reported or looked at. Without it, the faults of the machine's open problems.
     *
     * @return array<int, array{type: 'repeat'|'warranty', text: string}>
     */
    public static function for(Asset $asset, ?string $fault = null): array
    {
        $faults = $fault !== null ? [$fault] : $asset->jobs()->open()->where('kind', 'problem')->orderBy('id')->pluck('fault')->all();
        $out = [];
        foreach (array_unique(array_filter($faults)) as $f) {
            if ($f !== 'Other' && $text = self::repeat($asset, $f)) {
                $out[] = ['type' => 'repeat', 'text' => $text];
            }
        }
        if ($text = self::ending($asset)) {
            $out[] = ['type' => 'warranty', 'text' => $text];
        }

        return $out;
    }

    private static function repeat(Asset $asset, string $fault): ?string
    {
        $earlier = $asset->jobs()->where('kind', 'problem')->where('status', 'done')->where('fault', $fault)
            ->with('part.supplier')->orderByDesc('done_at')->orderByDesc('id')->get();
        if (!$last = $earlier->first()) {
            return null;
        }
        $text = 'Same problem as ' . self::date(DayCloser::clock($last->done_at)) . '.';

        // the latest of those repairs whose part is still covered
        if ($job = $earlier->first(fn (Job $j) => $j->part && !$j->part->retired_at && $j->part->inWarranty())) {
            $part = $job->part;
            $when = $job->is($last) ? 'then' : 'on ' . self::date(DayCloser::clock($job->done_at));
            $text .= " The part fitted {$when} ({$part->type}) is under warranty until " . self::date($part->warranty_ends_on) . '.';
            if ($part->supplier) {
                $text .= " Ask {$part->supplier->name} before buying a new one.";
            }
        }
        if ($asset->inWarranty()) {
            $text .= ' The machine itself is under warranty until ' . self::date($asset->warranty_ends_on)
                . ($asset->supplier ? " ({$asset->supplier->name})" : '') . '.';
        }

        return $text;
    }

    private static function ending(Asset $asset): ?string
    {
        if (!in_array($asset->state(), ['installed', 'fitted'], true) || !$asset->inWarranty()) {
            return null;
        }
        $days = (int) EngineeringSettings::today()->diffInDays($asset->warranty_ends_on);
        if ($days > EngineeringSettings::warrantyNoticeDays()) {
            return null;
        }
        $in = match ($days) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in {$days} days",
        };

        return "Warranty ends {$in}, on " . self::date($asset->warranty_ends_on) . ($asset->supplier ? " ({$asset->supplier->name})" : '') . '.';
    }

    private static function date(CarbonInterface $date): string
    {
        return $date->format('j M Y');
    }
}
