<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\SyncRun;
use App\Models\Sheet\SyncWarning;
use App\Services\Sheet\GoogleSheetFetcher;
use App\Services\Sheet\SheetSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Client Sheet → Excel data: load the client's workbook (buildings, floors, rooms, guests, charges, payments, factures)
 * and remove exactly what was loaded. See App\Services\Sheet\SheetSeeder.
 */
class DataController extends Controller
{
    private const DIR = 'sheet-import';

    public function __construct(private SheetSeeder $seeder)
    {
    }

    public function index(Request $request)
    {
        $preview = null;
        $token = null;
        if ($t = $request->session()->get('sheet_import_token')) {
            if (Storage::disk('local')->exists(self::DIR . '/' . $t . '.xlsx')) {
                $token = $t;
                $preview = $request->session()->get('sheet_import_preview');
            }
        }

        return view('admin.sheet.setup.data', [
            'seeded'  => $this->seeder->counts(),
            'preview' => $preview,
            'token'   => $token,
            'result'  => $request->session()->get('sheet_import_result'),
            'google'  => $this->google(),
            'push'    => $this->push(),
        ]);
    }

    /** What the Google Sheet card shows. */
    private function google(): array
    {
        $fetcher = app(GoogleSheetFetcher::class);

        return [
            'disabled'   => !GoogleSheetFetcher::enabled(),
            'configured' => $fetcher->configured(),
            'email'      => $fetcher->serviceEmail(),
            'sheet'      => Setting::get('sheet_google_id', ''),
            'automatic'  => Setting::get('sheet_sync_enabled', '1') !== '0',
            'checked'    => Setting::get('sheet_sync_checked_at', ''),
            'error'      => Setting::get('sheet_sync_error', ''),
            'last'       => SyncRun::where('direction', 'pull')->where('status', '!=', 'unchanged')->orderByDesc('id')->first(),
            'warnings'   => SyncWarning::open()->whereHas('stay', fn ($q) => $q->whereIn('status', ['reserved', 'in_house']))->count(),
        ];
    }

    /** What the "Send changes to the Google Sheet" card shows. */
    private function push(): array
    {
        return [
            'mode'    => \App\Services\Sheet\PushQueue::mode(),
            'columns' => \App\Services\Sheet\SheetPush::enabledColumns(),
            'all'     => \App\Services\Sheet\SheetPush::COLUMNS,
            'waiting' => \App\Services\Sheet\PushQueue::pendingCount(),
            'last'    => SyncRun::where('direction', 'push')->orderByDesc('id')->first(),
            'error'   => Setting::get('sheet_push_error', ''),
            'lastAt'  => Setting::get('sheet_push_last_at', ''),
        ];
    }

    /** Upload the workbook and show what it holds. Nothing is written yet. */
    public function preview(Request $request): RedirectResponse
    {
        $request->validate(['file' => 'required|file|max:10240|mimes:xlsx']);
        $this->forget($request);

        $token = bin2hex(random_bytes(12));
        $path = $request->file('file')->storeAs(self::DIR, $token . '.xlsx', 'local');
        try {
            $preview = $this->seeder->preview(Storage::disk('local')->path($path));
        } catch (RuntimeException $e) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $preview['file_name'] = $request->file('file')->getClientOriginalName();
        $request->session()->put(['sheet_import_token' => $token, 'sheet_import_preview' => $preview]);

        return redirect()->route('admin.sheet-setup.data.index');
    }

    public function import(Request $request): RedirectResponse
    {
        $token = (string) $request->session()->get('sheet_import_token');
        $path = self::DIR . '/' . $token . '.xlsx';
        if ($token === '' || !Storage::disk('local')->exists($path)) {
            return redirect()->route('admin.sheet-setup.data.index')->with('error', 'Upload the file again first.');
        }

        try {
            $result = $this->seeder->seed(Storage::disk('local')->path($path));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } finally {
            $this->forget($request);
        }
        $request->session()->put('sheet_import_result', $result);

        return redirect()->route('admin.sheet-setup.data.index')->with('success', 'The Excel data was loaded.');
    }

    /** Remove only what the loader created (rows staff added or changed are kept). */
    public function remove(Request $request): RedirectResponse
    {
        $out = $this->seeder->remove();
        $request->session()->forget('sheet_import_result');
        $n = array_sum($out['removed']);
        $kept = array_sum($out['kept']);

        return redirect()->route('admin.sheet-setup.data.index')->with('success', "Removed {$n} imported record(s)." . ($kept ? " {$kept} were kept because they now have data entered by staff." : ''));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->forget($request);

        return redirect()->route('admin.sheet-setup.data.index');
    }

    private function forget(Request $request): void
    {
        if ($t = $request->session()->pull('sheet_import_token')) {
            Storage::disk('local')->delete(self::DIR . '/' . $t . '.xlsx');
        }
        $request->session()->forget('sheet_import_preview');
    }
}
