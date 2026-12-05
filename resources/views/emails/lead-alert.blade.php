{{--
    Staff alert for lead events (new enquiry, won, lost, daily follow-up digest). Internal style.
    Vars: $subjectLine, $heading, $intro, $leads, $accent
--}}
@extends('emails.layouts.brand')
@php
    $b = \App\Support\MailBrand::data();
    $variant = 'internal';
    $pageTitle = $subjectLine;
    $headerRight = ['LEADS · INTERNAL'];
    $preheader = $intro;
    $label = 'font-size:10.5px;letter-spacing:.14em;color:#6B655A;';
    $money = fn ($v) => \App\Support\MailBrand::money($v, $b['currency']);
@endphp

@section('content')
    <tr>
        <td class="em-pad" style="padding:30px 36px 4px;">
            <div style="font-size:11px;letter-spacing:.2em;color:{{ $b['goldText'] }};font-weight:600;">{{ mb_strtoupper($heading) }}</div>
            <div style="font-size:14px;color:#3A3A3A;line-height:1.65;padding-top:10px;">{{ $intro }}</div>
        </td>
    </tr>

    @foreach($leads as $lead)
    <tr>
        <td class="em-pad" style="padding:18px 36px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6DFD0;border-radius:4px;border-collapse:separate;">
                <tr>
                    <td colspan="2" style="padding:14px 18px;border-bottom:1px solid #E6DFD0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                            <td valign="middle">
                                <div style="font-family:{{ $b['serif'] }};font-size:21px;font-weight:600;color:{{ $b['navy'] }};line-height:1.2;">{{ $lead->contact_name }}</div>
                                <div style="font-size:12.5px;color:#5A5A5A;padding-top:2px;">{{ implode(' · ', array_filter([$lead->position, $lead->organization, $lead->reference])) }}</div>
                            </td>
                            <td valign="middle" align="right">
                                <span style="display:inline-block;font-size:11px;font-weight:600;letter-spacing:.04em;color:{{ $lead->status_color }};border:1px solid {{ $lead->status_color }};padding:3px 10px;border-radius:999px;white-space:nowrap;">{{ $lead->status_label }}</span>
                            </td>
                        </tr></table>
                    </td>
                </tr>
                <tr>
                    <td class="em-col" width="50%" valign="top" style="padding:12px 18px;border-bottom:1px solid #EFEAE0;border-right:1px solid #EFEAE0;">
                        <div style="{{ $label }}">ENQUIRY</div>
                        <div style="font-size:13px;font-weight:500;padding-top:3px;">{{ \App\Models\Lead::ENQUIRY_TYPES[$lead->enquiry_type] ?? $lead->enquiry_type }}</div>
                    </td>
                    <td class="em-col" valign="top" style="padding:12px 18px;border-bottom:1px solid #EFEAE0;">
                        <div style="{{ $label }}">DATES</div>
                        <div style="font-size:13px;font-weight:500;padding-top:3px;">
                            @if($lead->check_in){{ $lead->check_in->format('d M Y') }}@if($lead->check_out) – {{ $lead->check_out->format('d M Y') }} · {{ $lead->nights }} night{{ $lead->nights == 1 ? '' : 's' }}@endif
                            @elseif($lead->conference_start_date){{ $lead->conference_start_date->format('d M Y') }}
                            @else — @endif
                        </div>
                    </td>
                </tr>
                <tr>
                    <td class="em-col" width="50%" valign="top" style="padding:12px 18px;border-right:1px solid #EFEAE0;">
                        <div style="{{ $label }}">{{ $lead->needs_conference ? 'GROUP' : 'VALUE' }}</div>
                        <div style="font-size:13px;font-weight:500;padding-top:3px;">
                            @if($lead->needs_conference){{ $lead->conference_pax ?? '?' }} pax × {{ $lead->conference_days ?? '?' }} day(s)@if($lead->estimated_value > 0) · {{ $money($lead->estimated_value) }}@endif
                            @else{{ $lead->estimated_value > 0 ? $money($lead->estimated_value) : '—' }}@endif
                        </div>
                    </td>
                    <td class="em-col" valign="top" style="padding:12px 18px;">
                        <div style="{{ $label }}">CONTACT</div>
                        <div style="font-size:13px;font-weight:500;padding-top:3px;">{{ implode(' · ', array_filter([$lead->phone, $lead->email])) ?: '—' }}</div>
                    </td>
                </tr>
                @if($lead->is_follow_up_overdue || $lead->is_decision_overdue || $lead->assignee)
                <tr>
                    <td colspan="2" style="padding:12px 18px;background:#FAF7F0;border-top:1px solid #E6DFD0;font-size:12.5px;line-height:1.6;color:#3A3A3A;">
                        @if($lead->is_follow_up_overdue)<div style="color:#B42318;font-weight:500;">Follow-up was due {{ $lead->next_follow_up_at->format('d M Y, g:i A') }}</div>@endif
                        @if($lead->is_decision_overdue)<div style="color:#B42318;font-weight:500;">Client was to confirm by {{ $lead->expected_decision_date->format('d M Y') }}</div>@endif
                        <div style="color:#5A5A5A;">{{ $lead->assignee ? 'Assigned to ' . $lead->assignee->name : 'Not assigned yet' }}</div>
                    </td>
                </tr>
                @endif
            </table>
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:12px;"><tr>
                <td style="background:{{ $b['navy'] }};border-radius:2px;"><a href="{{ route('admin.leads.show', $lead) }}" style="display:inline-block;color:#FFFFFF;text-decoration:none;font-size:12px;letter-spacing:.1em;font-weight:600;padding:11px 22px;">OPEN LEAD</a></td>
            </tr></table>
        </td>
    </tr>
    @endforeach

    <tr>
        <td class="em-pad" style="padding:28px 36px 30px;">
            <div style="border-top:1px solid #EFEAE0;padding-top:16px;font-size:11.5px;color:#6B655A;line-height:1.6;">Automated alert from the {{ $b['name'] }} admin panel. Who receives these is set in Settings › Leads &amp; Analytics.</div>
        </td>
    </tr>
@endsection
