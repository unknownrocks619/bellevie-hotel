{{-- Last page of a signed document (rendered with dompdf: tables and inline styles only). --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 48px 52px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1f2937; }
    h1 { font-size: 17px; color: #0D1B2A; margin: 0 0 4px; }
    .muted { color: #6b7280; }
    table.rec { width: 100%; border-collapse: collapse; margin-top: 16px; }
    table.rec td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    table.rec td.k { width: 34%; color: #6b7280; }
    .bar { height: 3px; background: #C9A227; margin: 10px 0 14px; }
    .sig { border: 1px solid #e5e7eb; padding: 10px; text-align: center; margin-top: 16px; }
    .sig img { max-height: 70px; max-width: 280px; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 9px; word-break: break-all; }
</style>
</head>
<body>
    <h1>Signing record</h1>
    <div class="muted">{{ $hotel }} · {{ $sig['document_title'] ?? '' }}</div>
    <div class="bar"></div>

    <table class="rec">
        <tr><td class="k">Document</td><td>{{ $sig['document_title'] ?? '' }} (version {{ $sig['version'] ?? '' }})</td></tr>
        <tr><td class="k">Signed by</td><td><strong>{{ $sig['name'] }}</strong></td></tr>
        <tr><td class="k">Title</td><td>{{ $sig['title'] }}</td></tr>
        <tr><td class="k">Company</td><td>{{ $sig['company'] }}</td></tr>
        <tr><td class="k">Date entered by the signer</td><td>{{ $date }}</td></tr>
        <tr><td class="k">Sent to</td><td>{{ $sig['email'] ?? '' }}</td></tr>
        <tr><td class="k">Sent by</td><td>{{ $sig['sent_by'] ?: $hotel }}</td></tr>
        <tr><td class="k">6-digit code entered</td><td>{{ $verifiedAt }}</td></tr>
        <tr><td class="k">Signed at</td><td>{{ $signedAt }}</td></tr>
        <tr><td class="k">IP address</td><td>{{ $sig['ip'] ?? '' }}</td></tr>
        <tr><td class="k">Browser</td><td>{{ \Illuminate\Support\Str::limit((string) ($sig['user_agent'] ?? ''), 180) }}</td></tr>
        <tr><td class="k">Request</td><td>#{{ $sig['request_id'] ?? '' }}</td></tr>
        <tr><td class="k">Fingerprint of the document signed (SHA-256)</td><td class="mono">{{ $sig['source_sha256'] ?? '' }}</td></tr>
        @if(!empty($sig['signed_sha256']))<tr><td class="k">Fingerprint of the signed copy (SHA-256)</td><td class="mono">{{ $sig['signed_sha256'] }}</td></tr>@endif
    </table>

    <div class="sig">
        <img src="{{ $image }}" alt="Signature">
        <div class="muted" style="margin-top:4px;">Signature as drawn or typed by the signer</div>
    </div>

    <p class="muted" style="margin-top:18px;">
        The signer opened a link sent by email and entered a 6-digit code sent in a separate email before signing.
        The signature and the details above were added to the signature boxes of the document version identified by the fingerprint above.
    </p>
</body>
</html>
