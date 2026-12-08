<?php

namespace App\Http\Controllers\Admin\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentSignature;
use App\Models\Lead;
use App\Services\Documents\DocumentFiles;
use Illuminate\Support\Facades\DB;
use App\Support\Contact;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRM → Documents: list, create, the document page, details, cancel / reopen, delete. */
class DocumentController extends Controller
{
    public function index(Request $request)
    {
        $q = Document::query()->with(['lead:id,reference,contact_name', 'requests' => fn ($r) => $r->limit(1)]);

        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%"));
        }
        if ($c = $request->input('category')) {
            $q->where('category', $c);
        }
        if ($lead = $request->integer('lead')) {
            $q->where('lead_id', $lead);
        }
        if ($st = $request->input('status')) {
            if ($st === 'expired') {
                $q->where('status', 'sent')->whereHas('requests', fn ($r) => $r->where('method', 'link')->where('status', 'active')->where('expires_at', '<', now()));
            } elseif (in_array($st, Document::STATUSES, true)) {
                $q->where('status', $st);
            }
        }

        // Super admins: ?deleted=1 lists deleted documents instead (staff never see them).
        $isAdmin = $request->user()->isSuperAdmin();
        $showDeleted = $isAdmin && $request->boolean('deleted');
        if ($showDeleted) {
            $q->onlyTrashed()->with('deleter:id,name');
        }
        $deletedCount = $isAdmin ? Document::onlyTrashed()->count() : 0;

        $documents = $q->when($showDeleted, fn ($q) => $q->orderByDesc('deleted_at'), fn ($q) => $q->latest())->paginate(25)->withQueryString();
        $categories = array_values(array_unique(array_merge(Document::categories(), Document::query()->distinct()->pluck('category')->all())));

        return view('admin.documents.index', compact('documents', 'categories', 'showDeleted', 'deletedCount'));
    }

    public function create(Request $request)
    {
        $lead = $request->integer('lead') ? Lead::visibleTo($request->user())->find($request->integer('lead')) : null;
        return view('admin.documents.create', ['categories' => Document::categories(), 'lead' => $lead, 'leads' => $this->leadChoices($request)]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $doc = new Document($data + ['status' => 'draft', 'created_by' => $request->user()->id]);

        if ($doc->lead_id && ($lead = Lead::find($doc->lead_id))) {
            $doc->signer_email ??= $lead->email;
            $doc->signer_name ??= $lead->contact_name;
            $doc->signer_company ??= $lead->organization;
        }
        $doc->save();

        return redirect()->route('admin.documents.show', $doc)->with('success', 'Document added. Upload the PDF and mark where the signature goes.');
    }

    public function show(Request $request, Document $document)
    {
        $document->load(['lead', 'creator', 'deleter', 'currentVersion.uploader', 'versions.uploader', 'requests.sender', 'signature.recorder', 'emails.user']);

        return view('admin.documents.show', [
            'document'   => $document,
            'categories' => Document::categories(),
            'leads'      => $this->leadChoices($request, $document->lead_id),
        ]);
    }

    public function update(Request $request, Document $document)
    {
        if ($document->isLocked()) {
            return back()->with('error', "This document is signed and can't be changed.");
        }
        Contact::keep($request, $document, ['signer_email']);
        $document->update($this->validated($request, $document));

        return back()->with('success', 'Details saved.');
    }

    /** cancel: withdraw it (active links stop working) · reopen: back to draft. */
    public function status(Request $request, Document $document)
    {
        $request->validate(['action' => 'required|in:cancel,reopen']);
        if ($document->isLocked()) {
            return back()->with('error', "This document is signed and can't be changed.");
        }
        if ($request->input('action') === 'cancel') {
            $document->closeActiveRequests('cancelled');
            $document->update(['status' => 'cancelled']);
            return back()->with('success', 'Document cancelled. Any signing link sent for it no longer works.');
        }
        if ($document->status === 'cancelled') {
            $document->update(['status' => 'draft']);
        }
        return back()->with('success', 'Document reopened as a draft.');
    }

    public function destroy(Request $request, Document $document)
    {
        if ($document->isLocked() && !$request->user()->isSuperAdmin()) {
            return back()->with('error', 'A signed document can only be deleted by a super admin.');
        }
        $document->closeActiveRequests('cancelled');
        $document->forceFill(['deleted_by' => $request->user()->id])->save();
        $document->delete(); // soft delete: versions, signature, emails and files are all kept

        return redirect()->route('admin.documents.index')->with('success', "“{$document->title}” deleted.");
    }

    /** Super admins only: bring a deleted document back. Its signing link was cancelled on delete, so a sent one returns as draft. */
    public function restore(Document $document)
    {
        abort_unless($document->trashed(), 404);
        $document->restore();
        $document->forceFill([
            'deleted_by' => null,
            'status' => $document->status === 'sent' ? 'draft' : $document->status,
        ])->save();

        return redirect()->route('admin.documents.show', $document)->with('success', "“{$document->title}” restored.");
    }

    /** A copy signed on paper (returned by email or signed at the office): upload it and the signer's details. */
    public function record(Request $request, Document $document, DocumentFiles $files)
    {
        if ($document->isLocked()) {
            return back()->with('error', 'This document is already signed.');
        }
        if (!$document->currentVersion) {
            return back()->with('error', 'Upload the PDF first.');
        }
        $data = $request->validate([
            'file'    => 'required|file|mimes:pdf,jpg,jpeg,png|max:20480',
            'method'  => 'required|in:returned,in_person',
            'name'    => 'required|string|max:120',
            'company' => 'required|string|max:120',
            'title'   => 'required|string|max:120',
            'date'    => 'required|date|after:2000-01-01|before_or_equal:' . today()->addDay()->toDateString(),
        ], [
            'file.required' => 'Upload the signed copy.', 'file.mimes' => 'The signed copy must be a PDF, JPG or PNG.',
            'file.max' => 'The signed copy can be up to 20 MB.',
            'name.required' => 'Enter the signer\'s name.', 'company.required' => 'Enter the company name.', 'title.required' => 'Enter the signer\'s title.',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension()) ?: 'pdf';
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $bytes = (string) file_get_contents($file->getRealPath());
        try {
            $stored = $files->push($bytes, "signed.{$ext}", 'paper');
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', "The signed copy couldn't be saved to storage ({$e->getMessage()}). Please try again.");
        }

        DB::transaction(function () use ($document, $data, $request, $stored, $bytes, $ext) {
            $latest = $document->requests()->getQuery()->where('method', 'attachment')->latest('id')->first();
            DocumentSignature::create([
                'document_id' => $document->id, 'version_id' => $document->current_version_id, 'request_id' => $latest?->id,
                'method' => $data['method'], 'signer_name' => $data['name'], 'signer_company' => $data['company'],
                'signer_title' => $data['title'], 'signed_date' => $data['date'], 'signer_email' => $document->signer_email,
                'signed_at' => now(), 'signed_public_id' => $stored['public_id'], 'signed_resource_type' => $stored['resource_type'],
                'signed_format' => $ext, 'signed_sha256' => hash('sha256', $bytes), 'signed_bytes' => strlen($bytes),
                'source_sha256' => $document->currentVersion->sha256, 'recorded_by' => $request->user()->id,
            ]);
            $latest?->update(['status' => 'signed']);
            $document->closeActiveRequests('cancelled');
            $document->update([
                'status' => 'signed', 'signed_at' => now(),
                'signer_name' => $data['name'], 'signer_company' => $data['company'], 'signer_title' => $data['title'],
            ]);
            $how = $data['method'] === 'in_person' ? 'signed at the office' : 'returned signed by email';
            $document->lead?->log('system', "“{$document->title}” was {$how} by {$data['name']} ({$data['company']}).", ['document_id' => $document->id]);
        });

        return back()->with('success', 'Signed copy recorded. The document is now signed and locked.');
    }

    /** The signed copy (stamped PDF, or the uploaded paper copy): a 5-minute private download link. */
    public function signed(Document $document, DocumentFiles $files)
    {
        $sig = $document->signature;
        abort_unless($sig && $sig->signed_public_id, 404);

        return redirect()->away($files->signedUrl($sig->signed_public_id, $sig->signed_resource_type ?: 'image', $sig->signed_format ?: 'pdf', true));
    }

    /** The signing record (who, when, IP, browser, code check, fingerprints): super admins only (Permissions::SUPER_ADMIN_ONLY). */
    public function signingRecord(Document $document, DocumentFiles $files)
    {
        $sig = $document->signature;
        abort_unless($sig && $sig->record_public_id, 404);

        return redirect()->away($files->signedUrl($sig->record_public_id, $sig->signed_resource_type ?: 'image', 'pdf', true));
    }

    private function validated(Request $request, ?Document $doc = null): array
    {
        $categories = Document::categories();
        if ($doc && !in_array($doc->category, $categories, true)) {
            $categories[] = $doc->category; // a category removed from Settings stays valid on documents that use it
        }
        $data = $request->validate([
            'title'          => 'required|string|max:150',
            'description'    => 'nullable|string|max:500',
            'category'       => ['required', 'string', Rule::in($categories)],
            'lead_id'        => ['nullable', 'integer', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'signer_name'    => 'nullable|string|max:120',
            'signer_company' => 'nullable|string|max:120',
            'signer_title'   => 'nullable|string|max:120',
            'signer_email'   => 'nullable|email|max:255',
        ], ['category.in' => 'Pick one of the categories.']);

        if (!empty($data['lead_id']) && !Lead::visibleTo($request->user())->whereKey($data['lead_id'])->exists()) {
            abort(403, 'You cannot link a lead you are not allowed to see.');
        }
        return $data;
    }

    /** Leads the user may link: open ones plus the currently linked one, newest first. */
    private function leadChoices(Request $request, ?int $currentId = null)
    {
        return Lead::visibleTo($request->user())
            ->where(fn ($q) => $q->whereNotIn('status', ['lost'])->when($currentId, fn ($w) => $w->orWhere('id', $currentId)))
            ->latest()->limit(300)->get(['id', 'reference', 'contact_name', 'organization', 'email']);
    }
}
