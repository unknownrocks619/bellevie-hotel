{{-- One lead status in Settings → Statuses → Lead status. $s = LeadStatus, $count = leads at it, $summary = its trigger in words, $canEdit (rename, recolour, reorder), $canDelete (defaults to $canEdit).
     Also returned as HTML by LeadStatusController::store. data-ls carries what the script needs (details and trigger of the status). --}}
@php
    $__ev = \App\Models\LeadStatus::book()->triggersOf($s)->where('type', 'progress')->mapWithKeys(fn ($t) => [$t->event => $t->from_keys])->all();
    $__ls = ['key' => $s->key, 'name' => $s->name, 'description' => $s->description, 'optional' => (bool) $s->optional, 'outcome' => $s->isOutcome(), 'triggers' => (object) $__ev];
@endphp
<div class="ls-row {{ $s->isOutcome() ? 'fixed' : '' }}" data-key="{{ $s->key }}" data-id="{{ $s->id }}" data-count="{{ $count }}" data-ls="{{ json_encode($__ls) }}">
    <span class="ls-grip" @if(!$s->isOutcome() && $canEdit) title="Drag to reorder" @endif>@if($s->isOutcome())<i class="bi bi-lock-fill" title="{{ $s->name }} is an outcome: it always stays last and can't be deleted"></i>@elseif($canEdit)<i class="bi bi-grip-vertical"></i>@endif</span>
    <label class="ls-col"><input type="color" value="{{ $s->color }}" data-f="color" @disabled(!$canEdit) aria-label="Colour of {{ $s->name }}"></label>
    <input class="form-control" type="text" value="{{ $s->name }}" maxlength="40" data-f="name" @disabled(!$canEdit) aria-label="Name">
    <span class="ls-pillwrap"><span class="ls-pill" style="background:{{ $s->tint }};color:{{ $s->fg }};"><i class="d"></i><span data-ls-preview>{{ $s->name }}</span></span></span>
    <span class="ls-chance"><input class="form-control" type="number" min="0" max="100" step="1" value="{{ $s->probability }}" data-f="probability" @disabled(!$canEdit || $s->isOutcome()) aria-label="Chance of winning in percent" title="{{ $s->isOutcome() ? ($s->key === 'won' ? 'Confirmed is always 100%' : 'Lost is always 0%') : 'Chance of winning, used for the weighted pipeline value' }}"><i>%</i></span>
    <button type="button" class="ls-trig {{ $summary === '' ? 'none' : '' }}" data-ls-open title="Details and trigger"><i class="bi bi-lightning-charge"></i><span data-ls-summary>{{ $summary !== '' ? $summary : ($s->isOutcome() ? 'Moved here by hand' : 'No trigger') }}</span></button>
    <span class="ls-n" data-ls-count title="Leads at this status (spam and deleted ones included)">{{ $count }} {{ \Illuminate\Support\Str::plural('lead', $count) }}</span>
    <span class="ls-act">@if(!$s->isOutcome() && ($canDelete ?? $canEdit))<button type="button" class="st-btn sm icon danger" data-ls-del title="Delete" aria-label="Delete {{ $s->name }}"><i class="bi bi-trash"></i></button>@endif</span>
</div>
