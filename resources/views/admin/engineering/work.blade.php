@extends('layouts.admin')
@section('page-title', 'Work list')
@section('content')
@include('admin.engineering._assets')
@php
    use App\Support\EngineeringUi as Ui;
    $me = auth()->user();
    $canShow   = $me->canRoute('admin.engineering.machines.show');
    $canFinish = $me->canRoute('admin.engineering.jobs.finish');
    $canCancel = $me->canRoute('admin.engineering.jobs.cancel');
    $canCheck  = $me->canRoute('admin.engineering.machines.check');
    $detailsUrl = \Illuminate\Support\Facades\Route::has('admin.engineering.details.index') && $me->canRoute('admin.engineering.details.index')
        ? route('admin.engineering.details.index') : null;
    $machinePage = fn ($asset) => $asset && $canShow ? route('admin.engineering.machines.show', $asset) : null;
@endphp
@section('page-actions')
<div class="ph-scope iv">
    @canroute('admin.engineering.report.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.engineering.report.create') }}" data-report-src="{{ route('admin.engineering.report.create', ['embed' => 1]) }}"><i class="bi bi-plus-lg"></i> Report a problem</a>@endcanroute
</div>
@endsection
<div class="iv eng">
    <div class="iv-kpis">
        <div class="iv-kpi"><span class="iv-kpi-i red"><i class="bi bi-tools"></i></span><div class="l">Problems open</div><div class="v">{{ $problems->count() }}</div>
            <div class="h">{{ $blockedRooms ? $blockedRooms . ($blockedRooms === 1 ? ' room cannot be sold' : ' rooms cannot be sold') : 'No room blocked' }}</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i"><i class="bi bi-calendar-check"></i></span><div class="l">Regular checks due</div><div class="v">{{ $checks->count() }}</div>
            <div class="h">{{ $overdue }} overdue</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i blue"><i class="bi bi-shield-exclamation"></i></span><div class="l">Warranties ending</div><div class="v">{{ $ending->count() }}</div>
            <div class="h">in the next {{ Ui::days($warrantyDays) }}</div></div>
        @if($detailsUrl)
            <a class="iv-kpi" href="{{ $detailsUrl }}"><span class="iv-kpi-i navy"><i class="bi bi-pencil-square"></i></span><div class="l">Details needed</div><div class="v">{{ $needDetails }}</div><div class="h">new purchases</div></a>
        @else
            <div class="iv-kpi"><span class="iv-kpi-i navy"><i class="bi bi-pencil-square"></i></span><div class="l">Details needed</div><div class="v">{{ $needDetails }}</div><div class="h">new purchases</div></div>
        @endif
    </div>

    <div class="iv-card eng-stack">
        <div class="iv-card-h">
            <span>To do<span class="iv-card-sub">Reported problems and checks that are due, in one list. Click a row to open the machine.</span></span>
            <div class="eng-seg" data-eng-filter role="group" aria-label="Show">
                <button type="button" class="on" data-f="all" aria-pressed="true">All</button>
                <button type="button" data-f="problem" aria-pressed="false">Problems</button>
                <button type="button" data-f="check" aria-pressed="false">Regular checks</button>
            </div>
        </div>
        <div class="iv-scroll">
            <table class="iv-t">
                <thead><tr><th>Where</th><th>Machine</th><th>What</th><th>Reported by</th><th>Since / due</th><th>Warning</th><th></th></tr></thead>
                <tbody>
                @foreach($problems as $job)
                    @php $href = $machinePage($job->asset) ?? ($canFinish ? route('admin.engineering.jobs.finish', $job) : null); @endphp
                    <tr data-kind="problem" @if($href) data-href="{{ $href }}" @endif>
                        <td class="eng-c-where"><strong>{{ Ui::jobWhere($job) }}</strong></td>
                        <td class="eng-c-machine">@if($machinePage($job->asset))<a href="{{ $machinePage($job->asset) }}">{{ $job->asset->type }}</a>@else{{ $job->asset?->type ?? 'Not listed' }}@endif</td>
                        <td class="eng-c-what">{{ $job->fault }}
                            @if($job->details && $job->details !== $job->fault)<div class="muted">{{ \Illuminate\Support\Str::limit($job->details, 120) }}</div>@endif
                            @include('admin.engineering._thumbs', ['job' => $job, 'labelled' => false])
                        </td>
                        <td class="eng-c-by">{{ Ui::reportedBy($job) }}</td>
                        <td class="eng-c-when text-nowrap">{{ Ui::since($job->reported_at) }}</td>
                        <td class="eng-c-warn">
                            @if($job->asset)
                                @foreach(Ui::warningPills($job->asset, $job->fault) as [$tone, $short, $full])<span class="iv-pill iv-pill-{{ $tone }}" title="{{ $full }}">{{ $short }}</span> @endforeach
                            @endif
                        </td>
                        <td class="eng-c-act text-end text-nowrap">
                            @if($canFinish)<a class="iv-btn iv-btn-sm" href="{{ route('admin.engineering.jobs.finish', $job) }}">Finish</a>@endif
                            @if($canCancel)<button type="button" class="iv-btn iv-btn-sm iv-btn-danger" data-eng-cancel="{{ route('admin.engineering.jobs.cancel', $job) }}" title="Cancel the report" aria-label="Cancel the report"><i class="bi bi-x-lg"></i></button>@endif
                        </td>
                    </tr>
                @endforeach
                @foreach($checks as $asset)
                    @php [$tone, $words] = Ui::due($asset->next_check_on); @endphp
                    <tr data-kind="check" @if($machinePage($asset)) data-href="{{ $machinePage($asset) }}" @endif>
                        <td class="eng-c-where"><strong>{{ $asset->whereLabel() }}</strong></td>
                        <td class="eng-c-machine">@if($machinePage($asset))<a href="{{ $machinePage($asset) }}">{{ $asset->type }}</a>@else{{ $asset->type }}@endif</td>
                        <td class="eng-c-what">Regular check{{ $asset->check_every_months ? ', every ' . ($asset->check_every_months === 1 ? 'month' : $asset->check_every_months . ' months') : '' }}</td>
                        <td class="eng-c-by">Automatic</td>
                        <td class="eng-c-when text-nowrap">@if($tone === 'mute'){{ $words }}@else<span class="iv-pill iv-pill-{{ $tone }}">{{ $words }}</span>@endif</td>
                        <td class="eng-c-warn">@foreach(Ui::warningPills($asset, null) as [$wTone, $short, $full])<span class="iv-pill iv-pill-{{ $wTone }}" title="{{ $full }}">{{ $short }}</span> @endforeach</td>
                        <td class="eng-c-act text-end text-nowrap">@if($canCheck && $asset->check_every_months)<a class="iv-btn iv-btn-sm" href="{{ route('admin.engineering.machines.check', $asset) }}">Done</a>@endif</td>
                    </tr>
                @endforeach
                @if($problems->isEmpty() && $checks->isEmpty())
                    <tr><td colspan="7" class="iv-empty">Nothing to do: no open problem and no check due.</td></tr>
                @endif
                </tbody>
            </table>
        </div>
    </div>

    <div class="iv-card eng-stack">
        <div class="iv-card-h"><span>Warranties ending soon<span class="iv-card-sub">Check these machines while the supplier still has to repair them.</span></span></div>
        <div class="iv-scroll">
            <table class="iv-t">
                <thead><tr><th>Where</th><th>Machine</th><th>Supplier</th><th>Ends</th></tr></thead>
                <tbody>
                @forelse($ending as $asset)
                    <tr @if($machinePage($asset)) data-href="{{ $machinePage($asset) }}" @endif>
                        <td class="eng-c-where">{{ $asset->whereLabel() }}</td>
                        <td class="eng-c-machine">@if($machinePage($asset))<a href="{{ $machinePage($asset) }}">{{ $asset->type }}</a>@else{{ $asset->type }}@endif
                            @if($asset->parent)<div class="muted">in {{ $asset->parent->type }}</div>@endif</td>
                        <td class="eng-c-by">{{ $asset->supplier?->name ?? '—' }}</td>
                        <td class="eng-c-when text-nowrap">{{ Ui::date($asset->warranty_ends_on) }} <span class="iv-pill iv-pill-warn">{{ Ui::left($asset->warranty_ends_on) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="iv-empty">No warranty ends in the next {{ Ui::days($warrantyDays) }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($canCancel)@include('admin.engineering._cancel-modal')@endif
</div>
@endsection
