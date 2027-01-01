{{--
    A new problem, to the address in Engineering setup. Internal style.
    Vars: $job (with room, asset, reporter), $photos (how many were attached)
--}}
@extends('emails.layouts.brand')
@php
    $b = \App\Support\MailBrand::data();
    $variant = 'internal';
    $where = \App\Support\EngineeringUi::jobWhere($job);
    $pageTitle = 'Problem reported: ' . $where . ', ' . $job->title;
    $headerRight = ['ENGINEERING · INTERNAL'];
    $preheader = $where . ': ' . $job->title;
    $accent = '#C9A227';
    $rows = array_filter([
        'WHERE'       => $where,
        'MACHINE'     => $job->asset ? \App\Support\EngineeringUi::machineName($job->asset) : null,
        'PROBLEM'     => $job->title,
        'DETAILS'     => $job->details,
        'REPORTED BY' => \App\Support\EngineeringUi::reportedBy($job),
        'WHEN'        => \App\Services\Sheet\DayCloser::clock($job->reported_at)->format('j M Y, H:i'),
        'PHOTOS'      => $photos ? $photos . ' ' . ($photos === 1 ? 'photo' : 'photos') . ', in Engineering' : null,
        'ROOM'        => $job->blocked_room ? 'Blocked until this is finished' : null,
    ], fn ($v) => (string) $v !== '');
@endphp

@section('content')
    <tr>
        <td class="em-pad" style="padding:30px 36px 4px;">
            <div style="font-size:11px;letter-spacing:.2em;color:{{ $b['goldText'] }};font-weight:600;">A PROBLEM WAS REPORTED</div>
            <div style="font-family:{{ $b['serif'] }};font-size:22px;font-weight:600;color:{{ $b['navy'] }};line-height:1.3;padding-top:8px;">{{ $where }}: {{ $job->title }}</div>
        </td>
    </tr>
    <tr>
        <td class="em-pad" style="padding:16px 36px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6DFD0;border-radius:4px;border-collapse:separate;">
                @foreach($rows as $label => $value)
                <tr>
                    <td valign="top" width="130" style="padding:11px 18px;{{ $loop->last ? '' : 'border-bottom:1px solid #EFEAE0;' }}font-size:10.5px;letter-spacing:.14em;color:#6B655A;">{{ $label }}</td>
                    <td valign="top" style="padding:11px 18px 11px 0;{{ $loop->last ? '' : 'border-bottom:1px solid #EFEAE0;' }}font-size:13px;font-weight:500;line-height:1.6;color:#3A3A3A;">{!! nl2br(e($value)) !!}</td>
                </tr>
                @endforeach
            </table>
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:14px;"><tr>
                <td style="background:{{ $b['navy'] }};border-radius:2px;"><a href="{{ route('admin.engineering.work.index') }}" style="display:inline-block;color:#FFFFFF;text-decoration:none;font-size:12px;letter-spacing:.1em;font-weight:600;padding:11px 22px;">OPEN THE WORK LIST</a></td>
            </tr></table>
        </td>
    </tr>

    <tr>
        <td class="em-pad" style="padding:28px 36px 30px;">
            <div style="border-top:1px solid #EFEAE0;padding-top:16px;font-size:11.5px;color:#6B655A;line-height:1.6;">Automated alert from the {{ $b['name'] }} admin panel. Who receives these is set in Engineering setup.</div>
        </td>
    </tr>
@endsection
