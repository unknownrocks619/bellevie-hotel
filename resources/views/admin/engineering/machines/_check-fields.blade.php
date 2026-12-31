{{-- "Regular check": how often, and when next. $asset: the machine, or null for a new one. --}}
<div>
    <label class="l" for="check_every_months">Check every</label>
    <select class="form-select" id="check_every_months" name="check_every_months">
        <option value="">No regular check</option>
        @foreach($checkMonths as $m)<option value="{{ $m }}" @selected((int) old('check_every_months', $asset?->check_every_months) === $m)>{{ $m === 1 ? '1 month' : "$m months" }}</option>@endforeach
    </select>
</div>
<div>
    <label class="l" for="next_check_on">Next check</label>
    <input class="form-control" type="date" id="next_check_on" name="next_check_on" value="{{ old('next_check_on', $asset?->next_check_on?->format('Y-m-d')) }}">
</div>
