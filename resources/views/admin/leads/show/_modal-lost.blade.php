@php
    use App\Models\Lead;
@endphp
<div class="modal fade" id="lostModal" tabindex="-1" aria-labelledby="lostModalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content" style="border-radius:12px;">
    @canroute('admin.leads.status')
    <form action="{{ route('admin.leads.status', $lead) }}" method="POST">
        @csrf @method('PATCH')
        <input type="hidden" name="status" value="lost">
        <div class="modal-header"><h6 class="modal-title" id="lostModalTitle" style="font-family:Inter,sans-serif;font-weight:600;">Mark lead as lost</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <label class="form-label" for="lostReason">Reason</label>
            <select name="lost_reason" id="lostReason" class="form-select mb-3" required>@foreach(Lead::LOST_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            <label class="form-label" for="lostNote">Note (optional)</label>
            <textarea name="note" id="lostNote" class="form-control" rows="2" placeholder="Went with another hotel at a lower rate"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Mark lost</button></div>
    </form>
    @endcanroute
</div></div></div>
