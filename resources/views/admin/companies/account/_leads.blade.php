{{-- Leads tab: the leads linked to this company (the Organization field of a lead). Needs $leads. --}}
<section class="fx-card">
    <div class="fx-h"><h2><i class="bi bi-funnel"></i>Leads of this company</h2>
        @canroute('admin.leads.create')<a href="{{ route('admin.leads.create', ['company' => $company->id]) }}" class="fx-btn sm gold"><i class="bi bi-plus-lg"></i>New lead for this client</a>@endcanroute
    </div>
    @if($leads->isEmpty())
        <div class="fx-empty"><i class="bi bi-funnel"></i>No lead is linked to this company yet.<div class="fx-small mt-1">Pick the company in a lead's Organization field to link it.</div></div>
    @else
        <div class="table-responsive">
        <table class="fx-table">
            <thead><tr><th style="text-align:left;">Reference</th><th style="text-align:left;">Enquiry</th><th style="text-align:left;">Status</th><th class="num">Value</th><th style="text-align:left;">Assigned</th><th style="text-align:left;">Next follow-up</th></tr></thead>
            <tbody>
            @foreach($leads as $l)
                @php $st = \App\Models\Lead::stageStyle($l->status); @endphp
                <tr>
                    <td>@if($me->canRoute('admin.leads.show'))<a href="{{ route('admin.leads.show', $l) }}" class="fx-name">{{ $l->reference }}</a>@else<span class="fx-name">{{ $l->reference }}</span>@endif
                        <div class="fx-small fx-muted">{{ $l->created_at->format('d M Y') }}</div></td>
                    <td>{{ $l->enquiryLabel() }}<div class="fx-small fx-muted">{{ $l->contact_name }} · {{ \App\Models\Lead::SOURCES[$l->source] ?? $l->source }}</div></td>
                    <td><span class="fx-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ $l->status_label }}</span></td>
                    <td class="num">{{ (float) $l->estimated_value > 0 ? $fmt($l->estimated_value) : '—' }}</td>
                    <td>{{ $l->assignee?->name ?? '—' }}</td>
                    <td class="{{ $l->is_follow_up_overdue ? 'fx-down' : 'fx-muted' }}">{{ $l->isOpen() && $l->next_follow_up_at ? $l->next_follow_up_at->format('d M Y') : '·' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="fx-b fx-small fx-muted" style="border-top:1px solid var(--line);">Calls, emails and proformas of these leads are in the Timeline tab.</div>
    @endif
</section>
