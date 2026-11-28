@php $cur = \App\Models\Setting::get('currency_symbol', '$'); @endphp
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif;color:#333;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:32px 0;">
<tr><td align="center">
<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:10px;overflow:hidden;">
    <tr>
        <td style="background:#0D1B2A;padding:24px 32px;border-bottom:4px solid {{ $accent }};">
            <div style="color:#C9A227;font-size:11px;font-weight:700;letter-spacing:.2em;text-transform:uppercase;">{{ \App\Models\Setting::get('hotel_name', 'Bellevie Hotel') }} · Leads</div>
            <div style="color:#fff;font-size:20px;margin-top:4px;font-family:Georgia,serif;">{{ $heading }}</div>
        </td>
    </tr>
    <tr><td style="padding:24px 32px 8px;font-size:14px;line-height:1.6;">{{ $intro }}</td></tr>
    @foreach($leads as $lead)
    <tr><td style="padding:8px 32px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #eee;border-left:4px solid {{ $lead->status_color }};border-radius:6px;">
            <tr><td style="padding:14px 16px;font-size:13px;line-height:1.7;">
                <div style="font-size:15px;font-weight:bold;">{{ $lead->contact_name }}@if($lead->position) <span style="font-weight:normal;color:#777;">— {{ $lead->position }}</span>@endif</div>
                @if($lead->organization)<div style="color:#555;">{{ $lead->organization }}</div>@endif
                <div style="color:#777;">{{ $lead->reference }} · {{ $lead->status_label }} · {{ \App\Models\Lead::ENQUIRY_TYPES[$lead->enquiry_type] ?? $lead->enquiry_type }}</div>
                @if($lead->phone || $lead->email)<div>{{ $lead->phone }} @if($lead->phone && $lead->email)·@endif {{ $lead->email }}</div>@endif
                @if($lead->check_in)<div>Stay: {{ $lead->check_in->format('d M Y') }}@if($lead->check_out) → {{ $lead->check_out->format('d M Y') }} ({{ $lead->nights }} nights)@endif</div>@endif
                @if($lead->needs_conference)<div>Conference: {{ $lead->conference_pax ?? '?' }} pax × {{ $lead->conference_days ?? '?' }} day(s)</div>@endif
                @if($lead->estimated_value > 0)<div>Value: <strong>{{ $cur }}{{ number_format($lead->estimated_value, 2) }}</strong></div>@endif
                @if($lead->is_follow_up_overdue)<div style="color:#dc3545;">Follow-up was due {{ $lead->next_follow_up_at->format('d M Y H:i') }}</div>@endif
                @if($lead->is_decision_overdue)<div style="color:#dc3545;">Client was to confirm by {{ $lead->expected_decision_date->format('d M Y') }}</div>@endif
                @if($lead->assignee)<div style="color:#777;">Assigned to {{ $lead->assignee->name }}</div>@endif
                <div style="margin-top:8px;"><a href="{{ route('admin.leads.show', $lead) }}" style="color:#C9A227;font-weight:bold;text-decoration:none;">Open lead →</a></div>
            </td></tr>
        </table>
    </td></tr>
    @endforeach
    <tr><td style="padding:16px 32px 28px;font-size:11px;color:#999;">Automated alert from the hotel admin panel.</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
