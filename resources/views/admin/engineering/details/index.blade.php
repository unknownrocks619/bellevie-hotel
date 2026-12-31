@extends('layouts.admin')
@section('page-title', 'Needs details')
@section('content')
@include('admin.engineering._assets')
@php
    use App\Support\EngineeringUi as Ui;
    $me = auth()->user();
    $canEntry = $me->canRoute('admin.inventory.entries.show');
@endphp
<div class="iv eng">
    <div class="iv-card">
        <div class="iv-card-h"><span>Bought for Engineering, details still needed<span class="iv-card-sub">The goods are received as usual. They cannot be put into a room until these are filled.</span></span></div>
        <div class="iv-scroll">
            <table class="iv-t">
                <thead><tr><th>Item</th><th class="n">Qty</th><th>Received</th><th>From</th><th>Already filled</th><th>Missing</th><th></th></tr></thead>
                <tbody>
                @forelse($groups as $g)
                    @php $p = $g['first']; @endphp
                    <tr data-href="{{ route('admin.engineering.details.edit', $p) }}">
                        <td><strong>{{ $p->type }}</strong></td>
                        <td class="n">{{ $g['qty'] }}</td>
                        <td class="text-nowrap">
                            @if($p->document)
                                {{ Ui::date($p->document->doc_date) }},
                                @if($canEntry)<a href="{{ route('admin.inventory.entries.show', $p->document) }}">{{ $p->document->number }}</a>@else{{ $p->document->number }}@endif
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $p->supplier?->name ?? '—' }}</td>
                        <td>{{ $g['filled'] ?: '—' }}</td>
                        <td><span class="iv-pill iv-pill-warn">{{ $g['missing'] }}</span></td>
                        <td class="text-end text-nowrap"><a class="iv-btn iv-btn-sm iv-btn-gold" href="{{ route('admin.engineering.details.edit', $p) }}">Fill in</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="iv-empty">Nothing is waiting for details.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
