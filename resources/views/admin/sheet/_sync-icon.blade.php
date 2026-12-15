{{-- Small Google Sheet sync icon beside the Daily Sheet title. Needs $syncInfo (on, checked, error, ran). Nothing shows until a sheet is connected. --}}
@if($syncInfo['on'])
@php
    $canSyncNow = auth()->user()->canRoute('admin.sheet-setup.data.sync.run');
    $when = collect([$syncInfo['checked'], $syncInfo['ran']])->filter()->map(fn ($t) => \Illuminate\Support\Carbon::parse($t))->sortDesc()->first();
    $bad = $syncInfo['error'] !== '';
    $tip = $bad ? 'Last Google Sheet sync failed: ' . $syncInfo['error'] . ($canSyncNow ? ' Click to try again.' : '')
        : ($when ? 'Google Sheet synced ' . $when->diffForHumans() . ($canSyncNow ? '. Click to sync now.' : '.') : 'Google Sheet connected, not synced yet' . ($canSyncNow ? '. Click to sync now.' : '.'));
@endphp
@if($canSyncNow)
    <form method="POST" action="{{ route('admin.sheet-setup.data.sync.run') }}" class="sx-sync-form d-inline-block m-0 align-middle">@csrf<input type="hidden" name="back" value="1"><button class="sx-sync {{ $bad ? 'bad' : '' }}" title="{{ $tip }}" aria-label="Sync with the Google Sheet now"><i class="bi bi-arrow-repeat"></i></button></form>
@else
    <span class="sx-sync static {{ $bad ? 'bad' : '' }}" title="{{ $tip }}" role="img" aria-label="{{ $tip }}"><i class="bi bi-arrow-repeat"></i></span>
@endif
@endif
