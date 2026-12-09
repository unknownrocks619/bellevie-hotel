<?php

namespace App\Http\Controllers\Admin\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Documents\DocumentFiles;
use App\Services\Documents\InvalidPdf;
use App\Services\Documents\PdfInspector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PDF versions of a document and their signature boxes. The browser re-saves each PDF with pdf-lib before upload
 * (so FPDI can read it); the server checks it with PdfInspector, stores it privately and keeps the previous boxes.
 */
class DocumentVersionController extends Controller
{
    public const MAX_KB = 20480;
    public const MAX_BOXES = 20;

    public function __construct(private DocumentFiles $files, private PdfInspector $inspector) {}

    public function store(Request $request, Document $document)
    {
        if ($document->isLocked()) {
            return $this->done($request, 'error', "This document is signed and can't be changed.");
        }
        $request->validate([
            'file' => 'required|file|mimetypes:application/pdf|max:' . self::MAX_KB,
            'original_filename' => 'nullable|string|max:255',
        ], [
            'file.mimetypes' => 'Upload a PDF file.',
            'file.max' => 'The PDF can be up to ' . (self::MAX_KB / 1024) . ' MB.',
        ]);

        $file = $request->file('file');
        $bytes = (string) file_get_contents($file->getRealPath());
        try {
            $sizes = $this->inspector->pageSizes($bytes);
        } catch (InvalidPdf $e) {
            // The staff-facing text stays friendly; the real reason is logged and added in brackets so it can be fixed.
            $why = $e->getPrevious()?->getMessage();
            \Log::warning('Document PDF refused: ' . ($why ?: 'no pages') . ' (' . ($request->input('original_filename') ?: $file->getClientOriginalName()) . ', ' . strlen($bytes) . ' bytes)');
            throw ValidationException::withMessages(['file' => $e->getMessage() . ($why ? ' [' . \Illuminate\Support\Str::limit($why, 140) . ']' : '')]);
        }

        $name = $request->input('original_filename') ?: $file->getClientOriginalName();
        try {
            $stored = $this->files->push($bytes, 'document.pdf', 'versions');
        } catch (\Throwable $e) {
            report($e);
            return $this->done($request, 'error', "The PDF couldn't be saved to storage ({$e->getMessage()}). Please try again.");
        }

        $version = DB::transaction(function () use ($document, $request, $bytes, $sizes, $name, $stored) {
            $previous = $document->currentVersion;
            $fields = collect($previous?->boxes() ?? [])->filter(fn ($f) => (int) ($f['page'] ?? 0) <= count($sizes))->values()->all();

            $version = $document->versions()->create([
                'version' => ((int) $document->versions()->max('version')) + 1,
                'original_filename' => mb_substr($name, 0, 255), 'public_id' => $stored['public_id'], 'bytes' => $stored['bytes'],
                'sha256' => hash('sha256', $bytes), 'page_sizes' => $sizes, 'fields' => $fields, 'uploaded_by' => $request->user()->id,
            ]);
            $document->closeActiveRequests('replaced');
            $document->update(['current_version_id' => $version->id] + ($document->status === 'sent' ? ['status' => 'draft'] : [])
                + ($document->isCopy() ? ['follows_master' => false] : []));  // a copy with its own file stops following the original
            return $version;
        });
        // A new file on an original reaches the copies that still follow it and haven't been sent.
        $copiesUpdated = $document->isCopy() ? 0 : $document->syncFollowingCopies();

        $msg = "Version {$version->version} uploaded.";
        if ($version->version > 1) {
            $msg .= $version->boxes() ? ' The signature boxes were copied from the previous version; check them.' : ' Mark where the signature goes.';
        }
        if ($copiesUpdated) {
            $msg .= " Also used by {$copiesUpdated} draft " . ($copiesUpdated === 1 ? 'copy' : 'copies') . " on leads.";
        }
        if ($document->isCopy()) {
            $msg .= ' This copy now has its own file; the original and other leads are not affected.';
        }
        return $this->done($request, 'success', $msg);
    }

    /** The upload is posted by documents.js (JSON) or a plain form; either way the message shows after the reload. */
    private function done(Request $request, string $type, string $msg)
    {
        if ($request->expectsJson()) {
            $request->session()->flash($type, $msg);
            return response()->json(['ok' => $type === 'success', 'message' => $msg], $type === 'success' ? 200 : 422);
        }
        return back()->with($type, $msg);
    }

    /** The PDF for pdf.js. Older versions: super admin only. */
    public function show(Request $request, Document $document, DocumentVersion $version)
    {
        abort_unless((int) $version->document_id === (int) $document->id, 404);
        if ((int) $document->current_version_id !== (int) $version->id && !$request->user()->isSuperAdmin()) {
            abort(403, 'Only the current version can be opened.');
        }
        $bytes = $this->files->fetch($version->public_id);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $version->filename() . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function fields(Request $request, Document $document)
    {
        if ($document->isLocked()) {
            return response()->json(['message' => "This document is signed and can't be changed."], 422);
        }
        $version = $document->currentVersion;
        if (!$version) {
            return response()->json(['message' => 'Upload the PDF first.'], 422);
        }
        $pages = $version->pageCount();
        $data = $request->validate([
            'fields'        => 'present|array|max:' . self::MAX_BOXES,
            'fields.*.id'   => 'nullable|string|max:40',
            'fields.*.page' => 'required|integer|min:1|max:' . $pages,
            'fields.*.x'    => 'required|numeric|min:0|max:1',
            'fields.*.y'    => 'required|numeric|min:0|max:1',
            'fields.*.w'    => 'required|numeric|min:0.05|max:1',
            'fields.*.h'    => 'required|numeric|min:0.03|max:1',
        ], [
            'fields.*.page.max' => 'A box is on a page this PDF does not have.',
            'fields.*.w.min' => 'A box is too narrow.', 'fields.*.h.min' => 'A box is too short.',
        ]);

        $out = [];
        foreach ($data['fields'] as $i => $f) {
            if ($f['x'] + $f['w'] > 1.0001 || $f['y'] + $f['h'] > 1.0001) {
                throw ValidationException::withMessages(["fields.$i.x" => 'A box runs off the edge of the page.']);
            }
            $out[] = [
                'id' => preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) ($f['id'] ?? '')) ? $f['id'] : Str::random(8),
                'page' => (int) $f['page'],
                'x' => round((float) $f['x'], 5), 'y' => round((float) $f['y'], 5),
                'w' => round((float) $f['w'], 5), 'h' => round((float) $f['h'], 5),
            ];
        }
        $before = $version->fields ?? [];
        $version->update(['fields' => $out]);
        if ($document->isCopy()) {
            if ($before !== $out && $document->follows_master) {
                $document->update(['follows_master' => false]); // customised boxes: this copy no longer follows the original
            }
        } else {
            $document->syncFollowingCopies();
        }

        return response()->json(['ok' => true, 'fields' => $out, 'message' => count($out) === 1 ? '1 signature box saved.' : count($out) . ' signature boxes saved.']);
    }
}
