{{--
    Send composer (modal). $method = link | attachment, $draft (subject, body), $accounts, $account, $cc.
    The link email is edited here; the code email is sent from its template and previewed (code hidden).
--}}
@php
    $isLink = $method === 'link';
    $mid = 'dxSend' . ucfirst($method);
    $seeContacts = \App\Support\Contact::visible();
@endphp
<div class="modal fade" id="{{ $mid }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form action="{{ route('admin.documents.send', $document) }}" method="POST" class="d-flex flex-column h-100 dx-composer"
                data-preview="{{ route('admin.documents.preview', $document) }}" data-kind="{{ $isLink ? 'sign_link' : 'attachment' }}" style="min-height:0;">
                @csrf
                <input type="hidden" name="method" value="{{ $method }}">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi {{ $isLink ? 'bi-link-45deg' : 'bi-paperclip' }} me-2"></i>{{ $isLink ? 'Send signing link' : 'Email the PDF to sign' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <p class="text-muted small mb-3">
                                @if($isLink)
                                    Two emails go out: this one with the link, then a second one with the 6-digit code. The link works for {{ \App\Models\Document::linkDays() }} days. Sending again replaces any earlier link and code.
                                @else
                                    The current PDF (version {{ $document->currentVersion?->version }}) is attached. When the signed copy comes back, use <strong>Record signed copy</strong>.
                                @endif
                            </p>
                            <div class="mb-2"><label class="form-label small mb-1">From</label>
                                @if($accounts->count() > 1)
                                    <select name="mail_account_id" class="form-select form-select-sm">
                                        @foreach($accounts as $acc)<option value="{{ $acc->id }}" @selected((int) old('mail_account_id', $account?->id) === $acc->id)>{{ $acc->fromLabel() }} · {{ $acc->name }}</option>@endforeach
                                    </select>
                                @else
                                    <input type="text" class="form-control form-control-sm" value="{{ $account ? $account->fromLabel() : config('mail.from.name') . ' <' . config('mail.from.address') . '>' }}" readonly disabled>
                                    @if($account)<input type="hidden" name="mail_account_id" value="{{ $account->id }}">@endif
                                @endif
                            </div>
                            <div class="mb-2"><label class="form-label small mb-1">To</label>
                                <input type="email" name="to" class="form-control form-control-sm"
                                    value="{{ \App\Support\Contact::inputValue(old('to'), $document->signer_email) }}"
                                    placeholder="{{ \App\Support\Contact::placeholder($document->signer_email, 'signer@company.com') }}"
                                    @if(\App\Support\Contact::canRequire($document->signer_email)) required @endif>
                            </div>
                            <div class="mb-3"><label class="form-label small mb-1">Cc</label>
                                <input type="text" class="form-control form-control-sm" value="{{ implode(', ', $cc) }}" placeholder="{{ $isLink ? 'None: the link and code go to the signer only' : 'None — set “CC every outgoing email” in Settings → Email / SMTP' }}" readonly disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Subject</label>
                                <input type="text" name="subject" class="form-control" maxlength="255" value="{{ old('subject', $draft['subject']) }}" required data-dx-preview>
                            </div>
                            <div class="mb-0">
                                <label class="form-label">Message</label>
                                <textarea name="body" rows="14" class="form-control" maxlength="10000" required data-dx-preview>{{ old('body', $draft['body']) }}</textarea>
                                @if($isLink)<div class="form-text"><code>[sign_button]</code> becomes the “Review and sign” button and <code>[sign_link]</code> the plain link.</div>@endif
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                @if($isLink)
                                <div class="btn-group btn-group-sm" role="group">
                                    <button type="button" class="btn btn-outline-secondary active" data-dx-kind="sign_link">1 · Link email</button>
                                    <button type="button" class="btn btn-outline-secondary" data-dx-kind="sign_code">2 · Code email</button>
                                </div>
                                @else
                                <span class="small fw-semibold text-muted">Preview</span>
                                @endif
                                <span class="small text-muted dx-status" aria-live="polite"></span>
                            </div>
                            <iframe class="dx-preview" title="Email preview" sandbox="allow-same-origin" style="width:100%;height:560px;border:1px solid #e6e8ec;border-radius:8px;background:#fff;"></iframe>
                            @if($isLink)<div class="form-text">The code is hidden here and in every copy the hotel keeps. Only the signer's inbox has it.</div>@endif
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn text-white" style="background:#C9A227;"><i class="bi bi-send me-1"></i>{{ $isLink ? 'Send link and code' : 'Send email' }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
