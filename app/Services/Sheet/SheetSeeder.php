<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Room;
use App\Models\Sheet\SeedLog;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Loads the client's Excel workbook into the Client Sheet (buildings, floors, rooms, companies, guests with their charges,
 * payments and factures) and removes exactly that data again.
 *
 * Safe on a database that already has data: buildings, floors, rooms and companies that exist are reused, never duplicated or changed,
 * and a room that already holds a guest is left alone. Every row it creates is written to cs_seed_log, so remove() deletes only those
 * rows (and only while nothing staff entered hangs off them).
 */
class SheetSeeder
{
    /** Row kinds in the order they are removed (children first). */
    private const KINDS = ['facture', 'charge', 'allocation', 'payment', 'stay', 'status', 'room', 'floor', 'building', 'company'];

    public function __construct(private StayService $stays, private XlsxReader $reader, private WorkbookParser $parser)
    {
    }

    /** What the file holds and whether its sums agree with the sheet's own AMT DUE column. Writes nothing. */
    public function preview(string $file): array
    {
        $parsed = $this->parser->parse($this->reader->read($file));
        $r = ['buildings' => 0, 'floors' => 0, 'rooms' => 0, 'blocked' => 0, 'stays' => 0, 'checked_out' => 0, 'companies' => [], 'spellings' => [], 'payments' => 0, 'charges' => 0, 'factures' => 0, 'due_mismatch' => [], 'warnings' => $parsed['warnings']];
        foreach ($parsed['buildings'] as $b) {
            $r['buildings']++;
            $r['floors'] += count(array_unique(array_column($b['rooms'], 'floor')));
            foreach ($b['rooms'] as $room) {
                $r['rooms']++;
                $r['blocked'] += $room['blocked'] ? 1 : 0;
                if ($s = $room['stay']) {
                    $r['stays']++;
                    $r['checked_out'] += $s['status'] === 'checked_out' ? 1 : 0;
                    $s['company'] && $r['companies'][self::companyKey($s['company'])] ??= $s['company'];
                    $s['company'] && ($r['spellings'][self::companyKey($s['company'])][$s['company']] = true);
                    $r['payments'] += $s['paid'] > 0 ? 1 : 0;
                    $r['charges'] += ($s['resto'] > 0) + ($s['laundry'] > 0) + ($s['other'] > 0);
                    $r['factures'] += count($s['factures']);
                    if ($s['excel_due'] !== null && $s['paid_assumed'] <= 0 && abs($s['due'] - $s['excel_due']) > 0.5) {
                        $r['due_mismatch'][] = "{$b['name']} room {$room['number']}: sheet {$s['excel_due']}, computed {$s['due']}";
                    }
                }
            }
        }
        $known = [];
        foreach (Company::query()->get() as $c) {
            foreach (array_filter([$c->name, $c->legal_name]) as $n) {
                $known[self::companyKey($n)] = true;
            }
        }
        $r['companies_existing'] = array_values(array_filter($r['companies'], fn ($n) => isset($known[self::companyKey($n)])));
        $r['companies_merged'] = array_values(array_map(fn ($v) => implode('  =  ', array_keys($v)), array_filter($r['spellings'] ?? [], fn ($v) => count($v) > 1)));
        unset($r['spellings']);
        $r['companies'] = array_values($r['companies']);

        return $r;
    }

    /** @return array{created: array<string,int>, reused: array<string,int>, skipped: string[], warnings: string[], batch: string} */
    public function seed(string $file): array
    {
        return $this->withoutPush(fn () => $this->load($file));
    }

    public function remove(): array
    {
        return $this->withoutPush(fn () => $this->unload());
    }

    /** Rows loaded from the Excel workbook (or taken away again) are not changes staff made, so they never go to the Google Sheet. */
    private function withoutPush(callable $fn): array
    {
        $was = PushQueue::$paused;
        PushQueue::$paused = true;
        try {
            return $fn();
        } finally {
            PushQueue::$paused = $was;
        }
    }

    private function load(string $file): array
    {
        $parsed = $this->parser->parse($this->reader->read($file));
        $batch = now()->format('Ymd-His') . '-' . Str::lower(Str::random(4));
        $made = array_fill_keys(self::KINDS, 0);
        $reused = array_fill_keys(['building', 'floor', 'room', 'company'], 0);
        $skipped = [];
        $spellings = [];

        DB::transaction(function () use ($parsed, $batch, &$made, &$reused, &$skipped) {
            $companies = [];
            $spellings = [];
            $statuses = [];
            foreach (Status::query()->where('kind', 'room')->orderBy('id')->get() as $st) {
                $statuses[self::companyKey($st->name)] ??= $st;
            }
            // every company already in the system, by a spelling-proof key (name and legal name)
            $known = [];
            foreach (Company::query()->orderBy('id')->get() as $c) {
                foreach (array_filter([$c->name, $c->legal_name]) as $n) {
                    $known[self::companyKey($n)] ??= $c;
                }
            }
            $mark = function (string $kind, $model) use ($batch, &$made) {
                SeedLog::mark($batch, $kind, (int) $model->id);
                $made[$kind]++;

                return $model;
            };

            foreach ($parsed['buildings'] as $b) {
                $building = Building::query()->whereRaw('lower(code) = ?', [mb_strtolower($b['code'])])->orWhereRaw('lower(name) = ?', [mb_strtolower($b['name'])])->first();
                if ($building) {
                    $reused['building']++;
                } else {
                    $building = $mark('building', Building::create(['name' => $b['name'], 'code' => $b['code'], 'is_active' => true, 'sort_order' => (int) Building::max('sort_order') + 1]));
                }

                $floors = [];
                foreach ($b['rooms'] as $r) {
                    $floors[$r['floor']] ??= Floor::where('building_id', $building->id)->where('number', $r['floor'])->first()
                        ?? $mark('floor', Floor::create(['building_id' => $building->id, 'number' => $r['floor']]));

                    $room = Room::where('building_id', $building->id)->whereRaw('lower(number) = ?', [mb_strtolower($r['number'])])->first();
                    if ($room) {
                        $reused['room']++;
                    } else {
                        $room = $mark('room', Room::create([
                            'building_id'  => $building->id,
                            'floor_id'     => $floors[$r['floor']]->id,
                            'number'       => $r['number'],
                            'status'       => $r['blocked'] ? 'blocked' : 'active',
                            'block_reason' => $r['blocked'],
                            'default_rate' => $r['stay']['rate'] ?? null ?: null,
                        ]));
                    }

                    if (!($s = $r['stay'])) {
                        continue;
                    }
                    try {
                        $this->stays->assertRoomFree($room, $s['from'], $s['status'] === 'checked_out' ? $s['out_on']->copy()->addDay() : null);
                    } catch (ValidationException $e) {
                        $skipped[] = "{$b['name']} room {$r['number']}: " . collect($e->errors())->flatten()->first();
                        continue;
                    }

                    $company = null;
                    if ($s['company']) {
                        $key = self::companyKey($s['company']);
                        if (!array_key_exists($key, $companies)) {
                            $existing = $known[$key] ?? null;
                            if ($existing) {
                                $reused['company']++;
                            }
                            $companies[$key] = $existing ?? $mark('company', Company::create(['name' => $s['company'], 'invoice_type' => 'individual', 'is_active' => true]));
                            $known[$key] = $companies[$key];
                        }
                        $spellings[$key] ??= [];
                        in_array($s['company'], $spellings[$key], true) || $spellings[$key][] = $s['company'];
                        $company = $companies[$key];
                    }

                    // a custom ROOMS STATUS word maps to the status of that name (system or custom, spelling ignored); it is created once if missing
                    $statusId = null;
                    if ($s['status_word'] && $s['status'] === 'in_house') {
                        $sk = self::companyKey($s['status_word']);
                        $statusRow = $statuses[$sk] ?? null;
                        if (!$statusRow) {
                            $statusRow = $mark('status', Status::create(['kind' => 'room', 'key' => null, 'name' => $s['status_word'], 'color' => '#6B7280', 'is_default' => false, 'is_active' => true, 'sort_order' => (int) Status::max('sort_order') + 1]));
                            $statuses[$sk] = $statusRow;
                            Status::flush();
                        }
                        $statusId = $statusRow->key === null ? $statusRow->id : null; // a system status is worked out from the dates, so no label is stored
                    }

                    $stay = $mark('stay', Stay::create([
                        'room_id'        => $room->id,
                        'company_id'     => $company?->id,
                        'guest_initials' => \App\Support\PersonName::parse($s['guest'])['initials'] ?: null,
                        'guest_name'     => \App\Support\PersonName::parse($s['guest'])['name'],
                        'pax'            => $s['pax'],
                        'arrival_date'   => $s['from'],
                        'planned_departure' => null,
                        'checked_out_on' => $s['out_on'],
                        'status'         => $s['status'],
                        'status_id'      => $statusId,
                        'rate'           => $s['rate'],
                    ]));
                    foreach (['resto', 'laundry', 'other'] as $kind) {
                        if ($s[$kind] > 0) {
                            $mark('charge', Charge::create(['from_sheet' => true, 'stay_id' => $stay->id, 'kind' => $kind, 'amount' => $s[$kind], 'charged_on' => $b['as_of'], 'description' => 'From the Excel sheet']));
                        }
                    }
                    if ($s['paid'] > 0) {
                        $pay = $mark('payment', Payment::create(['from_sheet' => true, 'amount' => $s['paid'], 'paid_on' => $b['as_of'], 'method' => 'other', 'reference' => 'Excel sheet', 'notes' => $s['paid_assumed'] > 0 ? 'Marked PAID in the Excel sheet without a payment amount: imported as paid in full.' : null]));
                        $mark('allocation', PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $stay->id, 'amount' => $s['paid']]));
                    }
                    foreach ($s['factures'] as $no) {
                        $mark('facture', Facture::create(['from_sheet' => true, 'stay_id' => $stay->id, 'number' => $no]));
                    }
                }
            }
        });

        $merged = [];
        foreach ($spellings as $names) {
            if (count($names) > 1) {
                $merged[] = implode('  =  ', $names);
            }
        }

        return ['batch' => $batch, 'created' => $made, 'reused' => $reused, 'skipped' => $skipped, 'warnings' => $parsed['warnings'], 'merged' => $merged];
    }

    /**
     * Spelling-proof key of a company name: case, accents, spaces and punctuation are ignored, so "MSF (FRANCE)", "msf(france)"
     * and "M.S.F. France" are one company and are never created twice.
     */
    public static function companyKey(string $name): string
    {
        return preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($name)));
    }

    /** What is still marked as seeded, by kind. */
    public function counts(): array
    {
        return SeedLog::counts();
    }

    /**
     * Delete the seeded rows, and only those. Anything staff added is kept, and so is a seeded row that now has staff data on it
     * (a guest with a payment or charge they entered, a room with a guest they checked in, a floor with a room they added…).
     *
     * @return array{removed: array<string,int>, kept: array<string,int>}
     */
    private function unload(): array
    {
        $removed = array_fill_keys(self::KINDS, 0);
        $kept = array_fill_keys(self::KINDS, 0);

        DB::transaction(function () use (&$removed, &$kept) {
            $ids = fn (string $kind) => SeedLog::where('model', $kind)->pluck('row_id')->all();
            $drop = function (string $kind, $query) use (&$removed, &$kept, $ids) {
                $all = $ids($kind);
                $gone = (clone $query)->whereIn('id', $all)->pluck('id')->all();
                foreach (array_chunk($gone, 500) as $chunk) {
                    $query->getModel()->newQuery()->whereIn('id', $chunk)->delete();
                }
                $removed[$kind] += count($gone);
                $kept[$kind] += count(array_diff($all, $gone));
                // forget the log of rows that are gone (and of rows that were already deleted by hand)
                $exists = $query->getModel()->newQuery()->whereIn('id', $all)->pluck('id')->all();
                SeedLog::where('model', $kind)->whereIn('row_id', array_diff($all, $exists))->delete();
            };

            $drop('facture', Facture::query());
            $drop('charge', Charge::query());
            $drop('allocation', PaymentAllocation::query());
            $drop('payment', Payment::query()->whereDoesntHave('allocations'));
            $drop('stay', Stay::query()->whereDoesntHave('charges')->whereDoesntHave('allocations')->whereDoesntHave('factures')->whereDoesntHave('invoices')->whereDoesntHave('people'));
            // statuses the loader created, once no guest carries them any more (system statuses are never touched)
            $drop('status', Status::query()->whereNull('key')->whereNotIn('id', DB::table('cs_stays')->whereNotNull('status_id')->select('status_id')));
            // a room with a machine in it is kept too (Engineering): deleting it would leave the machine nowhere
            $drop('room', Room::query()->whereDoesntHave('stays')->whereNotIn('id', \App\Models\Eng\Asset::query()->whereNull('retired_at')->whereNotNull('room_id')->select('room_id')));
            $drop('floor', Floor::query()->whereDoesntHave('rooms'));
            $drop('building', Building::query()->whereDoesntHave('floors'));
            $drop('company', Company::query()
                ->whereNotIn('id', DB::table('cs_stays')->whereNotNull('company_id')->select('company_id'))
                ->whereNotIn('id', DB::table('cs_payments')->whereNotNull('company_id')->select('company_id'))
                ->whereNotIn('id', DB::table('bookings')->whereNotNull('company_id')->select('company_id'))
                ->whereNotIn('id', DB::table('documents')->whereNotNull('company_id')->select('company_id')));
        });

        return ['removed' => array_filter($removed), 'kept' => array_filter($kept)];
    }
}
