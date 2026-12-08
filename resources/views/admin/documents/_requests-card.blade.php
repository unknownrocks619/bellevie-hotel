{{-- Every send: method, to, sender, dates, progress, status; cancel; super admin can reveal the code. --}}
@php
    $me = auth()->user();
    $styles = ['active' => ['#1d4ed8', '#dbeafe'], 'expired' => ['#b45309', '#fef3c7'], 'signed' => ['#15803d', '#dcfce7'],
        'replaced' => ['#475569', '#f1f5f9'], 'cancelled' => ['#b91c1c', '#fee2e2'], 'locked' => ['#b91c1c', '#fee2e2']];
@endphp
@if($document->requests->isNotEmpty() || $document->emails->isNotEmpty())
<div class="dx-card">
    <div class="dx-card-h"><h2><i class="bi bi-send me-1"></i>Sent</h2></div>
    <div class="dx-card-b">
        <ul class="dx-list">
            @foreach($document->requests as $r)
                @php
                    $st = $r->displayStatus();
                    [$fg, $bg] = $styles[$st] ?? $styles['replaced'];
                    $stLabel = $st === 'active' ? ($r->method === 'link' ? 'Waiting for signature' : 'Waiting for the signed copy') : (\App\Models\DocumentRequest::STATUSES[$st] ?? ucfirst($st));
                    $mails = $document->emails->where('request_id', $r->id);
                @endphp
                <li>
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <strong>{{ $r->method === 'link' ? 'Signing link' : 'PDF by email' }}</strong>
                            <span class="dx-muted">to @contactEmail($r->to_email)</span>
                            <div class="dx-muted dx-small">
                                {{ $r->created_at->format('d M Y, H:i') }}{{ $r->sender ? ' · ' . $r->sender->name : '' }}
                                @if($r->method === 'link' && $r->expires_at) · works until {{ $r->expires_at->format('d M Y') }}@endif
                                @if($r->version) · version {{ $r->version->version }}@endif
                            </div>
                        </div>
                        <span class="dx-pill align-self-start" style="color:{{ $fg }};background:{{ $bg }};">{{ $stLabel }}</span>
                    </div>
                    @if($r->method === 'link')
                    <div class="dx-small mt-1 d-flex flex-wrap gap-3">
                        <span class="{{ $r->viewed_at ? '' : 'dx-muted' }}"><i class="bi {{ $r->viewed_at ? 'bi-eye-fill text-primary' : 'bi-eye' }}"></i> {{ $r->viewed_at ? 'Opened ' . $r->viewed_at->format('d M, H:i') : 'Not opened yet' }}</span>
                        <span class="{{ $r->verified_at ? '' : 'dx-muted' }}"><i class="bi {{ $r->verified_at ? 'bi-shield-check text-success' : 'bi-shield' }}"></i> {{ $r->verified_at ? 'Code entered ' . $r->verified_at->format('d M, H:i') : 'Code not entered' }}</span>
                        @if($r->attempts)<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> {{ $r->attempts }} wrong {{ Str::plural('code', $r->attempts) }}</span>@endif
                    </div>
                    @endif
                    <div class="dx-small mt-1 d-flex flex-wrap gap-3 align-items-center">
                        @foreach($mails as $m)
                            <a href="{{ route('admin.documents.emails.show', [$document, $m]) }}" class="text-decoration-none"><i class="bi bi-envelope"></i> {{ $m->kindLabel() }}</a>
                        @endforeach
                        @if($r->status === 'active' && $r->method === 'link' && $me->isSuperAdmin())
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none dx-show-code" data-url="{{ route('admin.documents.requests.code', [$document, $r]) }}"><i class="bi bi-key"></i> Show code</button>
                        @endif
                        @if($r->status === 'active' && !$document->isLocked())
                            @canroute('admin.documents.requests.cancel')
                            <form method="POST" action="{{ route('admin.documents.requests.cancel', [$document, $r]) }}" class="d-inline" data-confirm="{{ $r->method === 'link' ? 'Cancel this signing link? It stops working at once.' : 'Cancel this request?' }}">@csrf
                                <button class="btn btn-link btn-sm p-0 text-danger text-decoration-none"><i class="bi bi-x-circle"></i> Cancel</button></form>
                            @endcanroute
                        @endif
                    </div>
                </li>
            @endforeach
            @foreach($document->emails->whereNull('request_id') as $m)
                <li class="dx-small"><a href="{{ route('admin.documents.emails.show', [$document, $m]) }}" class="text-decoration-none"><i class="bi bi-envelope"></i> {{ $m->kindLabel() }}</a> <span class="dx-muted">· {{ $m->created_at->format('d M Y, H:i') }}</span></li>
            @endforeach
        </ul>
    </div>
</div>
@if($me->isSuperAdmin())
@once
@push('page_script')
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('.dx-show-code');
    if (!b) return;
    fetch(b.dataset.url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) { window.appAlert ? window.appAlert('Signing code: ' + j.code + '\n\nOnly a super admin can see this.', 'info') : window.alert(j.code); });
});
</script>
@endpush
@endonce
@endif
@endif
