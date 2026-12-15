{{-- Small Google Sheet sync icon beside the Daily Sheet title. Needs $syncInfo (on, checked, error, ran). Nothing shows until a sheet is connected,
     and only people with Daily Sheet → "Use the Sync icon" see it. --}}
@if($syncInfo['on'] && auth()->user()->canRoute('admin.sheet.sync'))
@php
    [$tip, $bad] = \App\Http\Controllers\Admin\Sheet\SheetController::syncTip($syncInfo, true);
@endphp
<form method="POST" action="{{ route('admin.sheet.sync') }}" class="sx-sync-form d-inline-block m-0 align-middle">@csrf<input type="hidden" name="back" value="1"><button class="sx-sync {{ $bad ? 'bad' : '' }}" title="{{ $tip }}" aria-label="Sync with the Google Sheet now"><i class="bi bi-arrow-repeat"></i></button></form>
@endif
