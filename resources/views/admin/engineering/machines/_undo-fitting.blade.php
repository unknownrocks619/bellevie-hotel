{{-- Takes back a fitting recorded by mistake (MachineController::undoFitting). $part: the piece or typed part. --}}
<form method="POST" action="{{ route('admin.engineering.machines.undo-fitting', $part) }}" class="d-inline ms-2"
      data-confirm="{{ $part->item_id ? "Undo fitting {$part->name}? It goes back into Engineering stock." : "Remove {$part->name} from the machine? It was typed by hand, so nothing goes into stock." }}">
    @csrf
    <button type="submit" class="iv-btn iv-btn-sm">Undo fitting</button>
</form>
