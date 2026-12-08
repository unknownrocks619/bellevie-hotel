{{-- Everything that happened to the document, newest first. Never shows a signing code. --}}
@php
    $events = collect();
    $add = function ($at, string $icon, string $color, string $text, ?string $by = null) use (&$events) {
        if ($at) $events->push(compact('at', 'icon', 'color', 'text', 'by'));
    };
    $add($document->created_at, 'bi-file-earmark-plus', '#475569', 'Document created', $document->creator?->name);
    foreach ($document->versions as $v) {
        $add($v->created_at, 'bi-file-earmark-arrow-up', '#1d4ed8', "Version {$v->version} uploaded · {$v->original_filename}", $v->uploader?->name);
    }
    foreach ($document->requests as $r) {
        $isLink = $r->method === 'link';
        $add($r->created_at, $isLink ? 'bi-link-45deg' : 'bi-paperclip', '#1d4ed8',
            ($isLink ? 'Signing link sent to ' : 'PDF sent by email to ') . \App\Support\Contact::email($r->to_email), $r->sender?->name);
        $add($r->viewed_at, 'bi-eye', '#0891b2', 'Opened by the signer');
        $add($r->verified_at, 'bi-shield-check', '#15803d', 'Code entered');
        $st = $r->displayStatus();
        if ($st === 'expired') {
            $add($r->expires_at, 'bi-hourglass-bottom', '#b45309', 'Signing link expired');
        } elseif ($st === 'locked') {
            $add($r->updated_at, 'bi-lock', '#b91c1c', "Signing link locked after {$r->attempts} wrong codes");
        } elseif (in_array($st, ['cancelled', 'replaced'], true)) {
            $add($r->updated_at, 'bi-x-circle', '#64748b', ($isLink ? 'Signing link ' : 'Request ') . ($st === 'cancelled' ? 'cancelled' : 'replaced by a newer one'));
        }
        if ($r->attempts && $st !== 'locked') {
            $add($r->updated_at, 'bi-exclamation-triangle', '#b91c1c', $r->attempts . ' wrong ' . Str::plural('code', $r->attempts) . ' entered');
        }
    }
    if ($sig = $document->signature) {
        $add($sig->method === 'online' ? $sig->signed_at : $sig->created_at, 'bi-patch-check-fill', '#15803d',
            $sig->methodLabel() . " by {$sig->signer_name}" . ($sig->method === 'online' ? '' : ' · signed copy uploaded'),
            $sig->method === 'online' ? null : $sig->recorder?->name);
    }
    foreach ($document->emails->where('kind', 'signed_copy') as $m) {
        $add($m->created_at, 'bi-envelope-check', '#15803d', 'Signed copy emailed to ' . \App\Support\Contact::email($m->to_address));
    }
    if ($document->trashed()) {
        $add($document->deleted_at, 'bi-trash3', '#b91c1c', 'Document deleted', $document->deleter?->name);
    }
    if ($document->status === 'cancelled') {
        $add($document->updated_at, 'bi-x-octagon', '#b91c1c', 'Document cancelled');
    }
    $events = $events->sortByDesc(fn ($e) => $e['at']->getTimestamp())->values();
@endphp
<div class="dx-card">
    <div class="dx-card-h"><h2><i class="bi bi-clock-history me-1"></i>Timeline</h2></div>
    <div class="dx-card-b" style="max-height:420px;overflow:auto;">
        <ul class="dx-list">
            @foreach($events as $e)
                <li class="d-flex gap-2 dx-small">
                    <i class="bi {{ $e['icon'] }}" style="color:{{ $e['color'] }};margin-top:2px;"></i>
                    <div>
                        <div>{{ $e['text'] }}</div>
                        <div class="dx-muted">{{ $e['at']->format('d M Y, H:i') }}{{ $e['by'] ? ' · ' . $e['by'] : '' }}</div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
