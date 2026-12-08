{{-- Record a copy signed on paper. --}}
<div class="modal fade" id="dxRecordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST" action="{{ route('admin.documents.record', $document) }}" enctype="multipart/form-data">
            @csrf
            <div class="modal-header"><h5 class="modal-title"><i class="bi bi-upload me-2"></i>Record signed copy</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="text-muted small">Upload the copy signed on paper. The document is then marked signed and locked, and any signing link stops working.</p>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Signed copy</label>
                    <input type="file" name="file" accept="application/pdf,.pdf,image/jpeg,image/png" class="form-control @error('file') is-invalid @enderror" required>
                    <div class="form-text">PDF, JPG or PNG, up to 20 MB.</div>
                    @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold d-block">How was it signed?</label>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="method" id="dxRecReturned" value="returned" @checked(old('method', 'returned') === 'returned')>
                        <label class="form-check-label" for="dxRecReturned">Returned by email</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="method" id="dxRecOffice" value="in_person" @checked(old('method') === 'in_person')>
                        <label class="form-check-label" for="dxRecOffice">Signed at the office</label>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Signer's name</label>
                        <input type="text" name="name" maxlength="120" required class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $document->signer_name) }}">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label">Company name</label>
                        <input type="text" name="company" maxlength="120" required class="form-control @error('company') is-invalid @enderror" value="{{ old('company', $document->signer_company) }}">
                        @error('company')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label">Title / position</label>
                        <input type="text" name="title" maxlength="120" required class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $document->signer_title) }}">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label">Date signed</label>
                        <input type="date" name="date" required class="form-control @error('date') is-invalid @enderror" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->addDay()->toDateString() }}">
                        @error('date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn text-white" style="background:#C9A227;">Record as signed</button>
            </div>
        </form>
    </div>
</div>
@if($errors->hasAny(['file', 'method', 'name', 'company', 'title', 'date']))
<script>document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('dxRecordModal')).show());</script>
@endif
