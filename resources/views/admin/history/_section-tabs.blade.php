{{--
    "Section | History" tabs shown above every admin section the user may read History for.
    On a record's page (show / edit) the tabs are scoped to that record: "<record>" | "History" (only its own entries).
--}}
@php
    $__tabUser   = auth()->user();
    $__tabRoute  = (string) \Illuminate\Support\Facades\Route::currentRouteName();
    $__onHistory = $__tabRoute === 'admin.history.index';
    $__tabModule = null;
    $__tabRecord = null;

    if ($__onHistory) {
        $__tabModule = request('module');
    } elseif (request()->isMethod('GET') && ($__resolved = \App\Support\Permissions::forRoute($__tabRoute))) {
        $__tabModule = $__resolved[0];
        if (isset($historyRecord)) {
            // The page names its record itself (false = it has none, e.g. a bar sheet day not started yet).
            $__tabRecord = $historyRecord ?: null;
        } else {
            foreach ((array) optional(request()->route())->parameters() as $__p) {
                if ($__p instanceof \Illuminate\Database\Eloquent\Model) { $__tabRecord = $__p; break; }
            }
        }
    }

    $__onRecord = $__onHistory && request('subject_type') && request('subject_id');
    // Only a record's own page gets tabs ("<record>" | "History" for that record). List pages don't:
    // a whole section's history is too broad to be useful there (it stays under System → History).
    $__showTabs = $__tabUser && $__tabModule && $__tabUser->canViewHistory($__tabModule)
        && ($__tabRecord || $__onRecord);
    if ($__showTabs) {
        $__sectionRoute = \App\Http\Controllers\Admin\HistoryController::sectionRoute($__tabModule);
        // On a record history page, find the record again so the first tab can link back to it.
        if ($__onRecord && !$__tabRecord && is_subclass_of((string) request('subject_type'), \Illuminate\Database\Eloquent\Model::class)) {
            $__tabRecord = request('subject_type')::query()->find(request('subject_id'));
        }
        if ((($__tabRecord instanceof \App\Models\InvDocument || $__tabRecord instanceof \App\Models\InvPurchaseOrder)
                && !\App\Support\DepartmentLimit::for($__tabUser)->sees($__tabRecord))
            || ($__tabRecord instanceof \App\Models\InvItem && !\App\Support\DepartmentLimit::for($__tabUser)->seesItem($__tabRecord))) {
            $__tabRecord = null; // another department's: not even its number or name
        }
        // Link to the record: the current page when on it; otherwise the record's own link (historyLink()), else the
        // section's ".show" route (only for a record of the kind that route takes, so it can't open the wrong page).
        $__recordUrl = null;
        if ($__tabRecord && !$__onHistory) {
            $__recordUrl = url()->current();
        } elseif ($__tabRecord && method_exists($__tabRecord, 'historyLink')) {
            $__recordUrl = $__tabRecord->historyLink();
        } elseif ($__tabRecord && $__sectionRoute) {
            $__recordRoute = preg_replace('/\.index$/', '.show', $__sectionRoute);
            $__param = \Illuminate\Support\Facades\Route::has($__recordRoute)
                ? (\Illuminate\Support\Facades\Route::getRoutes()->getByName($__recordRoute)->signatureParameters(['subClass' => \Illuminate\Database\Eloquent\Model::class])[0] ?? null) : null;
            if ($__param && $__param->getType()?->getName() === $__tabRecord::class && $__tabUser->canRoute($__recordRoute)) {
                $__recordUrl = route($__recordRoute, $__tabRecord);
            }
        }
        $__recordLabel = $__tabRecord
            ? ($__tabRecord->reference ?? $__tabRecord->number ?? $__tabRecord->name ?? $__tabRecord->title ?? null) ?? ($logs ?? null)?->first()?->subject_label ?? 'Record'
            : null;
        $__recordFilter = $__tabRecord
            ? ['module' => $__tabModule, 'subject_type' => $__tabRecord::class, 'subject_id' => $__tabRecord->getKey()]
            : null;
    }
@endphp
@if($__showTabs)
<style>
    .hx-tabs { display:flex; gap:.25rem; border-bottom:1px solid #e5e7eb; margin:-.25rem 0 1.25rem; flex-wrap:wrap; }
    .hx-tabs a { padding:.55rem .95rem; font-size:.85rem; font-weight:600; color:#6b7280; text-decoration:none; border-bottom:2px solid transparent; margin-bottom:-1px; display:inline-flex; align-items:center; gap:.4rem; }
    .hx-tabs a:hover { color:#0D1B2A; }
    .hx-tabs .hx-tab-static { padding:.55rem .95rem; font-size:.85rem; font-weight:600; color:#0D1B2A; display:inline-flex; align-items:center; gap:.4rem; border-bottom:2px solid transparent; margin-bottom:-1px; }
    .hx-tabs .on { border-bottom-color:#C9A227 !important; }
    .hx-tabs a.on { color:#0D1B2A; border-bottom-color:#C9A227; }
</style>
<nav class="hx-tabs" aria-label="Section and history">
    @if($__recordFilter)
        {{-- A single record (e.g. one lead): its page and its own history only. --}}
        @if($__recordUrl)
            <a href="{{ $__recordUrl }}" class="{{ $__onHistory ? '' : 'on' }}"><i class="bi bi-file-earmark-text"></i>{{ $__recordLabel }}</a>
        @else
            <span class="hx-tab-static {{ $__onHistory ? '' : 'on' }}"><i class="bi bi-file-earmark-text"></i>{{ $__recordLabel }}</span>
        @endif
        <a href="{{ route('admin.history.index', $__recordFilter) }}" class="{{ $__onHistory ? 'on' : '' }}"><i class="bi bi-clock-history"></i>History</a>
    @else
        @if($__sectionRoute && $__tabUser->canRoute($__sectionRoute))
            <a href="{{ route($__sectionRoute, str_ends_with($__sectionRoute, '.index') ? ['restore' => 1] : []) }}" class="{{ $__onHistory ? '' : 'on' }}"><i class="bi bi-grid"></i>{{ \App\Models\ActivityLog::moduleLabel($__tabModule) }}</a>
        @endif
        <a href="{{ route('admin.history.index', ['module' => $__tabModule]) }}" class="{{ $__onHistory ? 'on' : '' }}"><i class="bi bi-clock-history"></i>History</a>
    @endif
</nav>
@endif
