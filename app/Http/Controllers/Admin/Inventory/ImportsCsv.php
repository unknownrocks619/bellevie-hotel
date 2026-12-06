<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Services\Inventory\ImportException;
use Illuminate\Http\Request;

/**
 * Items → Import / Suppliers → Import: upload page, CSV template and the import itself.
 * The using controller defines importConfig(): what, columns, example rows, runner (fn (path, request) => result).
 */
trait ImportsCsv
{
    abstract protected function importConfig(): array;

    public function importForm()
    {
        return view('admin.inventory.import', $this->importConfig() + ['result' => session('import_result'), 'errors_list' => session('import_errors', [])]);
    }

    public function importTemplate()
    {
        $c = $this->importConfig();
        return response()->streamDownload(function () use ($c) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_keys($c['columns']));
            foreach ($c['examples'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "{$c['what']}-import-template.csv", ['Content-Type' => 'text/csv']);
    }

    public function importStore(Request $request)
    {
        $c = $this->importConfig();
        $request->validate(['file' => 'required|file|max:5120|mimes:csv,txt', 'date' => 'nullable|date|before_or_equal:today'],
            ['file.mimes' => 'Upload a .csv file. In Excel: File → Save As → CSV UTF-8.']);
        try {
            $result = ($c['runner'])($request->file('file')->getRealPath(), $request);
        } catch (ImportException $e) {
            return redirect()->route("admin.inventory.{$c['what']}.import")
                ->with('import_errors', $e->errors)->with('error', 'Nothing was imported. Fix the rows listed and upload the file again.');
        }
        $msg = $result['created'] . ' ' . ($result['created'] === 1 ? $c['singular'] : $c['what']) . ' imported';
        if (!empty($result['entries'])) {
            $msg .= ', opening stock posted (' . implode(', ', $result['entries']) . ')';
        }
        if (!empty($result['skipped'])) {
            $msg .= ', ' . count($result['skipped']) . ' row(s) skipped';
        }
        return redirect()->route("admin.inventory.{$c['what']}.index")->with('success', $msg . '.')->with('import_result', $result);
    }
}
