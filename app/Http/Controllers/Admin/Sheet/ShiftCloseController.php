<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\ShiftClose;
use App\Services\Sheet\DayCloser;
use App\Services\Sheet\ShiftCloser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Shift close (permission module sheet_shifts). Without the extra "all" a person sees what is waiting to be closed and the
 * closes they made themselves; with it, every close and the day totals.
 */
class ShiftCloseController extends Controller
{
    public const PER_PAGE = 30;

    public function __construct(private ShiftCloser $closer)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $all = $user->hasPermission('sheet_shifts', 'all');
        [$date, $shift] = $this->closer->suggest();

        return view('admin.sheet.shifts.index', [
            'open' => $this->closer->open(),
            'closes' => ShiftClose::query()->when(!$all, fn ($q) => $q->where('closed_by', $user->id))->orderByDesc('business_date')->orderByDesc('id')->paginate(self::PER_PAGE),
            'days' => $all ? $this->closer->days() : [],
            'shifts' => ShiftCloser::shifts(), 'suggestDate' => $date, 'suggestShift' => $shift, 'today' => DayCloser::clock()->toDateString(),
            'all' => $all,
            'can' => ['close' => $user->canRoute('admin.sheet-shifts.store'), 'setup' => $user->canRoute('admin.sheet-shifts.setup')],
        ] + $this->shared());
    }

    public function show(Request $request, ShiftClose $close)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('sheet_shifts', 'all') || $close->closed_by === $user->id, 403);

        return view('admin.sheet.shifts.show', [
            'close' => $close, 'changes' => $this->closer->changes($close),
            'canUndo' => $user->canRoute('admin.sheet-shifts.destroy') && $this->closer->last()?->id === $close->id,
        ] + $this->shared());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'business_date' => ['required', 'date'], 'shift' => ['required', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $close = $this->closer->close(Carbon::parse($data['business_date']), $data['shift'], $request->user(), $data['note'] ?? null);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.sheet-shifts.show', $close)->with('success', $close->title . ' is closed.');
    }

    public function destroy(ShiftClose $close)
    {
        $title = $close->title;
        try {
            $this->closer->undo($close);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.sheet-shifts.index')->with('success', "The close of the {$title} was undone.");
    }

    public function setup(Request $request)
    {
        $data = $request->validate(['shifts' => ['required', 'string', 'max:200']]);
        $names = collect(explode(',', $data['shifts']))->map(fn ($n) => mb_substr(trim($n), 0, 40))->filter()->unique(fn ($n) => mb_strtolower($n))->values();
        if ($names->isEmpty() || $names->count() > 6) {
            return back()->with('error', 'Give between one and six shift names, separated by commas.');
        }
        Setting::set('sheet_shifts', json_encode($names->all()));

        return redirect()->route('admin.sheet-shifts.index')->with('success', 'Shifts saved.');
    }

    private function shared(): array
    {
        return ['currency' => Setting::get('currency_symbol', '$'), 'methods' => Payment::methods(), 'timezone' => DayCloser::timezone()];
    }
}
