{{--
    "For department" cell of the line editor (_line.blade.php).
    $mustChoose: someone limited to their departments. No "Store": a line is always for one of theirs.
--}}
<td><select class="form-select form-select-sm" name="lines[{{ $n }}][department_id]" data-department aria-label="For department" style="min-width:{{ !empty($mustChoose) ? 170 : 130 }}px" @if(!empty($mustChoose)) required @endif>
    @if(empty($mustChoose))<option value="">Store</option>
    @elseif(count($departments) > 1)<option value="">Choose department</option>@endif
    @foreach($departments as $d)<option value="{{ $d->id }}" @selected(($line['department_id'] ?? null) == $d->id)>{{ $d->name }}</option>@endforeach
</select></td>
