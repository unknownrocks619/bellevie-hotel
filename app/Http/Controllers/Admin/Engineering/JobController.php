<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Eng\JobPhoto;
use App\Services\Engineering\EngineeringException;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\PhotoStore;
use App\Services\Engineering\Warnings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One reported problem: finish it, cancel it, look at its photos. */
class JobController extends EngineeringController
{
    /**
     * What the finish form sends, for a problem and for a regular check alike. Without "See costs" the cost is not on the
     * form, and one posted anyway is not taken.
     */
    public static function doneRules(bool $seeCosts): array
    {
        $rules = [
            'done_note' => 'nullable|string|max:4000',
            'done_by_name' => 'nullable|string|max:120',
            'paid_by' => ['nullable', Rule::in(array_keys(Job::PAID_BY))],
        ] + PhotoStore::rules();

        return $seeCosts ? $rules + ['cost' => 'nullable|numeric|min:0|max:999999999'] : $rules;
    }

    /** GET: the form. POST: save it to the history. */
    public function finish(Request $request, Job $job, PhotoStore $store)
    {
        if (!$job->isOpen()) {
            return redirect()->route('admin.engineering.work.index')->with('error', 'This job is already finished or cancelled.');
        }
        if ($request->isMethod('GET')) {
            $job->load(['asset', 'room', 'reporter', 'photos']);

            return view('admin.engineering.finish', [
                'job' => $job,
                'asset' => $job->asset,
                'warnings' => $job->asset ? Warnings::for($job->asset, $job->fault ?? '') : [],
                'seeCosts' => $this->seeCosts(),
                // pieces in Engineering stock that can be used, and how many more wait for their details
                'pieces' => Asset::inStock()->whereNotNull('item_id')->whereNotNull('details_done_at')->orderBy('type')->orderBy('id')->get(),
                'waiting' => Asset::needsDetails()->count(),
            ]);
        }

        $data = $request->validate(['done_note' => 'required|string|max:4000',
            'part' => ['nullable', 'regex:/^(other|stock:\d+)$/'],   // none, something else, or a piece from stock
            'part_name' => 'nullable|required_if:part,other|string|max:255',
            'part_serial' => 'nullable|string|max:120',
            'part_warranty_months' => 'nullable|integer|min:0|max:600',
        ] + self::doneRules($this->seeCosts()), PhotoStore::messages() + [
            'done_note.required' => 'Say what was done.',
            'part_name.required_if' => 'Name the part that was used.',
        ]);
        if (($data['part'] ?? null) !== 'other') {
            unset($data['part_name'], $data['part_serial'], $data['part_warranty_months']);
        }
        if (str_starts_with($data['part'] ?? '', 'stock:')) {
            $data['part_stock_id'] = (int) substr($data['part'], 6);
        }

        try {
            $done = Jobs::finish($job, $data, $this->user());
        } catch (EngineeringException $e) {
            // still open: the piece or its stock was the trouble, so what was typed is kept
            return $job->fresh()->isOpen()
                ? back()->withInput()->with('error', $e->getMessage())
                : redirect()->route('admin.engineering.work.index')->with('error', $e->getMessage());
        }
        $trouble = $this->attachPhotos($request, $done, $store, 'finish');
        $next = $done->asset_id
            ? redirect()->route('admin.engineering.machines.show', $done->asset_id)
            : redirect()->route('admin.engineering.work.index');

        return $trouble ? $next->with('error', 'Saved to history. ' . $trouble) : $next->with('success', 'Saved to history.');
    }

    public function cancel(Request $request, Job $job)
    {
        $data = $request->validate(['reason' => 'required|string|max:255'], ['reason.required' => 'Say why the report is cancelled.']);
        // from the finish form there is nothing to go back to: the job is closed now
        $from = url()->previous();
        $next = str_contains($from, '/finish') ? redirect()->route('admin.engineering.work.index') : redirect()->to($from);

        try {
            Jobs::cancel($job, $data['reason'], $this->user());
        } catch (EngineeringException $e) {
            return $next->with('error', $e->getMessage());
        }

        return $next->with('success', 'Report cancelled.');
    }

    public function photo(Job $job, JobPhoto $photo, PhotoStore $store)
    {
        abort_unless($photo->job_id === $job->id, 404);

        return redirect()->away($store->signedUrl($photo));
    }
}
