{{--
    Email composer modal on the booking page: edit on the left, live preview of the exact email on the right.
    $modalId, $kind (confirmation|thank_you), $action, $title, $icon, $subject, $body, $note (HTML), $footerNote (optional),
    $mailAccounts (accounts the user may send from), $mailAccount (the one used by default)
--}}
@php
    $__to = !empty($recipient) ? $recipient->email : $booking->guest_email;   // another person on the booking, or the primary contact
    $__cc = \App\Support\MailCc::current($__to);
@endphp
<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form action="{{ $action }}" method="POST" class="d-flex flex-column h-100 bm-form" data-preview="{{ route('admin.bookings.email-preview', $booking) }}" data-kind="{{ $kind }}" style="min-height:0;">
                @csrf
                @if(!empty($backAfterSend))<input type="hidden" name="_back" value="1">@endif
                @if(!empty($recipient))<input type="hidden" name="person_id" value="{{ $recipient->id }}">@endif
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $modalId }}Label"><i class="bi {{ $icon }} me-2"></i>{{ $title }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <p class="text-muted small mb-3">{!! $note !!}</p>
                            <div class="bm-field"><label for="{{ $modalId }}From">From</label>
                                @if(($mailAccounts ?? collect())->count() > 1 || (auth()->user()->isSuperAdmin() && ($mailAccounts ?? collect())->count() === 1))
                                    <select name="mail_account_id" id="{{ $modalId }}From" class="form-select form-select-sm">
                                        @foreach($mailAccounts as $acc)<option value="{{ $acc->id }}" @selected((int) old('mail_account_id', $mailAccount?->id) === $acc->id)>{{ $acc->fromLabel() }} · {{ $acc->name }}</option>@endforeach
                                    </select>
                                @else
                                    <input type="text" id="{{ $modalId }}From" class="form-control form-control-sm" value="{{ !empty($mailAccount) ? $mailAccount->fromLabel() : config('mail.from.name') . ' <' . config('mail.from.address') . '>' }}" readonly disabled title="{{ !empty($mailAccount) ? 'Sends through the ' . $mailAccount->name . ' account' : 'Server default mail settings' }}">
                                    @if(!empty($mailAccount))<input type="hidden" name="mail_account_id" value="{{ $mailAccount->id }}">@endif
                                @endif
                                @if(($mailAccounts ?? collect())->count() < 2 && auth()->user()->isSuperAdmin())<div class="text-muted" style="grid-column:2;font-size:.74rem;margin-top:3px;">Only one mail account is set up. <a href="{{ route('admin.settings.index') }}#email" target="_blank">Add more in Settings → Email / SMTP</a> to choose between them here.</div>@endif
                            </div>
                            <div class="bm-field"><label>To</label><input type="text" class="form-control form-control-sm" value="{{ !empty($recipient) ? $recipient->full_name . ' · ' : '' }}{{ \App\Support\Contact::email($__to) }}" readonly disabled></div>
                            @if(auth()->user()->isSuperAdmin())
                            <div class="bm-field"><label for="{{ $modalId }}Cc">Cc</label><input type="text" name="cc" id="{{ $modalId }}Cc" class="form-control form-control-sm" value="{{ old('cc', implode(', ', $__cc)) }}" placeholder="Add addresses, separated by commas" autocomplete="off" title="Only you (super admin) can change the Cc: the system Cc from Settings is prefilled and can be removed for this email."></div>
                            @else
                            <div class="bm-field"><label>Cc</label><input type="text" class="form-control form-control-sm" value="{{ implode(', ', $__cc) }}" placeholder="None — set “CC every outgoing email” in Settings → Email / SMTP" readonly disabled title="Set in Settings → Email / SMTP"></div>
                            @endif
                            <div class="mb-3 mt-3">
                                <label class="form-label" for="{{ $modalId }}Subject">Subject</label>
                                <input type="text" name="subject" id="{{ $modalId }}Subject" class="form-control" value="{{ old('subject', $subject) }}" required data-bm-preview>
                            </div>
                            <div class="mb-0">
                                <label class="form-label" for="{{ $modalId }}Body">Message</label>
                                <textarea name="body" id="{{ $modalId }}Body" rows="16" class="form-control" required data-bm-preview>{{ old('body', $body) }}</textarea>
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
                    @if(!empty($footerNote))<span class="small text-muted me-auto">{{ $footerNote }}</span>@endif
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn text-white" style="background:#C9A227;"><i class="bi bi-send me-1"></i>Send Email</button>
                </div>
            </form>
        </div>
    </div>
</div>
