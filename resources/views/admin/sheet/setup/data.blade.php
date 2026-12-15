@extends('layouts.admin')
@section('page-title', 'Excel data')
@section('content')
@include('admin.sheet._ui')
@php
    $u = auth()->user();
    $canImport = $u->canRoute('admin.sheet-setup.data.import');
    $canRemove = $u->canRoute('admin.sheet-setup.data.remove');
    $labels = ['building' => 'Buildings', 'floor' => 'Floors', 'room' => 'Rooms', 'company' => 'Companies', 'stay' => 'Guests (stays)', 'charge' => 'Charges (resto, laundry, other)', 'payment' => 'Payments', 'allocation' => 'Payment links', 'facture' => 'Factures'];
    $seededTotal = array_sum($seeded);
@endphp
<div class="cs">
    <div class="mb-3">
        <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Client Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Excel data</span></div>
        <h1 class="cs-title"><i class="bi bi-file-earmark-spreadsheet" style="color:var(--gold)"></i>Excel data</h1>
        <div class="cs-sub mt-1">Load the client's Excel workbook into the sheet: every tab becomes a building, with its floors, rooms, guests, charges, payments and factures. You can remove exactly what was loaded later.</div>
    </div>


    @php
        $canSync = $u->canRoute('admin.sheet-setup.data.sync.run');
        $canConnect = $u->canRoute('admin.sheet-setup.data.sync.settings');
        $last = $google['last'];
        $tone = ['ok' => 'green', 'stopped' => 'amber', 'failed' => 'red'];
    @endphp
    <div class="cs-card" id="googleSheet">
        <div class="cs-h" style="flex-wrap:wrap;gap:10px;"><h2><i class="bi bi-google" style="color:#1A73E8"></i>Google Sheet (live)</h2>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                @if($canConnect)<button type="submit" form="gsForm" formaction="{{ route('admin.sheet-setup.data.sync.test') }}" class="cs-btn sm"><i class="bi bi-plug"></i>Test connection</button>@endif
                @if($canSync)<form method="POST" action="{{ route('admin.sheet-setup.data.sync.run') }}" class="m-0">@csrf<button class="cs-btn sm gold"><i class="bi bi-arrow-repeat"></i>Sync now</button></form>@endif
                @canroute('admin.sheet-setup.data.sync.index')<a href="{{ route('admin.sheet-setup.data.sync.index') }}" class="cs-small">History of every change <i class="bi bi-arrow-right"></i></a>@endcanroute
            </div>
        </div>
        <div class="cs-b">
            <div class="cs-small cs-muted mb-3">Follow the client's own Google Sheet: every minute (and on <b>Sync now</b>) changes made in the sheet are applied here. Rows that disappear after a check-out just empty the room; a row removed <i>without</i> check-out information raises a warning on the Daily Sheet and the guest stays where they are.</div>
            @if($google['disabled'])
                <div class="alert alert-warning py-2 small mb-3"><i class="bi bi-slash-circle me-1"></i>{{ \App\Services\Sheet\GoogleSheetFetcher::DISABLED }}</div>
            @endif
            @if(!$google['configured'])
                <div class="cs-small mb-3" style="color:#B45309;"><i class="bi bi-key me-1"></i>The Google service account key is not set up on the server yet. Put the path of its JSON file in <code>GOOGLE_SHEETS_CREDENTIALS</code> in <code>.env</code> (outside the web folder), then share the sheet with that account as Viewer.</div>
            @else
                <div class="cs-small mb-3" style="color:#15803D;"><i class="bi bi-check2-circle me-1"></i>Service account ready. Share the Google Sheet with <b>{{ $google['email'] }}</b> as Viewer.</div>
            @endif

            @if($canConnect)
            <form method="POST" id="gsForm" action="{{ route('admin.sheet-setup.data.sync.settings') }}" class="d-flex gap-2 flex-wrap align-items-end mb-3">
                @csrf
                <div style="flex:1 1 360px;"><label class="cs-l">Google Sheet address</label><input name="sheet" value="{{ old('sheet', $google['sheet'] ? 'https://docs.google.com/spreadsheets/d/' . $google['sheet'] . '/edit' : '') }}" class="form-control" placeholder="https://docs.google.com/spreadsheets/d/…"></div>
                <label class="d-flex gap-2 align-items-center mb-2" style="cursor:pointer;"><input type="checkbox" name="automatic" value="1" @checked($google['automatic'])>Sync automatically (checks every minute)</label>
                <button class="cs-btn dark">Save</button>
            </form>
            @elseif($google['sheet'])
                <div class="cs-small mb-3">Sheet: <code>{{ $google['sheet'] }}</code> · automatic sync is {{ $google['automatic'] ? 'on' : 'off' }}</div>
            @endif

            @if($test = session('sheet_sync_test'))
                <div class="mb-3" style="border:1px solid {{ $test['ok'] ? '#BFE3C9' : '#F3C5C5' }};background:{{ $test['ok'] ? '#F3FBF5' : '#FEF6F6' }};border-radius:10px;padding:12px 14px;">
                    <div class="fw-semibold mb-1" style="color:{{ $test['ok'] ? '#15803D' : '#B91C1C' }};"><i class="bi {{ $test['ok'] ? 'bi-check-circle-fill' : 'bi-x-circle-fill' }} me-1"></i>{{ $test['ok'] ? 'The connection works. Nothing was changed.' : 'The connection does not work yet' }}</div>
                    @foreach($test['steps'] as $st)
                        <div class="d-flex gap-2 cs-small py-1"><i class="bi {{ $st['ok'] ? 'bi-check2 text-success' : 'bi-x-lg text-danger' }}" style="margin-top:2px;"></i><div><b>{{ $st['label'] }}</b>@if($st['detail'])<div class="cs-muted">{{ $st['detail'] }}</div>@endif</div></div>
                    @endforeach
                    @if($test['ok'])<div class="cs-small mt-1">Press <b>Sync now</b> to bring the guests in.</div>@endif
                </div>
            @endif

            <div class="d-flex gap-3 flex-wrap align-items-center">
                @if($canSync)
                    @if($last && $last->status === 'stopped')
                        <form method="POST" action="{{ route('admin.sheet-setup.data.sync.run') }}" data-confirm="Apply the Google Sheet as it is now, even though many guests are no longer in it? Guests without check-out information are flagged, none is deleted.">@csrf<input type="hidden" name="force" value="1"><button class="cs-btn danger"><i class="bi bi-shield-exclamation"></i>Sync anyway</button></form>
                    @endif
                @endif
                <div class="cs-small">
                    @if($last)
                        Last change: {{ $last->started_at->format('d/m/Y H:i') }} <span class="cs-pill {{ $tone[$last->status] ?? '' }}">{{ ucfirst($last->status) }}</span> {{ $last->message }}
                    @elseif($google['sheet'])
                        <span class="cs-muted">Not synced yet.</span>
                    @endif
                    @if($google['checked'])<div class="cs-muted">Last checked {{ \Illuminate\Support\Carbon::parse($google['checked'])->format('d/m/Y H:i') }}@if(!$last || $last->status === 'ok') · up to date @endif</div>@endif
                    @if($google['error'])<div style="color:#B91C1C;"><i class="bi bi-exclamation-triangle me-1"></i>{{ $google['error'] }}</div>@endif
                    @if($google['warnings'])<div style="color:#B45309;"><i class="bi bi-person-exclamation me-1"></i>{{ $google['warnings'] }} {{ $google['warnings'] === 1 ? 'guest was' : 'guests were' }} removed from the sheet without check-out information (see the Daily Sheet).</div>@endif
                </div>
            </div>
        </div>
    </div>

    @php
        $canPushSet = $u->canRoute('admin.sheet-setup.data.push.settings');
        $canPushRun = $u->canRoute('admin.sheet-setup.data.push.run');
        $pushModes = [
            'off'     => ['Off', 'Nothing is sent. Changes made here stay here.', 'bi-slash-circle'],
            'preview' => ['Preview', 'Changes are listed in the history as "would be sent", exactly which cell and value. Nothing is written to the sheet. Start here.', 'bi-eye'],
            'on'      => ['On', 'Changes are written to the Google Sheet within a minute, in the background. Needs the account to be an Editor of the sheet.', 'bi-send-check'],
        ];
        $pl = $push['last'];
    @endphp
    <div class="cs-card" id="sendToSheet">
        <div class="cs-h" style="flex-wrap:wrap;gap:10px;"><h2><i class="bi bi-cloud-upload" style="color:#1A73E8"></i>Send changes to the Google Sheet</h2>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                @if($canPushSet)<button type="submit" form="pushTest" class="cs-btn sm"><i class="bi bi-plug"></i>Test sending</button>@endif
                @if($canPushRun && $push['mode'] !== 'off')<form method="POST" action="{{ route('admin.sheet-setup.data.push.run') }}" class="m-0">@csrf<button class="cs-btn sm gold"><i class="bi bi-send"></i>Send now</button></form>@endif
                @canroute('admin.sheet-setup.data.sync.index')<a href="{{ route('admin.sheet-setup.data.sync.index', ['direction' => 'push']) }}" class="cs-small">What was sent <i class="bi bi-arrow-right"></i></a>@endcanroute
            </div>
        </div>
        <div class="cs-b">
            <div class="cs-small cs-muted mb-3">The other direction: what staff change on a guest here (name, pax, company, dates, rent, resto / laundry / other, payments, rooms status) is written into the same row of the Google Sheet, in the tab of that building. It happens in the background, so saving here never waits for Google. The sheet's own formulas (days, total, amount due, status) are never overwritten, and if someone changed the same cell in the sheet meanwhile, the sheet wins and the history says so. Room blocking, factures and removing a guest are not sent.</div>
            @if($canPushSet)
            <form method="POST" action="{{ route('admin.sheet-setup.data.push.settings') }}" class="mb-2">
                @csrf
                <div class="row g-2 mb-3">
                    @foreach($pushModes as $key => [$title, $hint, $icon])
                        <div class="col-md-4"><label class="d-flex gap-2 p-3 h-100" style="cursor:pointer;border:1.5px solid {{ $push['mode'] === $key ? 'var(--gold)' : '#E5E7EB' }};border-radius:12px;background:{{ $push['mode'] === $key ? '#FFFBEB' : '#fff' }};">
                            <input type="radio" name="mode" value="{{ $key }}" @checked($push['mode'] === $key) style="margin-top:4px;">
                            <span><b><i class="bi {{ $icon }} me-1"></i>{{ $title }}</b><span class="d-block cs-small cs-muted">{{ $hint }}</span></span>
                        </label></div>
                    @endforeach
                </div>
                <label class="cs-l">Columns to send</label>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach($push['all'] as $key => $label)
                        <label class="cs-chip" style="cursor:pointer;"><input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $push['columns'], true)) class="me-1">{{ $label }}</label>
                    @endforeach
                </div>
                <button class="cs-btn dark">Save</button>
                @if($push['mode'] === 'off')<span class="cs-small cs-muted ms-2">Switching off drops anything still waiting.</span>@endif
            </form>
            <form method="POST" id="pushTest" action="{{ route('admin.sheet-setup.data.push.test') }}" class="d-none">@csrf</form>
            @else
                <div class="cs-small mb-2">Sending is <b>{{ $pushModes[$push['mode']][0] }}</b>.</div>
            @endif

            @if($test = session('sheet_push_test'))
                <div class="my-3" style="border:1px solid {{ $test['ok'] ? '#BFE3C9' : '#F3C5C5' }};background:{{ $test['ok'] ? '#F3FBF5' : '#FEF6F6' }};border-radius:10px;padding:12px 14px;">
                    <div class="fw-semibold mb-1" style="color:{{ $test['ok'] ? '#15803D' : '#B91C1C' }};"><i class="bi {{ $test['ok'] ? 'bi-check-circle-fill' : 'bi-x-circle-fill' }} me-1"></i>{{ $test['ok'] ? 'Sending is ready. Nothing was changed.' : 'Sending is not ready yet' }}</div>
                    @foreach($test['steps'] as $st)
                        <div class="d-flex gap-2 cs-small py-1"><i class="bi {{ $st['ok'] ? 'bi-check2 text-success' : 'bi-x-lg text-danger' }}" style="margin-top:2px;"></i><div><b>{{ $st['label'] }}</b>@if($st['detail'])<div class="cs-muted">{{ $st['detail'] }}</div>@endif</div></div>
                    @endforeach
                </div>
            @endif

            <div class="cs-small">
                @if($push['waiting'])<div><i class="bi bi-hourglass-split me-1"></i>{{ $push['waiting'] }} {{ $push['waiting'] === 1 ? 'guest has' : 'guests have' }} changes waiting to be {{ $push['mode'] === 'preview' ? 'previewed' : 'sent' }}.</div>@endif
                @if($pl)<div>Last run: {{ $pl->started_at->format('d/m/Y H:i') }} <span class="cs-pill {{ ['ok' => 'green', 'failed' => 'red'][$pl->status] ?? '' }}">{{ ucfirst($pl->status) }}</span> {{ $pl->message }}</div>@elseif($push['mode'] !== 'off')<div class="cs-muted">Nothing has been sent yet.</div>@endif
                @if($push['error'])<div style="color:#B91C1C;"><i class="bi bi-exclamation-triangle me-1"></i>{{ $push['error'] }}</div>@endif
            </div>
        </div>
    </div>

    @if($errors->any())<div class="cs-card"><div class="cs-b" style="color:#B91C1C;">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif

    @if($result)
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-check-circle" style="color:#16A34A"></i>Loaded</h2></div>
            <div class="cs-b">
                <div class="d-flex flex-wrap gap-2 mb-2">
                    @foreach($result['created'] as $k => $n)@if($n)<span class="cs-chip">{{ $labels[$k] ?? $k }}: <b>{{ $n }}</b></span>@endif @endforeach
                </div>
                @foreach($result['merged'] ?? [] as $w)<div class="cs-small" style="color:#B45309;"><i class="bi bi-intersect me-1"></i>Treated as one company: {{ $w }}</div>@endforeach
                @if(array_sum($result['reused']))<div class="cs-small cs-muted mb-1">Already in the system and left as they were: @foreach($result['reused'] as $k => $n)@if($n){{ $n }} {{ strtolower($labels[$k] ?? $k) }}@if(!$loop->last), @endif @endif @endforeach</div>@endif
                @foreach($result['skipped'] as $w)<div class="cs-small" style="color:#B45309;"><i class="bi bi-exclamation-triangle me-1"></i>Skipped: {{ $w }}</div>@endforeach
                @foreach($result['warnings'] as $w)<div class="cs-small cs-muted"><i class="bi bi-info-circle me-1"></i>{{ $w }}</div>@endforeach
            </div>
        </div>
    @endif

    @if($preview && $token)
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-eye"></i>What is in {{ $preview['file_name'] ?? 'the file' }}</h2><span class="cs-small cs-muted">Nothing has been loaded yet</span></div>
            <div class="cs-b">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="cs-chip">Buildings: <b>{{ $preview['buildings'] }}</b></span>
                    <span class="cs-chip">Floors: <b>{{ $preview['floors'] }}</b></span>
                    <span class="cs-chip">Rooms: <b>{{ $preview['rooms'] }}</b> ({{ $preview['blocked'] }} blocked)</span>
                    <span class="cs-chip">Guests: <b>{{ $preview['stays'] }}</b> ({{ $preview['checked_out'] }} checked out)</span>
                    <span class="cs-chip">Companies: <b>{{ count($preview['companies']) }}</b></span>
                    <span class="cs-chip">Payments: <b>{{ $preview['payments'] }}</b></span>
                    <span class="cs-chip">Charges: <b>{{ $preview['charges'] }}</b></span>
                    <span class="cs-chip">Factures: <b>{{ $preview['factures'] }}</b></span>
                </div>
                @if($preview['companies'])<div class="cs-small cs-muted mb-1">Companies: {{ implode(', ', $preview['companies']) }}</div>@endif
                @if(!empty($preview['companies_existing']))<div class="cs-small mb-1" style="color:#15803D;"><i class="bi bi-check2-circle me-1"></i>Already in the system, so they are reused and not created again: {{ implode(', ', $preview['companies_existing']) }}</div>@endif
                @if(!empty($preview['companies_merged']))<div class="cs-small mb-2" style="color:#B45309;"><i class="bi bi-intersect me-1"></i>Spelled differently in the file but treated as one company: {{ implode(' · ', $preview['companies_merged']) }}</div>@endif
                @if($preview['due_mismatch'])
                    <div class="cs-small mb-2" style="color:#B45309;"><i class="bi bi-exclamation-triangle me-1"></i>{{ count($preview['due_mismatch']) }} guest(s) where the sheet's own AMT DUE differs from what is worked out here (days × rent + extras − paid):
                        <ul class="mb-0">@foreach(array_slice($preview['due_mismatch'], 0, 8) as $m)<li>{{ $m }}</li>@endforeach @if(count($preview['due_mismatch']) > 8)<li>… and {{ count($preview['due_mismatch']) - 8 }} more</li>@endif</ul>
                    </div>
                @else
                    <div class="cs-small mb-2" style="color:#15803D;"><i class="bi bi-check2-circle me-1"></i>Every AMT DUE in the file agrees with the amount worked out here.</div>
                @endif
                @foreach($preview['warnings'] as $w)<div class="cs-small cs-muted"><i class="bi bi-info-circle me-1"></i>{{ $w }}</div>@endforeach
                <div class="cs-small cs-muted mt-2">Buildings, floors, rooms and companies that already exist are reused, never duplicated or changed. A room that already has a guest in the same dates is skipped.</div>
            </div>
            <div class="cs-b d-flex gap-2" style="border-top:1px solid var(--line);">
                @if($canImport)
                    <form method="POST" action="{{ route('admin.sheet-setup.data.import') }}" data-confirm="Load this data into the sheet now?">@csrf<button class="cs-btn gold"><i class="bi bi-cloud-upload"></i>Load into the sheet</button></form>
                    <form method="POST" action="{{ route('admin.sheet-setup.data.cancel') }}">@csrf<button class="cs-btn">Cancel</button></form>
                @endif
            </div>
        </div>
    @endif

    @if($canImport && !$preview)
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-upload"></i>Load the Excel workbook</h2></div>
            <form method="POST" action="{{ route('admin.sheet-setup.data.preview') }}" enctype="multipart/form-data" class="cs-b">
                @csrf
                <div class="cs-small cs-muted mb-2">An .xlsx file, one tab per building. Only the room table is read (columns A to R); notes typed elsewhere on a tab are ignored. You see a summary first and nothing is saved until you confirm.</div>
                <div class="d-flex gap-2 flex-wrap">
                    <input type="file" name="file" accept=".xlsx" class="form-control" style="max-width:380px;" required>
                    <button class="cs-btn dark"><i class="bi bi-search"></i>Check the file</button>
                </div>
            </form>
        </div>
    @endif

    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-trash3"></i>Remove loaded data</h2><span class="cs-small cs-muted">{{ $seededTotal ? $seededTotal . ' record(s) came from the Excel loader' : 'Nothing loaded from Excel' }}</span></div>
        <div class="cs-b">
            @if($seededTotal)
                <div class="d-flex flex-wrap gap-2 mb-2">@foreach($seeded as $k => $n)<span class="cs-chip">{{ $labels[$k] ?? $k }}: <b>{{ $n }}</b></span>@endforeach</div>
                <div class="cs-small cs-muted mb-2">This deletes only the records the loader created, with their charges, payments and factures. Buildings, rooms and guests that staff added themselves are never touched, and a loaded room, floor or building that now holds something staff entered is kept.</div>
                @if($canRemove)
                    <form method="POST" action="{{ route('admin.sheet-setup.data.remove') }}" data-confirm="Delete all {{ $seededTotal }} records that were loaded from Excel? Anything staff entered yourself is kept. This cannot be undone.">
                        @csrf @method('DELETE')
                        <button class="cs-btn danger"><i class="bi bi-trash3"></i>Remove loaded Excel data</button>
                    </form>
                @else
                    <div class="cs-small cs-muted">You don't have permission to remove it.</div>
                @endif
            @else
                <div class="cs-small cs-muted">When data is loaded from Excel it is listed here, and can be removed in one click without touching anything staff entered.</div>
            @endif
        </div>
    </div>
</div>
@endsection
