{{--
    Guest emails sent from a booking: confirmation ($kind = confirmation), thank-you & review ($kind = thank_you)
    and the no-show apology ($kind = no_show).
    Vars: $booking, $bodyText (the message staff wrote), $heading, $kind.
    Confirmation adds the stay card, payment summary and "Before you arrive" under the message.
--}}
@extends('emails.layouts.brand')
@php
    $b = \App\Support\MailBrand::data();
    $kind = $kind ?? 'confirmation';
    $variant = 'banner';
    $first = ($recipient->first_name ?? null) ?: ($booking->guest_first_name ?: 'there');
    $pageTitle = ($heading ?? 'Booking Confirmed') . ' — ' . $booking->booking_reference;
    $isThanks = $kind === 'thank_you';
    $isNoShow = $kind === 'no_show';
    $preheader = $isThanks
        ? 'Thank you for staying with us — tell us how it went.'
        : ($isNoShow
            ? 'We\'re sorry we missed you · ' . $booking->booking_reference
            : 'Your stay is confirmed · ' . $booking->booking_reference . ' · ' . $booking->check_in?->format('d M') . ' – ' . $booking->check_out?->format('d M Y'));
    $footerReason = $isThanks ? 'You received this email because you stayed at ' . $b['name'] . '.' : 'You received this email because you booked a stay with ' . $b['name'] . '.';
    [$eyebrow, $title] = $isThanks ? ['THANK YOU', 'It was a pleasure to host you, ' . $first]
        : ($isNoShow ? ['WE MISSED YOU', 'We\'re sorry we missed you, ' . $first] : ['RESERVATION CONFIRMED', 'We look forward to welcoming you, ' . $first]);
    $label = 'font-size:11px;letter-spacing:.14em;color:#6B655A;font-weight:500;';
    $guests = $booking->adults . ' adult' . ($booking->adults == 1 ? '' : 's') . ($booking->children ? ', ' . $booking->children . ' child' . ($booking->children == 1 ? '' : 'ren') : '');
    $money = fn ($v) => \App\Support\MailBrand::money($v, $b['currency']);
    $paymentLabel = $booking->payment_status === 'pending' ? 'Due at the hotel' : \App\Models\Booking::PAYMENT_STYLES[$booking->payment_status]['label'] ?? ucfirst(str_replace('_', ' ', (string) $booking->payment_status));
@endphp

@section('content')
    <tr>
        <td class="em-pad" align="center" style="padding:44px 48px 6px;">
            <div style="font-size:11px;letter-spacing:.24em;color:{{ $b['goldText'] }};font-weight:600;">{{ $eyebrow }}</div>
            <h1 class="em-h1" style="margin:12px 0 0;font-family:{{ $b['serif'] }};font-weight:500;font-size:38px;line-height:1.15;color:{{ $b['navy'] }};">
                {{ $title }}
            </h1>
        </td>
    </tr>

    <tr>
        <td class="em-pad" style="padding:22px 48px 0;font-size:14.5px;line-height:1.75;color:#3A3A3A;">
            @include('emails.partials.booking-body')
        </td>
    </tr>

    @if($isNoShow)
    <tr>
        <td class="em-pad" style="padding:28px 48px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6DFD0;border-radius:4px;border-collapse:separate;background:#FAF7F0;">
                <tr>
                    <td style="padding:14px 22px;{{ $label }}">BOOKING</td>
                    <td align="right" style="padding:14px 22px;font-size:13.5px;color:#3A3A3A;">
                        <span style="font-family:{{ $b['serif'] }};font-size:18px;font-weight:600;color:{{ $b['navy'] }};letter-spacing:.04em;">{{ $booking->booking_reference }}</span><br>
                        {{ $booking->check_in?->format('d M') }} – {{ $booking->check_out?->format('d M Y') }}@if($booking->room) · {{ $booking->stayLines()->pluck('room')->unique()->join(', ') }}@endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="em-pad" align="center" style="padding:26px 48px 0;font-size:12.5px;color:#5A5A5A;">
            Would you like new dates? Simply reply to this email.
        </td>
    </tr>
    @endif

    @unless($isThanks || $isNoShow)
    {{-- Stay card --}}
    <tr>
        <td class="em-pad" style="padding:30px 48px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6DFD0;border-radius:4px;border-collapse:separate;">
                <tr>
                    <td colspan="3" style="background:#FAF7F0;border-bottom:1px solid #E6DFD0;padding:16px 22px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                            <td style="{{ $label }}">CONFIRMATION NO.</td>
                            <td align="right" style="font-family:{{ $b['serif'] }};font-size:22px;font-weight:600;color:{{ $b['navy'] }};letter-spacing:.04em;white-space:nowrap;padding-left:12px;">{{ $booking->booking_reference }}</td>
                        </tr></table>
                    </td>
                </tr>
                <tr>
                    <td colspan="3" style="padding:0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                            <td class="em-col" width="50%" valign="top" style="padding:20px 22px;border-right:1px solid #E6DFD0;">
                                <div style="{{ $label }}">CHECK-IN</div>
                                <div style="font-family:{{ $b['serif'] }};font-size:24px;color:{{ $b['navy'] }};padding-top:6px;font-weight:500;">{{ $booking->check_in?->format('D, d M Y') }}</div>
                                @if($b['checkIn'])<div style="font-size:13px;color:#5A5A5A;padding-top:2px;">From {{ \App\Support\MailBrand::time($b['checkIn']) }}</div>@endif
                            </td>
                            <td class="em-col" width="50%" valign="top" style="padding:20px 22px;">
                                <div style="{{ $label }}">CHECK-OUT</div>
                                <div style="font-family:{{ $b['serif'] }};font-size:24px;color:{{ $b['navy'] }};padding-top:6px;font-weight:500;">{{ $booking->check_out?->format('D, d M Y') }}</div>
                                @if($b['checkOut'])<div style="font-size:13px;color:#5A5A5A;padding-top:2px;">Until {{ \App\Support\MailBrand::time($b['checkOut']) }}</div>@endif
                            </td>
                        </tr></table>
                    </td>
                </tr>
                <tr>
                    <td class="em-col" width="34%" valign="top" style="padding:16px 22px;border-top:1px solid #E6DFD0;"><div style="{{ $label }}">{{ $booking->stayLines()->count() > 1 ? 'ROOMS' : 'ROOM' }}</div><div style="font-size:14px;padding-top:4px;font-weight:500;">@if($booking->stayLines()->count() > 1)@foreach($booking->stayLines() as $sl){{ $sl['name'] }}: {{ $sl['room'] }}<span style="font-weight:400;color:#5A5A5A;"> · {{ $sl['check_in']?->format('d M') }} – {{ $sl['check_out']?->format('d M') }}</span><br>@endforeach @else{{ $booking->room->name ?? '—' }}@endif</div></td>
                    <td class="em-col" width="22%" valign="top" style="padding:16px 22px;border-top:1px solid #E6DFD0;"><div style="{{ $label }}">NIGHTS</div><div style="font-size:14px;padding-top:4px;font-weight:500;">{{ $booking->nights }}</div></td>
                    <td class="em-col" valign="top" style="padding:16px 22px;border-top:1px solid #E6DFD0;"><div style="{{ $label }}">GUESTS</div><div style="font-size:14px;padding-top:4px;font-weight:500;">{{ $guests }}</div></td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Payment summary --}}
    @if((float) $booking->total_amount > 0)
    <tr>
        <td class="em-pad" style="padding:28px 48px 0;">
            <div style="{{ $label }}padding-bottom:6px;">PAYMENT SUMMARY</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                @foreach($booking->stayLines() as $sl)
                <tr>
                    <td style="padding:9px 0;border-bottom:1px solid #EFEAE0;">{{ $sl['room'] }}@if($booking->stayLines()->count() > 1) ({{ $sl['name'] }})@endif · {{ $sl['nights'] }} night{{ $sl['nights'] == 1 ? '' : 's' }}@if($sl['price']) × {{ $money($sl['price']) }}@endif</td>
                    <td align="right" style="padding:9px 0;border-bottom:1px solid #EFEAE0;white-space:nowrap;">{{ $money($sl['subtotal'] ?: $sl['price'] * $sl['nights']) }}</td>
                </tr>
                @endforeach
                @if((float) $booking->discount_amount > 0)
                <tr>
                    <td style="padding:9px 0;border-bottom:1px solid #EFEAE0;color:#5A5A5A;">Discount</td>
                    <td align="right" style="padding:9px 0;border-bottom:1px solid #EFEAE0;color:#5A5A5A;white-space:nowrap;">− {{ $money($booking->discount_amount) }}</td>
                </tr>
                @endif
                @if((float) $booking->tax_amount > 0)
                <tr>
                    <td style="padding:9px 0;border-bottom:1px solid #EFEAE0;color:#5A5A5A;">{{ \App\Models\Setting::vatLabel() }}</td>
                    <td align="right" style="padding:9px 0;border-bottom:1px solid #EFEAE0;color:#5A5A5A;white-space:nowrap;">{{ $money($booking->tax_amount) }}</td>
                </tr>
                @endif
                <tr>
                    <td style="padding:14px 0 4px;font-weight:600;">Total</td>
                    <td align="right" style="padding:14px 0 4px;font-family:{{ $b['serif'] }};font-size:26px;font-weight:600;color:{{ $b['navy'] }};white-space:nowrap;">{{ $money($booking->total_amount) }}</td>
                </tr>
                @if($booking->payment_status)
                <tr><td colspan="2" align="right" style="font-size:12.5px;color:#5A5A5A;">Payment: <span style="color:{{ $b['goldText'] }};font-weight:500;">{{ $paymentLabel }}</span></td></tr>
                @endif
            </table>
        </td>
    </tr>
    @endif

    <tr>
        <td class="em-pad" align="center" style="padding:30px 48px 0;font-size:12.5px;color:#5A5A5A;">
            Need to change anything? Simply reply to this email.
        </td>
    </tr>

    {{-- Before you arrive --}}
    @if($b['address'] || $b['phone'] || $b['email'])
    <tr>
        <td class="em-pad" style="padding:30px 48px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #EFEAE0;"><tr><td style="padding-top:24px;">
                <div style="font-family:{{ $b['serif'] }};font-size:22px;color:{{ $b['navy'] }};font-weight:500;padding-bottom:12px;">Before you arrive</div>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                    @if($b['address'])
                    <td class="em-col" width="50%" valign="top" style="padding-right:16px;padding-bottom:12px;">
                        <div style="font-size:13px;font-weight:600;"><span style="color:{{ $b['gold'] }};">&#9679;</span>&nbsp; Getting here</div>
                        <div style="font-size:12.5px;color:#5A5A5A;line-height:1.6;padding-top:3px;">{{ $b['address'] }}<br><a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($b['name'] . ', ' . $b['address']) }}">Open in Maps</a></div>
                    </td>
                    @endif
                    @if($b['phone'] || $b['email'])
                    <td class="em-col" valign="top" style="padding-bottom:12px;">
                        <div style="font-size:13px;font-weight:600;"><span style="color:{{ $b['gold'] }};">&#9679;</span>&nbsp; Front desk</div>
                        <div style="font-size:12.5px;color:#5A5A5A;line-height:1.6;padding-top:3px;">
                            @if($b['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $b['phone']) }}" style="color:#5A5A5A;text-decoration:none;">{{ $b['phone'] }}</a><br>@endif
                            @if($b['email'])<a href="mailto:{{ $b['email'] }}">{{ $b['email'] }}</a>@endif
                        </div>
                    </td>
                    @endif
                </tr></table>
            </td></tr></table>
        </td>
    </tr>
    @endif
    @endunless

    <tr><td style="padding:0 0 40px;font-size:0;line-height:0;">&nbsp;</td></tr>
@endsection
