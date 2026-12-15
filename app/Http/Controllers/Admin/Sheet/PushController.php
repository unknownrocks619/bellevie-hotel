<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\PushItem;
use App\Services\Sheet\PushQueue;
use App\Services\Sheet\SheetPush;
use App\Services\Sheet\SyncException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Client Sheet → Excel data → "Send changes to the Google Sheet": off / preview / on, the columns, send now, test sending. */
class PushController extends Controller
{
    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode'      => ['required', 'in:off,preview,on'],
            'columns'   => ['nullable', 'array'],
            'columns.*' => ['string', 'in:' . implode(',', array_keys(SheetPush::COLUMNS))],
        ]);
        if ($data['mode'] !== 'off' && !SheetPush::ready()) {
            return $this->back()->with('error', 'Choose the Google Sheet and set up the service account key first (see the card above).');
        }
        $columns = array_values(array_intersect(array_keys(SheetPush::COLUMNS), $data['columns'] ?? []));
        if ($data['mode'] !== 'off' && !$columns) {
            return $this->back()->with('error', 'Switch on at least one column to send.');
        }
        $was = PushQueue::mode();
        Setting::set('sheet_push_mode', $data['mode'], 'sheet');
        Setting::set('sheet_push_columns', json_encode($columns), 'sheet');
        if ($data['mode'] === 'off') {
            // changes waiting from before must not suddenly go out when it is switched on again
            PushItem::pending()->update(['processed_at' => now()]);
        }
        Setting::set('sheet_push_retry_after', '', 'sheet');

        return $this->back()->with('success', match (true) {
            $data['mode'] === 'off'     => 'Sending to the Google Sheet is switched off.',
            $data['mode'] === 'preview' => 'Preview is on: changes made from now on are listed in the history as "would be sent". Nothing is written to the sheet.',
            $was === 'on'               => 'The Google Sheet settings were saved.',
            default                     => 'Sending is on: changes made from now on are written to the Google Sheet within a minute.',
        });
    }

    /** Send what is waiting right now instead of at the next check. */
    public function run(Request $request, SheetPush $push): RedirectResponse
    {
        if (PushQueue::mode() === 'off') {
            return $this->back()->with('error', 'Sending to the Google Sheet is switched off.');
        }
        try {
            $run = $push->run('manual', $request->user()->id, takeOver: true);
        } catch (SyncException $e) {
            return $this->back()->with('error', $e->getMessage());
        }
        if (!$run) {
            return $this->back()->with('success', 'Nothing is waiting to be sent.');
        }

        return $run->status === 'ok' ? $this->back()->with('success', $run->message) : $this->back()->with('error', $run->message);
    }

    /** Test sending: tabs found for every building and whether Google lets the account edit. Writes nothing. */
    public function test(SheetPush $push): RedirectResponse
    {
        return $this->back()->with('sheet_push_test', $push->check());
    }

    private function back(): RedirectResponse
    {
        return redirect(route('admin.sheet-setup.data.index') . '#sendToSheet');
    }
}
