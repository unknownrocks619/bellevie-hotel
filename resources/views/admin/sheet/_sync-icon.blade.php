{{-- Small Google Sheet sync icon beside the Daily Sheet title. Needs $syncInfo (on, checked, error, ran). Nothing shows until a sheet is connected. --}}
@if($syncInfo['on'])
@php
    $canSyncNow = auth()->user()->canRoute('admin.sheet-setup.data.sync.run');
    [$tip, $bad] = \App\Http\Controllers\Admin\Sheet\SheetController::syncTip($syncInfo, $canSyncNow);
@endphp
@if($canSyncNow)
    <form method="POST" action="{{ route('admin.sheet-setup.data.sync.run') }}" class="sx-sync-form d-inline-block m-0 align-middle">@csrf<input type="hidden" name="back" value="1"><button class="sx-sync {{ $bad ? 'bad' : '' }}" title="{{ $tip }}" aria-label="Sync with the Google Sheet now"><i class="bi bi-arrow-repeat"></i></button></form>
@else
    <span class="sx-sync static {{ $bad ? 'bad' : '' }}" title="{{ $tip }}" role="img" aria-label="{{ $tip }}"><i class="bi bi-arrow-repeat"></i></span>
@endif
@endif
