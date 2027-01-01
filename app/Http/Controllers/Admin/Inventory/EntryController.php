<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvDocument;
use App\Models\InvLocation;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;
use Illuminate\Http\Request;

/** Every stock entry (all types) in one list, the entry view, and reversal (super admin). */
class EntryController extends InventoryController
{
    public const TABS = [
        'all' => 'All', 'draft' => 'Drafts', 'pending_approval' => 'Awaiting approval', 'posted' => 'Posted', 'reversed' => 'Reversed',
    ];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';
        $limit = $this->limit();
        $base = $limit->documents(InvDocument::query())
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('location'), fn ($q) => $q->where(fn ($w) => $w->where('from_location_id', $request->location)->orWhere('to_location_id', $request->location)))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('doc_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('doc_date', '<=', $request->to))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%' . $request->q . '%')
                // A bill number is searched only where the whole bill is theirs.
                ->orWhere(fn ($b) => $limit->ownedDocuments($b)->where('bill_number', 'like', '%' . $request->q . '%'))));

        $counts = (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $entries = (clone $base)->when($tab !== 'all', fn ($q) => $q->where('status', $tab))
            ->with(['fromLocation', 'toLocation', 'supplier', 'creator'])->withCount('lines')
            ->orderByDesc('doc_date')->orderByDesc('id')->paginate(30)->withQueryString();
        $limit->trimEach($entries->getCollection());

        return view('admin.inventory.entries.index', [
            'entries' => $entries, 'tab' => $tab, 'counts' => $counts, 'locations' => $limit->places(InvLocation::ordered()->get()),
            'seeCosts' => $this->seeCosts(),
        ]);
    }

    public function show(InvDocument $document)
    {
        $limit = $this->limit();
        $mayChange = $limit->owns($document);
        $document->load(['lines.item', 'lines.poLine', 'lines.department', 'parent', 'handovers.toLocation', 'attachments.uploader', 'movements.location', 'fromLocation', 'toLocation', 'supplier', 'purchaseOrder',
            'creator', 'poster', 'approver', 'reverses', 'reversedBy']);
        if ($limit->active()) {
            $this->onlyTheirs($document, $limit);
        }

        return view('admin.inventory.entries.show', [
            'doc' => $document, 'seeCosts' => $this->seeCosts(), 'mayChange' => $mayChange,
        ] + ($mayChange ? [] : ['historyRecord' => false]));
    }

    /** What is left on the page for someone limited: their lines, their locations' movements, and links they may follow. */
    private function onlyTheirs(InvDocument $document, \App\Support\DepartmentLimit $limit): void
    {
        $limit->trim($document);
        $document->setRelation('movements', $document->movements->filter(fn ($m) => $limit->has((int) $m->location_id))->values());
        $document->setRelation('handovers', $document->handovers->filter(fn ($h) => $limit->sees($h))->values());
        foreach (['parent', 'reverses', 'reversedBy', 'purchaseOrder'] as $link) {
            if ($document->$link && !$limit->sees($document->$link)) {
                $document->setRelation($link, null);
            }
        }
    }

    public function reverse(Request $request, InvDocument $document, StockPoster $poster)
    {
        $data = $request->validate(['note' => 'required|string|max:500']);
        try {
            $rev = $poster->reverse($document, $this->user(), $data['note']);
        } catch (StockException|\LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('admin.inventory.entries.show', $rev)->with('success', "{$document->number} reversed by {$rev->number}.");
    }
}
