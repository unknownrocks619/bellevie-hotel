{{-- Email sent to a lead from the lead page. Vars: $bodyText, $hotelName, $signature (name, title, phone, email, website), $quote (who, date, text) | null --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $subject ?? $hotelName }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif;color:#222;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:28px 0;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;">
    <tr>
        <td style="background:#0D1B2A;padding:16px 28px;">
            <span style="color:#C9A227;font-family:Georgia,'Times New Roman',serif;font-size:18px;letter-spacing:.02em;">{{ $hotelName }}</span>
        </td>
    </tr>
    <tr>
        <td style="padding:28px 28px 8px;font-size:15px;line-height:1.6;color:#222;">
            {!! nl2br(e($bodyText)) !!}
        </td>
    </tr>
    <tr>
        <td style="padding:16px 28px 24px;">
            <table role="presentation" cellpadding="0" cellspacing="0" style="border-top:2px solid #C9A227;padding-top:12px;">
                <tr><td style="padding-top:12px;font-size:14px;line-height:1.5;color:#222;">
                    <strong>{{ $signature['name'] }}</strong>
                    @if(!empty($signature['title']))<br><span style="color:#666;">{{ $signature['title'] }}</span>@endif
                    <br><span style="color:#8A6D12;">{{ $hotelName }}</span>
                    @if(!empty($signature['phone']))<br><span style="color:#666;">Tel: {{ $signature['phone'] }}</span>@endif
                    @if(!empty($signature['email']))<br><a href="mailto:{{ $signature['email'] }}" style="color:#666;">{{ $signature['email'] }}</a>@endif
                    @if(!empty($signature['website']))<br><a href="{{ $signature['website'] }}" style="color:#666;">{{ preg_replace('#^https?://#', '', rtrim($signature['website'], '/')) }}</a>@endif
                </td></tr>
            </table>
        </td>
    </tr>
    @if(!empty($quote))
    <tr>
        <td style="padding:0 28px 24px;">
            <div style="font-size:12px;color:#888;margin-bottom:6px;">On {{ $quote['date'] }}, {{ $quote['who'] }} wrote:</div>
            <div style="border-left:3px solid #e5e5e5;padding:4px 0 4px 12px;font-size:13px;line-height:1.5;color:#666;">{!! nl2br(e($quote['text'])) !!}</div>
        </td>
    </tr>
    @endif
    <tr>
        <td style="background:#f8f9fa;padding:12px 28px;text-align:center;font-size:11px;color:#999;">
            {{ $hotelName }}@if(!empty($signature['address'])) · {{ $signature['address'] }}@endif
        </td>
    </tr>
</table>
</td></tr>
</table>
</body>
</html>
