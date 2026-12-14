{{-- The "Change status to" menu, shared by the status pill and the Change status button in the hero (same forms, confirmations, won flow and lost modal). --}}
@php
    use App\Models\Lead;
@endphp
@php
    $stageHints = ['new' => 'Enquiry received, nobody has replied yet', 'contacted' => 'You have spoken to them', 'quoted' => 'A proforma has been sent', 'negotiation' => 'They asked for changes', 'won' => 'The deal is agreed', 'lost' => "It isn't going ahead"];
    $stageIcons = ['new' => 'bi-inbox', 'contacted' => 'bi-telephone', 'quoted' => 'bi-receipt', 'negotiation' => 'bi-chat-left-dots', 'won' => 'bi-check2-circle', 'lost' => 'bi-x-circle'];
    $stageIc = fn ($k) => '<span class="ic" style="background:' . Lead::STAGE_STYLES[$k]['bg'] . ';color:' . Lead::STAGE_STYLES[$k]['fg'] . ';"><i class="bi ' . $stageIcons[$k] . '"></i></span><span class="tx"><b>' . e($stageLabel($k)) . '</b><small>' . e($stageHints[$k]) . '</small></span>';
@endphp
<div class="dropdown-menu ld-st-menu {{ $menuClass ?? '' }}">
    <div class="ld-st-h">Change status to</div>
    @foreach($stepKeys as $s)
        @if($lead->status === $s)
            <div class="ld-st-opt is-now">{!! $stageIc($s) !!}<i class="bi bi-check-lg ok"></i></div>
        @elseif($canStatus)
            <form action="{{ route('admin.leads.status', $lead) }}" method="POST" class="m-0" @if($closed) data-confirm="{{ $reopenAsk($s) }}" @endif>@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $s }}">
                <button class="ld-st-opt">{!! $stageIc($s) !!}</button></form>
        @else
            <div class="ld-st-opt is-off" title="Invoiced: these steps are locked">{!! $stageIc($s) !!}<i class="bi bi-lock ok"></i></div>
        @endif
    @endforeach
    <div class="ld-st-sep">Outcome</div>
    @if($lead->status === 'won')<div class="ld-st-opt is-now">{!! $stageIc('won') !!}<i class="bi bi-check-lg ok"></i></div>
    @elseif($canOutcome)<button type="button" class="ld-st-opt" data-won>{!! $stageIc('won') !!}</button>@endif
    @if($lead->status === 'lost')<div class="ld-st-opt is-now">{!! $stageIc('lost') !!}<i class="bi bi-check-lg ok"></i></div>
    @elseif($canOutcome)<button type="button" class="ld-st-opt" data-bs-toggle="modal" data-bs-target="#lostModal">{!! $stageIc('lost') !!}</button>@endif
    <div class="ld-st-f"><i class="bi bi-info-circle"></i><span>@if($invoiced)Invoiced: {{ $lead->invoicedStatusChoices() ? 'only Confirmed or Lost can be chosen' : 'the status is locked' }}. Delete the invoice to change it.@else Click a step in the progress bar to change the status too. Moving a closed lead back to a step reopens it.@endif</span></div>
</div>
