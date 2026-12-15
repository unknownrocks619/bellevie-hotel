{{-- Record / amend a Normalisée number (Invoices list, company statement). Any [data-nrm] button opens it: data-action, data-title, data-number, data-date. Needs $normaliseeUrl. --}}
@php $canNrm = auth()->user()->canRoute('admin.invoices.normalisee'); @endphp
@if($canNrm)
<div class="modal fade" id="ivNrmModal" tabindex="-1" aria-labelledby="ivNrmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" id="ivNrmForm">
            @csrf @method('PATCH')
            <div class="modal-header"><h5 class="modal-title" id="ivNrmTitle">Normalisée number</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="small text-muted">Create the invoice on the <a href="{{ $normaliseeUrl }}" target="_blank" rel="noopener">DGI Normalisée site</a>, then type the number it gave you. Each number can be used only once.</p>
                <div class="row g-3">
                    <div class="col-7"><label class="form-label small fw-semibold" for="ivNrmNo">Normalisée invoice number</label><input id="ivNrmNo" name="normalisee_number" required maxlength="60" autocomplete="off" class="form-control"></div>
                    <div class="col-5"><label class="form-label small fw-semibold" for="ivNrmDate">Invoice date</label><input type="date" id="ivNrmDate" name="normalisee_date" required max="{{ now()->toDateString() }}" class="form-control"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn text-white" style="background:#15803D;"><i class="bi bi-check2 me-1"></i>Save</button></div>
        </form>
    </div>
</div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
@if(auth()->user()->canRoute('admin.invoices.normalisee'))
    const nm = document.getElementById('ivNrmModal');
    document.querySelectorAll('[data-nrm]').forEach(b => b.addEventListener('click', () => {
        const f = document.getElementById('ivNrmForm');
        f.action = b.dataset.action;
        document.getElementById('ivNrmTitle').textContent = b.dataset.title;
        document.getElementById('ivNrmNo').value = b.dataset.number || '';
        document.getElementById('ivNrmDate').value = b.dataset.date || @json(now()->toDateString());
        bootstrap.Modal.getOrCreateInstance(nm).show();
        setTimeout(() => document.getElementById('ivNrmNo').focus(), 300);
    }));
    @if($errors->normalisee->any())
        appAlert ? appAlert(@json($errors->normalisee->first()), 'error') : null;
    @endif
@endif
});
</script>
