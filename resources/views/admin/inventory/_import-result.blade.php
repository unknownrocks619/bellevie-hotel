{{-- After an import: what was added alongside, and the rows that were skipped. --}}
@if($r = session('import_result'))
    @php $added = collect(['locations' => 'New locations', 'categories' => 'New categories', 'suppliers' => 'New suppliers'])->filter(fn ($l, $k) => !empty($r[$k])); @endphp
    @if($added->isNotEmpty() || !empty($r['skipped']))
        <div class="iv-notice iv-notice-info" role="status"><strong>Import finished.</strong>
            @foreach($added as $k => $label)<div>{{ $label }}: {{ implode(', ', $r[$k]) }}@if($k === 'locations') <span class="muted">(check their type in Inventory Setup)</span>@endif</div>@endforeach
            @if(!empty($r['skipped']))<details class="mt-1"><summary>{{ count($r['skipped']) }} row(s) skipped</summary><ul class="mb-0">@foreach($r['skipped'] as $s)<li>{{ $s }}</li>@endforeach</ul></details>@endif
        </div>
    @endif
@endif
