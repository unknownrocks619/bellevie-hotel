<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Sheet\Room;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\RoomBlock;

/** The work list: open problems, regular checks that are due, and warranties about to end. */
class WorkController extends EngineeringController
{
    public function index()
    {
        $checkDays = EngineeringSettings::checkNoticeDays();
        $warrantyDays = EngineeringSettings::warrantyNoticeDays();
        $checks = Asset::installed()->checkDue($checkDays)->with('room')->orderBy('next_check_on')->orderBy('id')->get();
        $today = EngineeringSettings::today()->toDateString();

        return view('admin.engineering.work', [
            'problems' => Job::open()->where('kind', 'problem')->with(['asset', 'room', 'reporter', 'photos'])
                ->orderByDesc('reported_at')->orderByDesc('id')->get(),
            'checks' => $checks,
            'overdue' => $checks->filter(fn (Asset $a) => $a->next_check_on->toDateString() < $today)->count(),
            'ending' => Asset::warrantyEndingWithin($warrantyDays)->with(['room', 'parent.room', 'supplier'])
                ->orderBy('warranty_ends_on')->orderBy('id')->get(),
            'warrantyDays' => $warrantyDays,
            'blockedRooms' => Room::where('status', 'blocked')->where('block_reason', 'like', RoomBlock::PREFIX . '%')->count(),
            // one purchase of one item is one thing to fill in, however many pieces it brought
            'needDetails' => Asset::needsDetails()->get(['id', 'item_id', 'document_id'])
                ->unique(fn (Asset $a) => $a->document_id . '-' . $a->item_id)->count(),
        ]);
    }
}
