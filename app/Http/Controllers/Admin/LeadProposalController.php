<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadProposal;
use App\Models\LeadProposalFile;
use App\Models\RateType;
use App\Services\InvoicePdf;
use App\Services\LeadFiles;
use App\Services\LeadProposals;
use App\Support\Contact;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The lead page's Proposal tab: stage 2 of the client lifecycle, "Service proposal submitted".
 * A proposal goes to the client by email (recipients, status Sent / Opened / Awaiting feedback) or physically (courier, receiver, and a
 * signed proof of receipt that is mandatory). Recording one moves the lead on through the "A service proposal is submitted" step of
 * Settings → Statuses. Needs "Record service proposals" (leads.proposal_record); opening a file needs "Open proposal files".
 * Validation errors go to the "proposal" bag so they show on that tab only.
 */
class LeadProposalController extends Controller
{
    public function store(Request $request, Lead $lead, LeadFiles $leadFiles)
    {
        $channel = $request->input('channel');
        abort_unless(in_array($channel, [LeadProposal::EMAIL, LeadProposal::PHYSICAL], true), 422);
        $data = $this->validated($request, $lead, $channel, null);

        $uploads = $this->uploads($request, $channel);
        $pdf = $this->proformaPdf($request, $lead, $data, $channel, null);
        if (is_string($pdf)) {
            return $this->failed($pdf);
        }
        $stored = $this->push($leadFiles, array_merge($pdf ? [$pdf] : [], $uploads));
        $pdf && @unlink($pdf->getRealPath());
        if (is_string($stored)) {
            return $this->failed($stored);
        }

        try {
            $proposal = DB::transaction(function () use ($request, $lead, $channel, $data, $stored) {
                $proposal = $lead->proposals()->create($this->columns($lead, $channel, $data) + ['channel' => $channel, 'created_by' => $request->user()->id]);
                $this->attach($proposal, $stored, $request);

                return $proposal;
            });
        } catch (\Throwable $e) {
            $leadFiles->forget($stored);
            throw $e;
        }

        $this->recorded($lead, $proposal);

        return redirect()->to(route('admin.leads.show', $lead) . '#proposal-' . $proposal->id)->with('success', $channel === LeadProposal::EMAIL ? 'Email proposal recorded.' : 'Delivery recorded.');
    }

    public function update(Request $request, Lead $lead, LeadProposal $proposal, LeadFiles $leadFiles)
    {
        abort_unless($proposal->lead_id === $lead->id, 404);
        $data = $this->validated($request, $lead, $proposal->channel, $proposal);

        $uploads = $this->uploads($request, $proposal->channel);
        $pdf = $this->proformaPdf($request, $lead, $data, $proposal->channel, $proposal);
        if (is_string($pdf)) {
            return $this->failed($pdf);
        }
        $stored = $this->push($leadFiles, array_merge($pdf ? [$pdf] : [], $uploads));
        $pdf && @unlink($pdf->getRealPath());
        if (is_string($stored)) {
            return $this->failed($stored);
        }

        $gone = collect();
        try {
            DB::transaction(function () use ($request, $lead, $proposal, $data, $stored, &$gone) {
                $proposal->update($this->columns($lead, $proposal->channel, $data, $proposal));
                // Removed attachments; a new proof of receipt replaces the old one.
                $remove = collect($data['remove_files'] ?? [])->map(fn ($id) => (int) $id);
                if ($proposal->isPhysical() && $stored) {
                    $remove = $remove->merge($proposal->files->where('kind', 'proof')->pluck('id'));
                }
                $gone = $proposal->files()->whereIn('id', $remove->unique()->all())->get();
                $gone->each->delete();
                $this->attach($proposal, $stored, $request);
            });
        } catch (\Throwable $e) {
            $leadFiles->forget($stored);
            throw $e;
        }
        $leadFiles->forget($gone->map(fn (LeadProposalFile $f) => ['public_id' => $f->public_id, 'resource_type' => $f->resource_type])->all());

        $lead->log('proposal', 'Proposal ' . ($proposal->reference ?: 'record') . ($proposal->isEmail() ? ' (email)' : ' (delivery)') . ' updated', ['proposal_id' => $proposal->id]);

        return redirect()->to(route('admin.leads.show', $lead) . '#proposal-' . $proposal->id)->with('success', 'Proposal record saved.');
    }

    /** Sent / Opened / Awaiting feedback, set by hand (the hotel's mail does not tell when an email is opened). */
    public function status(Request $request, Lead $lead, LeadProposal $proposal)
    {
        abort_unless($proposal->lead_id === $lead->id && $proposal->isEmail(), 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(LeadProposal::STATUSES))]]);

        if ($proposal->status !== $data['status']) {
            $proposal->update(['status' => $data['status'], 'status_at' => now()]);
            $lead->log('proposal', 'Proposal ' . ($proposal->reference ?: 'by email') . ' marked ' . $proposal->statusLabel(), ['proposal_id' => $proposal->id]);
        }

        return redirect()->to(route('admin.leads.show', $lead) . '#proposal-' . $proposal->id)->with('success', 'Proposal marked ' . $proposal->statusLabel() . '.');
    }

    public function destroy(Lead $lead, LeadProposal $proposal, LeadFiles $leadFiles)
    {
        abort_unless($proposal->lead_id === $lead->id, 404);
        $files = $proposal->files->map(fn (LeadProposalFile $f) => ['public_id' => $f->public_id, 'resource_type' => $f->resource_type])->all();
        $label = ($proposal->reference ?: 'record') . ($proposal->isEmail() ? ' (email)' : ' (delivery)');
        $proposal->delete();
        $leadFiles->forget($files);
        $lead->log('proposal', "Proposal {$label} deleted");

        return redirect()->to(route('admin.leads.show', $lead) . '#proposal')->with('success', 'Proposal record deleted.');
    }

    /** Open an attachment or the proof of receipt: a 5-minute signed link to the private Cloudinary asset. */
    public function file(Lead $lead, LeadProposalFile $file, LeadFiles $leadFiles)
    {
        abort_unless($file->proposal && (int) $file->proposal->lead_id === (int) $lead->id, 404);

        return redirect()->away($leadFiles->signedUrl($file->asLeadFile()));
    }

    // ── Internals ───────────────────────────────────────────────

    private function recorded(Lead $lead, LeadProposal $proposal): void
    {
        $ref = $proposal->reference ? "Proposal {$proposal->reference}" : 'Proposal';
        $lead->log('proposal', $proposal->isEmail()
            ? "{$ref} sent by email to " . ($proposal->recipientNames() ?: 'the client')
            : "{$ref} delivered by hand: received by {$proposal->receiver_name}" . ($proposal->receiver_title ? " ({$proposal->receiver_title})" : ''),
            ['proposal_id' => $proposal->id, 'channel' => $proposal->channel]);
        LeadProposals::afterRecorded($lead, $proposal);
    }

    private function validated(Request $request, Lead $lead, string $channel, ?LeadProposal $existing): array
    {
        $email = $channel === LeadProposal::EMAIL;
        $masked = !Contact::visible();

        if ($email) {
            // Blank recipient rows are ignored. Staff who can't see contact details can only write to the lead itself (as when emailing it);
            // editing a record keeps the recipients it already has.
            $rows = collect($request->input('recipients', []))->filter(fn ($r) => is_array($r) && trim(implode('', $r)) !== '')->values();
            if ($masked) {
                $first = $rows->first() ?? [];
                $rows = $existing ? collect($existing->recipients ?? [])
                    : collect([['name' => $first['name'] ?? $lead->contact_name, 'title' => $first['title'] ?? $lead->position, 'email' => $lead->email]]);
            }
            $request->merge(['recipients' => $rows->all()]);
        }

        $rules = [
            'proforma_id'  => ['nullable', Rule::exists('proformas', 'id')->where('lead_id', $lead->id)],
            'rate_type_id' => ['nullable', 'integer', 'exists:rate_types,id'],
            'occurred_at'  => ['required', 'date', 'before_or_equal:now'],
            'valid_until'  => ['nullable', 'date', function ($attr, $value, $fail) use ($request) {
                try {
                    if (Carbon::parse($value)->startOfDay()->lt(Carbon::parse($request->input('occurred_at'))->startOfDay())) {
                        $fail('The proposal cannot be valid until a date before it was ' . ($request->input('channel') === 'physical' ? 'delivered.' : 'sent.'));
                    }
                } catch (\Throwable $e) {
                }
            }],
            'rooms'        => ['nullable', 'array', 'max:30'],
            'rooms.*'      => ['string', 'max:80'],
            'services'     => ['nullable', 'array', 'max:30'],
            'services.*'   => ['string', 'max:80'],
            'summary'      => ['nullable', 'string', 'max:5000'],
            'remove_files' => ['nullable', 'array'],
            'remove_files.*' => ['integer'],
        ];
        if ($email) {
            $rules += [
                'status'               => ['nullable', Rule::in(array_keys(LeadProposal::STATUSES))],
                'attach_proforma_pdf'  => ['nullable', 'boolean'],
                'recipients'           => ['required', 'array', 'min:1', 'max:20'],
                'recipients.*.name'    => ['required', 'string', 'max:150'],
                'recipients.*.title'   => ['nullable', 'string', 'max:150'],
                'recipients.*.email'   => ['required', 'email', 'max:255'],
                'files'                => ['nullable', 'array', 'max:' . LeadFiles::MAX_FILES],
                'files.*'              => ['file', 'mimes:' . LeadFiles::MIMES, 'max:' . LeadFiles::MAX_KB],
            ];
        } else {
            $needsProof = !$existing?->files()->where('kind', 'proof')->exists();
            $rules += [
                'delivered_by'   => ['required', 'string', 'max:150'],
                'receiver_name'  => ['required', 'string', 'max:150'],
                'receiver_title' => ['required', 'string', 'max:150'],
                'proof'          => [$needsProof ? 'required' : 'nullable', 'file', 'mimes:' . LeadFiles::MIMES, 'max:' . LeadFiles::MAX_KB],
            ];
        }

        $mb = LeadFiles::MAX_KB / 1024;
        $messages = [
            'occurred_at.required'         => $email ? 'Enter the date the proposal was sent.' : 'Enter the date and time it was dropped off.',
            'occurred_at.date'             => 'That date is not valid.',
            'occurred_at.before_or_equal'  => $email ? 'The sent date cannot be in the future.' : 'The drop-off time cannot be in the future.',
            'recipients.required'          => 'Add at least one recipient.',
            'recipients.min'               => 'Add at least one recipient.',
            'recipients.*.name.required'   => 'Every recipient needs a full name.',
            'recipients.*.email.required'  => 'Every recipient needs an email address.',
            'recipients.*.email.email'     => 'One of the recipient email addresses is not valid.',
            'delivered_by.required'        => 'Say who delivered it.',
            'receiver_name.required'       => 'Enter the full name of the person who received it.',
            'receiver_title.required'      => 'Enter the receiver\'s job title.',
            'proof.required'               => 'Upload the signed proof of receipt: a delivery cannot be saved without it.',
            'proof.mimes'                  => 'The proof must be a photo (JPG, PNG, WebP, HEIC) or a PDF.',
            'proof.max'                    => "The proof can be up to {$mb} MB.",
            'proof.file'                   => 'The proof could not be uploaded. Please try again.',
            'files.max'                    => 'Attach up to ' . LeadFiles::MAX_FILES . ' files at a time.',
            'files.*.mimes'                => 'Attachments must be photos (JPG, PNG, WebP, HEIC) or PDFs.',
            'files.*.max'                  => "Each file can be up to {$mb} MB.",
            'files.*.file'                 => 'One of the files could not be uploaded. Please try again.',
        ];

        $data = $request->validateWithBag('proposal', $rules, $messages);

        if (!empty($data['remove_files']) && $existing) {
            $data['remove_files'] = $existing->files()->whereIn('id', $data['remove_files'])->pluck('id')->all();
        }

        return $data;
    }

    /** The columns a proposal is saved with. A proforma and rate type are kept as text as well as by id. */
    private function columns(Lead $lead, string $channel, array $data, ?LeadProposal $existing = null): array
    {
        $proforma = !empty($data['proforma_id']) ? $lead->proformas()->find($data['proforma_id']) : null;
        $rate = !empty($data['rate_type_id']) ? RateType::find($data['rate_type_id']) : null;
        $rateKept = $existing && $existing->rate_type_id && (int) $existing->rate_type_id === (int) ($data['rate_type_id'] ?? 0); // the same rate keeps the label it was offered at

        $cols = [
            'proforma_id'    => $proforma?->id,
            'reference'      => $proforma?->number,
            'rate_type_id'   => $rate?->id,
            'rate_type_name' => $rate ? ($rateKept ? $existing->rate_type_name : $rate->label()) : null,
            'occurred_at'    => Carbon::parse($data['occurred_at']),
            'valid_until'    => $data['valid_until'] ?? null,
            'rooms'          => array_values(array_unique($data['rooms'] ?? [])),
            'services'       => array_values(array_unique($data['services'] ?? [])),
            'summary'        => $data['summary'] ?? null,
        ];
        if ($channel === LeadProposal::EMAIL) {
            $status = $data['status'] ?? 'sent';
            $cols += [
                'recipients' => collect($data['recipients'])->map(fn ($r) => ['name' => trim($r['name']), 'title' => trim((string) ($r['title'] ?? '')) ?: null, 'email' => trim($r['email'])])->all(),
                'status'     => $status,
                'status_at'  => $existing && $existing->status === $status ? $existing->status_at : now(),
            ];
        } else {
            $cols += ['delivered_by' => trim($data['delivered_by']), 'receiver_name' => trim($data['receiver_name']), 'receiver_title' => trim($data['receiver_title'])];
        }

        return $cols;
    }

    /** @return \Illuminate\Http\UploadedFile[] the attachments of an email, or the single proof of a delivery */
    private function uploads(Request $request, string $channel): array
    {
        return $channel === LeadProposal::EMAIL
            ? array_values(array_filter($request->file('files', []) ?? []))
            : array_values(array_filter([$request->file('proof')]));
    }

    /**
     * "Attach the PDF of the proforma": the proforma's PDF as a file to keep with an email record, so what went to the client is on file.
     * Only for a user who may open proformas, only when a proforma is chosen, and not twice (an edit keeps the copy it already has).
     *
     * @return \Illuminate\Http\UploadedFile|string|null the PDF (a temporary file the caller removes), a message when it could not be made, or null
     */
    private function proformaPdf(Request $request, Lead $lead, array $data, string $channel, ?LeadProposal $existing): \Illuminate\Http\UploadedFile|string|null
    {
        if ($channel !== LeadProposal::EMAIL || !$request->boolean('attach_proforma_pdf') || empty($data['proforma_id']) || !$request->user()->canRoute('admin.leads.proformas.show')) {
            return null;
        }
        $proforma = $lead->proformas()->find($data['proforma_id']);
        if (!$proforma) {
            return null;
        }
        $name = "Proforma-{$proforma->number}.pdf";
        if ($existing && $existing->files()->where('name', $name)->exists()) {
            return null;
        }
        try {
            $bytes = app(InvoicePdf::class)->renderProforma($proforma);
        } catch (\Throwable $e) {
            report($e);

            return "The proforma PDF could not be made ({$e->getMessage()}). Nothing was saved; untick the PDF to save without it.";
        }
        $path = tempnam(sys_get_temp_dir(), 'pfpdf');
        file_put_contents($path, $bytes);

        return new \Illuminate\Http\UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /** Upload first: if Cloudinary refuses, nothing is saved and what was typed stays in the form. @return array|string the stored files, or a message */
    private function push(LeadFiles $leadFiles, array $uploads): array|string
    {
        $stored = [];
        try {
            foreach ($uploads as $f) {
                $stored[] = $leadFiles->store($f);
            }
        } catch (\Throwable $e) {
            report($e);
            $leadFiles->forget($stored);

            return "A file couldn't be saved to storage ({$e->getMessage()}). Nothing was saved; please try again.";
        }

        return $stored;
    }

    private function attach(LeadProposal $proposal, array $stored, Request $request): void
    {
        foreach ($stored as $s) {
            $proposal->files()->create($s + ['kind' => $proposal->isPhysical() ? 'proof' : 'attachment', 'uploaded_by' => $request->user()->id]);
        }
    }

    private function failed(string $message)
    {
        return back()->withInput()->with('error', $message);
    }
}
