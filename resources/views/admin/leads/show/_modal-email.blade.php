{{-- Email composer --}}
@if($lead->email)
@canroute('admin.leads.emails.store')
@php
    $emOld = old('_composer') ? true : false;
    $emReopen = $emOld || session('email_error');
    $emOpenDoc = session('open_email');   // "proforma:12" / "invoice:7": set after generating with "email it"
@endphp
<div class="modal fade em-modal lx" id="emailModal" tabindex="-1" aria-labelledby="emailModalTitle" aria-hidden="true" data-reopen="{{ $emReopen ? 1 : 0 }}" data-open-doc="{{ $emOpenDoc }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ route('admin.leads.emails.store', $lead) }}" id="emailForm" data-preview="{{ route('admin.leads.emails.preview', $lead) }}" data-default-subject="{{ $replySubject() }}">
            @csrf
            <input type="hidden" name="_composer" value="1">
            <input type="hidden" name="back" id="emBack" value="{{ old('back') }}">{{-- "proposal" when opened from the Proposal tab: sending returns there --}}
            <input type="hidden" name="reply_to_activity_id" id="emReplyTo" value="{{ old('reply_to_activity_id') }}">
            <input type="hidden" name="next_follow_up_at" id="emFollow" value="{{ old('next_follow_up_at') }}">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title" id="emailModalTitle" style="font-family:Inter,sans-serif;font-weight:600;"><i class="bi bi-envelope me-2" style="color:var(--lx-gold700);"></i>Email {{ $lead->contact_name }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="em-grid">
                    <div class="em-form">
                        @if(session('email_error'))<div class="lx-alert danger mb-0"><i class="bi bi-exclamation-circle"></i><div>{{ session('email_error') }}</div></div>@endif
                        @if($errors->hasAny(['to', 'cc', 'subject', 'body']))<div class="lx-alert danger mb-0"><i class="bi bi-exclamation-circle"></i><div>{{ $errors->first('to') ?: $errors->first('cc') ?: $errors->first('subject') ?: $errors->first('body') }}</div></div>@endif
                        <div class="em-field"><label for="emFrom">From</label>
                            @if($mailAccounts->count() > 1)
                                <select name="mail_account_id" id="emFrom" class="form-select form-select-sm" data-em-preview>
                                    @foreach($mailAccounts as $acc)<option value="{{ $acc->id }}" @selected((int) old('mail_account_id', $mailAccount?->id) === $acc->id)>{{ $acc->from_name ? $acc->from_name . ' <' . $acc->from_address . '>' : $acc->from_address }} · {{ $acc->name }}</option>@endforeach
                                </select>
                            @else
                                <div id="emFrom" class="lx-sub" style="font-size:.84rem;">{{ $mailAccount ? ($mailAccount->from_name ? $mailAccount->from_name . ' <' . $mailAccount->from_address . '>' : $mailAccount->from_address) : config('mail.from.name') . ' <' . config('mail.from.address') . '>' }}
                                    @if($mailAccount)<input type="hidden" name="mail_account_id" value="{{ $mailAccount->id }}">@endif</div>
                            @endif
                        </div>
                        @contacts
                        <div class="em-field"><label for="emTo">To</label><input type="email" name="to" id="emTo" class="form-control form-control-sm" value="{{ old('to', $lead->email) }}" required></div>
                        @else
                        {{-- Without "See emails & phone numbers" the address stays hidden; the server sends to the lead's email. --}}
                        <div class="em-field"><label for="emTo">To</label><input type="text" id="emTo" class="form-control form-control-sm" value="@contactEmail($lead->email)" readonly disabled title="Sent to the lead's email address"></div>
                        @endcontacts
                        @php $__sysCc = \App\Support\MailCc::current($lead->email); @endphp
                        @if(auth()->user()->isSuperAdmin())
                        <div class="em-field"><label for="emCc">Cc</label><input type="text" name="cc" id="emCc" class="form-control form-control-sm" value="{{ old('cc', implode(', ', $__sysCc)) }}" placeholder="Add addresses, separated by commas" autocomplete="off" title="Only you (super admin) can change the Cc: the system Cc is prefilled and can be removed for this email."></div>
                        @else
                        <div class="em-field"><label for="emCc">Cc</label><input type="text" id="emCc" class="form-control form-control-sm" value="{{ implode(', ', $__sysCc) }}" placeholder="None — set “CC every outgoing email” in Settings → Email / SMTP" readonly disabled title="Set in Settings → Email / SMTP"></div>
                        @endif
                        @if($emailTemplates->isNotEmpty())
                        <div class="em-field"><label for="emTpl">Template</label>
                            <select id="emTpl" class="form-select form-select-sm">
                                <option value="">Start from a template…</option>
                                @foreach($emailTemplates as $t)<option value="{{ $t['id'] }}">{{ \Illuminate\Support\Str::after($t['name'], 'Lead: ') }}</option>@endforeach
                            </select>
                        </div>
                        @endif
                        @if(!empty($attachableDocs))
                        <div class="em-field"><label for="emAttach">Attach PDF</label>
                            <div class="d-flex align-items-center gap-2">
                                <select name="attach" id="emAttach" class="form-select form-select-sm" data-em-preview>
                                    <option value="">No attachment</option>
                                    @foreach($attachableDocs as $ref => $d)<option value="{{ $ref }}" @selected(old('attach') === $ref)>{{ $d['label'] }}</option>@endforeach
                                </select>
                                <a href="#" target="_blank" rel="noopener" id="emAttachView" class="lx-small text-nowrap" hidden><i class="bi bi-box-arrow-up-right"></i> View</a>
                            </div>
                        </div>
                        @endif
                        <div class="em-field"><label for="emSubject">Subject</label><input name="subject" id="emSubject" class="form-control form-control-sm" value="{{ old('subject') }}" required maxlength="255" data-em-preview></div>
                        <textarea name="body" id="emBody" class="form-control" required placeholder="Write your message…" data-em-preview>{{ old('body') }}</textarea>
                        <div class="d-flex flex-wrap align-items-center gap-2" id="emQuoteWrap" hidden>
                            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="quote" value="1" id="emQuote" @checked(old('quote', true)) data-em-preview><label class="form-check-label lx-small" for="emQuote">Include their message below my reply</label></div>
                        </div>
                        @if($lead->isOpen())
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <span class="lx-muted lx-small me-1">Follow up</span>
                            @foreach(['' => 'No change', now()->addDays(2)->setTime(10, 0)->format('Y-m-d\TH:i') => 'In 2 days', now()->addDays(4)->setTime(10, 0)->format('Y-m-d\TH:i') => 'In 4 days', now()->addWeek()->setTime(10, 0)->format('Y-m-d\TH:i') => 'In 1 week'] as $val => $label)
                                <input type="radio" class="lx-chip-radio" name="_em_fu" id="emFu{{ $loop->index }}" value="{{ $val }}" @checked($loop->first)>
                                <label class="lx-chip" for="emFu{{ $loop->index }}" style="height:26px;font-size:.74rem;">{{ $label }}</label>
                            @endforeach
                        </div>
                        @endif
                    </div>
                    <div class="em-preview">
                        <div class="h"><span><i class="bi bi-eye me-1"></i>Preview — what {{ \Illuminate\Support\Str::before($lead->contact_name, ' ') ?: $lead->contact_name }} will see</span><span id="emPreviewState"></span></div>
                        <iframe id="emPreview" title="Email preview" sandbox="allow-same-origin"></iframe>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <span class="lx-muted lx-small me-auto">Sent emails are saved to the timeline and History.</span>
                <button type="button" class="lx-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="lx-btn gold" id="emSend"><i class="bi bi-send"></i>Send email</button>
            </div>
        </form>
    </div>
</div>
<script type="application/json" id="emTemplates">@json($emailTemplates)</script>
<script type="application/json" id="emDocs">@json($docMessages ?? [])</script>
@endcanroute
@endif

{{-- Sent email viewer --}}
<div class="modal fade em-modal" id="emailViewModal" tabindex="-1" aria-labelledby="emailViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2 px-3"><h6 class="modal-title text-truncate" id="emailViewTitle" style="font-family:Inter,sans-serif;font-weight:600;">Email</h6>
                <a href="#" target="_blank" rel="noopener" class="lx-btn ghost sm ms-auto me-2" id="emailViewOpen" style="font-size:.78rem;"><i class="bi bi-box-arrow-up-right"></i>Open</a>
                <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body p-0" style="background:#F4F4F4;"><iframe id="emailViewFrame" title="Sent email" style="width:100%;height:70vh;border:0;" sandbox="allow-same-origin allow-popups"></iframe></div>
        </div>
    </div>
</div>
