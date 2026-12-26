<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvCategory;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvSupplier;
use App\Services\HistoryRecorder;
use App\Services\Inventory\BulkItemUpload;
use App\Services\Inventory\ImportException;
use App\Services\Inventory\StockException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Report and Analytics → Bulk upload. Upload → preview (complete what is missing) → import. */
class BulkUploadController extends Controller
{
    /** How long an uploaded file waits on the preview screen. */
    private const HOLD_HOURS = 4;

    public function __construct(private BulkItemUpload $upload) {}

    public function index()
    {
        return view('admin.bulk-upload.index');
    }

    public function inventory()
    {
        return view('admin.bulk-upload.inventory', ['result' => session('bulk_result')]);
    }

    /** The columns, with two example rows, as a CSV (items only; purchases need the Excel layout). */
    public function template()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, BulkItemUpload::ITEM_COLUMNS, ',', '"', '');
            fputcsv($out, ['White sugar 5kg', '', 'Dry goods', 'food', 'g', 'Bag 5 kg', 5000, 'Bag 5 kg', 5000, 'Grain Co', 'Main Store', ''], ',', '"', '');
            fputcsv($out, ['Heineken beer small 330ml', '', 'Beer', 'beverage', 'ml', 'Case of 24', 7920, 'Bottle 330 ml', 330, 'Drinks Ltd', 'Bar', ''], ',', '"', '');
            fclose($out);
        }, 'inventory-upload-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function read(Request $request)
    {
        $request->validate(['file' => 'required|file|max:5120|extensions:xlsx,csv'],
            ['file.extensions' => 'Upload an Excel file (.xlsx) or a .csv file.']);
        $file = $request->file('file');
        try {
            $data = $this->upload->read($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (ImportException $e) {
            return redirect()->route('admin.bulk-upload.inventory')->withErrors(['file' => $e->errors[0]]);
        }
        $token = Str::random(40);
        Cache::put($this->key($request, $token), $data + ['source' => Str::limit($file->getClientOriginalName(), 100)], now()->addHours(self::HOLD_HOURS));

        return redirect()->route('admin.bulk-upload.preview', $token);
    }

    public function preview(Request $request, string $token)
    {
        $data = Cache::get($this->key($request, $token));
        if (!$data) {
            return redirect()->route('admin.bulk-upload.inventory')->with('error', 'That preview has expired. Upload the file again.');
        }
        // After a refused import the rows come back as the person left them.
        $items = $this->upload->preview($data);
        foreach (session('bulk_edits', []) as $edit) {
            if (isset($items[$edit['i'] ?? -1])) {
                $items[$edit['i']] = array_merge($items[$edit['i']], array_intersect_key($edit, array_flip([...BulkItemUpload::ITEM_COLUMNS, 'include'])));
            }
        }

        return view('admin.bulk-upload.preview', [
            'token' => $token, 'source' => $data['source'], 'items' => $items, 'purchaseCount' => count($data['purchases']),
            'categories' => InvCategory::orderBy('name')->pluck('name'),
            'suppliers' => InvSupplier::notMerged()->orderBy('name')->pluck('name'),
            'locations' => InvLocation::active()->ordered()->pluck('name'),
            'baseUnits' => InvItem::BASE_UNITS,
            'errorsList' => session('bulk_errors', []),
        ]);
    }

    public function store(Request $request, string $token, HistoryRecorder $history)
    {
        $data = Cache::get($this->key($request, $token));
        if (!$data) {
            return redirect()->route('admin.bulk-upload.inventory')->with('error', 'That preview has expired or was already imported.');
        }
        // One JSON field: a few hundred rows of inputs would pass PHP's max_input_vars and lose rows silently.
        $rows = json_decode((string) $request->input('items'), true);
        if (!is_array($rows)) {
            return back()->with('error', 'The rows did not arrive. Reload the page and try again.');
        }
        $edits = [];
        foreach ($rows as $r) {
            if (!is_array($r) || !isset($data['items'][$r['i'] ?? -1])) {
                continue;
            }
            $edit = ['i' => (int) $r['i'], 'include' => !empty($r['include'])];
            foreach (BulkItemUpload::ITEM_COLUMNS as $c) {
                $edit[$c] = is_scalar($r[$c] ?? null) ? (string) $r[$c] : ($data['items'][$r['i']][$c] ?? '');
            }
            // The name joins an item to its purchases, so it is not editable.
            $edit['name'] = $data['items'][$r['i']]['name'];
            $edits[] = $edit;
        }

        set_time_limit(600);
        try {
            $result = $this->upload->import($edits, $data['purchases'], $request->boolean('purchases'), $request->user(), $data['source'], $data['currencies'] ?? [], $data['listed'] ?? []);
        } catch (ImportException|StockException $e) {
            return redirect()->route('admin.bulk-upload.preview', $token)
                ->with('bulk_errors', $e instanceof ImportException ? $e->errors : [$e->getMessage()])
                ->with('bulk_edits', $edits)->with('error', 'Nothing was imported. Fix what is listed and run the import again.');
        }
        Cache::forget($this->key($request, $token));
        $summary = "{$result['created']} items imported" . ($result['entries'] ? ", {$result['lines']} purchases recorded in {$result['entries']} goods-received entries" : '');
        $history->describeAs(Str::limit("Bulk upload of {$data['source']}: {$summary}", 250));

        return redirect()->route('admin.bulk-upload.inventory')->with('success', $summary . '.')->with('bulk_result', $result);
    }

    private function key(Request $request, string $token): string
    {
        return "bulk-upload.{$request->user()->id}.{$token}";
    }
}
