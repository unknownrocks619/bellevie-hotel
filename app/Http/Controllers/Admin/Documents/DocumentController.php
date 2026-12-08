<?php

namespace App\Http\Controllers\Admin\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Lead;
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

        $documents = $q->latest()->paginate(25)->withQueryString();
        $categories = array_values(array_unique(array_merge(Document::categories(), Document::query()->distinct()->pluck('category')->all())));

        return view('admin.documents.index', compact('documents', 'categories'));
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
        $document->load(['lead', 'creator', 'currentVersion.uploader', 'versions.uploader', 'requests.sender', 'signature.recorder', 'emails.user']);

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
        $document->delete();

        return redirect()->route('admin.documents.index')->with('success', "“{$document->title}” deleted.");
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
