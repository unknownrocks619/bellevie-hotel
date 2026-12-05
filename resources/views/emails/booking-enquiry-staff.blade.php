{{--
    Staff alert: a guest submitted a booking enquiry on the website. Internal style.
    Vars: $booking, $confirmationUrl (signed link, expires in 1 hour)
--}}
@extends('emails.layouts.brand')
@php
    $b = \App\Support\MailBrand::data();
    $variant = 'internal';
    $pageTitle = 'New booking enquiry — ' . $booking->booking_reference;
    $headerRight = ['BOOKINGS · INTERNAL'];
    $preheader = $booking->guest_first_name . ' ' . $booking->guest_last_name . ' · ' . ($booking->room->name ?? 'Room') . ' · ' . \Carbon\Carbon::parse($booking->check_in)->format('d M') . ' – ' . \Carbon\Carbon::parse($booking->check_out)->format('d M Y');
    $label = 'font-size:10.5px;letter-spacing:.14em;color:#6B655A;';
    $guests = $booking->adults . ' adult' . ($booking->adults == 1 ? '' : 's') . ($booking->children ? ', ' . $booking->children . ' child' . ($booking->children == 1 ? '' : 'ren') : '');
@endphp

@section('content')
    <tr>
        <td class="em-pad" style="padding:30px 36px 4px;">
            <div style="font-size:11px;letter-spacing:.2em;color:{{ $b['goldText'] }};font-weight:600;">NEW BOOKING ENQUIRY FROM THE WEBSITE</div>
            <div style="font-family:{{ $b['serif'] }};font-weight:600;font-size:28px;line-height:1.2;color:{{ $b['navy'] }};padding-top:8px;">{{ $booking->guest_first_name }} {{ $booking->guest_last_name }} would like to stay {{ $booking->nights }} night{{ $booking->nights == 1 ? '' : 's' }}</div>
            <div style="font-size:13.5px;color:#5A5A5A;padding-top:6px;">Reference {{ $booking->booking_reference }} · please confirm availability with the guest.</div>
        </td>
    </tr>

    <tr>
        <td class="em-pad" style="padding:20px 36px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6DFD0;border-radius:4px;border-collapse:separate;font-size:13px;">
                <tr>
                    <td class="em-col" width="50%" valign="top" style="padding:12px 18px;border-bottom:1px solid #EFEAE0;border-right:1px solid #EFEAE0;"><div style="{{ $label }}">ROOM</div><div style="font-weight:500;padding-top:3px;">{{ $booking->room->name ?? '—' }}</div></td>
                    <td class="em-col" valign="top" style="padding:12px 18px;border-bottom:1px solid #EFEAE0;"><div style="{{ $label }}">GUESTS</div><div style="font-weight:500;padding-top:3px;">{{ $guests }}</div></td>
                </tr>
                <tr>
                    <td class="em-col" width="50%" valign="top" style="padding:12px 18px;border-bottom:1px solid #EFEAE0;border-right:1px solid #EFEAE0;"><div style="{{ $label }}">CHECK-IN</div><div style="font-weight:500;padding-top:3px;">{{ \Carbon\Carbon::parse($booking->check_in)->format('D, d M Y') }}</div></td>
                    <td class="em-col" valign="top" style="padding:12px 18px;border-bottom:1px solid #EFEAE0;"><div style="{{ $label }}">CHECK-OUT</div><div style="font-weight:500;padding-top:3px;">{{ \Carbon\Carbon::parse($booking->check_out)->format('D, d M Y') }}</div></td>
                </tr>
                <tr>
                    <td class="em-col" width="50%" valign="top" style="padding:12px 18px;border-right:1px solid #EFEAE0;"><div style="{{ $label }}">CONTACT</div><div style="font-weight:500;padding-top:3px;"><a href="mailto:{{ $booking->guest_email }}" style="color:{{ $b['navy'] }};">{{ $booking->guest_email }}</a>@if($booking->guest_phone)<br>{{ $booking->guest_phone }}@endif</div></td>
                    <td class="em-col" valign="top" style="padding:12px 18px;"><div style="{{ $label }}">TOTAL</div><div style="font-family:{{ $b['serif'] }};font-size:20px;font-weight:600;color:{{ $b['navy'] }};padding-top:1px;">{{ \App\Support\MailBrand::money($booking->total_amount, $b['currency']) }}</div></td>
                </tr>
                @if($booking->special_requests)
                <tr>
                    <td colspan="2" style="padding:14px 18px;background:#FAF7F0;border-top:1px solid #E6DFD0;line-height:1.6;color:#3A3A3A;font-style:italic;">“{{ $booking->special_requests }}”</td>
                </tr>
                @endif
            </table>
        </td>
    </tr>

    <tr>
        <td class="em-pad" style="padding:22px 36px 0;">
            <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                <td style="background:{{ $b['navy'] }};border-radius:2px;"><a href="{{ $confirmationUrl }}" style="display:inline-block;color:#FFFFFF;text-decoration:none;font-size:12px;letter-spacing:.1em;font-weight:600;padding:12px 24px;">VIEW ENQUIRY</a></td>
            </tr></table>
            <div style="font-size:12px;color:#6B655A;padding-top:10px;">This link expires in 1 hour. After that, find the enquiry by its reference in Admin › Bookings.</div>
        </td>
    </tr>

    <tr>
        <td class="em-pad" style="padding:26px 36px 30px;">
            <div style="border-top:1px solid #EFEAE0;padding-top:16px;font-size:11.5px;color:#6B655A;line-height:1.6;">Automated alert from the {{ $b['name'] }} website.</div>
        </td>
    </tr>
@endsection
