@extends('layouts.admin')
@php
    use App\Models\Eng\Job;
    use App\Support\EngineeringUi as Ui;
    $me = auth()->user();
    $state = $asset->state();
    $retired = $state === 'retired';
    $canEdit   = !$retired && $me->canRoute('admin.engineering.machines.update');
    $canMove   = !$retired && $me->canRoute('admin.engineering.machines.move') && ($state === 'installed' || ($state === 'stock' && !$asset->item_id));
    $canRetire = !$retired && $me->canRoute('admin.engineering.machines.retire') && !($state === 'stock' && $asset->item_id);
    $canInstall = $ready && $me->canRoute('admin.engineering.machines.install');
    $canFill = $asset->item_id && $state === 'stock' && !$asset->detailsDone() && $me->canRoute('admin.engineering.details.edit');
    $canCheck  = !$retired && $me->canRoute('admin.engineering.machines.check');
    $canFinish = $me->canRoute('admin.engineering.jobs.finish');
    $canCancel = $me->canRoute('admin.engineering.jobs.cancel');
    $money = fn ($v, ?string $code = null) => ($code ? $code . ' ' : $currency) . number_format((float) $v, 2);   // $currency: "$" or "USD "
    $where = $asset->room_id ? "room:{$asset->room_id}" : ($asset->place ? "place:{$asset->place}" : '');
    $bills = $seeCosts && $asset->document && $me->canRoute('admin.inventory.purchases.attachments.show') ? $asset->document->attachments : collect();   // a bill shows the price
    // a fitting recorded by mistake: a piece from stock that was put into use, or a part typed into a machine
    $canUndo = $me->canRoute('admin.engineering.machines.undo-fitting');
    $undoable = fn ($a) => $canUndo && !$a->retired_at
        && ($a->item_id ? $a->fitted_document_id && in_array($a->state(), ['fitted', 'installed'], true) : $a->parent_id !== null);
@endphp
@section('page-title', $asset->type . ', ' . $asset->whereLabel())
@section('content')
@include('admin.engineering._assets')
@section('page-actions')
<div class="ph-scope iv">
    @if($canRetire)<button type="button" class="iv-btn iv-btn-danger" data-bs-toggle="modal" data-bs-target="#engRetire">Retire</button>@endif
    @if($state === 'installed')@canroute('admin.engineering.report.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.engineering.report.create', ['asset' => $asset->id]) }}" data-report-src="{{ route('admin.engineering.report.create', ['embed' => 1, 'asset' => $asset->id]) }}"><i class="bi bi-plus-lg"></i> Report a problem</a>@endcanroute @endif
    @if($canFinish && $openJobs->isNotEmpty())<a class="iv-btn" href="{{ route('admin.engineering.jobs.finish', $openJobs->first()) }}">Finish the job</a>@endif
</div>
@endsection
<div class="iv eng">
    @if($retired)
        <div class="eng-alert warn"><b>Retired on {{ Ui::moment($asset->retired_at) }}.</b> {{ $asset->retired_note }} It is off the lists; its history is kept.</div>
    @endif
    @foreach($warnings as $w)
        <div class="eng-alert {{ $w['type'] === 'warranty' ? 'warn' : '' }}" role="alert"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><b>{{ strtok($w['text'], '.') }}.</b>{{ substr($w['text'], strlen(strtok($w['text'], '.')) + 1) }}</div>
    @endforeach

    <div class="eng-two">
        <div class="iv-card">
            <div class="iv-card-h"><span>About this machine</span>@if($canEdit)<button type="button" class="iv-btn iv-btn-sm" data-bs-toggle="modal" data-bs-target="#engEdit">Edit</button>@endif</div>
            <div class="iv-card-b">
                <dl class="iv-dl">
                    <dt>Where</dt>
                    <dd>
                        @if($state === 'fitted' && $asset->parent)Fitted in <a href="{{ route('admin.engineering.machines.show', $asset->parent) }}">{{ $asset->parent->type }}</a>, {{ $asset->whereLabel() }}
                        @elseif($state === 'stock')In stock{{ $asset->location ? ' (' . $asset->location->name . ')' : '' }}
                        @else{{ $asset->whereLabel() }}@endif
                        @if($canMove)<button type="button" class="iv-btn iv-btn-sm ms-2" data-bs-toggle="modal" data-bs-target="#engMove">Move</button>@endif
                        @if($canInstall)<button type="button" class="iv-btn iv-btn-sm iv-btn-gold ms-2" data-bs-toggle="modal" data-bs-target="#engInstall">Put into use</button>@endif
                        @if($undoable($asset))@include('admin.engineering.machines._undo-fitting', ['part' => $asset])@endif
                        @if($canFill)<div class="mt-1"><a class="iv-btn iv-btn-sm" href="{{ route('admin.engineering.details.edit', $asset) }}">Fill in details</a> <span class="muted">needed before it can be used</span></div>@endif
                    </dd>
                    <dt>Type</dt><dd>{{ $asset->type }}</dd>
                    <dt>Make and model</dt><dd>{{ trim($asset->make . ' ' . $asset->model) ?: '—' }}</dd>
                    <dt>Serial number</dt><dd>{{ $asset->serial ?: ($asset->no_serial ? 'No serial number' : '—') }}</dd>
                    <dt>Bought from</dt><dd>{{ $asset->supplier?->name ?? '—' }}</dd>
                    <dt>Bought on</dt><dd>{{ Ui::date($asset->bought_on) }}@if($seeCosts && $asset->price !== null), {{ $money($asset->price, $asset->currency) }}@endif</dd>
                    @if($bills->isNotEmpty())
                        <dt>Bill</dt>
                        <dd>@foreach($bills as $bill)<a class="d-block" href="{{ route('admin.inventory.purchases.attachments.show', [$asset->document, $bill]) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> {{ $bill->original_name }}</a>@endforeach</dd>
                    @endif
                    <dt>Warranty</dt>
                    <dd>
                        @if($asset->warranty_ends_on)
                            {{ $asset->warranty_months }} months, until {{ Ui::date($asset->warranty_ends_on) }}
                            @if($asset->inWarranty())<span class="iv-pill iv-pill-{{ \App\Services\Engineering\EngineeringSettings::today()->addDays(\App\Services\Engineering\EngineeringSettings::warrantyNoticeDays())->gte($asset->warranty_ends_on) ? 'warn' : 'ok' }}">{{ Ui::left($asset->warranty_ends_on) === 'today' ? 'ends today' : Ui::left($asset->warranty_ends_on) . ' left' }}</span>
                            @else<span class="iv-pill iv-pill-mute">Ended</span>@endif
                        @else{{ $asset->warranty_months === 0 ? 'None' : 'Not filled in' }}@endif
                    </dd>
                </dl>
            </div>
        </div>

        <div class="iv-card">
            <div class="iv-card-h"><span>History</span></div>
            <div class="iv-card-b">
                <ul class="eng-tl">
                    @forelse($jobs as $job)
                        <li class="{{ $job->status === 'open' ? 'open' : ($job->status === 'cancelled' ? 'cancelled' : '') }}">
                            @if($job->status === 'open')
                                <b>{{ $job->fault ?: 'Problem' }}</b> (open)
                                <small>{{ Ui::since($job->reported_at) }}, {{ $job->noticed_by === 'guest' ? 'from a guest, sent by ' : 'noticed by staff, sent by ' }}{{ $job->reporter?->name ?? 'a removed user' }}</small>
                                @if($job->details && $job->details !== $job->fault)<div>{{ $job->details }}</div>@endif
                            @elseif($job->status === 'cancelled')
                                <b>{{ $job->fault ?: 'Problem' }}</b> (cancelled)
                                <small>Reported {{ Ui::moment($job->reported_at) }}. {{ $job->cancel_reason }}</small>
                            @else
                                @if($job->kind === 'move')
                                    <b>{{ $job->done_note }}</b>
                                @elseif($job->kind === 'check')
                                    <b>Regular check{{ $job->done_note ? ': ' . $job->done_note : '' }}</b>
                                @else
                                    <b>{{ $job->fault ?: 'Problem' }}: {{ $job->done_note }}</b>
                                @endif
                                @php
                                    $done = implode(', ', array_filter([
                                        Ui::moment($job->done_at),
                                        $job->done_by_name ? ($job->kind === 'move' ? 'by ' : 'done by ') . $job->done_by_name : null,
                                        $seeCosts && $job->cost !== null ? $money($job->cost) : null,
                                        $job->kind !== 'move' && $job->paid_by === 'supplier' ? 'paid by the supplier under warranty' : null,
                                    ]));
                                @endphp
                                <small>{{ $done }}</small>
                                @if($job->part)<small>{{ $job->kind === 'move' ? 'Part' : 'Part fitted' }}: <a href="{{ route('admin.engineering.machines.show', $job->part) }}">{{ $job->part->type }}</a></small>@endif
                            @endif
                            @include('admin.engineering._thumbs', ['job' => $job, 'labelled' => true])
                            @if($job->status === 'open' && ($canFinish || $canCancel))
                                <div class="mt-2">
                                    @if($canFinish)<a class="iv-btn iv-btn-sm" href="{{ route('admin.engineering.jobs.finish', $job) }}">Finish</a>@endif
                                    @if($canCancel)<button type="button" class="iv-btn iv-btn-sm iv-btn-danger" data-eng-cancel="{{ route('admin.engineering.jobs.cancel', $job) }}">Cancel report</button>@endif
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="cancelled"><small>Nothing has been done to it yet.</small></li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="eng-two">
        @if($asset->parent_id === null)
            <div class="iv-card eng-wide">
                <div class="iv-card-h"><span>Parts fitted</span></div>
                <div class="iv-scroll">
                    <table class="iv-t">
                        <thead><tr><th>Part</th><th>Serial</th><th>Fitted</th><th>Warranty until</th>@if($canUndo)<th><span class="visually-hidden">Actions</span></th>@endif</tr></thead>
                        <tbody>
                        @forelse($asset->parts as $part)
                            <tr>
                                <td><a href="{{ route('admin.engineering.machines.show', $part) }}">{{ $part->type }}</a>@if($part->retired_at)<div class="muted">Retired</div>@endif</td>
                                <td>{{ $part->serial ?: '—' }}</td>
                                <td class="text-nowrap">{{ Ui::moment($fittedOn[$part->id] ?? $part->created_at) }}</td>
                                <td class="text-nowrap">
                                    @if($part->warranty_ends_on){{ Ui::date($part->warranty_ends_on) }} <span class="iv-pill iv-pill-{{ $part->inWarranty() ? 'ok' : 'mute' }}">{{ $part->inWarranty() ? 'In warranty' : 'Ended' }}</span>
                                    @else{{ $part->warranty_months === 0 ? 'None' : '—' }}@endif
                                </td>
                                @if($canUndo)<td class="text-end text-nowrap">@if($undoable($part))@include('admin.engineering.machines._undo-fitting', ['part' => $part])@endif</td>@endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canUndo ? 5 : 4 }}" class="iv-empty">No part fitted yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if($state === 'installed')
            <div class="iv-card" id="check">
                <div class="iv-card-h"><span>Regular check</span>@if($canCheck && $asset->check_every_months)<a class="iv-btn iv-btn-sm" href="{{ route('admin.engineering.machines.check', $asset) }}">Mark as done</a>@endif</div>
                <div class="iv-card-b">
                    @if($canEdit)
                        <form method="POST" action="{{ route('admin.engineering.machines.update', $asset) }}">
                            @csrf @method('PUT')
                            <input type="hidden" name="_section" value="check">
                            <div class="iv-grid">@include('admin.engineering.machines._check-fields', ['asset' => $asset])</div>
                            <div class="d-flex justify-content-between align-items-center gap-2 mt-3 flex-wrap">
                                <span class="hint m-0">The next date is counted from the day a check is actually done.</span>
                                <button class="iv-btn iv-btn-sm" type="submit">Save</button>
                            </div>
                        </form>
                    @else
                        <dl class="iv-dl">
                            <dt>Check every</dt><dd>{{ $asset->check_every_months ? ($asset->check_every_months === 1 ? '1 month' : $asset->check_every_months . ' months') : 'No regular check' }}</dd>
                            <dt>Next check</dt><dd>{{ Ui::date($asset->next_check_on) }}</dd>
                        </dl>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if($canEdit)
        <div class="modal fade" id="engEdit" tabindex="-1" aria-labelledby="engEditTitle" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form class="modal-content" method="POST" action="{{ route('admin.engineering.machines.update', $asset) }}">
                    @csrf @method('PUT')
                    <div class="modal-header"><h2 class="modal-title h6" id="engEditTitle">About this machine</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">@include('admin.engineering.machines._about-fields', ['asset' => $asset])</div>
                    <div class="modal-footer"><button class="iv-btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="iv-btn iv-btn-gold" type="submit">Save</button></div>
                </form>
            </div>
        </div>
    @endif
    @if($canMove)
        <div class="modal fade" id="engMove" tabindex="-1" aria-labelledby="engMoveTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form class="modal-content" method="POST" action="{{ route('admin.engineering.machines.move', $asset) }}">
                    @csrf
                    <div class="modal-header"><h2 class="modal-title h6" id="engMoveTitle">Move this machine</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        @include('admin.engineering._where', ['where' => old('where', $where), 'label' => 'Move it to', 'id' => 'moveWhere'])
                        <div class="hint">Its history and parts go with it.</div>
                    </div>
                    <div class="modal-footer"><button class="iv-btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="iv-btn iv-btn-gold" type="submit">Move</button></div>
                </form>
            </div>
        </div>
    @endif
    @if($canInstall)
        <div class="modal fade" id="engInstall" tabindex="-1" aria-labelledby="engInstallTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form class="modal-content" method="POST" action="{{ route('admin.engineering.machines.install', $asset) }}" data-eng-once>
                    @csrf
                    <div class="modal-header"><h2 class="modal-title h6" id="engInstallTitle">Put into use</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        @include('admin.engineering._where', ['where' => old('where', ''), 'label' => 'Where does it go?', 'id' => 'installWhere', 'intoMachines' => $machines])
                        <div class="hint">One is taken out of Engineering stock.</div>
                    </div>
                    <div class="modal-footer"><button class="iv-btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="iv-btn iv-btn-gold" type="submit">Put into use</button></div>
                </form>
            </div>
        </div>
    @endif
    @if($canRetire)
        <div class="modal fade" id="engRetire" tabindex="-1" aria-labelledby="engRetireTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form class="modal-content" method="POST" action="{{ route('admin.engineering.machines.retire', $asset) }}">
                    @csrf
                    <div class="modal-header"><h2 class="modal-title h6" id="engRetireTitle">Retire this machine</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        <p>It leaves the lists for good. Its history is kept.</p>
                        <label class="l" for="retired_note">Note <span class="muted" style="font-weight:400">optional</span></label>
                        <input class="form-control" id="retired_note" name="retired_note" maxlength="255" placeholder="Broken beyond repair, sold…">
                    </div>
                    <div class="modal-footer"><button class="iv-btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="iv-btn iv-btn-danger" type="submit">Retire</button></div>
                </form>
            </div>
        </div>
    @endif
    @if($canCancel && $openJobs->isNotEmpty())@include('admin.engineering._cancel-modal')@endif
</div>
@endsection
