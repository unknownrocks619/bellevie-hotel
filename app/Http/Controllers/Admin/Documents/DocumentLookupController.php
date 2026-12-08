<?php

namespace App\Http\Controllers\Admin\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Search-as-you-type for the Select2 pickers (public/js/documents.js `dxPicker`): 20 per ?page, `{results: [{id, text}], more}`.
 * leads: the lead picker on the document forms and the list filter (by reference, name or organization). Only leads the user
 *        may see: assigned to them or unassigned, or every lead with "See all leads" (Lead::visibleTo).
 * documents: "Add existing document" on the lead page (by title, leaving out the lead's own documents, and documents on other leads unless the user has documents.detach; needs documents.attach).
 */
class DocumentLookupController extends Controller
{
    public const PER_PAGE = 20;

    public function leads(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canRoute('admin.documents.index'), 403); // the list's lead filter is enough
        [$term, $page] = $this->input($request);
        $like = '%' . addcslashes($term, '%_\\') . '%';

        $rows = Lead::visibleTo($user)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', $like)
                ->orWhere('contact_name', 'like', $like)->orWhere('organization', 'like', $like)))
            ->orderByRaw("status = 'lost'")->latest('id')
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)
            ->get(['id', 'reference', 'contact_name', 'organization', 'status']);

        return $this->page($rows, fn (Lead $l) => ['id' => $l->id, 'text' => self::leadLabel($l)]);
    }

    public function documents(Request $request): JsonResponse
    {
        [$term, $page] = $this->input($request);
        $lead = $request->integer('lead') ?: null;

        $rows = Document::query()
            ->when($term !== '', fn ($q) => $q->where('title', 'like', '%' . addcslashes($term, '%_\\') . '%'))
            ->when($lead, fn ($q) => $q->where(fn ($w) => $w->whereNull('lead_id')->orWhere('lead_id', '!=', $lead)))
            // Documents on another lead can only be moved by someone who may also remove them from leads.
            ->when(!$request->user()->canRoute('admin.documents.detach'), fn ($q) => $q->whereNull('lead_id'))
            ->with('lead:id,reference')->latest('id')
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)
            ->get(['id', 'title', 'category', 'status', 'lead_id']);

        return $this->page($rows, fn (Document $d) => [
            'id' => $d->id,
            'text' => $d->title . ' · ' . $d->category . ($d->lead ? ' · on ' . $d->lead->reference : ''),
        ]);
    }

    /** "L-2026-0012 · Asha Rai · Acme NGO" (also used for the preselected option). */
    public static function leadLabel(Lead $l): string
    {
        return $l->reference . ' · ' . $l->contact_name . ($l->organization ? ' · ' . $l->organization : '') . ($l->status === 'lost' ? ' (lost)' : '');
    }

    private function input(Request $request): array
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1']);
        return [trim((string) ($data['q'] ?? '')), (int) ($data['page'] ?? 1)];
    }

    private function page($rows, callable $map): JsonResponse
    {
        return response()->json(['results' => $rows->take(self::PER_PAGE)->map($map)->values(), 'more' => $rows->count() > self::PER_PAGE]);
    }
}
