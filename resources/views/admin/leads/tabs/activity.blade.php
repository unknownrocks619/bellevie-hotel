{{-- Activity tab, fetched by admin.leads.tab-activity the first time the tab is opened: timeline only (the composer lives on the Overview tab, under the enquiry card). --}}
@php
    use App\Models\LeadActivity;
    $tlColors = ['proforma' => 'gold', 'proposal' => 'gold', 'payment' => 'green', 'stay' => 'green', 'review' => 'green', 'status' => 'grey', 'system' => 'grey', 'change' => 'grey'];
    $acts = $lead->activities;
    $limit = 8;
    $me = auth()->user();
@endphp
<div class="ld-card">
    <div class="ld-card-h"><h3><i class="bi bi-clock-history"></i>Activity</h3><span class="ld-sm">{{ $acts->count() }} {{ \Illuminate\Support\Str::plural('entry', $acts->count()) }}@canroute('admin.leads.activity') · <button type="button" class="ld-linkbtn" data-log="note"><i class="bi bi-plus-lg"></i>Log an activity</button>@endcanroute</span></div>
    <div class="ld-card-b">
        <div class="ld-tl {{ $acts->count() > $limit ? 'collapsed' : '' }}" id="ldTimeline">
            @forelse($acts as $a)
                @php $sentEmail = $a->type === 'email' && !empty($a->meta['email_id']); @endphp
                <div class="ld-ti {{ $loop->index >= $limit ? 'extra' : '' }}" id="activity-{{ $a->id }}">
                    <span class="dot {{ $sentEmail ? 'gold' : ($tlColors[$a->type] ?? '') }}"><i class="bi {{ $sentEmail ? 'bi-send' : $a->icon }}"></i></span>
                    <div class="who"><b class="fw-semibold">{{ $a->user->name ?? 'System' }}</b> <span class="lx-sub">· {{ $sentEmail ? 'Sent email' : $a->type_label }}</span> <span class="when" title="{{ $a->created_at->format('d M Y H:i') }}">· {{ $a->created_at->diffForHumans() }}</span></div>
                    @if($sentEmail)
                        <div class="subj">{{ $a->meta['subject'] ?? '' }}</div>
                        <div class="to">To @contactEmail($a->meta['to'] ?? '')@if(!empty($a->meta['cc'])) · Cc @contactEmail($a->meta['cc'])@endif @if(!empty($a->meta['from']))· from {{ $a->meta['from'] }}@endif</div>
                        <div class="body">{{ \App\Support\Contact::text(\Illuminate\Support\Str::limit($a->body, 280)) }}</div>
                    @elseif($a->body)
                        <div class="body">{{ \App\Support\Contact::text($a->body) }}</div>
                    @endif
                    @if($a->files->isNotEmpty())
                    <div class="ld-att">
                        @foreach($a->files as $f)
                            <a href="{{ route('admin.leads.activity-files.show', [$lead, $f]) }}" target="_blank" rel="noopener" class="lx-chip" title="{{ $f->name }} · opens a private link that expires in 5 minutes"><i class="bi {{ $f->isPdf() ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' }}"></i><span>{{ \Illuminate\Support\Str::limit($f->name, 32) }}</span><em>{{ $f->sizeLabel() }}</em></a>
                        @endforeach
                    </div>
                    @endif
                    @if($sentEmail || ($lead->email && $replyable($a) && $me->canRoute('admin.leads.emails.store')))
                    <div class="acts">
                        @if($sentEmail)<button type="button" class="lx-btn sm" data-email-view="{{ route('admin.leads.emails.show', [$lead, $a->meta['email_id']]) }}" data-email-title="{{ $a->meta['subject'] ?? 'Email' }}"><i class="bi bi-eye"></i>View email</button>@endif
                        @if($lead->email && $replyable($a))
                            @canroute('admin.leads.emails.store')<button type="button" class="lx-btn sm" data-email-compose data-reply-to="{{ $a->id }}" data-subject="{{ $replySubject($a) }}"><i class="bi bi-reply"></i>{{ $sentEmail ? 'Follow up' : 'Reply' }}</button>@endcanroute
                        @endif
                    </div>
                    @endif
                </div>
            @empty
                <div class="lx-muted lx-small">No activity yet.</div>
            @endforelse
        </div>
        @if($acts->count() > $limit)
            <button type="button" class="lx-btn ghost sm px-0" id="ldShowAll">Show all {{ $acts->count() }} activities</button>
        @endif
    </div>
</div>
