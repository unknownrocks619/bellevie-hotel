{{--
    "No show" dialog on the booking page. Left: reason (Settings → Bookings), internal note, "Send apology email"
    (ticked by default) and the email fields. Right: the rendered email, hidden when the box is unticked.
    Vars: $booking, $noShowReasons, $subject, $body, $note, $mailAccounts, $mailAccount (from composerData('no_show')).
--}}
@php
    $__cc = \App\Support\MailCc::current($booking->guest_email);
    $hasEmail = (bool) $booking->guest_email;
    $sendOld = old('send_email', $hasEmail ? '1' : '0') === '1' && $hasEmail;
    $reasonOld = old('reason');
    $canSettings = auth()->user()->canRoute('admin.settings.index');
    $allowOther = \App\Models\Booking::allowsOtherNoShowReason();
@endphp
<div class="modal fade" id="noShowModal" tabindex="-1" aria-labelledby="noShowModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable {{ $sendOld ? 'modal-xl' : 'modal-lg' }}">
        <div class="modal-content">
            <form action="{{ route('admin.bookings.no-show', $booking) }}" method="POST" class="d-flex flex-column h-100 bm-form ns-form"
                  data-preview="{{ route('admin.bookings.email-preview', $booking) }}" data-kind="no_show" data-preview-off="{{ $sendOld ? '0' : '1' }}" style="min-height:0;">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="noShowModalLabel"><i class="bi bi-person-x me-2"></i>Mark {{ $booking->guest_first_name }} as a no-show</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-4">
                        <div class="ns-left {{ $sendOld ? 'col-lg-5' : 'col-12' }}">
                            <div class="mb-3">
                                <div class="form-label fw-semibold mb-2">Reason for the no-show</div>
                                <div class="ns-reasons">
                                    @foreach($noShowReasons as $i => $r)
                                        <label class="ns-reason">
                                            <input type="radio" name="reason" value="{{ $r }}" @checked($reasonOld === $r) required>
                                            <span>{{ $r }}</span>
                                        </label>
                                    @endforeach
                                    @if($allowOther)
                                    <label class="ns-reason">
                                        <input type="radio" name="reason" value="__other" @checked($reasonOld === '__other' || (!$noShowReasons && !$reasonOld)) required>
                                        <span>Other</span>
                                    </label>
                                    @endif
                                </div>
                                @if($allowOther)
                                <input type="text" name="reason_other" class="form-control form-control-sm mt-2 ns-other {{ $reasonOld === '__other' || !$noShowReasons ? '' : 'd-none' }} @error('reason_other') is-invalid @enderror"
                                       value="{{ old('reason_other') }}" maxlength="255" placeholder="Type the reason">
                                @endif
                                @error('reason')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                @error('reason_other')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                @if($canSettings)
                                    <div class="small text-muted mt-2">Reasons are set in <a href="{{ route('admin.settings.index') }}#bookings" target="_blank">Settings → Bookings</a>.</div>
                                @endif
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="nsNotes">Internal note <span class="text-muted small">(optional, staff only)</span></label>
                                <textarea name="notes" id="nsNotes" rows="2" class="form-control form-control-sm" maxlength="2000">{{ old('notes') }}</textarea>
                            </div>

                            <div class="ns-send">
                                <input type="hidden" name="send_email" value="0">
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" name="send_email" value="1" id="nsSendEmail" @checked($sendOld) @disabled(!$hasEmail)>
                                    <label class="form-check-label fw-semibold" for="nsSendEmail">Send an apology email to the guest</label>
                                </div>
                                <div class="small text-muted mt-1">{{ $hasEmail ? 'To ' . \App\Support\Contact::email($booking->guest_email) . '. Recorded under “Emails sent”.' : 'This booking has no email address.' }}</div>
                            </div>

                            <div class="ns-email mt-3 {{ $sendOld ? '' : 'd-none' }}">
                                <p class="text-muted small mb-2">{!! $note !!}</p>
                                <div class="bm-field"><label for="nsFrom">From</label>
                                    @if(($mailAccounts ?? collect())->count() > 1)
                                        <select name="mail_account_id" id="nsFrom" class="form-select form-select-sm">
                                            @foreach($mailAccounts as $acc)<option value="{{ $acc->id }}" @selected((int) old('mail_account_id', $mailAccount?->id) === $acc->id)>{{ $acc->fromLabel() }} · {{ $acc->name }}</option>@endforeach
                                        </select>
                                    @else
                                        <input type="text" id="nsFrom" class="form-control form-control-sm" value="{{ !empty($mailAccount) ? $mailAccount->fromLabel() : config('mail.from.name') . ' <' . config('mail.from.address') . '>' }}" readonly disabled>
                                        @if(!empty($mailAccount))<input type="hidden" name="mail_account_id" value="{{ $mailAccount->id }}">@endif
                                    @endif
                                </div>
                                <div class="bm-field"><label>To</label><input type="text" class="form-control form-control-sm" value="{{ \App\Support\Contact::email($booking->guest_email) }}" readonly disabled></div>
                                <div class="bm-field"><label>Cc</label><input type="text" class="form-control form-control-sm" value="{{ implode(', ', $__cc) }}" placeholder="None" readonly disabled title="Set in Settings → Email / SMTP"></div>
                                <div class="mb-3 mt-3">
                                    <label class="form-label" for="nsSubject">Subject</label>
                                    <input type="text" name="subject" id="nsSubject" class="form-control @error('subject') is-invalid @enderror" value="{{ old('subject', $subject) }}" data-bm-preview @if($sendOld) required @endif>
                                    @error('subject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="mb-0">
                                    <label class="form-label" for="nsBody">Message</label>
                                    <textarea name="body" id="nsBody" rows="12" class="form-control @error('body') is-invalid @enderror" data-bm-preview @if($sendOld) required @endif>{{ old('body', $body) }}</textarea>
                                    @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-7 ns-right {{ $sendOld ? '' : 'd-none' }}">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small fw-semibold text-muted">Preview</span>
                                <span class="small text-muted bm-status" aria-live="polite"></span>
                            </div>
                            <iframe class="bm-preview" title="Email preview" sandbox="allow-same-origin"></iframe>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back</button>
                    <button type="submit" class="btn text-white ns-submit" style="background:#0D1B2A;" data-busy="Saving…">
                        <i class="bi bi-person-x me-1"></i><span>{{ $sendOld ? 'Mark no-show & send email' : 'Mark as no-show' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .ns-reasons { display:flex; flex-direction:column; gap:6px; }
    .ns-reason { display:flex; align-items:flex-start; gap:10px; padding:9px 12px; border:1px solid #E3E6EA; border-radius:8px; cursor:pointer; margin:0; font-size:.86rem; }
    .ns-reason:hover { border-color:#cfd4da; background:#FCFCFD; }
    .ns-reason input { margin-top:3px; accent-color:#C9A227; }
    .ns-reason:has(input:checked) { border-color:#C9A227; background:#C9A2270F; }
    .ns-send { padding:12px 14px; border:1px solid #E3E6EA; border-radius:8px; background:#FAFAFB; }
    .ns-send .form-check-input:checked { background-color:#C9A227; border-color:#C9A227; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('noShowModal');
    var form = modal.querySelector('.ns-form');
    var other = form.querySelector('.ns-other');
    var send = form.querySelector('#nsSendEmail');
    var dialog = modal.querySelector('.modal-dialog');

    if (other) form.querySelectorAll('input[name=reason]').forEach(function (r) {
        r.addEventListener('change', function () {
            var isOther = form.querySelector('input[name=reason]:checked').value === '__other';
            other.classList.toggle('d-none', !isOther);
            other.required = isOther;
            if (isOther) other.focus();
        });
    });
    if (other) other.required = !other.classList.contains('d-none');

    // Unticked: no email fields, no preview, narrower dialog.
    var sync = function () {
        var on = send.checked;
        form.querySelector('.ns-email').classList.toggle('d-none', !on);
        form.querySelector('.ns-right').classList.toggle('d-none', !on);
        var left = form.querySelector('.ns-left');
        left.classList.toggle('col-lg-5', on);
        left.classList.toggle('col-12', !on);
        dialog.classList.toggle('modal-xl', on);
        dialog.classList.toggle('modal-lg', !on);
        form.querySelector('#nsSubject').required = on;
        form.querySelector('#nsBody').required = on;
        form.querySelector('.ns-submit span').textContent = on ? 'Mark no-show & send email' : 'Mark as no-show';
        var was = form.dataset.previewOff;
        form.dataset.previewOff = on ? '0' : '1';
        if (on && was === '1') form.querySelector('#nsSubject').dispatchEvent(new Event('input'));
    };
    send.addEventListener('change', sync);

    @if($errors->hasAny(['reason', 'reason_other', 'subject', 'body', 'notes']))
    bootstrap.Modal.getOrCreateInstance(modal).show();
    @endif
});
</script>
