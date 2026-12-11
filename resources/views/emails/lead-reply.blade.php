{{--
    Email sent to a lead from the lead page (letter style).
    Vars: $bodyText, $hotelName, $reference (lead reference), $signature (name, title, phone, email, website, address), $quote (who, date, text) | null
--}}
@extends('emails.layouts.brand')
@php
    $b = \App\Support\MailBrand::data();
    $variant = 'letter';
    $pageTitle = $subject ?? $hotelName;
    $headerRight = !empty($reference) ? [$referenceLabel ?? 'ENQUIRY', $reference] : null;
    $initials = collect(preg_split('/\s+/', trim((string) $signature['name'])))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $site = !empty($signature['website']) ? preg_replace('#^https?://(www\.)?#', '', rtrim($signature['website'], '/')) : null;
@endphp

@section('content')
    <tr>
        <td class="em-pad" style="padding:34px 48px 0;font-size:14.5px;line-height:1.75;color:#2E2E2E;">
            {!! nl2br(e($bodyText)) !!}
        </td>
    </tr>

    @if(!empty($attachment))
    <tr>
        <td class="em-pad" style="padding:22px 48px 0;">
            <table role="presentation" cellpadding="0" cellspacing="0" style="border:1px solid #E6DFD0;border-radius:8px;background:#FBF8F1;"><tr>
                <td style="padding:10px 14px;font-size:13px;line-height:1.4;color:#2E2E2E;">
                    <span style="color:{{ $b['goldText'] ?? $b['gold'] }};font-weight:bold;">PDF</span>&nbsp;&nbsp;<b>{{ $attachment['name'] }}</b>
                    <div style="font-size:11.5px;color:#8A8576;">{{ $attachment['label'] }} · attached to this email</div>
                </td>
            </tr></table>
        </td>
    </tr>
    @endif

    {{-- Signature --}}
    <tr>
        <td class="em-pad" style="padding:30px 48px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid {{ $b['gold'] }};"><tr><td style="padding-top:20px;">
                <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                    <td valign="top" style="padding-right:16px;">
                        <div style="width:52px;height:52px;line-height:52px;border-radius:50%;background:{{ $b['navy'] }};color:{{ $b['gold'] }};text-align:center;font-family:{{ $b['serif'] }};font-size:20px;font-weight:600;">{{ $initials ?: 'B' }}</div>
                    </td>
                    <td valign="top" style="font-size:13px;line-height:1.65;color:#5A5A5A;">
                        <div style="font-family:{{ $b['serif'] }};font-size:21px;color:{{ $b['navy'] }};font-weight:600;line-height:1.2;">{{ $signature['name'] }}</div>
                        <div>{{ implode(' · ', array_filter([$signature['title'] ?? null, $hotelName])) }}</div>
                        <div style="padding-top:4px;">
                            @if(!empty($signature['phone']))T {{ $signature['phone'] }}@endif
                            @if(!empty($signature['phone']) && !empty($signature['email'])) · @endif
                            @if(!empty($signature['email']))<a href="mailto:{{ $signature['email'] }}">{{ $signature['email'] }}</a>@endif
                            @if($site) · <a href="{{ $signature['website'] }}">{{ $site }}</a>@endif
                        </div>
                    </td>
                </tr></table>
            </td></tr></table>
        </td>
    </tr>

    @if(!empty($quote))
    <tr>
        <td class="em-pad" style="padding:28px 48px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px dashed #E6DFD0;"><tr><td style="padding-top:18px;">
                <div style="font-size:12px;color:#6B655A;padding-bottom:8px;">On {{ $quote['date'] }}, {{ $quote['who'] }} wrote:</div>
                <div style="border-left:2px solid #E6DFD0;padding:2px 0 2px 14px;font-size:13px;line-height:1.65;color:#6B655A;">{!! nl2br(e($quote['text'])) !!}</div>
            </td></tr></table>
        </td>
    </tr>
    @endif

    <tr><td style="padding:0 0 36px;font-size:0;line-height:0;">&nbsp;</td></tr>
@endsection
