{{--
    Email an invoice as a PDF: edit on the left, live preview of the exact email on the right (same look as the booking email composer).
    Vars: $invoice, $kind (booking|collated), $recipient (email, name, label), $toVisible, $defaults (subject, body), $filename, $printUrl, $mailAccounts, $mailAccount
--}}
@php
    $id = 'invoiceEmailModal';
    $__cc = \App\Support\MailCc::current($recipient['email']);
    $accLabel = fn ($a) => $a->from_name ? $a->from_name . ' <' . $a->from_address . '>' : $a->from_address;
@endphp
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Label" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form action="{{ route('admin.invoices.email-send', $invoice) }}" method="POST" class="d-flex flex-column h-100 bm-form" data-preview="{{ route('admin.invoices.email-preview', $invoice) }}" data-kind="invoice" style="min-height:0;">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $id }}Label"><i class="bi bi-envelope-paper me-2"></i>Email invoice {{ $invoice->number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <p class="text-muted small mb-3">Goes to {{ $invoice->coversStays() && $invoice->company_id ? 'the company\'s billing contact' : ($kind === 'stay' ? 'the guest' : 'the guest of this booking') }} with the invoice as a PDF attachment. Edit the text before sending; the preview shows exactly what they receive.@canroute('admin.email-templates.index') <a href="{{ route('admin.email-templates.index') }}" target="_blank">Edit the standard text</a>.@endcanroute</p>
                            <div class="bm-field"><label for="{{ $id }}From">From</label>
                                @if($mailAccounts->count() > 1 || (auth()->user()->isSuperAdmin() && $mailAccounts->count() === 1))
                                    <select name="mail_account_id" id="{{ $id }}From" class="form-select form-select-sm" data-bm-preview>
                                        @foreach($mailAccounts as $acc)<option value="{{ $acc->id }}" @selected((int) old('mail_account_id', $mailAccount?->id) === $acc->id)>{{ $accLabel($acc) }} · {{ $acc->name }}</option>@endforeach
                                    </select>
                                @else
                                    <input type="text" id="{{ $id }}From" class="form-control form-control-sm" value="{{ $mailAccount ? $accLabel($mailAccount) : config('mail.from.name') . ' <' . config('mail.from.address') . '>' }}" readonly disabled>
                                    @if($mailAccount)<input type="hidden" name="mail_account_id" value="{{ $mailAccount->id }}">@endif
                                @endif
                                @if($mailAccounts->count() < 2 && auth()->user()->isSuperAdmin())<div class="text-muted" style="grid-column:2;font-size:.74rem;margin-top:3px;">Only one mail account is set up. <a href="{{ route('admin.settings.index') }}#email" target="_blank">Add more in Settings → Email / SMTP</a> to choose between them here.</div>@endif
                            </div>
                            <div class="bm-field"><label for="{{ $id }}To">To</label>
                                @if($toVisible)<input type="email" name="to" id="{{ $id }}To" class="form-control form-control-sm" value="{{ old('to', $recipient['email']) }}" required @if($noAddress ?? false) placeholder="Type the address to send to" @endif>
                                @if(($noAddress ?? false))
                                    <div class="small text-muted" style="grid-column:2;line-height:1.35;">No email address is on file for {{ $recipient['label'] }}.@if($invoice->coversStays() && $invoice->company_id)<br><label class="d-inline-flex align-items-center gap-2 mt-1" style="white-space:nowrap;"><input type="checkbox" class="form-check-input mt-0" name="save_address" value="1" checked> Save it on the company</label>@endif</div>
                                @endif
                                @else<input type="text" id="{{ $id }}To" class="form-control form-control-sm" value="{{ \App\Support\Contact::email($recipient['email']) }}" readonly disabled title="Sent to the address on file">@endif
                            </div>
                            @if(auth()->user()->isSuperAdmin())
                            <div class="bm-field"><label for="{{ $id }}Cc">Cc</label><input type="text" name="cc" id="{{ $id }}Cc" class="form-control form-control-sm" value="{{ old('cc', implode(', ', $__cc)) }}" placeholder="Add addresses, separated by commas" autocomplete="off" title="Only you (super admin) can change the Cc: the system Cc is prefilled and can be removed for this email."></div>
                            @else
                            <div class="bm-field"><label>Cc</label><input type="text" class="form-control form-control-sm" value="{{ implode(', ', $__cc) }}" placeholder="None — set “CC every outgoing email” in Settings → Email / SMTP" readonly disabled title="Set in Settings → Email / SMTP"></div>
                            @endif
                            <div class="bm-field"><label>PDF</label>
                                <div class="d-flex align-items-center gap-2 small"><i class="bi bi-file-earmark-pdf text-danger"></i><span>{{ $filename }}</span>
                                    @if($printUrl)<a href="{{ $printUrl }}" target="_blank" rel="noopener" class="text-nowrap"><i class="bi bi-box-arrow-up-right"></i> View</a>@endif</div>
                            </div>
                            <div class="mb-3 mt-3">
                                <label class="form-label" for="{{ $id }}Subject">Subject</label>
                                <input type="text" name="subject" id="{{ $id }}Subject" class="form-control" value="{{ old('subject', $defaults['subject']) }}" required maxlength="255" data-bm-preview>
                            </div>
                            <div class="mb-0">
                                <label class="form-label" for="{{ $id }}Body">Message</label>
                                <textarea name="body" id="{{ $id }}Body" rows="14" class="form-control" required data-bm-preview>{{ old('body', $defaults['body']) }}</textarea>
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small fw-semibold text-muted">Preview</span>
                                <span class="small text-muted bm-status" aria-live="polite"></span>
                            </div>
                            <iframe class="bm-preview" title="Email preview" sandbox="allow-same-origin"></iframe>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <span class="small text-muted me-auto">Sent emails are kept with the invoice and in History.</span>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn text-white" style="background:#C9A227;"><i class="bi bi-send me-1"></i>Send Email</button>
                </div>
            </form>
        </div>
    </div>
</div>
