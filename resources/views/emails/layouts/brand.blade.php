{{--
    Shared layout for every email (System → Email Design shows them all).
    The child sets, before its sections:
      $b          = \App\Support\MailBrand::data()
      $variant    = 'banner' (guest emails: centred navy header + full footer)
                  | 'letter' (one person writing to another: letterhead, slim footer)
                  | 'internal' (staff alerts: compact header, no marketing footer)
      $preheader  = inbox preview text (optional)
      $pageTitle  = <title>
      $headerRight= letter / internal: small label on the right of the header, e.g. ['ENQUIRY', 'LD-2026-0087'] (optional)
      $footerReason = why the guest got this email (banner, optional)
    and fills @section('content') with rows: <tr><td style="padding:0 48px">…</td></tr>.
    Table-based with inline styles so it holds up in Gmail, Outlook and Apple Mail.
--}}
@php
    $variant = $variant ?? 'banner';
    $pad = $variant === 'internal' ? '36px' : '48px';
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<title>{{ $pageTitle ?? $b['name'] }}</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    body { margin:0; padding:0; -webkit-text-size-adjust:100%; }
    a { color: {{ $b['goldText'] }}; }
    @media (max-width: 620px) {
        .em-card { width:100% !important; border-radius:0 !important; }
        .em-pad { padding-left:24px !important; padding-right:24px !important; }
        .em-col { display:block !important; width:100% !important; box-sizing:border-box; border-right:0 !important; }
        .em-h1 { font-size:30px !important; }
    }
</style>
</head>
<body style="margin:0;padding:0;background:#EFEBE3;font-family:{{ $b['sans'] }};color:#2B2B2B;">
@if(!empty($preheader))
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#EFEBE3;">{{ $preheader }}&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EFEBE3;">
<tr><td align="center" style="padding:32px 12px 40px;">

<table role="presentation" class="em-card" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#FFFFFF;border-radius:4px;overflow:hidden;{{ $variant === 'letter' ? 'border-top:3px solid ' . $b['gold'] . ';' : '' }}">

    {{-- ===== Header ===== --}}
    @if($variant === 'banner')
    <tr>
        <td align="center" style="background:{{ $b['navy'] }};padding:34px 40px 30px;">
            @if($b['logo'])
                <img src="{{ $b['logo'] }}" alt="{{ $b['name'] }}" height="64" style="display:block;height:64px;width:auto;max-width:260px;border:0;">
            @else
                <div style="font-family:{{ $b['serif'] }};font-size:32px;line-height:1.1;letter-spacing:.34em;color:#FFFFFF;font-weight:500;padding-left:.34em;">{{ $b['wordmark'] }}</div>
                @if($b['wordmarkSub'])
                <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin-top:10px;"><tr><td style="width:36px;height:1px;background:{{ $b['gold'] }};font-size:0;line-height:0;padding:0;margin:0;">&nbsp;</td></tr></table>
                <div style="font-size:10px;letter-spacing:.32em;color:{{ $b['gold'] }};font-weight:500;padding-top:8px;padding-left:.32em;">{{ $b['wordmarkSub'] }}</div>
                @endif
            @endif
        </td>
    </tr>
    @elseif($variant === 'letter')
    <tr>
        <td class="em-pad" style="padding:24px {{ $pad }};border-bottom:1px solid #EFEAE0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td valign="middle">
                    @if($b['logo'])
                        {{-- the email logo is a light version made for the navy header, so it sits on a navy badge here --}}
                        <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:{{ $b['navy'] }};border-radius:4px;padding:8px 12px;">
                            <img src="{{ $b['logo'] }}" alt="{{ $b['name'] }}" height="34" style="display:block;height:34px;width:auto;max-width:200px;border:0;">
                        </td></tr></table>
                    @else
                        <div style="font-family:{{ $b['serif'] }};font-size:24px;letter-spacing:.32em;color:{{ $b['navy'] }};font-weight:500;line-height:1.1;">{{ $b['wordmark'] }}</div>
                        @if($b['wordmarkSub'])<div style="font-size:9px;letter-spacing:.32em;color:{{ $b['goldText'] }};font-weight:600;padding-top:3px;">{{ $b['wordmarkSub'] }}</div>@endif
                    @endif
                </td>
                @if(!empty($headerRight))
                <td valign="middle" align="right" style="font-size:11px;letter-spacing:.12em;color:#6B655A;line-height:1.5;">
                    {{ $headerRight[0] }}<br><span style="color:{{ $b['navy'] }};font-weight:600;letter-spacing:.06em;">{{ $headerRight[1] }}</span>
                </td>
                @endif
            </tr></table>
        </td>
    </tr>
    @else
    <tr>
        <td style="background:{{ $b['navy'] }};padding:20px {{ $pad }};border-bottom:3px solid {{ $accent ?? $b['gold'] }};" class="em-pad">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td valign="middle">
                    @if($b['logo'])
                        <img src="{{ $b['logo'] }}" alt="{{ $b['name'] }}" height="30" style="display:block;height:30px;width:auto;max-width:180px;border:0;">
                    @else
                        <span style="font-family:{{ $b['serif'] }};font-size:20px;letter-spacing:.3em;color:#FFFFFF;">{{ $b['wordmark'] }}</span>
                    @endif
                </td>
                <td valign="middle" align="right" style="font-size:10px;letter-spacing:.24em;color:{{ $b['gold'] }};font-weight:600;">{{ $headerRight[0] ?? 'INTERNAL' }}</td>
            </tr></table>
        </td>
    </tr>
    @endif

    {{-- ===== Content ===== --}}
    @yield('content')

    {{-- ===== Footer ===== --}}
    @if($variant === 'banner')
    <tr>
        <td align="center" style="background:{{ $b['navy'] }};padding:28px 40px;">
            <div style="font-family:{{ $b['serif'] }};font-size:18px;letter-spacing:.3em;color:#FFFFFF;padding-left:.3em;">{{ $b['wordmark'] }}</div>
            <div style="font-size:12px;color:#B9C0C9;line-height:1.8;padding-top:10px;">
                {{ implode(' · ', array_filter([$b['address'], $b['phone']])) }}
                @if($b['email'] || $b['website'])<br>
                    @if($b['email'])<a href="mailto:{{ $b['email'] }}" style="color:#B9C0C9;text-decoration:none;">{{ $b['email'] }}</a>@endif
                    @if($b['email'] && $b['website']) · @endif
                    @if($b['website'])<a href="{{ $b['website'] }}" style="color:#B9C0C9;text-decoration:none;">{{ $b['websiteText'] }}</a>@endif
                @endif
            </div>
            @if($b['footerNote'])<div style="font-size:12px;color:#D5D9DF;padding-top:12px;">{{ $b['footerNote'] }}</div>@endif
            @if(!empty($footerReason))<div style="font-size:11px;color:#8D96A3;padding-top:14px;">{{ $footerReason }}</div>@endif
        </td>
    </tr>
    @elseif($variant === 'letter')
    <tr>
        <td class="em-pad" style="background:{{ $b['navy'] }};padding:18px {{ $pad }};">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td style="font-family:{{ $b['serif'] }};font-size:15px;letter-spacing:.3em;color:#FFFFFF;">{{ $b['wordmark'] }}</td>
                <td align="right" style="font-size:11.5px;color:#B9C0C9;">{{ implode(' · ', array_filter([$b['address'], $b['phone']])) }}</td>
            </tr></table>
        </td>
    </tr>
    @endif

</table>

@if($variant === 'banner')
<div style="font-size:11px;color:#6B655A;text-align:center;padding-top:16px;">&copy; {{ date('Y') }} {{ $b['name'] }}. All rights reserved.</div>
@endif

</td></tr>
</table>
</body>
</html>
