{{-- The "Room or place" picker: rooms by building, places used before, or a new one. Posts where + place_new. $where: the chosen value.
     $intoMachines (putting a piece into use) adds "Into a machine" choices: "machine:5". $optional: it may be left empty.
     The box is made searchable by Select2 (_assets). --}}
<div>
    <label class="l" for="{{ $id ?? 'where' }}">{{ $label ?? 'Room or place' }}@if(!empty($optional)) (optional)@endif</label>
    <select class="form-select @error('where') is-invalid @enderror" id="{{ $id ?? 'where' }}" name="where" data-eng-where @if(empty($optional)) required @endif>
        <option value="">{{ empty($optional) ? 'Choose…' : 'No room or place' }}</option>
        {{-- what is not a room comes first: the rooms make a long list. "Somewhere else…" is in no group, or a search would hide it --}}
        <option value="new" @selected($where === 'new')>Somewhere else…</option>
        @if($places)
            <optgroup label="Not in a room">
                @foreach($places as $p)<option value="place:{{ $p }}" @selected($where === "place:{$p}")>{{ $p }}</option>@endforeach
            </optgroup>
        @endif
        @if(!empty($intoMachines) && $intoMachines->isNotEmpty())
            <optgroup label="Into a machine">
                @foreach($intoMachines as $m)<option value="machine:{{ $m->id }}" @selected($where === "machine:{$m->id}")>{{ $m->type }}, {{ $m->whereLabel() }}{{ $m->serial ? ' (' . $m->serial . ')' : '' }}</option>@endforeach
            </optgroup>
        @endif
        @foreach($roomGroups as $building => $rooms)
            <optgroup label="{{ $building }}">
                @foreach($rooms as $r)<option value="room:{{ $r->id }}" @selected($where === "room:{$r->id}")>Room {{ $r->number }}</option>@endforeach
            </optgroup>
        @endforeach
    </select>
    @error('where')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    <div class="mt-2" data-eng-newplace @if($where !== 'new') hidden @endif>
        <input class="form-control @error('place_new') is-invalid @enderror" name="place_new" value="{{ old('place_new') }}" maxlength="120" placeholder="Name of the place, such as Reception or Roof" aria-label="Name of the place">
        @error('place_new')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>
</div>
